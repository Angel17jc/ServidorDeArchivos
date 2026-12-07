<?php

namespace App\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;

/**
 * EVENTO DE DOMINIO: «se creó una solicitud». Es un hecho ya ocurrido, por eso el nombre va en pasado.
 *
 * Contiene solo lo necesario para reaccionar: solicitud_id, fecha y correlation_id (más un evento_id propio).
 * ShouldDispatchAfterCommit: si se despacha dentro de una transacción, Laravel lo retiene y lo entrega
 * a los listeners solo después del COMMIT; si la transacción se revierte, el evento se descarta.
 */
class SolicitudCreada implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public readonly string $eventoId;

    public function __construct(
        public readonly int $solicitudId,
        public readonly string $fecha,          // momento en que se creó la solicitud (ISO 8601 con ms)
        public readonly string $correlationId,  // une la petición HTTP, el evento y las dos reacciones
    ) {
        $this->eventoId = (string) Str::uuid();
    }

    /** Contexto común para los registros de eventos.log. */
    public function contexto(): array
    {
        return ['correlation_id' => $this->correlationId, 'solicitud_id' => $this->solicitudId, 'evento_id' => $this->eventoId];
    }

    public function aArreglo(): array
    {
        return ['nombre' => 'SolicitudCreada', 'evento_id' => $this->eventoId, 'solicitud_id' => $this->solicitudId,
            'fecha' => $this->fecha, 'correlation_id' => $this->correlationId];
    }
}
