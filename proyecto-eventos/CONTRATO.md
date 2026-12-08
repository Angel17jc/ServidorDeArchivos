# Contrato del evento `archivo.almacenado` · versión 1

Proyecto de Aula 3.4 · Tienda en línea · arquitectura de 5 nodos.
Esquema validable: [`contrato/archivo.almacenado.v1.schema.json`](contrato/archivo.almacenado.v1.schema.json)
(JSON Schema draft-07). El consumidor de L3 valida cada mensaje contra este mismo archivo.

## Cambio de estado que representa

Un archivo enviado por el backend queda **guardado en el servidor de archivos (L5)**. Para la tienda,
eso significa, por ejemplo, que un producto pasa de **«sin imagen»** a **«con imagen principal»**, o que
un pago pasa a tener su comprobante. El evento anuncia el hecho; cada consumidor decide qué hacer.

## Productor, canal y consumidores

| Elemento | Valor |
|---|---|
| Productor | **L5**, al terminar de guardar el archivo en `POST /files` o `POST /upload` |
| Intermediario | RabbitMQ · exchange `tienda.eventos` (tipo `topic`, durable) |
| Clave de enrutamiento | `archivo.almacenado` |
| Mensaje | JSON, persistente (`delivery_mode` 2) |
| Propiedades AMQP | `message_id` = `event_id` · `correlation_id` · `type` = `archivo.almacenado` · `app_id` = `L5` |
| Consumidor implementado | **L3, módulo files**: cola `l3.files.registrar-metadatos`, compartida por sus dos instancias (`l3-1` y `l3-2`); RabbitMQ entrega cada mensaje a una sola |
| Mensajes rechazados | Cola `l3.files.registrar-metadatos.rechazados` (exchange `tienda.eventos.rechazados`) |

## Campos

| Campo | Tipo | Descripción | Ejemplo |
|---|---|---|---|
| `event_id` | UUID | Identificador único; el consumidor lo usa para no procesar dos veces | `98018657-afa0-…` |
| `event_type` | texto fijo | Siempre `archivo.almacenado` | |
| `event_version` | entero fijo | Versión del contrato: `1` | |
| `occurred_at` | fecha ISO 8601, UTC | Cuándo se publicó el evento | `2026-12-08T03:26:18.897Z` |
| `producer` | texto fijo | Siempre `L5` | |
| `correlation_id` | texto `[A-Za-z0-9._-]{1,100}` | El `X-Correlation-ID` de la operación de L3 que originó el evento | `subida-001` |
| `data.storage_key` | texto | Clave del archivo en L5 (`<carpeta>/<uuid>.<ext>`) | `products/d4a2….png` |
| `data.folder` | texto o null | Carpeta de L5: `products`, `payments`, `users`, `messages`, `general` | `products` |
| `data.original_name` | texto (1-255) | Nombre con el que se subió | `camisa-azul.png` |
| `data.mime_type` | texto | `image/jpeg`, `image/png`, `image/webp` o `application/pdf` | `image/png` |
| `data.size_bytes` | entero (1-10 485 760) | Tamaño en bytes | `6503` |
| `data.url` | texto | Dónde se descarga el archivo, a través de L1 (`/files/`) | `http://127.0.0.1:8081/files/products/…png` |
| `data.stored_at` | fecha ISO 8601, UTC | Cuándo quedó guardado en el disco de L5 | |
| `data.entidad` | objeto o null | A qué pertenece: `{ "tipo": "producto" \| "pago" \| "mensaje" \| "usuario", "id": UUID }` | `{ "tipo": "producto", "id": "5b1d…" }` |

**No viaja en el evento:** el contenido del archivo, la clave `x-api-key`, credenciales ni datos
personales. El consumidor descarga el archivo por `data.url` si lo necesita.

## Ejemplo

```json
{
  "event_id": "98018657-afa0-4998-b8ac-85af068993d1",
  "event_type": "archivo.almacenado",
  "event_version": 1,
  "occurred_at": "2026-12-08T03:26:18.897Z",
  "producer": "L5",
  "correlation_id": "subida-001",
  "data": {
    "storage_key": "products/d4a2a0d3-bd15-4d4d-8e6a-feaf0e45dbb1.png",
    "folder": "products",
    "original_name": "camisa-azul.png",
    "mime_type": "image/png",
    "size_bytes": 6503,
    "url": "http://127.0.0.1:8081/files/products/d4a2a0d3-bd15-4d4d-8e6a-feaf0e45dbb1.png",
    "stored_at": "2026-12-08T03:26:18.897Z",
    "entidad": { "tipo": "producto", "id": "5b1d6a1e-3c2f-4a8e-9d4b-1f2a3b4c5d6e" }
  }
}
```

## Garantías y reglas

- **Se publica después de guardar:** el evento solo existe si el archivo ya está en el disco de L5.
- **Confirmación del intermediario:** L5 espera la confirmación de RabbitMQ (*publisher confirms*).
- **No se pierde si RabbitMQ no está:** L5 guarda el evento en una bandeja de salida (outbox) y lo
  publica al reconectar. La carga responde `201` igualmente, con la cabecera `X-Event-Status: en-espera`.
- **Entrega «al menos una vez»:** un mensaje puede llegar dos veces. El consumidor es idempotente: anota
  el `event_id` en `storage.eventos_procesados` y un duplicado no cambia nada.
- **Mensajes que no cumplen el contrato** se envían a la cola de rechazados, no se reintentan.
- **Seguimiento:** L5 responde la carga con `X-Event-ID` y `X-Correlation-ID`; ambos aparecen en los
  registros del productor y del consumidor.

## Versionado

El esquema no admite campos desconocidos (`additionalProperties: false`). Cualquier cambio en el
formato publica una nueva versión (`event_version: 2`) con su propio esquema. Durante la transición, el
productor puede emitir ambas versiones hasta que todos los consumidores hayan migrado.
