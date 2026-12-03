<?php

namespace App\Http\Controllers;

use App\Events\SolicitudCreada;
use App\Models\Solicitud;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * PRODUCTOR · POST /api/solicitudes
 * Valida el asunto, guarda la solicitud dentro de una transacción y emite SolicitudCreada
 * solo cuando el guardado se confirmó (COMMIT). Las dos reacciones quedan en cola y se ejecutan aparte.
 */
class SolicitudController extends Controller
{
    private const FORMATO_CID = '/^[A-Za-z0-9._-]{1,100}$/D';

    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function store(Request $request): JsonResponse
    {
        $cid = $this->correlationId($request);
        $log = Log::channel('eventos');

        // 1. Validación: sin asunto válido no se guarda nada ni se emite ningún evento
        $validador = Validator::make($request->all(), [
            'asunto' => ['required', 'string', 'min:5', 'max:120'],
            'detalle' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'solicitante' => ['sometimes', 'string', 'max:80'],
            'correlation_id' => ['sometimes', 'nullable', 'string', 'regex:'.self::FORMATO_CID],
            'simular_fallo' => ['sometimes', 'boolean'],
        ], [
            'asunto.required' => 'Indique el asunto de la solicitud.',
            'asunto.min' => 'El asunto debe tener al menos 5 caracteres.',
            'asunto.max' => 'El asunto admite como máximo 120 caracteres.',
        ]);
        $validador->after(function ($v) use ($request) {
            if ($request->boolean('simular_fallo') && ! config('solicitudes.permitir_fallo_simulado')) {
                $v->errors()->add('simular_fallo', 'El fallo simulado solo está disponible en el entorno local de la práctica.');
            }
        });
        if ($validador->fails()) {
            $log->warning('Validación: solicitud rechazada; no se guarda ni se emite evento', [
                'correlation_id' => $cid, 'motivo' => implode(' ', $validador->errors()->all())]);

            return $this->responder(422, [
                'resultado' => 'invalida',
                'mensaje' => 'La solicitud no cumple las reglas: no se guardó y no se emitió ningún evento.',
                'errores' => $validador->errors(),
            ], $cid);
        }
        $datos = $validador->validated();

        // 2. Persistencia y emisión del evento atadas a la misma transacción
        try {
            [$solicitud, $evento] = DB::transaction(function () use ($datos, $cid, $log) {
                $solicitud = Solicitud::create([
                    'asunto' => $datos['asunto'],
                    'detalle' => $datos['detalle'] ?? null,
                    'solicitante' => $datos['solicitante'] ?? 'Backend de la tienda (L3)',
                    'estado' => 'pendiente',
                    'correlation_id' => $cid,
                ]);
                $log->info("Productor: solicitud #{$solicitud->id} insertada; transacción abierta",
                    ['correlation_id' => $cid, 'solicitud_id' => $solicitud->id]);

                // Se registra antes de despachar el evento para que el COMMIT aparezca primero en el registro
                DB::afterCommit(fn () => $log->info("Productor: COMMIT; solicitud #{$solicitud->id} guardada",
                    ['correlation_id' => $cid, 'solicitud_id' => $solicitud->id]));

                $evento = new SolicitudCreada($solicitud->id, $solicitud->created_at->format('Y-m-d\TH:i:s.vP'), $cid);
                event($evento); // ShouldDispatchAfterCommit: Laravel lo retiene hasta el COMMIT
                $log->info('Productor: SolicitudCreada despachado; Laravel lo retiene hasta el COMMIT', $evento->contexto());

                if (! empty($datos['simular_fallo'])) {
                    throw new RuntimeException('Fallo simulado después de insertar y antes del COMMIT');
                }

                return [$solicitud, $evento];
            });
        } catch (Throwable $e) {
            $log->error('Productor: ROLLBACK; la solicitud no se guardó y el evento se descartó',
                ['correlation_id' => $cid, 'motivo' => $e->getMessage()]);

            return $this->responder(500, [
                'resultado' => 'no_guardada',
                'mensaje' => 'No se pudo guardar la solicitud: la transacción se revirtió y no se emitió ningún evento.',
            ], $cid);
        }

        return $this->responder(201, [
            'resultado' => 'guardada',
            'mensaje' => 'Solicitud guardada. SolicitudCreada se emitió después del COMMIT y sus dos reacciones quedaron en cola.',
            'solicitud' => $this->solicitud($solicitud),
            'evento' => $evento->aArreglo(),
            'reacciones' => [
                ['listener' => 'RegistrarAuditoria', 'cola' => config('solicitudes.cola_auditoria')],
                ['listener' => 'NotificarResponsable', 'cola' => config('solicitudes.cola_notificaciones')],
            ],
            'seguimiento' => '/api/solicitudes/'.$solicitud->id,
        ], $cid);
    }

    /** Una solicitud con el estado de sus dos reacciones. */
    public function show(Solicitud $solicitud): JsonResponse
    {
        return response()->json($this->traza($solicitud), 200, [], self::JSON);
    }

    /** Todas las solicitudes de una correlación (?correlation_id=…), o las últimas 10. */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['correlation_id' => ['sometimes', 'regex:'.self::FORMATO_CID]]);
        $consulta = Solicitud::with(['auditoria', 'notificacion'])->orderBy('id');
        if ($request->filled('correlation_id')) {
            $consulta->where('correlation_id', $request->query('correlation_id'));
        }

        return response()->json($consulta->limit(10)->get()->map(fn (Solicitud $s) => $this->traza($s))->values(), 200, [], self::JSON);
    }

    private function traza(Solicitud $s): array
    {
        $s->loadMissing(['auditoria', 'notificacion']);

        return [
            'solicitud' => $this->solicitud($s),
            'reacciones' => [
                'auditoria' => $s->auditoria
                    ? ['estado' => 'registrada', 'auditoria_id' => $s->auditoria->id, 'evento_id' => $s->auditoria->evento_id,
                        'registrada_en' => $s->auditoria->created_at->format('Y-m-d H:i:s.v')]
                    : ['estado' => 'pendiente en la cola '.config('solicitudes.cola_auditoria')],
                'notificacion' => $s->notificacion
                    ? ['estado' => 'registrada (simulada)', 'notificacion_id' => $s->notificacion->id, 'destinatario' => $s->notificacion->destinatario,
                        'registrada_en' => $s->notificacion->created_at->format('Y-m-d H:i:s.v')]
                    : ['estado' => 'pendiente en la cola '.config('solicitudes.cola_notificaciones')],
            ],
        ];
    }

    private function solicitud(Solicitud $s): array
    {
        return ['id' => $s->id, 'asunto' => $s->asunto, 'solicitante' => $s->solicitante, 'estado' => $s->estado,
            'correlation_id' => $s->correlation_id, 'guardada_en' => $s->created_at->format('Y-m-d H:i:s.v')];
    }

    /** Conserva el correlation_id del cliente (cabecera X-Correlation-ID o campo del cuerpo) o genera uno nuevo. */
    private function correlationId(Request $request): string
    {
        foreach ([$request->header('X-Correlation-ID'), $request->input('correlation_id')] as $candidato) {
            if (is_string($candidato) && preg_match(self::FORMATO_CID, $candidato)) {
                return $candidato;
            }
        }

        return 'sol-'.Str::lower(Str::random(8));
    }

    private function responder(int $estado, array $cuerpo, string $cid): JsonResponse
    {
        return response()->json($cuerpo + ['correlation_id' => $cid], $estado, ['X-Correlation-ID' => $cid], self::JSON);
    }
}
