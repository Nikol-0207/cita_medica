<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla intermedia `rol_permiso`.
 */
class RolPermiso {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function idsPermisosDeRol($idRol) {
        $stmt = $this->db->prepare(
            "SELECT id_permiso
               FROM rol_permiso
              WHERE id_rol = :rol
              ORDER BY id_permiso"
        );
        $stmt->execute([':rol' => (int)$idRol]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function idsRolesDePermiso($idPermiso) {
        $stmt = $this->db->prepare(
            "SELECT id_rol
               FROM rol_permiso
              WHERE id_permiso = :permiso
              ORDER BY id_rol"
        );
        $stmt->execute([':permiso' => (int)$idPermiso]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function existe($idRol, $idPermiso) {
        $stmt = $this->db->prepare(
            "SELECT 1
               FROM rol_permiso
              WHERE id_rol = :rol AND id_permiso = :permiso
              LIMIT 1"
        );
        $stmt->execute([
            ':rol'     => (int)$idRol,
            ':permiso' => (int)$idPermiso,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function asignar($idRol, $idPermiso) {
        $stmt = $this->db->prepare(
            "INSERT INTO rol_permiso (id_rol, id_permiso)
             VALUES (:rol, :permiso)
             ON CONFLICT (id_rol, id_permiso) DO NOTHING"
        );
        return $stmt->execute([
            ':rol'     => (int)$idRol,
            ':permiso' => (int)$idPermiso,
        ]);
    }

    public function quitar($idRol, $idPermiso) {
        $stmt = $this->db->prepare(
            "DELETE FROM rol_permiso
              WHERE id_rol = :rol AND id_permiso = :permiso"
        );
        return $stmt->execute([
            ':rol'     => (int)$idRol,
            ':permiso' => (int)$idPermiso,
        ]);
    }

    /** Reemplaza todos los permisos de un rol por la lista indicada. */
    public function sincronizar($idRol, array $idsPermiso) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsPermiso))));
        $this->db->beginTransaction();
        try {
            $this->db->prepare("DELETE FROM rol_permiso WHERE id_rol = :rol")
                     ->execute([':rol' => (int)$idRol]);
            foreach ($ids as $idPermiso) {
                $this->asignar($idRol, $idPermiso);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
