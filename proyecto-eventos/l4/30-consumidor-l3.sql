-- =====================================================================
-- Nodo L4 · lo que necesita el consumidor de archivo.almacenado (L3)
-- Se ejecuta después de los scripts del equipo (docs/db/01 y 02).
-- =====================================================================

-- Idempotencia: un registro por evento procesado. Si el mismo event_id llega dos veces,
-- el consumidor lo detecta aquí y no repite el registro.
CREATE TABLE IF NOT EXISTS storage.eventos_procesados (
    event_id       uuid         PRIMARY KEY,
    event_type     varchar(60)  NOT NULL,
    correlation_id varchar(100) NOT NULL,
    procesado_por  varchar(20)  NOT NULL,                -- instancia de L3 que lo aplicó (l3-1 o l3-2)
    procesado_en   timestamptz  NOT NULL DEFAULT now()
);
COMMENT ON TABLE storage.eventos_procesados IS
  'Eventos ya aplicados por el consumidor de L3 (evita procesar dos veces el mismo event_id)';

-- Permisos mínimos del backend: leer productos y registrar imágenes y eventos
GRANT USAGE ON SCHEMA catalog TO app_backend;
GRANT SELECT ON catalog.products TO app_backend;
GRANT SELECT, INSERT, UPDATE ON catalog.product_images TO app_backend;
GRANT SELECT, INSERT ON storage.eventos_procesados TO app_backend;
