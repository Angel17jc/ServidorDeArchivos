# Aprovisiona entorno/.env a partir de .env.example con claves aleatorias (practica 4.3).
# No muestra las claves en pantalla. Si .env ya existe, no lo modifica.
# Uso, desde esta carpeta:  powershell -ExecutionPolicy Bypass -File .\generar-env.ps1
Set-Location $PSScriptRoot
if (Test-Path .env) {
    Write-Host '.env ya existe: no se modifica.' -ForegroundColor Yellow
    exit 0
}

function Get-BytesAleatorios([int]$cantidad) {
    $bytes = New-Object byte[] $cantidad
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
    return $bytes
}

function Get-ClaveAleatoria {
    # 24 bytes en base64 apta para URL: sin '+', '/' ni '=' que puedan romper una cadena de conexion
    ([Convert]::ToBase64String((Get-BytesAleatorios 24))).TrimEnd('=').Replace('+', '-').Replace('/', '_')
}

$lineas = Get-Content .env.example | ForEach-Object {
    switch -Regex ($_) {
        '^APP_KEY=$'           { 'APP_KEY=base64:' + [Convert]::ToBase64String((Get-BytesAleatorios 32)) }
        '^POSTGRES_PASSWORD=$' { 'POSTGRES_PASSWORD=' + (Get-ClaveAleatoria) }
        '^FILES_API_KEY=$'     { 'FILES_API_KEY=' + (Get-ClaveAleatoria) }
        default                { $_ }
    }
}
# UTF-8 sin BOM: Docker Compose lee la primera linea tal cual
[IO.File]::WriteAllLines((Join-Path $PSScriptRoot '.env'), [string[]]$lineas)
Write-Host '.env creado con claves aleatorias (no se muestran). No lo suba a Git.' -ForegroundColor Green
