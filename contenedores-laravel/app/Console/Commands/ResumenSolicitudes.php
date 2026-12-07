<?php

namespace App\Console\Commands;

use App\Models\Solicitud;
use Illuminate\Console\Command;

/** Una fila por solicitud con sus dos reacciones: muestra que cada evento produjo auditoría y notificación. */
class ResumenSolicitudes extends Command
{
    protected $signature = 'solicitudes:resumen';

    protected $description = 'Solicitudes guardadas y estado de sus dos reacciones';

    public function handle(): int
    {
        $filas = Solicitud::with(['auditoria', 'notificacion'])->orderBy('id')->get()->map(fn (Solicitud $s) => [
            $s->id,
            $s->correlation_id,
            $s->created_at->format('H:i:s.v'),
            $s->auditoria ? "#{$s->auditoria->id} · {$s->auditoria->created_at->format('H:i:s.v')}" : 'pendiente',
            $s->notificacion ? "#{$s->notificacion->id} · {$s->notificacion->created_at->format('H:i:s.v')}" : 'pendiente',
        ]);

        $this->table(['Solicitud', 'correlation_id', 'Guardada', 'Auditoría', 'Notificación (simulada)'], $filas->all());

        return self::SUCCESS;
    }
}
