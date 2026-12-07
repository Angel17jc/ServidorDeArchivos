# Entorno de cinco nodos con proxy inverso · práctica 4.3

Réplica individual de la guía del **Grupo 05** (IS-803, tema 4.3 «Gestión de configuraciones y
aprovisionamiento de entornos»): la arquitectura de cinco nodos del proyecto de aula, montada con
contenedores y con NGINX como único punto de entrada.

![Diagrama del entorno](docs/diagrama-entorno.png)

## Nodos, direcciones y puertos

Se conserva el último octeto de la arquitectura física del proyecto (192.168.10.11-15).

| Nodo | Responsabilidad | Servicio / contenedor | IP | Puerto | Red |
|---|---|---|---|---|---|
| L1 | Proxy inverso NGINX, único punto de entrada | `proxy` / is803-l1-proxy | 172.30.10.11 y 172.30.20.11 | 8080 (publicado en 127.0.0.1) | frontal e interna |
| L2 | Cliente (representa al frontend) | `cliente` / is803-l2-cliente | 172.30.10.12 | — | frontal |
| L3 | Backend Laravel (API, `/api/health`) | `backend` / is803-l3-backend | 172.30.20.13 | 8000 | interna |
| L4 | PostgreSQL 17 (datos del backend) | `postgres` / is803-l4-postgres | 172.30.20.14 | 5432 (no publicado) | interna |
| L5 | Servidor de archivos del proyecto | `archivos` / is803-l5-archivos | 172.30.20.15 | 8080 | interna |

- `red_frontal` (172.30.10.0/24): cliente y proxy.
- `red_interna` (172.30.20.0/24, `internal: true`): proxy, backend, PostgreSQL y archivos; sin salida
  al exterior. El cliente no tiene interfaz en esta red: no resuelve sus nombres ni llega a sus IP.
- PostgreSQL solo acepta conexiones del backend (`postgres/pg_hba.conf`).

## Ruta de una solicitud

```
cliente (L2) ──HTTP :8080──> proxy (L1) ──/api/  ──> backend (L3) :8000 ──SQL :5432──> PostgreSQL (L4)
                                        └─/files/, /l5/health ──> archivos (L5) :8080
```

El proxy agrega `X-Real-IP`, `X-Forwarded-For` y `X-Request-ID`, y responde con `X-Nodo-Entrada: L1-proxy`.
Dependencia crítica: L1 → L3 → L4. Si L3 cae, `/api/` responde 504 por el proxy, pero `/l5/health` sigue.

## Archivos

| Archivo | Para qué |
|---|---|
| `entorno/compose.yaml` | Los cinco nodos, sus redes, IP, volúmenes y dependencias de arranque |
| `entorno/nginx/l1-proxy.conf` | Proxy: `/api/` → L3, `/files/` (solo GET) y `/l5/health` → L5 |
| `entorno/postgres/pg_hba.conf` | PostgreSQL solo acepta al backend (172.30.20.13) |
| `entorno/.env.example` | Variables del entorno, sin valores secretos |
| `entorno/generar-env.ps1` | Crea `entorno/.env` con claves aleatorias (no las muestra) |
| `Dockerfile`, `docker/entrypoint.sh` | Imagen del backend de las prácticas 4.1-4.2, ahora con `pdo_pgsql` |

## Puesta en marcha

Desde `entorno/`:

```powershell
powershell -ExecutionPolicy Bypass -File .\generar-env.ps1   # aprovisiona .env (no se sube a Git)
docker compose up -d --build
docker compose ps
```

## Comprobaciones

```powershell
# Validar y recargar la configuración del proxy
docker compose exec proxy nginx -t
docker compose exec proxy nginx -s reload

# Desde el proxy, el backend responde
docker compose exec proxy wget -qO- http://backend:8000/api/health

# Desde el cliente: accesos permitidos (todo pasa por el proxy)
docker compose exec cliente curl -i http://proxy:8080/api/health
docker compose exec cliente curl -s http://proxy:8080/l5/health
docker compose exec cliente curl -sS -o /dev/null -w "POST -> HTTP %{http_code}\n" -X POST http://proxy:8080/api/solicitudes -H "Accept: application/json" --data-urlencode "asunto=Prueba del entorno de cinco nodos" --data-urlencode "correlation_id=entorno-001"
docker compose exec postgres psql -U l3_backend -d tienda -c "select id, asunto, correlation_id from solicitudes;"

# Desde el cliente: restricciones
docker compose exec cliente curl -sS --connect-timeout 10 telnet://postgres:5432       # no resuelve el nombre
docker compose exec cliente curl -sS --connect-timeout 3 telnet://172.30.20.14:5432    # sin ruta: tiempo agotado
docker compose exec cliente curl -sS --connect-timeout 3 http://172.30.20.13:8000/api/health

# Puertos publicados en el anfitrión: solo el del proxy
docker port is803-l1-proxy
docker port is803-l4-postgres
curl.exe -sS http://127.0.0.1:8080/api/health

# Segunda barrera: otro nodo de la red interna no puede autenticarse en PostgreSQL
docker run --rm --network entorno-is803_red_interna --ip 172.30.20.20 postgres:17-alpine psql -h postgres -U l3_backend -d tienda -c "select 1"

# Caso de fallo: sin L3 el proxy responde 504; L5 sigue disponible
docker compose stop backend
docker compose exec cliente curl -sS -w "\n-> HTTP %{http_code}\n" http://proxy:8080/api/health
docker compose start backend
```

En el anfitrión, el puerto 5432 puede estar ocupado por un PostgreSQL instalado en Windows: no es el
nodo L4, que no publica ningún puerto (`docker port is803-l4-postgres` no devuelve nada).

## Sin credenciales

`compose.yaml` solo contiene referencias como `${POSTGRES_PASSWORD}`; los valores están en
`entorno/.env`, excluido de Git y del contexto de construcción. No se usa `docker compose config`
sin `--quiet`, porque imprimiría los valores resueltos.

## Detener y limpiar

```powershell
docker compose down        # conserva los datos de L4 y L5
docker compose down -v     # elimina también los volúmenes
```
