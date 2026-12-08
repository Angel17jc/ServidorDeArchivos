<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * GET /api/ready · preparación para atender (práctica 4.4).
 *
 * A diferencia de /api/health, que solo indica que el proceso responde, esta ruta comprueba la
 * dependencia crítica: PostgreSQL. Devuelve 200 si la base responde y 503 si no, sin exponer
 * mensajes de error, hosts ni credenciales. El motivo técnico queda solo en el registro.
 */
class ReadyController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $inicio = hrtime(true);
        $lista = true;

        try {
            DB::connection()->select('select 1');
        } catch (Throwable $e) {
            $lista = false;
            // Se registra la causa resumida y el SQLSTATE, no el mensaje completo: puede incluir
            // nombres de host o direcciones internas.
            Log::warning('ready: PostgreSQL no disponible', [
                'error' => class_basename($e),
                'sqlstate' => preg_match('/SQLSTATE\[(\w+)\]/', $e->getMessage(), $m) ? $m[1] : null,
                'causa' => $this->causa($e->getMessage()),
            ]);
        }

        return response()->json([
            'ready' => $lista,
            'instance_id' => config('app.instancia'),
            'dependencias' => ['postgresql' => $lista ? 'ok' : 'no disponible'],
            'comprobacion_ms' => round((hrtime(true) - $inicio) / 1e6, 1),
        ], $lista ? 200 : 503, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** Resume el motivo del fallo en una categoría que orienta la acción a tomar. */
    private function causa(string $mensaje): string
    {
        return match (true) {
            str_contains($mensaje, 'could not translate host name') => 'nombre del servidor no resuelto',
            str_contains($mensaje, 'Connection refused') => 'conexión rechazada',
            str_contains($mensaje, 'timeout expired'),
            str_contains($mensaje, 'timed out') => 'tiempo de conexión agotado',
            str_contains($mensaje, 'pg_hba.conf') => 'acceso no permitido por pg_hba.conf',
            str_contains($mensaje, 'password authentication failed') => 'credenciales rechazadas',
            default => 'otro',
        };
    }
}
