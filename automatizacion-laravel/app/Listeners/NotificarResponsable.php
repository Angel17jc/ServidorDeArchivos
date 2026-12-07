<?php

namespace App\Listeners;

use App\Events\SolicitudCreada;
use App\Models\Notificacion;
use App\Models\Solicitud;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * CONSUMIDOR 2 · simula la notificación al responsable del Nodo L5: registra el mensaje que se enviaría,
 * pero no envía ningún correo real. Va en su propia cola («notificaciones») y la procesa otro proceso
 * queue:work, así que su ejecución no depende de la auditoría ni la bloquea.
 */
class NotificarResponsable implements ShouldQueue
{
    public int $tries = 3;

    public function viaQueue(): string
    {
        return config('solicitudes.cola_notificaciones');
    }

    public function handle(SolicitudCreada $evento): void
    {
        $solicitud = Solicitud::findOrFail($evento->solicitudId);
        $destinatario = config('solicitudes.responsable');

        $notificacion = Notificacion::firstOrCreate(['evento_id' => $evento->eventoId], [
            'solicitud_id' => $solicitud->id,
            'correlation_id' => $evento->correlationId,
            'destinatario' => $destinatario,
            'canal' => 'correo (simulado)',
            'asunto' => "Nueva solicitud #{$solicitud->id}: {$solicitud->asunto}",
            'mensaje' => "Se registró la solicitud #{$solicitud->id} de {$solicitud->solicitante}. Correlación: {$evento->correlationId}.",
        ]);

        Log::channel('eventos')->info('NotificarResponsable: notificación simulada registrada', $evento->contexto() + [
            'notificacion_id' => $notificacion->id, 'destinatario' => $destinatario]);
    }

    public function failed(SolicitudCreada $evento, Throwable $error): void
    {
        Log::channel('eventos')->error('NotificarResponsable: falló después de los reintentos', $evento->contexto() + ['motivo' => $error->getMessage()]);
    }
}
