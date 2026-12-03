<?php

namespace App\Providers;

use App\Events\SolicitudCreada;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * Los dos consumidores (RegistrarAuditoria y NotificarResponsable) NO se registran aquí:
     * Laravel los descubre solo en app/Listeners por el tipo de su método handle(SolicitudCreada).
     * Registrarlos además con Event::listen haría que cada reacción se ejecutara dos veces.
     */
    public function boot(): void
    {
        // Trazabilidad (infraestructura, no es un consumidor): deja constancia del momento exacto
        // en que el evento se entrega y cada reacción entra en su cola.
        Event::listen(function (JobQueued $encolado) {
            $trabajo = $encolado->job;
            if ($trabajo instanceof CallQueuedListener && ($trabajo->data[0] ?? null) instanceof SolicitudCreada) {
                Log::channel('eventos')->info('Evento SolicitudCreada emitido: '.class_basename($trabajo->class).' encolado', $trabajo->data[0]->contexto() + [
                    'cola' => $encolado->queue ?? $trabajo->queue, 'job_id' => $encolado->id]);
            }
        });
    }
}
