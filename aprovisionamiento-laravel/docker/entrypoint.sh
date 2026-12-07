#!/bin/sh
# Se ejecuta cada vez que arranca un contenedor, antes del proceso principal (CMD).
set -e

# 1. Las variables llegan al ejecutar (--env-file o environment de Docker Compose),
#    no vienen en la imagen. Sin APP_KEY el contenedor no arranca y explica por qué.
if [ -z "$APP_KEY" ]; then
    echo "ERROR: falta APP_KEY. Ejecute el contenedor con sus variables de entorno" >&2
    exit 1
fi

# 2. Con SQLite (prácticas 4.1 y 4.2) la base es un archivo del propio contenedor y
#    se crea aquí. Con PostgreSQL (práctica 4.3, nodo L4) la base ya existe en su
#    servidor: Docker Compose solo arranca este contenedor cuando L4 está listo.
if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB="${DB_DATABASE:-/app/database/database.sqlite}"
    [ -f "$DB" ] || touch "$DB"
fi
php artisan migrate --force --no-interaction

# 3. exec: el proceso principal reemplaza a este script y queda como PID 1,
#    así recibe directamente la señal de «docker stop».
exec "$@"
