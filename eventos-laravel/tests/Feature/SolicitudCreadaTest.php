<?php

namespace Tests\Feature;

use App\Events\SolicitudCreada;
use App\Listeners\NotificarResponsable;
use App\Listeners\RegistrarAuditoria;
use App\Models\Auditoria;
use App\Models\Notificacion;
use App\Models\Solicitud;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SolicitudCreadaTest extends TestCase
{
    use RefreshDatabase;

    private const SOLICITUD = ['asunto' => 'Reemplazar la foto de la Camisa azul', 'solicitante' => 'Angel (datos ficticios)'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['solicitudes.permitir_fallo_simulado' => true]);
    }

    private function crear(array $cuerpo = [], string $cid = 'prueba-1')
    {
        return $this->withHeaders(['X-Correlation-ID' => $cid])->postJson('/api/solicitudes', $cuerpo + self::SOLICITUD);
    }

    // ---------- Productor: el evento se emite solo después de guardar ----------

    public function test_guarda_la_solicitud_y_emite_solicitud_creada_con_id_fecha_y_correlacion(): void
    {
        Event::fake([SolicitudCreada::class]);

        $id = $this->crear()->assertStatus(201)
            ->assertJsonPath('resultado', 'guardada')
            ->assertJsonPath('solicitud.estado', 'pendiente')
            ->assertJsonPath('evento.nombre', 'SolicitudCreada')
            ->assertJsonPath('correlation_id', 'prueba-1')
            ->json('solicitud.id');

        $this->assertDatabaseHas('solicitudes', ['id' => $id, 'correlation_id' => 'prueba-1', 'estado' => 'pendiente']);
        Event::assertDispatchedTimes(SolicitudCreada::class, 1);
        Event::assertDispatched(SolicitudCreada::class, fn (SolicitudCreada $e) => $e->solicitudId === $id
            && $e->correlationId === 'prueba-1' && $e->fecha !== '' && $e->eventoId !== '');
    }

    public function test_si_la_transaccion_se_revierte_el_evento_no_se_emite(): void
    {
        Event::fake([SolicitudCreada::class]);

        $this->crear(['simular_fallo' => true])
            ->assertStatus(500)
            ->assertJsonPath('resultado', 'no_guardada');

        // event() sí se llamó dentro de la transacción, pero el ROLLBACK lo descartó
        $this->assertDatabaseCount('solicitudes', 0);
        Event::assertNotDispatched(SolicitudCreada::class);
    }

    public function test_sin_asunto_responde_422_sin_guardar_ni_emitir(): void
    {
        Event::fake([SolicitudCreada::class]);

        $this->postJson('/api/solicitudes', ['solicitante' => 'Angel'])
            ->assertStatus(422)
            ->assertJsonPath('resultado', 'invalida')
            ->assertJsonPath('errores.asunto.0', 'Indique el asunto de la solicitud.');

        $this->assertDatabaseCount('solicitudes', 0);
        Event::assertNotDispatched(SolicitudCreada::class);
    }

    public function test_el_fallo_simulado_se_rechaza_si_no_esta_habilitado(): void
    {
        config(['solicitudes.permitir_fallo_simulado' => false]);

        $this->crear(['simular_fallo' => true])->assertStatus(422)->assertJsonValidationErrorFor('simular_fallo', 'errores');
    }

    // ---------- Publish/subscribe: dos consumidores independientes ----------

    public function test_los_dos_listeners_estan_suscritos_por_descubrimiento(): void
    {
        $suscritos = collect(Event::getRawListeners()[SolicitudCreada::class] ?? [])
            ->map(fn ($l) => is_string($l) ? explode('@', $l)[0] : $l)->all();

        $this->assertEqualsCanonicalizing([RegistrarAuditoria::class, NotificarResponsable::class], $suscritos);
    }

    public function test_cada_reaccion_es_un_trabajo_distinto_en_su_propia_cola(): void
    {
        Queue::fake();

        $this->crear()->assertStatus(201);

        Queue::assertPushedOn('auditoria', CallQueuedListener::class, fn ($job) => $job->class === RegistrarAuditoria::class);
        Queue::assertPushedOn('notificaciones', CallQueuedListener::class, fn ($job) => $job->class === NotificarResponsable::class);
        Queue::assertCount(2);
    }

    public function test_si_la_transaccion_falla_no_se_encola_ninguna_reaccion(): void
    {
        Queue::fake();

        $this->crear(['simular_fallo' => true])->assertStatus(500);

        Queue::assertNothingPushed();
    }

    // ---------- Consumidores ----------

    private function evento(): SolicitudCreada
    {
        $s = Solicitud::create(self::SOLICITUD + ['correlation_id' => 'prueba-2']);

        return new SolicitudCreada($s->id, $s->created_at->toIso8601String(), 'prueba-2');
    }

    public function test_registrar_auditoria_escribe_un_registro_por_evento(): void
    {
        $evento = $this->evento();
        $listener = new RegistrarAuditoria;

        $listener->handle($evento);
        $listener->handle($evento); // reintento de la cola: no duplica

        $this->assertSame(1, Auditoria::count());
        $this->assertDatabaseHas('auditorias', ['evento_id' => $evento->eventoId, 'solicitud_id' => $evento->solicitudId,
            'correlation_id' => 'prueba-2', 'accion' => 'solicitud.creada']);
    }

    public function test_notificar_responsable_registra_la_notificacion_simulada(): void
    {
        $evento = $this->evento();

        (new NotificarResponsable)->handle($evento);

        $this->assertDatabaseHas('notificaciones', ['evento_id' => $evento->eventoId, 'correlation_id' => 'prueba-2',
            'destinatario' => 'responsable.l5@tienda.test', 'canal' => 'correo (simulado)']);
    }

    public function test_un_consumidor_no_procesa_una_solicitud_que_no_existe(): void
    {
        $this->expectException(ModelNotFoundException::class);

        (new RegistrarAuditoria)->handle(new SolicitudCreada(999, now()->toIso8601String(), 'prueba-3'));
    }

    // ---------- Flujo completo (en las pruebas la cola es síncrona) ----------

    public function test_una_solicitud_produce_las_dos_reacciones_con_la_misma_correlacion(): void
    {
        $id = $this->crear([], 'solicitud-001')->assertStatus(201)->json('solicitud.id');

        $this->assertSame('solicitud-001', Auditoria::where('solicitud_id', $id)->value('correlation_id'));
        $this->assertSame('solicitud-001', Notificacion::where('solicitud_id', $id)->value('correlation_id'));
        $this->getJson("/api/solicitudes/{$id}")
            ->assertOk()
            ->assertJsonPath('reacciones.auditoria.estado', 'registrada')
            ->assertJsonPath('reacciones.notificacion.estado', 'registrada (simulada)');
        $this->getJson('/api/solicitudes?correlation_id=solicitud-001')->assertOk()->assertJsonCount(1);
    }
}
