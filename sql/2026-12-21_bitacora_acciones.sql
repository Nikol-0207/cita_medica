-- ============================================================
-- Bitácora de acciones: registra únicamente acciones de registro
-- de personal, especialidades y horarios, junto con la cuenta que
-- las realizó y los atributos del registro creado.
-- Compatible con fn_trg_auditoria_citas (columnas valor_anterior,
-- valor_nuevo, accion, modulo, tabla_afectada...).
-- Ejecutar en la MISMA base de datos que usa la aplicación.
-- Es idempotente: puede ejecutarse más de una vez sin duplicar.
-- ============================================================

CREATE TABLE IF NOT EXISTS bitacora_acciones (
    id_accion             BIGSERIAL PRIMARY KEY,
    id_cuenta_usuario     INT REFERENCES cuenta_usuario(id_cuenta_usuario) ON DELETE SET NULL,
    usuario               VARCHAR(60),
    nombre_completo       VARCHAR(200),
    rol                   VARCHAR(60),
    correo                VARCHAR(150),
    ci                    VARCHAR(20),
    accion                VARCHAR(30) NOT NULL DEFAULT 'Registrar',
    modulo                VARCHAR(40) NOT NULL,
    tabla_afectada        VARCHAR(80),
    id_registro_afectado  BIGINT,
    descripcion           TEXT,
    valor_anterior        JSONB,
    valor_nuevo           JSONB,
    fecha_accion          TIMESTAMP NOT NULL DEFAULT (NOW() AT TIME ZONE 'America/La_Paz')
);

-- Columnas de identidad/atributos agregadas para versiones anteriores de la tabla.
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS id_accion              BIGSERIAL;
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS usuario              VARCHAR(60);
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS nombre_completo      VARCHAR(200);
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS rol                  VARCHAR(60);
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS correo               VARCHAR(150);
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS ci                   VARCHAR(20);
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS descripcion          TEXT;
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS accion               VARCHAR(30) DEFAULT 'Registrar';
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS modulo               VARCHAR(40);
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS tabla_afectada       VARCHAR(80);
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS id_registro_afectado BIGINT;
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS valor_anterior       JSONB;
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS valor_nuevo          JSONB;
ALTER TABLE bitacora_acciones ADD COLUMN IF NOT EXISTS fecha_accion         TIMESTAMP DEFAULT (NOW() AT TIME ZONE 'America/La_Paz');

CREATE INDEX IF NOT EXISTS idx_bitacora_acciones_fecha
    ON bitacora_acciones (fecha_accion DESC, id_accion DESC);

CREATE INDEX IF NOT EXISTS idx_bitacora_acciones_modulo
    ON bitacora_acciones (modulo);

CREATE INDEX IF NOT EXISTS idx_bitacora_acciones_cuenta
    ON bitacora_acciones (id_cuenta_usuario);

-- Esta bitácora registra únicamente altas de personal, especialidades y
-- horarios. Se retira la auditoría automática de citas que escribía otras
-- acciones en la misma tabla (si existía en la base de datos).
DO $$
BEGIN
    IF to_regclass('cita') IS NOT NULL THEN
        EXECUTE 'DROP TRIGGER IF EXISTS trg_auditoria_citas ON cita';
    END IF;
    IF to_regprocedure('fn_trg_auditoria_citas()') IS NOT NULL THEN
        EXECUTE 'DROP FUNCTION fn_trg_auditoria_citas()';
    END IF;
END $$;

COMMENT ON TABLE bitacora_acciones IS 'Registro de altas de personal, especialidades y horarios con el usuario que las realizó.';
