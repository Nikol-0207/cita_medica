<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `contacto_emergencia`.
 */
class ContactoEmergencia {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function listarPorPaciente($idPaciente) {
        $stmt = $this->db->prepare(
            "SELECT id_contacto, id_paciente, nombre, parentesco, telefono
               FROM contacto_emergencia
              WHERE id_paciente = :id
              ORDER BY id_contacto"
        );
        $stmt->execute([':id' => (int)$idPaciente]);
        return $stmt->fetchAll();
    }

    public function crear($idPaciente, $nombre, $parentesco, $telefono) {
        $stmt = $this->db->prepare(
            "INSERT INTO contacto_emergencia (id_paciente, nombre, parentesco, telefono)
             VALUES (:id, :nombre, :parentesco, :telefono)
             RETURNING id_contacto"
        );
        $stmt->execute([
            ':id'         => (int)$idPaciente,
            ':nombre'     => $nombre,
            ':parentesco' => $parentesco,
            ':telefono'   => $telefono,
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function eliminarPorPaciente($idPaciente) {
        $stmt = $this->db->prepare(
            "DELETE FROM contacto_emergencia WHERE id_paciente = :id"
        );
        return $stmt->execute([':id' => (int)$idPaciente]);
    }

    /** Reemplaza los contactos del paciente por los indicados. */
    public function reemplazar($idPaciente, array $contactos) {
        $this->eliminarPorPaciente($idPaciente);
        foreach ($contactos as $c) {
            $this->crear(
                $idPaciente,
                $c['nombre'],
                $c['parentesco'] ?? null,
                $c['telefono']
            );
        }
    }
}
