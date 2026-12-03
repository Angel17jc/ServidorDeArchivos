<?php

use App\Http\Controllers\SolicitudController;
use Illuminate\Support\Facades\Route;

// Laravel antepone /api a estas rutas.

// Productor: guarda la solicitud y, tras el COMMIT, emite SolicitudCreada
Route::post('/solicitudes', [SolicitudController::class, 'store']);

// Seguimiento: una solicitud con sus dos reacciones, o todas las de un correlation_id
Route::get('/solicitudes', [SolicitudController::class, 'index']);
Route::get('/solicitudes/{solicitud}', [SolicitudController::class, 'show'])->whereNumber('solicitud');
