<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Reacción 2 al evento SolicitudCreada: notificación simulada al responsable (no se envía nada real). */
class Notificacion extends Model
{
    protected $table = 'notificaciones';

    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['evento_id', 'solicitud_id', 'correlation_id', 'destinatario', 'canal', 'asunto', 'mensaje'];
}
