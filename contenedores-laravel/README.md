# API Laravel en contenedor · práctica 4.1

Réplica individual de la guía del **Grupo 03** (IS-803, tema 4.1 «Arquitecturas de ejecución y
aislamiento de procesos»): empaquetar la API Laravel en una imagen Docker, ejecutar dos
contenedores de la misma imagen y comprobar que son independientes.

La API es la de la práctica 3.4 (solicitudes con el evento `SolicitudCreada`) con un endpoint
nuevo:

```
GET /api/health  →  {"status":"ok","instancia":"api-a","host":"<ID del contenedor>","pid":13,"php":"8.3.37","hora":"..."}
```

`instancia` sale de la variable `INSTANCIA` (distinta en cada `docker run`), `host` es el ID corto
del contenedor (el mismo que muestra `docker ps`) y `pid` es el PID del proceso PHP dentro de su
contenedor. `/api/health` no consulta la base de datos.

## Archivos de la práctica

| Archivo | Para qué |
|---|---|
| `Dockerfile` | Imagen en dos etapas sobre `php:8.3-cli`, comentada línea por línea |
| `.dockerignore` | Deja fuera del contexto de construcción `.env*`, credenciales, `vendor/`, bases SQLite, cachés y pruebas |
| `docker/entrypoint.sh` | Al arrancar: exige `APP_KEY`, crea la base SQLite del contenedor y migra |
| `.env.docker.example` | Plantilla de variables para `--env-file` (sin secretos) |
| `app/Http/Controllers/HealthController.php`, `routes/api.php` | `GET /api/health` |
| `tests/Feature/HealthTest.php` | 3 pruebas del endpoint |

## 1. Comprobación local, fuera del contenedor

Requiere PHP 8.3 o superior y Composer.

```powershell
composer install
copy .env.example .env
php artisan key:generate
New-Item database\database.sqlite -ItemType File   # base SQLite local
php artisan migrate
php artisan test                                   # 16 pruebas
php artisan serve --port=8000
curl.exe -i http://127.0.0.1:8000/api/health       # en otra terminal
```

En PowerShell 5.1 `curl` es un alias de `Invoke-WebRequest`: use `curl.exe`.

## 2. Construir la imagen

```powershell
docker build -t is803-api:v1 .
docker images is803-api
```

- **Dependencias:** la etapa `dependencias` ejecuta `composer install --no-dev` dentro de
  `php:8.3-cli`. El `vendor/` del equipo no entra en la imagen (lo excluye `.dockerignore`).
  `composer.json` fija `config.platform.php = 8.3.0` para que `composer.lock` sea instalable en
  PHP 8.3 aunque se actualice desde un equipo con PHP 8.4.
- **Puerto:** la API escucha en el `8000` dentro del contenedor (`EXPOSE 8000`). En el equipo se
  publica con `-p`.
- **Extensiones:** solo se agrega `pcntl` (para que `docker stop` detenga `artisan serve` en
  orden); el resto ya viene en `php:8.3-cli`.

## 3. Variables de entorno

La imagen no contiene ningún `.env`. Las variables se pasan al ejecutar:

```powershell
copy .env.docker.example .env.docker
docker run --rm --entrypoint php is803-api:v1 artisan key:generate --show   # pegar en APP_KEY
```

`.env.docker` está en `.gitignore` y en `.dockerignore`. `INSTANCIA` se pasa aparte con `-e`.
Sin `--env-file` el contenedor no arranca:

```powershell
docker run --rm is803-api:v1
# ERROR: falta APP_KEY. Ejecute el contenedor con --env-file .env.docker
```

## 4. Dos contenedores de la misma imagen

```powershell
docker run -d --name is803-api-a -p 127.0.0.1:8001:8000 --env-file .env.docker -e INSTANCIA=api-a is803-api:v1
docker run -d --name is803-api-b -p 127.0.0.1:8002:8000 --env-file .env.docker -e INSTANCIA=api-b is803-api:v1
docker ps --filter name=is803          # esperar a que ambos digan (healthy)

curl.exe -sS -w "  -> HTTP %{http_code}`n" http://127.0.0.1:8001/api/health
curl.exe -sS -w "  -> HTTP %{http_code}`n" http://127.0.0.1:8002/api/health
```

`127.0.0.1:` limita el acceso a este equipo.

## 5. Prueba de aislamiento

```powershell
docker stop is803-api-a
curl.exe -sS -w "  -> HTTP %{http_code}`n" http://127.0.0.1:8001/api/health   # conexión rechazada: HTTP 000
curl.exe -sS -w "  -> HTTP %{http_code}`n" http://127.0.0.1:8002/api/health   # api-b sigue: HTTP 200
docker ps -a --filter name=is803
```

Opcional, datos separados: una solicitud guardada en una instancia no existe en la otra, porque
cada contenedor tiene su propia base SQLite en su capa de escritura.

```powershell
docker start is803-api-a
Invoke-RestMethod -Method Post http://127.0.0.1:8001/api/solicitudes -ContentType 'application/json' -Body '{"asunto":"Prueba de aislamiento"}' | Select-Object resultado, seguimiento
curl.exe -s http://127.0.0.1:8001/api/solicitudes/1    # 200 en api-a
curl.exe -s http://127.0.0.1:8002/api/solicitudes/1    # 404 en api-b
```

## 6. Limpieza

```powershell
docker rm -f is803-api-a is803-api-b
docker rmi is803-api:v1
```

## Alcance

`php artisan serve` es el servidor de desarrollo de PHP y solo sirve para el laboratorio. En
producción se usaría Nginx con PHP-FPM (u Octane), las migraciones como paso aparte y los datos en
un volumen o en una base externa, no en la capa de escritura del contenedor.
