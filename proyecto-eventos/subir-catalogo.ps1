# Sube seguidas las fotos de los productos que aún no tienen imagen (como lo haría L3 al cargar el
# catálogo). Cada carga emite un evento archivo.almacenado; las dos instancias de L3 se los reparten.
# La clave x-api-key se lee de .env y no se muestra.
# Uso, desde esta carpeta:  .\subir-catalogo.ps1
Set-Location $PSScriptRoot

$fotos = @{
    'CAM-AZ-01' = 'camisa-azul.png'
    'PAN-NE-02' = 'pantalon-negro.png'
    'GOR-RO-03' = 'gorra-roja.png'
    'ZAP-BL-04' = 'zapatos-blancos.png'
}
$clave = (Get-Content .env | Where-Object { $_ -like 'FILES_API_KEY=*' }) -replace '^FILES_API_KEY=', ''
$pendientes = docker compose exec -T postgres psql -U postgres -d tienda -tA -F ' ' -c @'
select p.sku, p.id from catalog.products p
 where not exists (select 1 from catalog.product_images i where i.product_id = p.id) order by p.sku
'@
if (-not $pendientes) { Write-Host 'Todos los productos ya tienen imagen'; return }

foreach ($linea in $pendientes) {
    $sku, $id = $linea.Trim() -split ' '
    $cid = "catalogo-$($sku.ToLower())"
    $archivo = Join-Path $PSScriptRoot "muestras\$($fotos[$sku])"
    $salida = curl.exe -s -i -X POST "http://127.0.0.1:8080/files?folder=products" `
        -H "x-api-key: $clave" -H "X-Correlation-ID: $cid" `
        -F "file=@$archivo;type=image/png" -F "entidad=producto" -F "entidad_id=$id"
    $estado = ($salida | Select-Object -First 1).Trim()
    $evento = ($salida | Where-Object { $_ -match '^X-Event-ID:' }) -replace '^X-Event-ID:\s*', ''
    '{0,-10} {1}  X-Correlation-ID: {2,-20} X-Event-ID: {3}' -f $sku, $estado, $cid, $evento.Trim()
}
