<?php

namespace Tests\Feature;

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ReadyTest extends TestCase
{
    public function test_ready_responde_200_con_la_base_disponible(): void
    {
        config(['app.instancia' => 'api-a']);

        $this->getJson('/api/ready')
            ->assertOk()
            ->assertJsonPath('ready', true)
            ->assertJsonPath('instance_id', 'api-a')
            ->assertJsonPath('dependencias.postgresql', 'ok');
    }

    public function test_ready_responde_503_sin_la_base_y_sin_detalles_internos(): void
    {
        // Base inaccesible: la conexión se rehace con una ruta que no existe
        config(['database.connections.sqlite.database' => '/ruta/interna/que/no/existe.sqlite']);
        DB::purge('sqlite');

        $avisos = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$avisos) {
            $avisos[] = $e;
        });

        $this->getJson('/api/ready')
            ->assertStatus(503)
            ->assertJsonPath('ready', false)
            ->assertJsonPath('dependencias.postgresql', 'no disponible')
            ->assertDontSee('/ruta/interna');   // el motivo técnico no llega al cliente

        // El registro guarda una causa resumida, tampoco la ruta ni el mensaje completo
        $aviso = collect($avisos)->firstWhere('level', 'warning');
        $this->assertNotNull($aviso);
        $this->assertArrayHasKey('causa', $aviso->context);
        $this->assertStringNotContainsString('/ruta/interna', json_encode($aviso->context));
    }

    public function test_health_sigue_en_200_aunque_la_base_no_este(): void
    {
        config(['database.connections.sqlite.database' => '/ruta/interna/que/no/existe.sqlite']);
        DB::purge('sqlite');

        $this->getJson('/api/health')->assertOk()->assertJsonPath('status', 'ok');
        $this->getJson('/api/ready')->assertStatus(503);
    }
}
