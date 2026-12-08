// Nodo L3 · módulo files · consumidor del evento archivo.almacenado (Proyecto de Aula 3.4)
//
// Escucha el evento en su propia cola de RabbitMQ y, por cada archivo que L5 guardó:
//   1. valida el mensaje contra el contrato (contrato/archivo.almacenado.v1.schema.json);
//   2. en una sola transacción de L4: anota el event_id como procesado, registra los metadatos
//      en storage.files y, si el archivo es de un producto, lo asocia en catalog.product_images.
// Es idempotente: si el mismo event_id llega dos veces, la segunda no cambia nada.
// Un mensaje que no cumple el contrato, o que choca con los datos, va a la cola de rechazados.
'use strict';

const amqp = require('amqplib');
const Ajv = require('ajv');
const { Pool } = require('pg');
const esquema = require('../contrato/archivo.almacenado.v1.schema.json');
const { iniciarApi } = require('./api');

const RABBITMQ_URL = process.env.RABBITMQ_URL;
const INSTANCIA = process.env.INSTANCIA || 'l3-1';   // dos instancias de L3 comparten la misma cola
const EXCHANGE = 'tienda.eventos';
const CLAVE = 'archivo.almacenado';
const COLA = 'l3.files.registrar-metadatos';
const EXCHANGE_RECHAZOS = 'tienda.eventos.rechazados';
const COLA_RECHAZOS = `${COLA}.rechazados`;

const validar = new Ajv({ allErrors: true }).compile(esquema);
const pool = new Pool();   // PGHOST, PGDATABASE, PGUSER y PGPASSWORD llegan por variables de entorno
let conexion = null;
let servidorApi = null;
let cerrando = false;

const log = (mensaje) => console.log(`[L3] ${new Date().toISOString()} ${mensaje}`);

async function procesar(evento) {
  const d = evento.data;
  const db = await pool.connect();
  try {
    await db.query('BEGIN');

    // Idempotencia: si el event_id ya estaba, la transacción no hace nada más
    const nuevo = await db.query(
      `INSERT INTO storage.eventos_procesados (event_id, event_type, correlation_id, procesado_por)
       VALUES ($1, $2, $3, $4) ON CONFLICT (event_id) DO NOTHING RETURNING event_id`,
      [evento.event_id, evento.event_type, evento.correlation_id, INSTANCIA]);
    if (nuevo.rowCount === 0) {
      await db.query('ROLLBACK');
      return { resultado: 'duplicado' };
    }

    // Metadatos del archivo (lo que antes L3 guardaba de forma síncrona tras el 201 de L5)
    const archivo = await db.query(
      `INSERT INTO storage.files (storage_key, original_name, mime_type, size_bytes, created_at)
       VALUES ($1, $2, $3, $4, $5)
       ON CONFLICT (storage_key) DO UPDATE SET storage_key = EXCLUDED.storage_key
       RETURNING id`,
      [d.storage_key, d.original_name, d.mime_type, d.size_bytes, d.stored_at]);
    const fileId = archivo.rows[0].id;

    // Si es la foto de un producto: siguiente posición; la primera queda como principal
    let imagen = null;
    if (d.entidad && d.entidad.tipo === 'producto') {
      const r = await db.query(
        `INSERT INTO catalog.product_images (product_id, file_id, position, is_main)
         SELECT $1, $2,
                COALESCE(MAX(position), 0) + 1,
                NOT EXISTS (SELECT 1 FROM catalog.product_images WHERE product_id = $1 AND is_main)
           FROM catalog.product_images WHERE product_id = $1
         ON CONFLICT (product_id, file_id) DO NOTHING
         RETURNING position, is_main`,
        [d.entidad.id, fileId]);
      imagen = r.rows[0] || null;
    }

    await db.query('COMMIT');
    return { resultado: 'registrado', fileId, imagen };
  } catch (err) {
    await db.query('ROLLBACK').catch(() => {});
    throw err;
  } finally {
    db.release();
  }
}

async function manejar(canal, msg) {
  if (!msg) return;
  let evento;
  try {
    evento = JSON.parse(msg.content.toString());
  } catch {
    log(`Mensaje que no es JSON: enviado a ${COLA_RECHAZOS}`);
    return canal.nack(msg, false, false);
  }
  log(`Recibido ${evento.event_type} event_id=${evento.event_id} correlation_id=${evento.correlation_id}`);
  log(`Mensaje: ${JSON.stringify(evento)}`);

  if (!validar(evento)) {
    const errores = validar.errors.map((e) => `${e.instancePath || '/'} ${e.message}`).join('; ');
    log(`No cumple el contrato archivo.almacenado v1 (${errores}): enviado a ${COLA_RECHAZOS}`);
    return canal.nack(msg, false, false);
  }

  const inicio = Date.now();
  try {
    const r = await procesar(evento);
    if (r.resultado === 'duplicado') {
      log(`event_id=${evento.event_id} ya se había procesado: no se repite (idempotencia)`);
    } else {
      const detalle = r.imagen
        ? ` · imagen ${r.imagen.position} del producto ${evento.data.entidad.id} (principal: ${r.imagen.is_main})`
        : '';
      log(`Registrado en L4: storage.files id=${r.fileId}${detalle} en ${Date.now() - inicio} ms`);
    }
    canal.ack(msg);
  } catch (err) {
    // 22xxx (datos) y 23xxx (integridad, p. ej. un producto que no existe) no se arreglan reintentando
    if (/^2[23]/.test(err.code || '')) {
      log(`Error permanente ${err.code} (${err.message.split('\n')[0]}): enviado a ${COLA_RECHAZOS}`);
      canal.nack(msg, false, false);
    } else {
      log(`Error temporal (${err.code || err.message}): se reintenta en 5 s`);
      setTimeout(() => canal.nack(msg, false, true), 5000);
    }
  }
}

async function iniciar() {
  try {
    conexion = await amqp.connect(RABBITMQ_URL);
    conexion.on('error', () => {});
    conexion.on('close', () => {
      if (cerrando) return;
      log('Conexión con RabbitMQ cerrada; reintento en 5 s');
      setTimeout(iniciar, 5000);
    });
    const canal = await conexion.createChannel();

    // Topología del consumidor: su cola propia, enlazada al evento, y una cola de rechazados
    await canal.assertExchange(EXCHANGE, 'topic', { durable: true });
    await canal.assertExchange(EXCHANGE_RECHAZOS, 'fanout', { durable: true });
    await canal.assertQueue(COLA_RECHAZOS, { durable: true });
    await canal.bindQueue(COLA_RECHAZOS, EXCHANGE_RECHAZOS, '');
    await canal.assertQueue(COLA, { durable: true, arguments: { 'x-dead-letter-exchange': EXCHANGE_RECHAZOS } });
    await canal.bindQueue(COLA, EXCHANGE, CLAVE);
    await canal.prefetch(1);   // un evento a la vez, en orden

    log(`Instancia ${INSTANCIA} escuchando ${CLAVE} en la cola ${COLA}`);
    await canal.consume(COLA, (msg) => manejar(canal, msg));
  } catch (err) {
    log(`RabbitMQ no disponible (${err.code || err.message}); reintento en 5 s`);
    setTimeout(iniciar, 5000);
  }
}

// docker compose stop: cerrar en orden; los mensajes sin confirmar vuelven a la cola
for (const senal of ['SIGTERM', 'SIGINT']) {
  process.on(senal, async () => {
    cerrando = true;
    log('Deteniendo el consumidor');
    servidorApi?.close();
    await conexion?.close().catch(() => {});
    await pool.end().catch(() => {});
    process.exit(0);
  });
}

iniciar();
servidorApi = iniciarApi(pool, INSTANCIA, log);
