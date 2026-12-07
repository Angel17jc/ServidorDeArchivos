<?php

namespace App\Listeners;

use App\Events\SolicitudCreada;
use App\Models\Auditoria;
use App\Models\Solicitud;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * CONSUMIDOR 1 · escribe el registro de auditoría de la solicitud creada.
 * Es un listener en cola (ShouldQueue): lo ejecuta el proceso «php artisan queue:work --queue=auditoria»,
 * independiente de la API y del otro consumidor. Laravel lo registra por descubrimiento automático
 * (está en app/Listeners y su handle() recibe SolicitudCreada).
 */
class RegistrarAuditoria implements ShouldQueue
{
    public int $tries = 3;

    public function viaQueue(): string
    {
        return config('solicitudes.cola_auditoria');
    }

    public function handle(SolicitudCreada $evento): void
    {
        // La solicitud se lee de la base: este proceso solo la encuentra si la transacción ya se confirmó
        $solicitud = Solicitud::findOrFail($evento->solicitudId);

        // Un registro por evento (evento_id único): si la cola reintenta, no se duplica
        $auditoria = Auditoria::firstOrCreate(['evento_id' => $evento->eventoId], [
            'evento' => 'SolicitudCreada',
            'solicitud_id' => $solicitud->id,
            'correlation_id' => $evento->correlationId,
            'accion' => 'solicitud.creada',
            'datos' => ['asunto' => $solicitud->asunto, 'solicitante' => $solicitud->solicitante, 'fecha_evento' => $evento->fecha],
            'solicitud_guardada_en' => $solicitud->created_at,
        ]);

        Log::channel('eventos')->info('RegistrarAuditoria: auditoría registrada', $evento->contexto() + [
            'auditoria_id' => $auditoria->id, 'solicitud_guardada_en' => $solicitud->created_at->format('H:i:s.v')]);
    }

    public function failed(SolicitudCreada $evento, Throwable $error): void
    {
        Log::channel('eventos')->error('RegistrarAuditoria: falló después de los reintentos', $evento->contexto() + ['motivo' => $error->getMessage()]);
    }
}
