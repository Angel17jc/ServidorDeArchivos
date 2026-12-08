# Proyecto de Aula 3.4 · Arquitectura reactiva: evento `archivo.almacenado`

Cambio de estado real de la tienda: cuando el backend (L3) sube la foto de un producto, el servidor de
archivos (L5) la guarda y **publica el evento `archivo.almacenado`**. El módulo files de L3 lo
**consume**: registra los metadatos en L4 (`storage.files`) y deja la foto como imagen del producto
(`catalog.product_images`). El producto pasa de «sin imagen» a «con imagen principal».

- Contrato del evento: [CONTRATO.md](CONTRATO.md) y [`contrato/archivo.almacenado.v1.schema.json`](contrato/archivo.almacenado.v1.schema.json)
- Productor: [`../l5-file-server/src/eventos.js`](../l5-file-server/src/eventos.js) y las rutas de carga de [`server.js`](../l5-file-server/src/server.js)
- Consumidor: [`consumidor-l3/src/consumidor.js`](consumidor-l3/src/consumidor.js)
- Base de datos: los scripts del equipo [`../docs/db/`](../docs/db/) más [`l4/`](l4/)

## Componentes

| Nodo | Contenedor | IP | Papel |
|---|---|---|---|
| L5 | tienda-l5-archivos | 172.30.40.15 | Productor: guarda el archivo y publica el evento (puerto 8080 en 127.0.0.1) |
| — | tienda-rabbitmq | 172.30.40.20 | Exchange `tienda.eventos`; panel en http://127.0.0.1:15672 |
| L3 | tienda-l3-consumidor | 172.30.40.13 | Consumidor: cola `l3.files.registrar-metadatos` |
| L4 | tienda-l4-postgres | 172.30.40.14 | PostgreSQL con el schema `storage` del equipo (rol `app_backend`) |

## Puesta en marcha

Desde esta carpeta:

```powershell
powershell -ExecutionPolicy Bypass -File .\generar-env.ps1   # crea .env con claves aleatorias (no se sube)
docker compose up -d --build
```

## Demostración: estado anterior, mensaje emitido y efecto

```powershell
.\estado.ps1                                        # 1. antes: la Camisa azul sin imagen
docker compose stop l3-consumidor                   # 2. (para ver el mensaje esperando en la cola)
.\subir-imagen.ps1 -Producto CAM-AZ-01 -Id subida-001   # 3. la operación: L3 sube la foto a L5
.\ver-cola.ps1                                      # 4. el mensaje emitido, con sus propiedades
docker compose start l3-consumidor                  # 5. el consumidor lo procesa
docker compose logs l3-consumidor                   #    registro del consumidor
.\estado.ps1                                        # 6. efecto: la fila en storage.files y la imagen principal
```

Pruebas adicionales:

```powershell
.\reenviar-evento.ps1                               # mismo event_id otra vez: «ya se había procesado»
docker compose stop rabbitmq                        # con el intermediario caído...
.\subir-imagen.ps1 -Producto PAN-NE-02 -Archivo .\muestras\pantalon-negro.png -Id subida-002
docker compose start rabbitmq                       # ...L5 publica el evento pendiente al reconectar
```

## Sin credenciales

Las claves están en `.env` (lo crea `generar-env.ps1`, está en `.gitignore`). Los scripts las leen de
ahí sin imprimirlas. El evento no lleva el archivo, la clave de L5 ni datos personales.

## Detener y limpiar

```powershell
docker compose down        # conserva datos, colas y archivos
docker compose down -v     # elimina también los volúmenes
```
