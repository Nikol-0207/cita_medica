-- ============================================================
-- Configuración de apariencia por usuario.
--
-- configuracion_sistema: colores base/generales (solo administrador).
-- configuracion_usuario: colores personales de cada cuenta.
--
-- Es idempotente: puede ejecutarse más de una vez.
-- ============================================================

CREATE TABLE IF NOT EXISTS configuracion_usuario (
    id_configuracion_usuario BIGSERIAL PRIMARY KEY,
    id_cuenta_usuario        INT NOT NULL
                             REFERENCES cuenta_usuario(id_cuenta_usuario) ON DELETE CASCADE,
    colores                  TEXT,
    fecha_actualizacion      TIMESTAMP NOT NULL DEFAULT (NOW() AT TIME ZONE 'America/La_Paz')
);

-- Compatibilidad con una tabla creada antes de la versión actual.
ALTER TABLE configuracion_usuario
    ADD COLUMN IF NOT EXISTS colores TEXT;
ALTER TABLE configuracion_usuario
    ADD COLUMN IF NOT EXISTS fecha_actualizacion TIMESTAMP DEFAULT (NOW() AT TIME ZONE 'America/La_Paz');

-- Si había duplicados por cuenta, se conserva el más reciente.
DELETE FROM configuracion_usuario a
 USING configuracion_usuario b
 WHERE a.id_cuenta_usuario = b.id_cuenta_usuario
   AND a.id_configuracion_usuario < b.id_configuracion_usuario;

CREATE UNIQUE INDEX IF NOT EXISTS uq_configuracion_usuario_cuenta
    ON configuracion_usuario (id_cuenta_usuario);

COMMENT ON TABLE configuracion_usuario IS 'Preferencias de apariencia personales de cada cuenta.';
