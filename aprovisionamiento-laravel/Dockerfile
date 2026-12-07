# syntax=docker/dockerfile:1
# =============================================================================
#  Imagen de la API Laravel · práctica 4.1 (guía del Grupo 03, IS-803)
#  Construir:  docker build -t is803-api:v1 .
#  Ejecutar:   docker run --rm -p 8000:8000 --env-file .env.docker is803-api:v1
#  La imagen NO contiene .env ni credenciales (ver .dockerignore): las variables
#  llegan al ejecutar el contenedor con --env-file y -e.
# =============================================================================

# -----------------------------------------------------------------------------
# Etapa 1 «dependencias»: instala las librerías PHP con Composer
# Usa la misma versión de PHP que la imagen final para que Composer compruebe
# las extensiones y la versión reales. Nada de esta etapa (Composer, unzip,
# caché de descargas) pasa a la imagen final, solo el resultado (/app).
# -----------------------------------------------------------------------------
FROM php:8.3-cli AS dependencias

# unzip: Composer lo necesita para descomprimir los paquetes descargados
RUN apt-get update \
 && apt-get install -y --no-install-recommends unzip \
 && rm -rf /var/lib/apt/lists/*

# Composer se toma de su imagen oficial (sin descargar instaladores con curl)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# 1) Solo composer.json y composer.lock: mientras no cambien, Docker reutiliza
#    esta capa y no vuelve a descargar las dependencias aunque cambie el código.
#    --no-dev: sin PHPUnit, Pint ni otras herramientas de desarrollo.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader \
      --prefer-dist --no-interaction --no-progress

# 2) El código del proyecto. El .dockerignore deja fuera .env, credenciales,
#    vendor/ del equipo, bases SQLite, cachés, logs y pruebas.
COPY . .

# 3) Autoload optimizado sin paquetes de desarrollo (ejecuta package:discover)
RUN composer dump-autoload --no-dev --optimize --no-interaction

# -----------------------------------------------------------------------------
# Etapa 2 «api»: imagen final que se ejecuta
# -----------------------------------------------------------------------------
FROM php:8.3-cli AS api

# En una sola capa:
#  - php.ini de producción (no muestra errores al cliente).
#  - Extensiones que faltan en php:8.3-cli:
#    · pcntl: para que artisan serve atienda la señal SIGTERM de «docker stop» y se
#      detenga en orden (sin ella Docker espera 10 s y lo mata).
#    · pdo_pgsql (práctica 4.3): conexión con PostgreSQL (nodo L4); necesita libpq.
#  Las demás que usa Laravel (mbstring, openssl, pdo_sqlite, tokenizer, xml, ctype,
#  fileinfo...) ya vienen compiladas en la imagen base.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev \
 && docker-php-ext-install pcntl pdo_pgsql \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /app

# Código + vendor/ ya preparados en la etapa «dependencias»
COPY --from=dependencias /app /app

# Usuario sin privilegios (www-data): solo puede escribir donde Laravel lo necesita
RUN chown -R www-data:www-data storage bootstrap/cache database
USER www-data

# Valores por defecto NO secretos. Se pueden sobrescribir con --env-file o -e;
# APP_KEY y los demás datos sensibles nunca se escriben en la imagen.
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

# Puerto en el que escucha la API DENTRO del contenedor. EXPOSE solo lo documenta:
# se publica en el equipo anfitrión al ejecutar, con -p <puerto_anfitrión>:8000
EXPOSE 8000

# Docker consulta el propio /api/health cada 10 s: «docker ps» muestra (healthy)
HEALTHCHECK --interval=10s --timeout=3s --start-period=15s --retries=3 \
  CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8000/api/health") ? 0 : 1);'

# Al arrancar: comprueba APP_KEY, crea la base SQLite del contenedor y migra
ENTRYPOINT ["sh", "docker/entrypoint.sh"]

# Proceso principal. artisan serve es el servidor de desarrollo de PHP: sirve
# para el laboratorio; en producción se usa Nginx + PHP-FPM, Octane o similar.
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
