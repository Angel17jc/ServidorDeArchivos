-- Estado de L4 antes y después del evento (lo usa estado.ps1)
\pset footer off
\echo '== Productos y su imagen principal (catalog.products + catalog.product_images)'
SELECT p.sku,
       p.name                                                     AS producto,
       count(pi.file_id)                                          AS imagenes,
       coalesce(max(f.storage_key) FILTER (WHERE pi.is_main), '(sin imagen)') AS imagen_principal
  FROM catalog.products p
  LEFT JOIN catalog.product_images pi ON pi.product_id = p.id
  LEFT JOIN storage.files f           ON f.id = pi.file_id
 GROUP BY p.sku, p.name
 ORDER BY p.sku;

\echo '== Archivos registrados (storage.files)'
SELECT storage_key, original_name, mime_type, size_bytes,
       to_char(created_at AT TIME ZONE 'America/Guayaquil', 'YYYY-MM-DD HH24:MI:SS') AS guardado
  FROM storage.files
 ORDER BY created_at;

\echo '== Eventos procesados por L3 (storage.eventos_procesados)'
SELECT event_id, correlation_id, procesado_por,
       to_char(procesado_en AT TIME ZONE 'America/Guayaquil', 'YYYY-MM-DD HH24:MI:SS') AS procesado
  FROM storage.eventos_procesados
 ORDER BY procesado_en;
