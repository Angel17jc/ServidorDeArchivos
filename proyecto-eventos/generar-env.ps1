# Crea .env a partir de .env.example con claves aleatorias (Proyecto de Aula 3.4).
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
        '^[A-Z_]+=$'           { $_ + (Get-ClaveAleatoria) }   # toda variable vacia recibe una clave nueva
        default                { $_ }
    }
}
# UTF-8 sin BOM: Docker Compose lee la primera linea tal cual
[IO.File]::WriteAllLines((Join-Path $PSScriptRoot '.env'), [string[]]$lineas)
Write-Host '.env creado con claves aleatorias (no se muestran). No lo suba a Git.' -ForegroundColor Green
