<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `bitacora_acceso`.
 */
class BitacoraAcceso {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /**
     * Crea la tabla si no existe y agrega las columnas que falten cuando
     * en la base ya existe una versión anterior de `bitacora_acceso`.
     * Solo opera sobre esta tabla.
     */
    public function asegurarEsquema() {
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS bitacora_acceso (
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
            )"
        );

        $columnas = [
            'id_acceso'         => 'BIGSERIAL',
            'id_cuenta_usuario' => 'INT',
            'usuario'           => 'VARCHAR(60)',
            'nombre_completo'   => 'VARCHAR(200)',
            'rol'               => 'VARCHAR(60)',
            'correo'            => 'VARCHAR(150)',
            'ci'                => 'VARCHAR(20)',
            'fecha_acceso'      => "TIMESTAMP DEFAULT (NOW() AT TIME ZONE 'America/La_Paz')",
            'ip'                => 'VARCHAR(45)',
            'tipo_dispositivo'  => 'VARCHAR(30)',
            'sistema_operativo' => 'VARCHAR(80)',
            'navegador'         => 'VARCHAR(100)',
            'user_agent'        => 'TEXT',
        ];
        foreach ($columnas as $columna => $tipo) {
            $this->db->exec(
                "ALTER TABLE bitacora_acceso ADD COLUMN IF NOT EXISTS {$columna} {$tipo}"
            );
        }

        $this->db->exec(
            "CREATE INDEX IF NOT EXISTS idx_bitacora_acceso_fecha
                ON bitacora_acceso (fecha_acceso DESC, id_acceso DESC)"
        );
        $this->db->exec(
            "CREATE INDEX IF NOT EXISTS idx_bitacora_acceso_cuenta
                ON bitacora_acceso (id_cuenta_usuario)"
        );
    }

    /** Inserta un acceso y devuelve su id. */
    public function registrar(array $d) {
        $stmt = $this->db->prepare(
            "INSERT INTO bitacora_acceso
                (id_cuenta_usuario, usuario, nombre_completo, rol, correo, ci,
                 fecha_acceso, ip, tipo_dispositivo, sistema_operativo, navegador, user_agent)
             VALUES
                (:id_cuenta, :usuario, :nombre, :rol, :correo, :ci,
                 :fecha, :ip, :dispositivo, :so, :navegador, :user_agent)
             RETURNING id_acceso"
        );
        $stmt->execute([
            ':id_cuenta'   => isset($d['id_cuenta_usuario']) && $d['id_cuenta_usuario'] !== null
                                ? (int)$d['id_cuenta_usuario'] : null,
            ':usuario'     => (string)$d['usuario'],
            ':nombre'      => $d['nombre_completo'] ?? null,
            ':rol'         => $d['rol'] ?? null,
            ':correo'      => $d['correo'] ?? null,
            ':ci'          => $d['ci'] ?? null,
            ':fecha'       => $d['fecha_acceso'],
            ':ip'          => $d['ip'] ?? null,
            ':dispositivo' => $d['tipo_dispositivo'] ?? null,
            ':so'          => $d['sistema_operativo'] ?? null,
            ':navegador'   => $d['navegador'] ?? null,
            ':user_agent'  => $d['user_agent'] ?? null,
        ]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Lista accesos ordenados del más reciente al más antiguo.
     * Filtros opcionales: fecha_desde (Y-m-d, inclusiva) y fecha_hasta (Y-m-d, inclusiva).
     */
    public function listar(array $filtros = []) {
        $sql    = "SELECT id_acceso, id_cuenta_usuario, usuario, nombre_completo, rol,
                          correo, ci, fecha_acceso, ip, tipo_dispositivo,
                          sistema_operativo, navegador, user_agent
                     FROM bitacora_acceso
                    WHERE 1 = 1";
        $params = [];

        if (!empty($filtros['fecha_desde'])) {
            $sql .= " AND fecha_acceso >= CAST(:fecha_desde AS DATE)";
            $params[':fecha_desde'] = $filtros['fecha_desde'];
        }
        if (!empty($filtros['fecha_hasta'])) {
            $sql .= " AND fecha_acceso < CAST(:fecha_hasta AS DATE) + INTERVAL '1 day'";
            $params[':fecha_hasta'] = $filtros['fecha_hasta'];
        }

        $sql .= " ORDER BY fecha_acceso DESC, id_acceso DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
