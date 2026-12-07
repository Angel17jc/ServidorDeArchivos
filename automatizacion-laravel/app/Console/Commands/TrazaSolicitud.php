<?php

namespace App\Console\Commands;

use App\Models\Solicitud;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Sigue una operación por su correlation_id (o por el número de solicitud):
 * la solicitud guardada, el evento, las dos reacciones, los trabajos aún en cola
 * y las líneas de storage/logs/eventos.log con esa correlación, en orden.
 */
class TrazaSolicitud extends Command
{
    protected $signature = 'solicitudes:traza {referencia : correlation_id o número de solicitud}';

    protected $description = 'Sigue una solicitud y las reacciones a su evento mediante el correlation_id';

    public function handle(): int
    {
        $referencia = (string) $this->argument('referencia');
        $solicitud = ctype_digit($referencia)
            ? Solicitud::find((int) $referencia)
            : Solicitud::where('correlation_id', $referencia)->orderByDesc('id')->first();
        $cid = $solicitud?->correlation_id ?? $referencia;

        $this->line("<options=bold>Traza de la correlación {$cid}</>");

        if ($solicitud) {
            $auditoria = $solicitud->auditoria;
            $notificacion = $solicitud->notificacion;
            $this->line(sprintf('Solicitud #%d «%s» guardada a las %s', $solicitud->id, $solicitud->asunto, $solicitud->created_at->format('H:i:s.v')));
            $this->line('Evento SolicitudCreada · evento_id '.($auditoria?->evento_id ?? $notificacion?->evento_id ?? '(reacciones aún en cola)'));
            $this->table(['Reacción (listener)', 'Cola', 'Resultado', 'Hora'], [
                ['RegistrarAuditoria', config('solicitudes.cola_auditoria'),
                    $auditoria ? "auditoría #{$auditoria->id} registrada" : $this->pendiente('auditoria', $cid),
                    $auditoria?->created_at->format('H:i:s.v') ?? '—'],
                ['NotificarResponsable', config('solicitudes.cola_notificaciones'),
                    $notificacion ? "notificación #{$notificacion->id} a {$notificacion->destinatario}" : $this->pendiente('notificaciones', $cid),
                    $notificacion?->created_at->format('H:i:s.v') ?? '—'],
            ]);
        } else {
            $this->warn('No hay ninguna solicitud guardada con esta correlación: no se emitió ningún evento y no hubo reacciones.');
            $this->line('Trabajos en cola con esta correlación: '.$this->trabajosEnCola($cid));
        }

        $lineas = $this->registro($cid);
        $this->line('<options=bold>storage/logs/eventos.log</> · '.count($lineas).' línea(s) con esta correlación');
        foreach ($lineas as $linea) {
            $this->line('  '.$linea);
        }

        return self::SUCCESS;
    }

    private function pendiente(string $cola, string $cid): string
    {
        $fallidos = DB::table('failed_jobs')->where('payload', 'like', '%'.$cid.'%')->where('queue', $cola)->count();

        return $fallidos ? 'falló (ver failed_jobs)' : 'pendiente en la cola';
    }

    private function trabajosEnCola(string $cid): int
    {
        return DB::table('jobs')->where('payload', 'like', '%'.$cid.'%')->count();
    }

    /** Líneas del registro con esta correlación, resumidas a hora y mensaje para que quepan en la ventana. */
    private function registro(string $cid): array
    {
        $ruta = storage_path('logs/eventos.log');
        if (! is_file($ruta)) {
            return [];
        }

        $lineas = [];
        foreach (file($ruta, FILE_IGNORE_NEW_LINES) as $linea) {
            if (str_contains($linea, '"correlation_id":"'.$cid.'"')
                && preg_match('/^\[\d{4}-\d{2}-\d{2} (\d{2}:\d{2}:\d{2}\.\d{3})\] \w+\.(\w+): (.*?) \{/', $linea, $m)) {
                $lineas[] = "{$m[1]}  {$m[3]}".($m[2] === 'ERROR' ? '  [ERROR]' : '');
            }
        }

        return $lineas;
    }
}
