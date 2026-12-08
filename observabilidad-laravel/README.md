# Observabilidad y balanceo de la API · práctica 4.4

Réplica individual de las guías de los **Grupos 06 y 07** (IS-803, tema 4.4 «Estabilidad
operativa»):

- **Grupo 06 · monitoreo y observabilidad:** `GET /api/health` (vida) y `GET /api/ready`
  (dependencias), comparados antes, durante y después de detener PostgreSQL, con
  `X-Correlation-ID` en cada solicitud y en cada registro.
- **Grupo 07 · resiliencia y escalabilidad:** NGINX reparte `/api/` entre dos instancias de la
  misma API (puertos 8001 y 8002); se detiene una y se comprueba la recuperación.

![Diagrama del entorno](docs/diagrama-entorno.png)

## Entorno

| Nodo | Servicio / contenedor | IP | Puerto | Papel |
|---|---|---|---|---|
| L1 | `proxy` / is803-obs-l1-proxy | 172.30.10.11 y 172.30.20.11 | 8080 (publicado en 127.0.0.1) | Balanceador NGINX |
| L3 | `api-a` / is803-obs-api-a | 172.30.20.13 | 8001 | Instancia A de la API (`instance_id: api-a`) |
| L3 | `api-b` / is803-obs-api-b | 172.30.20.23 | 8002 | Instancia B de la API (`instance_id: api-b`) |
| L4 | `postgres` / is803-obs-l4-postgres | 172.30.20.14 | 5432 (no publicado) | Dependencia crítica |

El cliente es el equipo anfitrión (`http://127.0.0.1:8080`).

## Endpoints

| Ruta | Comprueba | Respuesta |
|---|---|---|
| `GET /api/health` | Que el proceso responde (vida) | 200 `{"status":"ok","instance_id":"api-a",...}`, aunque la base no esté |
| `GET /api/ready` | Que PostgreSQL responde (`select 1`, máximo 2 s) | 200 `{"ready":true,...}` o 503 `{"ready":false,...}` sin detalles internos |

Cada respuesta lleva `X-Correlation-ID` (el que envía el cliente, o uno de NGINX) y `X-Instance-ID`.
Cada solicitud deja una línea en `docker compose logs` con instante, `correlation_id`, instancia,
ruta, código y duración. Si `/api/ready` falla, otra línea guarda el SQLSTATE y una causa resumida.
No se registran cuerpos, cabeceras de autorización ni mensajes que incluyan direcciones internas.

## Archivos

| Archivo | Para qué |
|---|---|
| `app/Http/Middleware/CorrelacionId.php` | X-Correlation-ID, X-Instance-ID y la línea de registro de cada solicitud |
| `app/Http/Controllers/ReadyController.php` | `/api/ready` |
| `config/logging.php` (canal `contenedor`) | Registros a `docker compose logs` con fecha en milisegundos |
| `config/database.php` | `DB_CONNECT_TIMEOUT`: límite de conexión a PostgreSQL |
| `entorno/compose.yaml` | Proxy, dos instancias, PostgreSQL, redes e IP |
| `entorno/nginx/l1-balanceo.conf` | `upstream` con `max_fails=1 fail_timeout=5s`, reintento y correlación |
| `entorno/sondear.ps1` | N solicitudes al proxy: código, instancia, tiempo y correlación de cada una |
| `tests/Feature/ReadyTest.php`, `CorrelacionIdTest.php` | 6 pruebas nuevas (22 en total) |

## Puesta en marcha

Desde `entorno/`:

```powershell
powershell -ExecutionPolicy Bypass -File .\generar-env.ps1   # crea .env (no se sube a Git)
docker compose up -d --build
docker compose exec proxy nginx -t
```

## Comprobaciones

```powershell
# Grupo 06: normal, con la base detenida y restaurada
.\sondear.ps1 -Ruta /api/health -Veces 3 -Id normal-health
.\sondear.ps1 -Ruta /api/ready  -Veces 3 -Id normal-ready
docker compose stop postgres
.\sondear.ps1 -Ruta /api/health -Veces 3 -Id caida-health
.\sondear.ps1 -Ruta /api/ready  -Veces 3 -Id caida-ready
docker compose logs api-a api-b proxy | Select-String "caida-ready"
docker compose start postgres
.\sondear.ps1 -Ruta /api/ready  -Veces 3 -Id restaurada-ready

# Grupo 07: reparto, caída de una instancia y recuperación
.\sondear.ps1 -Veces 10 -Id reparto
docker compose stop api-b
.\sondear.ps1 -Veces 15 -Id sin-b -PausaMs 700
docker compose logs proxy | Select-String "sin-b"
docker compose start api-b
.\sondear.ps1 -Veces 10 -Id recuperada
```

Con la base detenida no use `docker compose up`: arrancaría PostgreSQL, que es dependencia de la API.

## Límites de la prueba

- `php artisan serve` atiende una solicitud a la vez y reenvía los registros con hasta 0,5 s de
  retraso; en producción se usaría PHP-FPM o Octane.
- NGINX de código abierto no hace comprobaciones activas: detecta la caída cuando una solicitud
  real falla (`max_fails`) y vuelve a probar la instancia cada `fail_timeout`.
- NGINX solo reintenta en la otra instancia si la solicitud no llegó a enviarse. Un POST que llegó
  a una instancia que no responde se devuelve como 504 y no se reintenta, porque podría duplicarse.
