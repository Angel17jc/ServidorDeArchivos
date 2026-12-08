-- =====================================================================
-- Nodo L4 · tablas mínimas del dominio para la demostración (Proyecto de Aula 3.4)
-- Los scripts del equipo (docs/db/01 y 02) referencian estas tablas. Aquí solo se
-- crean las columnas necesarias; el modelo completo lo define el responsable de L4.
-- Datos ficticios.
-- =====================================================================
CREATE SCHEMA IF NOT EXISTS auth;
CREATE SCHEMA IF NOT EXISTS catalog;
CREATE SCHEMA IF NOT EXISTS sales;
CREATE SCHEMA IF NOT EXISTS messaging;

CREATE TABLE auth.users (
    id     uuid         PRIMARY KEY DEFAULT gen_random_uuid(),
    email  varchar(120) NOT NULL UNIQUE,
    nombre varchar(80)  NOT NULL
);

CREATE TABLE catalog.products (
    id    uuid          PRIMARY KEY DEFAULT gen_random_uuid(),
    sku   varchar(20)   NOT NULL UNIQUE,
    name  varchar(120)  NOT NULL,
    price numeric(10,2) NOT NULL CHECK (price >= 0)
);

CREATE TABLE sales.payments (
    id     uuid          PRIMARY KEY DEFAULT gen_random_uuid(),
    amount numeric(10,2) NOT NULL
);

CREATE TABLE messaging.messages (
    id   uuid PRIMARY KEY DEFAULT gen_random_uuid(),
    body text NOT NULL
);

-- Productos de ejemplo, todavía sin imagen
INSERT INTO catalog.products (id, sku, name, price) VALUES
    ('5b1d6a1e-3c2f-4a8e-9d4b-1f2a3b4c5d6e', 'CAM-AZ-01', 'Camisa azul',     19.90),
    ('7c2e8b3f-4d5a-4b9c-8e1f-2a3b4c5d6e7f', 'PAN-NE-02', 'Pantalón negro',  29.90),
    ('8d3f9c4a-5e6b-4c0d-9f2a-3b4c5d6e7f80', 'GOR-RO-03', 'Gorra roja',       9.50),
    ('9e4a0d5b-6f7c-4d1e-8a3b-4c5d6e7f8091', 'ZAP-BL-04', 'Zapatos blancos', 45.00);
