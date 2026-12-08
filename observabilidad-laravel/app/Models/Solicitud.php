<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Solicitud dirigida al responsable del Nodo L5. Al guardarse se emite el evento SolicitudCreada. */
class Solicitud extends Model
{
    protected $table = 'solicitudes';

    // Milisegundos en las fechas: permiten comprobar el orden guardado → evento → reacciones
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['asunto', 'detalle', 'solicitante', 'estado', 'correlation_id'];

    public function auditoria(): HasOne
    {
        return $this->hasOne(Auditoria::class);
    }

    public function notificacion(): HasOne
    {
        return $this->hasOne(Notificacion::class);
    }
}
