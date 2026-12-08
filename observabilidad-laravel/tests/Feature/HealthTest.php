<?php

namespace Tests\Feature;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_responde_ok_en_json(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonStructure(['status', 'instance_id', 'host', 'pid', 'php', 'hora']);
    }

    public function test_health_identifica_la_instancia_configurada(): void
    {
        config(['app.instancia' => 'api-a']);

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('instance_id', 'api-a')
            ->assertJsonPath('host', gethostname());
    }

    public function test_health_no_depende_de_la_base_de_datos(): void
    {
        // Una base inexistente no debe impedir que el servicio informe que está vivo
        config(['database.connections.sqlite.database' => '/ruta/que/no/existe.sqlite']);

        $this->getJson('/api/health')->assertOk()->assertJsonPath('status', 'ok');
    }
}
