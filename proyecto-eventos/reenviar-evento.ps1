# Vuelve a publicar el último mensaje que recibió L3 (cualquiera de sus dos instancias), tal cual (mismo event_id),
# para comprobar que un mensaje entregado dos veces no se procesa dos veces (idempotencia).
# Usa la API del panel de RabbitMQ; las credenciales se leen de .env.
# Uso, desde esta carpeta:  .\reenviar-evento.ps1
Set-Location $PSScriptRoot

$linea = docker compose logs --no-log-prefix l3-consumidor l3-consumidor-2 | Select-String ' Mensaje: ' | Select-Object -Last 1
if (-not $linea) { Write-Host 'El consumidor todavía no recibió ningún mensaje' -ForegroundColor Red; exit 1 }
$contenido = ($linea.Line -split ' Mensaje: ', 2)[1].Trim()
$evento = $contenido | ConvertFrom-Json

$valores = @{}
Get-Content .env | Where-Object { $_ -match '^(RABBITMQ_USER|RABBITMQ_PASSWORD)=' } |
    ForEach-Object { $nombre, $valor = $_ -split '=', 2; $valores[$nombre] = $valor }

$cuerpo = @{
    routing_key      = $evento.event_type
    payload          = $contenido
    payload_encoding = 'string'
    properties       = @{ message_id = $evento.event_id; correlation_id = $evento.correlation_id
                          type = $evento.event_type; app_id = 'L5'; delivery_mode = 2
                          content_type = 'application/json' }
} | ConvertTo-Json -Depth 4 -Compress
$r = $cuerpo | curl.exe -s -u "$($valores.RABBITMQ_USER):$($valores.RABBITMQ_PASSWORD)" `
    -H "content-type: application/json" -X POST --data-binary '@-' `
    "http://127.0.0.1:15672/api/exchanges/%2F/tienda.eventos/publish" | ConvertFrom-Json
Write-Host "Reenviado event_id=$($evento.event_id) (correlation_id=$($evento.correlation_id)) · entregado a una cola: $($r.routed)"
