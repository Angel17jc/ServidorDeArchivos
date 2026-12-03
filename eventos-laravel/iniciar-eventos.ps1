# Inicia la practica de arquitectura de eventos (tema 3.4) con PHP en contenedores:
#   pestana «API solicitudes :8400», una pestana por consumidor (auditoria y notificaciones)
#   y una pestana «Seguimiento» con el atajo «artisan» (php artisan dentro del contenedor de la API).
# Uso:  powershell -ExecutionPolicy Bypass -File .\iniciar-eventos.ps1
# En la pestana de un consumidor: Ctrl+C lo detiene y el comando «reanudar» lo vuelve a iniciar.
Set-Location $PSScriptRoot
if (-not (Test-Path .env)) {
    Write-Host 'Falta el archivo .env: copie .env.example como .env y ejecute la instalacion del README.' -ForegroundColor Red
    exit 1
}

function Abrir($titulo, $comando) {
    Start-Process powershell -WorkingDirectory $PSScriptRoot -ArgumentList '-NoExit', '-Command',
        "`$host.UI.RawUI.WindowTitle = '$titulo'; Write-Host '$titulo' -ForegroundColor Cyan; $comando"
}

# --menu=false: sin el menu interactivo de Docker Compose, que se mezcla con la salida de cada proceso
function Consumidor($servicio) {
    "function reanudar { docker compose up --no-log-prefix --menu=false $servicio }; " +
    "Write-Host 'Ctrl+C detiene este consumidor; para reanudarlo escriba: reanudar' -ForegroundColor Gray; reanudar"
}

# Contenedores nuevos (la base de datos se conserva en el volumen «datos») y migraciones al dia
docker compose down 2>$null
docker compose run --rm -T api sh -c "touch /datos/eventos.sqlite && php artisan migrate --force"

Abrir 'API solicitudes :8400' 'docker compose up --no-log-prefix --menu=false api'
Abrir 'Consumidor auditoria' (Consumidor 'auditoria')
Abrir 'Consumidor notificaciones' (Consumidor 'notificaciones')
Abrir 'Seguimiento' "function artisan { docker compose exec api php artisan @args }; Write-Host 'Escriba los comandos con el atajo artisan, por ejemplo: artisan solicitudes:resumen' -ForegroundColor Gray"

Write-Host 'Listo. API en http://127.0.0.1:8400 (puede tardar unos segundos en responder la primera vez).' -ForegroundColor Green
