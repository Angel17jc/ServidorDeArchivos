# Muestra los mensajes que esperan en la cola del consumidor de L3, sin retirarlos
# (API del panel de RabbitMQ, ackmode ack_requeue_true). Las credenciales se leen de .env.
# Uso, desde esta carpeta:  .\ver-cola.ps1
param([string]$Cola = 'l3.files.registrar-metadatos')
Set-Location $PSScriptRoot

# JSON con sangría de 2 espacios (ConvertTo-Json de PowerShell 5.1 la desalinea)
function Format-Json([string]$json) {
    $salida = New-Object System.Text.StringBuilder
    $nivel = 0; $enTexto = $false; $anterior = ''
    foreach ($c in $json.ToCharArray()) {
        if ($c -eq '"' -and $anterior -ne '\') { $enTexto = -not $enTexto }
        if ($enTexto) { [void]$salida.Append($c) }
        elseif ($c -eq '{' -or $c -eq '[') { $nivel++; [void]$salida.Append($c).Append("`n").Append('  ' * $nivel) }
        elseif ($c -eq '}' -or $c -eq ']') { $nivel--; [void]$salida.Append("`n").Append('  ' * $nivel).Append($c) }
        elseif ($c -eq ',') { [void]$salida.Append(",`n").Append('  ' * $nivel) }
        elseif ($c -eq ':') { [void]$salida.Append(': ') }
        elseif (-not [char]::IsWhiteSpace($c)) { [void]$salida.Append($c) }
        $anterior = $c
    }
    $salida.ToString()
}

$valores = @{}
Get-Content .env | Where-Object { $_ -match '^(RABBITMQ_USER|RABBITMQ_PASSWORD)=' } |
    ForEach-Object { $nombre, $valor = $_ -split '=', 2; $valores[$nombre] = $valor }
$credencial = "$($valores.RABBITMQ_USER):$($valores.RABBITMQ_PASSWORD)"
$api = 'http://127.0.0.1:15672/api/queues/%2F'

# Se leen los mensajes directamente: el contador del panel se actualiza cada pocos segundos
$pedido = '{"count":10,"ackmode":"ack_requeue_true","encoding":"auto"}'
$mensajes = @($pedido | curl.exe -s -u $credencial -H "content-type: application/json" -X POST `
    --data-binary '@-' "$api/$Cola/get" | ConvertFrom-Json)
Write-Host "Cola $Cola · mensajes en espera: $($mensajes.Count)"

foreach ($m in $mensajes) {
    $p = $m.properties
    Write-Host ''
    Write-Host "Mensaje · exchange: $($m.exchange) · clave de enrutamiento: $($m.routing_key)" -ForegroundColor Cyan
    Write-Host "  message_id:     $($p.message_id)"
    Write-Host "  correlation_id: $($p.correlation_id)"
    Write-Host "  type / app_id:  $($p.type) / $($p.app_id) · persistente: $($p.delivery_mode -eq 2)"
    Write-Host '  contenido:'
    (Format-Json $m.payload) -split "`n" | ForEach-Object { "    $_" }
}
