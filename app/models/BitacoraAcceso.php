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
