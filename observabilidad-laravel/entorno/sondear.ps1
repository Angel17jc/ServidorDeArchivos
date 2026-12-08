# Envía N solicitudes al balanceador y muestra, por cada una, el código HTTP, la instancia que
# respondió, el tiempo total medido por curl y su X-Correlation-ID (práctica 4.4).
# Uso, desde esta carpeta:
#   .\sondear.ps1 -Ruta /api/ready -Veces 3 -Id normal-ready
#   .\sondear.ps1 -Veces 15 -Id sin-b -PausaMs 700
param(
    [string]$Ruta = '/api/health',
    [int]$Veces = 10,
    [string]$Id = 'prueba',          # prefijo del X-Correlation-ID: <Id>-1, <Id>-2, ...
    [int]$PausaMs = 0,               # espera entre solicitudes
    [string]$Proxy = 'http://127.0.0.1:8080'
)

$invariante = [Globalization.CultureInfo]::InvariantCulture
foreach ($n in 1..$Veces) {
    $cid = "$Id-$n"
    # La última línea que escribe curl es «código tiempo»; lo anterior es el cuerpo
    $lineas = @(curl.exe -s -H "X-Correlation-ID: $cid" -w "\n%{http_code} %{time_total}" "$Proxy$Ruta")
    $codigo, $tiempo = $lineas[-1] -split ' '
    $cuerpo = ($lineas | Select-Object -SkipLast 1) -join "`n"

    $instancia = '-'
    $detalle = 'respuesta generada por NGINX'
    try {
        $json = $cuerpo | ConvertFrom-Json
        if ($json.instance_id) { $instancia = $json.instance_id }
        if ($null -ne $json.ready) { $detalle = "ready=$($json.ready)" }
        elseif ($json.status) { $detalle = "status=$($json.status)" }
        else { $detalle = '' }
    } catch { }

    '{0,2}  HTTP {1}  {2,-6}  {3,6:N3} s  {4,-20} {5}' -f $n, $codigo, $instancia,
        [double]::Parse($tiempo, $invariante), $cid, $detalle
    if ($PausaMs -gt 0) { Start-Sleep -Milliseconds $PausaMs }
}
