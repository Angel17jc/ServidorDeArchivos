<?php

namespace Tests\Feature;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class CorrelacionIdTest extends TestCase
{
    public function test_devuelve_el_identificador_recibido_y_la_instancia(): void
    {
        config(['app.instancia' => 'api-b']);

        $this->getJson('/api/health', ['X-Correlation-ID' => 'prueba-123'])
            ->assertOk()
            ->assertHeader('X-Correlation-ID', 'prueba-123')
            ->assertHeader('X-Instance-ID', 'api-b');
    }

    public function test_genera_un_identificador_si_no_llega_o_no_es_valido(): void
    {
        $respuesta = $this->getJson('/api/health', ['X-Correlation-ID' => 'no válido con espacios']);

        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}$/', $respuesta->headers->get('X-Correlation-ID'));
    }

    public function test_registra_ruta_resultado_y_correlation_id_de_cada_solicitud(): void
    {
        $registros = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$registros) {
            $registros[] = $e;
        });

        // Las pruebas llegan desde 127.0.0.1, que el middleware no registra (healthcheck de Docker)
        $this->withServerVariables(['REMOTE_ADDR' => '172.30.20.11'])
            ->getJson('/api/ready', ['X-Correlation-ID' => 'obs-001'])
            ->assertOk();

        $linea = collect($registros)->firstWhere('message', 'solicitud');
        $this->assertNotNull($linea, 'No se registró la solicitud');
        $this->assertSame('obs-001', $linea->context['correlation_id']);
        $this->assertSame('/api/ready', $linea->context['ruta']);
        $this->assertSame(200, $linea->context['estado']);
        $this->assertArrayHasKey('ms', $linea->context);
    }
}
