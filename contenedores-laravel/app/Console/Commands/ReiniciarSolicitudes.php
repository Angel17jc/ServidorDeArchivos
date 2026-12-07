<?php

namespace App\Console\Commands;

use App\Models\Auditoria;
use App\Models\Notificacion;
use App\Models\Solicitud;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deja la demostración en blanco: vacía solicitudes, reacciones, colas y el registro eventos.log. */
class ReiniciarSolicitudes extends Command
{
    protected $signature = 'solicitudes:reiniciar';

    protected $description = 'Vacía solicitudes, reacciones, trabajos en cola y eventos.log';

    public function handle(): int
    {
        Auditoria::query()->delete();
        Notificacion::query()->delete();
        Solicitud::query()->delete();
        DB::table('jobs')->delete();
        DB::table('failed_jobs')->delete();
        if (DB::getDriverName() === 'sqlite') {
            DB::table('sqlite_sequence')->whereIn('name', ['solicitudes', 'auditorias', 'notificaciones'])->delete();
        }

        $registro = storage_path('logs/eventos.log');
        if (is_file($registro)) {
            file_put_contents($registro, '');
        }

        $this->info('Solicitudes, reacciones, colas y eventos.log vacíos; la numeración vuelve a empezar en 1.');

        return self::SUCCESS;
    }
}
