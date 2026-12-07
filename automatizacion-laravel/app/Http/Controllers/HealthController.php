<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/health · estado del servicio (práctica 4.1).
 * Responde {"status":"ok"} si el proceso atiende peticiones. No consulta la base de datos:
 * solo indica que esta instancia está viva y, además, cuál es, para distinguir contenedores
 * creados a partir de la misma imagen.
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'instancia' => env('INSTANCIA', 'sin-definir'), // FALLO CONTROLADO (4.2): lee el entorno y no la configuración
            'host' => gethostname(),                  // en Docker: el ID corto del contenedor (docker ps)
            'pid' => getmypid(),                      // PID del proceso PHP en su propio espacio de procesos
            'php' => PHP_VERSION,                     // equipo local: 8.4 · imagen php:8.3-cli: 8.3
            'hora' => now()->format('Y-m-d H:i:s'),
        ], 200, [], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
