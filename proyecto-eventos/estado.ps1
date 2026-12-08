# Muestra el estado de L4 (PostgreSQL): productos con su imagen principal, archivos registrados
# y eventos procesados por L3. Sirve para la evidencia del estado anterior y del efecto producido.
# Uso, desde esta carpeta:  .\estado.ps1
Set-Location $PSScriptRoot
Get-Content -Raw -Encoding UTF8 l4\consultas-estado.sql |
    docker compose exec -T postgres psql -U postgres -d tienda -q
