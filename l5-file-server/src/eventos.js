// Nodo L5 · publicación de eventos de dominio (Proyecto de Aula 3.4)
//
// Evento archivo.almacenado (versión 1): se publica en el exchange «tienda.eventos» (tipo topic)
// de RabbitMQ justo después de que el archivo quedó guardado en disco. Contrato:
// proyecto-eventos/contrato/archivo.almacenado.v1.schema.json
//
// Si RabbitMQ no está disponible, o si nadie está suscrito al evento, se guarda en una bandeja de
// salida (outbox) en disco y se vuelve a publicar al reconectar: el archivo ya existe y su evento
// no se puede perder. Sin RABBITMQ_URL los eventos quedan desactivados (modo de las prácticas anteriores).
const amqp = require('amqplib');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

const RABBITMQ_URL = process.env.RABBITMQ_URL || '';
const EXCHANGE = process.env.EVENTS_EXCHANGE || 'tienda.eventos';
const VERSION = 1;

let canal = null;
let rutaOutbox = null;

function iniciar(storageDir) {
  rutaOutbox = path.join(storageDir, '.outbox-eventos.jsonl');
  if (!RABBITMQ_URL) {
    console.log('[L5] Eventos desactivados: RABBITMQ_URL no está definido');
    return;
  }
  conectar();
}

async function conectar() {
  try {
    const conexion = await amqp.connect(RABBITMQ_URL);
    conexion.on('error', () => {});            // el evento «close» se encarga de reintentar
    conexion.on('close', () => {
      canal = null;
      console.log('[L5] Conexión con RabbitMQ cerrada; reintento en 5 s');
      setTimeout(conectar, 5000);
    });

    const ch = await conexion.createConfirmChannel();   // RabbitMQ confirma cada mensaje recibido
    await ch.assertExchange(EXCHANGE, 'topic', { durable: true });
    // Mensaje publicado con «mandatory» que ninguna cola recibe: se devuelve y va a la outbox
    ch.on('return', (msg) => {
      const evento = JSON.parse(msg.content.toString());
      console.log(`[L5] Evento ${evento.event_type} sin cola suscrita; queda en la outbox event_id=${evento.event_id}`);
      guardarEnOutbox(evento).catch(() => {});
    });
    canal = ch;
    console.log(`[L5] Conectado a RabbitMQ (exchange ${EXCHANGE})`);
    await vaciarOutbox();
  } catch (err) {
    canal = null;
    console.log(`[L5] RabbitMQ no disponible (${err.code || err.message}); reintento en 5 s`);
    setTimeout(conectar, 5000);
  }
}

async function enviar(evento) {
  canal.publish(EXCHANGE, evento.event_type, Buffer.from(JSON.stringify(evento)), {
    persistent: true,                 // el mensaje sobrevive a un reinicio del broker
    mandatory: true,                  // si ninguna cola lo recibe, RabbitMQ lo devuelve
    contentType: 'application/json',
    messageId: evento.event_id,
    correlationId: evento.correlation_id,
    type: evento.event_type,
    appId: 'L5',
    timestamp: Math.floor(Date.parse(evento.occurred_at) / 1000),
  });
  await canal.waitForConfirms();
}

/**
 * Publica un evento. Devuelve { evento, estado } con estado «publicado», «en-espera» (outbox)
 * o «desactivado». Nunca lanza: el archivo ya está guardado y la respuesta al cliente no debe fallar.
 */
async function publicar(tipo, data, correlationId) {
  if (!RABBITMQ_URL) return { evento: null, estado: 'desactivado' };

  const evento = {
    event_id: crypto.randomUUID(),
    event_type: tipo,
    event_version: VERSION,
    occurred_at: new Date().toISOString(),
    producer: 'L5',
    correlation_id: correlationId,
    data,
  };
  try {
    if (!canal) throw new Error('sin conexión con RabbitMQ');
    await enviar(evento);
    console.log(`[L5] Evento ${tipo} publicado event_id=${evento.event_id} ` +
      `correlation_id=${correlationId} storage_key=${data.storage_key}`);
    return { evento, estado: 'publicado' };
  } catch (err) {
    await guardarEnOutbox(evento);
    console.log(`[L5] Evento ${tipo} en espera (${err.message}) event_id=${evento.event_id}`);
    return { evento, estado: 'en-espera' };
  }
}

async function guardarEnOutbox(evento) {
  await fs.promises.appendFile(rutaOutbox, JSON.stringify(evento) + '\n');
}

// Al reconectar, publica en orden los eventos pendientes; los que vuelvan a fallar se conservan
async function vaciarOutbox() {
  let lineas;
  try {
    lineas = (await fs.promises.readFile(rutaOutbox, 'utf8')).split('\n').filter(Boolean);
  } catch {
    return;   // no hay outbox
  }
  await fs.promises.rm(rutaOutbox, { force: true });
  for (const linea of lineas) {
    const evento = JSON.parse(linea);
    try {
      await enviar(evento);
      console.log(`[L5] Evento pendiente publicado event_id=${evento.event_id}`);
    } catch {
      await guardarEnOutbox(evento);
    }
  }
}

module.exports = { iniciar, publicar };
