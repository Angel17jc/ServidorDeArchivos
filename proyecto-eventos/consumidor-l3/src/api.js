// Nodo L3 · módulo files · API de lectura del catálogo (ampliación a los cinco nodos)
//
//   GET /api/productos  productos con su imagen principal (la que registró el evento), para el
//                       frontend (L2) a través del proxy (L1)
//   GET /api/health     estado de esta instancia
// Cada respuesta indica en X-Instance-ID qué instancia de L3 la atendió.
'use strict';

const http = require('http');

const PUERTO = Number(process.env.API_PORT) || 3000;

function iniciarApi(pool, instancia, log) {
  const servidor = http.createServer(async (req, res) => {
    const responder = (codigo, cuerpo) => {
      res.writeHead(codigo, {
        'Content-Type': 'application/json; charset=utf-8',
        'X-Instance-ID': instancia,
        'Cache-Control': 'no-store',
      });
      res.end(JSON.stringify(cuerpo));
    };
    try {
      if (req.method === 'GET' && req.url === '/api/health') {
        return responder(200, { status: 'ok', instance_id: instancia });
      }
      if (req.method === 'GET' && req.url === '/api/productos') {
        const r = await pool.query(
          `SELECT p.sku, p.name AS nombre, p.price AS precio, f.storage_key
             FROM catalog.products p
             LEFT JOIN catalog.product_images pi ON pi.product_id = p.id AND pi.is_main
             LEFT JOIN storage.files f           ON f.id = pi.file_id
            ORDER BY p.sku`);
        // La imagen se pide por /files/ al proxy L1, que la toma de L5
        return responder(200, r.rows.map((p) => ({
          sku: p.sku,
          nombre: p.nombre,
          precio: Number(p.precio),
          imagen: p.storage_key ? `/files/${p.storage_key}` : null,
        })));
      }
      return responder(404, { error: 'Ruta no encontrada' });
    } catch (err) {
      log(`API: catálogo no disponible (${err.code || err.message})`);
      return responder(503, { error: 'Catálogo no disponible' });
    }
  });
  servidor.listen(PUERTO, '0.0.0.0', () => log(`API del catálogo escuchando en :${PUERTO}`));
  return servidor;
}

module.exports = { iniciarApi };
