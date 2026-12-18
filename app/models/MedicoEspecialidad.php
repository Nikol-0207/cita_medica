<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `medico_especialidad`.
 */
class MedicoEspecialidad {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function listarTodos() {
        return $this->db->query(
            "SELECT id_medico_especialidad, id_medico, id_especialidad,
                    fecha_asignacion, estado
               FROM medico_especialidad
              ORDER BY id_medico_especialidad"
        )->fetchAll();
    }

    public function listarPorMedico($idMedico, $soloActivas = false) {
        $sql = "SELECT id_medico_especialidad, id_medico, id_especialidad,
                       fecha_asignacion, estado
                  FROM medico_especialidad
                 WHERE id_medico = :med";
        if ($soloActivas) {
            $sql .= " AND estado = 'Activo'";
        }
        $sql .= " ORDER BY id_medico_especialidad";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':med' => (int)$idMedico]);
        return $stmt->fetchAll();
    }

    public function listarPorEspecialidad($idEspecialidad, $soloActivas = false) {
        $sql = "SELECT id_medico_especialidad, id_medico, id_especialidad,
                       fecha_asignacion, estado
                  FROM medico_especialidad
                 WHERE id_especialidad = :esp";
        if ($soloActivas) {
            $sql .= " AND estado = 'Activo'";
        }
        $sql .= " ORDER BY id_medico_especialidad";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':esp' => (int)$idEspecialidad]);
        return $stmt->fetchAll();
    }

    public function obtenerPorId($id) {
        $stmt = $this->db->prepare(
            "SELECT id_medico_especialidad, id_medico, id_especialidad,
                    fecha_asignacion, estado
               FROM medico_especialidad
              WHERE id_medico_especialidad = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtener($idMedico, $idEspecialidad) {
        $stmt = $this->db->prepare(
            "SELECT id_medico_especialidad, id_medico, id_especialidad,
                    fecha_asignacion, estado
               FROM medico_especialidad
              WHERE id_medico = :med AND id_especialidad = :esp
              LIMIT 1"
        );
        $stmt->execute([
            ':med' => (int)$idMedico,
            ':esp' => (int)$idEspecialidad,
        ]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /** Inserta la asignación o la reactiva si ya existía. */
    public function asignar($idMedico, $idEspecialidad) {
        $stmt = $this->db->prepare(
            "INSERT INTO medico_especialidad (id_medico, id_especialidad, fecha_asignacion, estado)
             VALUES (:med, :esp, CURRENT_DATE, 'Activo')
             ON CONFLICT (id_medico, id_especialidad)
             DO UPDATE SET estado = 'Activo'"
        );
        return $stmt->execute([
            ':med' => (int)$idMedico,
            ':esp' => (int)$idEspecialidad,
        ]);
    }

    public function actualizarEstado($idMedico, $idEspecialidad, $estado) {
        $stmt = $this->db->prepare(
            "UPDATE medico_especialidad
                SET estado = :estado
              WHERE id_medico = :med AND id_especialidad = :esp"
        );
        return $stmt->execute([
            ':estado' => $estado,
            ':med'    => (int)$idMedico,
            ':esp'    => (int)$idEspecialidad,
        ]);
    }

    public function eliminar($idMedico, $idEspecialidad) {
        $stmt = $this->db->prepare(
            "DELETE FROM medico_especialidad
              WHERE id_medico = :med AND id_especialidad = :esp"
        );
        return $stmt->execute([
            ':med' => (int)$idMedico,
            ':esp' => (int)$idEspecialidad,
        ]);
    }
}
