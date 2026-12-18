-- ============================================================
-- Bitácora de acceso: registra quién inicia/cierra sesión, cuándo
-- y desde qué equipo (IP, dispositivo, sistema operativo, navegador).
-- tipo_evento: 'login' al ingresar y 'logout' al cerrar sesión.
-- Ejecutar en la MISMA base de datos que usa la aplicación.
-- Es idempotente: puede ejecutarse más de una vez sin duplicar.
-- ============================================================

CREATE TABLE IF NOT EXISTS bitacora_acceso (
    id_acceso          BIGSERIAL PRIMARY KEY,
    id_cuenta_usuario  INT REFERENCES cuenta_usuario(id_cuenta_usuario) ON DELETE SET NULL,
    tipo_evento        VARCHAR(20)  NOT NULL DEFAULT 'login',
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

-- Compatibilidad con una tabla creada antes de tipo_evento.
ALTER TABLE bitacora_acceso
    ADD COLUMN IF NOT EXISTS tipo_evento VARCHAR(20) DEFAULT 'login';

-- Los registros previos se generaban solo al iniciar sesión.
UPDATE bitacora_acceso
   SET tipo_evento = 'login'
 WHERE tipo_evento IS NULL OR TRIM(tipo_evento) = '';

ALTER TABLE bitacora_acceso
    ALTER COLUMN tipo_evento SET DEFAULT 'login';

CREATE INDEX IF NOT EXISTS idx_bitacora_acceso_fecha
    ON bitacora_acceso (fecha_acceso DESC, id_acceso DESC);

CREATE INDEX IF NOT EXISTS idx_bitacora_acceso_cuenta
    ON bitacora_acceso (id_cuenta_usuario);

COMMENT ON TABLE bitacora_acceso IS 'Registro de accesos al sistema con datos del usuario y atributos del equipo.';
