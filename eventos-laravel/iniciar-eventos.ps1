# Inicia la practica de arquitectura de eventos (tema 3.4) con PHP en contenedores:
#   pestana «API solicitudes :8400», una pestana por consumidor (auditoria y notificaciones)
#   y una pestana «Seguimiento» con el atajo «artisan» (php artisan dentro del contenedor de la API).
# Uso:  powershell -ExecutionPolicy Bypass -File .\iniciar-eventos.ps1
# Para detener un consumidor: Ctrl+C en su pestana. Para reanudarlo: flecha arriba y Enter.
Set-Location $PSScriptRoot
if (-not (Test-Path .env)) {
    Write-Host 'Falta el archivo .env: copie .env.example como .env y ejecute la instalacion del README.' -ForegroundColor Red
    exit 1
}

function Abrir($titulo, $comando) {
    Start-Process powershell -WorkingDirectory $PSScriptRoot -ArgumentList '-NoExit', '-Command',
        "`$host.UI.RawUI.WindowTitle = '$titulo'; Write-Host '$titulo' -ForegroundColor Cyan; $comando"
}

# Contenedores nuevos (la base de datos se conserva en el volumen «datos») y migraciones al dia
docker compose down 2>$null
docker compose run --rm -T api sh -c "touch /datos/eventos.sqlite && php artisan migrate --force"

Abrir 'API solicitudes :8400' 'docker compose up --no-log-prefix api'
Abrir 'Consumidor auditoria' 'docker compose up --no-log-prefix auditoria'
Abrir 'Consumidor notificaciones' 'docker compose up --no-log-prefix notificaciones'
Abrir 'Seguimiento' "function artisan { docker compose exec api php artisan @args }; Write-Host 'Atajos: artisan event:list --event=SolicitudCreada   artisan solicitudes:traza solicitud-001   artisan solicitudes:resumen' -ForegroundColor Gray"

Write-Host 'Listo. API en http://127.0.0.1:8400 (puede tardar unos segundos en responder la primera vez).' -ForegroundColor Green
