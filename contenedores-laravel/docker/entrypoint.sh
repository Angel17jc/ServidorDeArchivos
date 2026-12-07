#!/bin/sh
# Se ejecuta cada vez que arranca un contenedor, antes del proceso principal (CMD).
set -e

# 1. Las variables llegan al ejecutar (--env-file .env.docker), no vienen en la imagen.
#    Sin APP_KEY el contenedor no arranca y explica por qué.
if [ -z "$APP_KEY" ]; then
    echo "ERROR: falta APP_KEY. Ejecute el contenedor con --env-file .env.docker" >&2
    exit 1
fi

# 2. La base SQLite tampoco viene en la imagen: cada contenedor crea la suya en su
#    capa de escritura (se conserva al detenerlo y se pierde al eliminarlo; para
#    conservarla habría que montar un volumen en /app/database).
DB="${DB_DATABASE:-/app/database/database.sqlite}"
[ -f "$DB" ] || touch "$DB"
php artisan migrate --force --no-interaction

# 3. exec: el proceso principal reemplaza a este script y queda como PID 1,
#    así recibe directamente la señal de «docker stop».
exec "$@"
