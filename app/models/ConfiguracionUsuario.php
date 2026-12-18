<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `configuracion_usuario`.
 * Guarda la apariencia personal de cada cuenta.
 */
class ConfiguracionUsuario {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /** Crea o repara la tabla de preferencias personales. */
    public function asegurarEsquema() {
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS configuracion_usuario (
                id_configuracion_usuario BIGSERIAL PRIMARY KEY,
                id_cuenta_usuario        INT NOT NULL
                                         REFERENCES cuenta_usuario(id_cuenta_usuario) ON DELETE CASCADE,
                colores                  TEXT,
                fecha_actualizacion      TIMESTAMP NOT NULL DEFAULT (NOW() AT TIME ZONE 'America/La_Paz')
            )"
        );

        $columnas = [
            'id_configuracion_usuario' => 'BIGSERIAL',
            'id_cuenta_usuario'        => 'INT',
            'colores'                  => 'TEXT',
            'fecha_actualizacion'      => "TIMESTAMP DEFAULT (NOW() AT TIME ZONE 'America/La_Paz')",
        ];
        foreach ($columnas as $columna => $tipo) {
            $this->db->exec(
                "ALTER TABLE configuracion_usuario ADD COLUMN IF NOT EXISTS {$columna} {$tipo}"
            );
        }

        // Si una versión anterior permitió duplicados, se conserva el más reciente.
        $this->db->exec(
            "DELETE FROM configuracion_usuario a
                   USING configuracion_usuario b
                   WHERE a.id_cuenta_usuario = b.id_cuenta_usuario
                     AND a.id_configuracion_usuario < b.id_configuracion_usuario"
        );

        $this->db->exec(
            "CREATE UNIQUE INDEX IF NOT EXISTS uq_configuracion_usuario_cuenta
                ON configuracion_usuario (id_cuenta_usuario)"
        );
    }

    /** Preferencias de una cuenta, o null si todavía no personalizó. */
    public function obtenerPorCuenta($idCuenta) {
        $stmt = $this->db->prepare(
            "SELECT id_configuracion_usuario, id_cuenta_usuario, colores, fecha_actualizacion
               FROM configuracion_usuario
              WHERE id_cuenta_usuario = :id
              ORDER BY id_configuracion_usuario DESC
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idCuenta]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /** Inserta o actualiza los colores personales de una cuenta. */
    public function guardar($idCuenta, $colores) {
        $stmt = $this->db->prepare(
            "INSERT INTO configuracion_usuario (id_cuenta_usuario, colores, fecha_actualizacion)
             VALUES (:id, :colores, NOW() AT TIME ZONE 'America/La_Paz')
             ON CONFLICT (id_cuenta_usuario)
             DO UPDATE SET colores = EXCLUDED.colores,
                           fecha_actualizacion = EXCLUDED.fecha_actualizacion
             RETURNING id_configuracion_usuario"
        );
        $stmt->execute([
            ':id'      => (int)$idCuenta,
            ':colores' => (string)$colores,
        ]);
        return (int)$stmt->fetchColumn();
    }

    /** Elimina la personalización de una cuenta (vuelve a la del sistema). */
    public function eliminarPorCuenta($idCuenta) {
        $stmt = $this->db->prepare(
            "DELETE FROM configuracion_usuario WHERE id_cuenta_usuario = :id"
        );
        $stmt->execute([':id' => (int)$idCuenta]);
        return $stmt->rowCount();
    }
}
