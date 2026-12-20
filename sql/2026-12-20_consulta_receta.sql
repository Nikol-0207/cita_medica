-- ============================================================
-- Tabla `consulta` y columnas del formulario de atención médica.
-- Idempotente: crea la tabla si no existe y agrega solo las
-- columnas que falten, sin tocar datos ya registrados.
-- ============================================================

CREATE TABLE IF NOT EXISTS consulta (
    id_consulta       SERIAL PRIMARY KEY,
    id_cita           INTEGER,
    sintomas          TEXT,
    peso_kg           NUMERIC(6,2),
    talla_cm          NUMERIC(6,2),
    presion_arterial  VARCHAR(20),
    temperatura       NUMERIC(4,1),
    diagnostico       TEXT,
    tratamiento       TEXT,
    indicaciones      TEXT,
    observaciones     TEXT,
    proxima_cita      DATE,
    receta            TEXT,
    fecha_registro    TIMESTAMP WITHOUT TIME ZONE DEFAULT NOW()
);

ALTER TABLE consulta ADD COLUMN IF NOT EXISTS sintomas         TEXT;
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS peso_kg          NUMERIC(6,2);
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS talla_cm         NUMERIC(6,2);
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS presion_arterial VARCHAR(20);
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS temperatura      NUMERIC(4,1);
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS diagnostico      TEXT;
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS tratamiento      TEXT;
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS indicaciones     TEXT;
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS observaciones    TEXT;
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS proxima_cita     DATE;
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS receta           TEXT;
ALTER TABLE consulta ADD COLUMN IF NOT EXISTS fecha_registro   TIMESTAMP WITHOUT TIME ZONE DEFAULT NOW();
