# Operación de la aplicación que provoca el evento: L3 sube la foto de un producto a L5
# (POST /files?folder=products, como en el contrato L3-L5). L5 guarda el archivo y publica
# archivo.almacenado. La clave x-api-key se lee de .env y no se muestra.
# Uso, desde esta carpeta:  .\subir-imagen.ps1 -Producto CAM-AZ-01 -Id subida-001
param(
    [string]$Producto = 'CAM-AZ-01',                         # SKU del producto en L4
    [string]$Archivo = (Join-Path $PSScriptRoot 'muestras\camisa-azul.png'),
    [string]$Tipo = 'image/png',
    [string]$Id = ('subida-' + (Get-Date -Format 'HHmmss'))  # X-Correlation-ID de la operación
)
Set-Location $PSScriptRoot

$clave = (Get-Content .env | Where-Object { $_ -like 'FILES_API_KEY=*' }) -replace '^FILES_API_KEY=', ''
$productoId = (docker compose exec -T postgres psql -U postgres -d tienda -tAc `
    "select id from catalog.products where sku = '$Producto'").Trim()
if (-not $productoId) { Write-Host "No existe el producto $Producto" -ForegroundColor Red; exit 1 }

Write-Host "Producto $Producto (id $productoId) · archivo $(Split-Path $Archivo -Leaf) · X-Correlation-ID: $Id"
$salida = curl.exe -s -i -X POST "http://127.0.0.1:8080/files?folder=products" `
    -H "x-api-key: $clave" -H "X-Correlation-ID: $Id" `
    -F "file=@$Archivo;type=$Tipo" -F "entidad=producto" -F "entidad_id=$productoId"

# Línea de estado, cabeceras del evento y cuerpo JSON
$salida | Where-Object { $_ -match '^HTTP/|^X-Event-|^X-Correlation-ID' } | ForEach-Object { $_.Trim() }
($salida | Select-Object -Last 1 | ConvertFrom-Json) | Format-List
