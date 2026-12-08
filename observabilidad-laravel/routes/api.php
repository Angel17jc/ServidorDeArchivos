<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\ReadyController;
use App\Http\Controllers\SolicitudController;
use Illuminate\Support\Facades\Route;

// Laravel antepone /api a estas rutas. Todas pasan por el middleware CorrelacionId (bootstrap/app.php).

// Vida (liveness): 200 si el proceso responde; no consulta ninguna dependencia
Route::get('/health', HealthController::class);

// Preparación (readiness, práctica 4.4): 200 si PostgreSQL responde, 503 si no
Route::get('/ready', ReadyController::class);

// Productor: guarda la solicitud y, tras el COMMIT, emite SolicitudCreada
Route::post('/solicitudes', [SolicitudController::class, 'store']);

// Seguimiento: una solicitud con sus dos reacciones, o todas las de un correlation_id
Route::get('/solicitudes', [SolicitudController::class, 'index']);
Route::get('/solicitudes/{solicitud}', [SolicitudController::class, 'show'])->whereNumber('solicitud');
