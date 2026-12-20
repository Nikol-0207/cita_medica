-- ============================================================
-- Tabla `receta`: prescripciones médicas asociadas a una consulta.
-- Idempotente: crea la tabla si no existe y agrega solo las
-- columnas que falten, sin tocar datos ya registrados.
-- ============================================================

CREATE TABLE IF NOT EXISTS receta (
    id_receta        SERIAL PRIMARY KEY,
    id_consulta      INTEGER,
    id_cita          INTEGER,
    medicamentos     TEXT,
    indicaciones     TEXT,
    fecha_registro   TIMESTAMP WITHOUT TIME ZONE DEFAULT NOW()
);

ALTER TABLE receta ADD COLUMN IF NOT EXISTS id_consulta    INTEGER;
ALTER TABLE receta ADD COLUMN IF NOT EXISTS id_cita        INTEGER;
ALTER TABLE receta ADD COLUMN IF NOT EXISTS medicamentos   TEXT;
ALTER TABLE receta ADD COLUMN IF NOT EXISTS indicaciones   TEXT;
ALTER TABLE receta ADD COLUMN IF NOT EXISTS fecha_registro TIMESTAMP WITHOUT TIME ZONE DEFAULT NOW();
