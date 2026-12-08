#!/bin/sh
# Nodo L4 · rol con el que se conecta el backend (L3).
# Se crea antes de los scripts del equipo para que docs/db/01-schema-storage.sql le otorgue permisos.
# La contraseña llega por la variable APP_BACKEND_PASSWORD (archivo .env); no se escribe aquí.
set -e
psql -v ON_ERROR_STOP=1 -v clave="$APP_BACKEND_PASSWORD" \
     --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<'SQL'
CREATE ROLE app_backend LOGIN PASSWORD :'clave';
SQL
