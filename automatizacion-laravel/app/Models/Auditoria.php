<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Reacción 1 al evento SolicitudCreada: registro de auditoría. */
class Auditoria extends Model
{
    protected $table = 'auditorias';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['evento_id', 'evento', 'solicitud_id', 'correlation_id', 'accion', 'datos', 'solicitud_guardada_en'];

    protected function casts(): array
    {
        return ['datos' => 'array', 'solicitud_guardada_en' => 'datetime'];
    }
}
