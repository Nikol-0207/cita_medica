-- ============================================================
-- Bitácora de acceso: registra quién inicia sesión, cuándo y
-- desde qué equipo (IP, dispositivo, sistema operativo, navegador).
-- Ejecutar en la MISMA base de datos que usa la aplicación.
-- Es idempotente: puede ejecutarse más de una vez sin duplicar.
-- ============================================================

CREATE TABLE IF NOT EXISTS bitacora_acceso (
    id_acceso          BIGSERIAL PRIMARY KEY,
    id_cuenta_usuario  INT REFERENCES cuenta_usuario(id_cuenta_usuario) ON DELETE SET NULL,
    usuario            VARCHAR(60)  NOT NULL,
    nombre_completo    VARCHAR(200),
    rol                VARCHAR(60),
    correo             VARCHAR(150),
    ci                 VARCHAR(20),
    fecha_acceso       TIMESTAMP    NOT NULL DEFAULT (NOW() AT TIME ZONE 'America/La_Paz'),
    ip                 VARCHAR(45),
    tipo_dispositivo   VARCHAR(30),
    sistema_operativo  VARCHAR(80),
    navegador          VARCHAR(100),
    user_agent         TEXT
);

CREATE INDEX IF NOT EXISTS idx_bitacora_acceso_fecha
    ON bitacora_acceso (fecha_acceso DESC, id_acceso DESC);

CREATE INDEX IF NOT EXISTS idx_bitacora_acceso_cuenta
    ON bitacora_acceso (id_cuenta_usuario);

COMMENT ON TABLE bitacora_acceso IS 'Registro de accesos al sistema con datos del usuario y atributos del equipo.';
