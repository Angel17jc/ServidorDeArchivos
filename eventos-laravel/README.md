# Arquitectura reactiva y de eventos · IS-803 tema 3.4

Práctica individual con la guía del **Grupo 2** · rama `eventos-angel17jc` · Angel Joshue Conforme Anchundia.

**Qué hace:** al guardar una solicitud dirigida al responsable del Nodo L5, la API emite el evento de dominio **`SolicitudCreada`**. Dos consumidores independientes reaccionan a él: **`RegistrarAuditoria`** escribe el registro de auditoría y **`NotificarResponsable`** registra una notificación simulada. Cada operación se sigue de punta a punta con su `correlation_id`.

![Flujo del evento](docs/diagrama-eventos.png)

## Componentes

| Pieza | Archivo | Qué hace |
|---|---|---|
| Productor | [SolicitudController::store](app/Http/Controllers/SolicitudController.php) | `POST /api/solicitudes`: valida `asunto`, abre una transacción, inserta la solicitud y despacha el evento |
| Evento | [SolicitudCreada](app/Events/SolicitudCreada.php) | `solicitud_id`, `fecha`, `correlation_id` y un `evento_id` propio. Implementa `ShouldDispatchAfterCommit` |
| Consumidor 1 | [RegistrarAuditoria](app/Listeners/RegistrarAuditoria.php) | Listener en cola (`auditoria`): escribe en la tabla `auditorias` |
| Consumidor 2 | [NotificarResponsable](app/Listeners/NotificarResponsable.php) | Listener en cola (`notificaciones`): registra en `notificaciones` el mensaje que se enviaría; no envía correo real |
| Registro de listeners | Descubrimiento automático de Laravel 13 | Laravel los encuentra en `app/Listeners` por el tipo de `handle(SolicitudCreada $evento)`. Se comprueba con `php artisan event:list --event=SolicitudCreada` |
| Cola | `QUEUE_CONNECTION=database` (tabla `jobs`) | Cada reacción es un trabajo distinto en su propia cola; cada cola la atiende su propio `queue:work` |
| Trazabilidad | `storage/logs/eventos.log` y `php artisan solicitudes:traza` | Cada paso queda registrado con milisegundos y `correlation_id` |

## Cómo se garantiza que el evento sale después de guardar

1. **Orden en la transacción:** `INSERT` → `event(new SolicitudCreada(...))` → `COMMIT`. El evento implementa `ShouldDispatchAfterCommit`: Laravel lo retiene y lo entrega a los listeners **solo cuando se confirma la transacción**. Si se revierte, lo descarta.
2. **Registro con milisegundos:** `eventos.log` muestra «insertada» → «despachado; retenido» → «COMMIT» → «emitido: … encolado» → reacciones.
3. **Lectura desde otro proceso:** cada consumidor corre en otro proceso y lee la solicitud desde la base (`findOrFail`). Solo puede encontrarla si ya está confirmada.
4. **Caso de fallo:** con `"simular_fallo": true` la API inserta, llama a `event()` y lanza un error antes del COMMIT. Resultado: HTTP 500, ninguna solicitud guardada, 0 trabajos en cola y 0 reacciones.
5. **Pruebas automatizadas:** `Event::fake()` y `Queue::fake()` comprueban que el evento y los dos trabajos existen solo cuando hubo COMMIT.

## Ejecución

PHP corre en contenedores (`php:8.4-cli-alpine`), así que no hace falta PHP instalado en Windows. La base SQLite vive en el volumen de Docker `datos`.

```powershell
copy .env.example .env
docker run --rm -v "${PWD}:/app" -w /app composer:2 install --optimize-autoloader   # autoload optimizado: la carpeta montada desde Windows es lenta
docker compose run --rm api php artisan key:generate
powershell -ExecutionPolicy Bypass -File .\iniciar-eventos.ps1     # migra y abre API, 2 consumidores y seguimiento
```

| Comando (pestaña «Seguimiento») | Para qué |
|---|---|
| `artisan event:list --event=SolicitudCreada` | Muestra el evento y sus dos listeners en cola |
| `artisan solicitudes:traza solicitud-001` | Sigue una operación por su `correlation_id` (o número): solicitud, evento, reacciones y líneas del registro |
| `artisan solicitudes:resumen` | Una fila por solicitud con sus dos reacciones |
| `artisan solicitudes:reiniciar` | Vacía solicitudes, reacciones, colas y `eventos.log` |

En la pestaña **Seguimiento**, `artisan` es un atajo de `docker compose exec api php artisan`. Para detener un consumidor basta Ctrl+C en su pestaña; para reanudarlo, flecha arriba y Enter.

**Variables de entorno** (solo los nombres): `QUEUE_CONNECTION`, `COLA_AUDITORIA`, `COLA_NOTIFICACIONES`, `SOLICITUDES_RESPONSABLE`, `SOLICITUDES_FALLO_SIMULADO`, `DB_BUSY_TIMEOUT`, `DB_JOURNAL_MODE`. El archivo `.env` está excluido de Git. El destinatario `responsable.l5@tienda.test` y los solicitantes son ficticios.

## Pruebas

**Automatizadas:** `docker compose run --rm api php artisan test`. Son 13 pruebas: 11 de la práctica y 2 de ejemplo de Laravel. `phpunit.xml` fuerza una base en memoria, así que no tocan los datos de la demostración.

**Manuales:** importa [postman/Eventos.postman_collection.json](postman/Eventos.postman_collection.json).

| Petición | Resultado esperado |
|---|---|
| 1 · Solicitud 1 (`solicitud-001`) | 201; auditoría y notificación registradas |
| 2 · Solicitud 2 (`solicitud-002`) | 201; auditoría y notificación registradas |
| 3 · Fallo antes del COMMIT | 500; sin solicitud, sin evento, sin reacciones |
| 4 · Sin asunto | 422; no se guarda ni se emite nada |

## Evento síncrono frente a listener en cola

| | Listener síncrono | Listener en cola (esta práctica) |
|---|---|---|
| Quién lo ejecuta | El mismo proceso de la petición HTTP | Un proceso `queue:work` aparte |
| Respuesta al cliente | Espera a que terminen todas las reacciones | Sale al guardar; las reacciones siguen después |
| Si una reacción falla | La excepción llega a la petición y puede cortar las demás | Solo falla ese trabajo: se reintenta (`tries=3`) y la otra reacción no se entera |
| Consumidor detenido | No aplica | El trabajo espera en la tabla `jobs` y se procesa al reanudarlo |
