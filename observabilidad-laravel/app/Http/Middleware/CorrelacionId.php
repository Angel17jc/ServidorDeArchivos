<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Correlación de solicitudes y registros (práctica 4.4).
 *
 * Toma el X-Correlation-ID que envía el cliente o NGINX (o genera uno), lo agrega al contexto de
 * todos los registros de la solicitud y lo devuelve en la respuesta junto con la instancia que la
 * atendió. Al terminar deja una línea con el instante, la ruta, el resultado y la duración.
 * No registra cuerpos, cabeceras de autorización ni ningún otro dato sensible.
 */
class CorrelacionId
{
    private const FORMATO = '/^[A-Za-z0-9._-]{1,100}$/D';

    public function handle(Request $request, Closure $next): Response
    {
        $cid = $this->correlationId($request);
        $request->headers->set('X-Correlation-ID', $cid);      // así lo ven también los controladores
        $instancia = (string) config('app.instancia');
        Log::shareContext(['correlation_id' => $cid, 'instance_id' => $instancia]);

        $inicio = hrtime(true);
        $respuesta = $next($request);

        $respuesta->headers->set('X-Correlation-ID', $cid);
        $respuesta->headers->set('X-Instance-ID', $instancia);

        // El healthcheck de Docker consulta /api/health desde el propio contenedor cada pocos
        // segundos: no se registra para que los registros muestren solo el tráfico real.
        if ($request->ip() !== '127.0.0.1') {
            Log::info('solicitud', [
                'metodo' => $request->method(),
                'ruta' => '/'.$request->path(),
                'estado' => $respuesta->getStatusCode(),
                'ms' => round((hrtime(true) - $inicio) / 1e6, 1),
            ]);
        }

        return $respuesta;
    }

    /** El de la cabecera, el del cuerpo (compatibilidad con la práctica 3.4) o uno nuevo. */
    private function correlationId(Request $request): string
    {
        foreach ([$request->header('X-Correlation-ID'), $request->input('correlation_id')] as $candidato) {
            if (is_string($candidato) && preg_match(self::FORMATO, $candidato)) {
                return $candidato;
            }
        }

        return (string) Str::uuid();
    }
}
