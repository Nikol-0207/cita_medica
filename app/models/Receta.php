<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `receta`: prescripciones médicas registradas para una
 * consulta (medicamentos e indicaciones generales).
 */
class Receta {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /** Registra la receta de una consulta y devuelve su id. */
    public function crear(array $d) {
        $stmt = $this->db->prepare(
            "INSERT INTO receta
                    (id_consulta, id_cita, medicamentos, indicaciones)
             VALUES (:consulta, :cita, :medicamentos, :indicaciones)
             RETURNING id_receta"
        );
        $stmt->execute([
            ':consulta'      => isset($d['id_consulta']) ? (int)$d['id_consulta'] : null,
            ':cita'          => isset($d['id_cita']) ? (int)$d['id_cita'] : null,
            ':medicamentos'  => $d['medicamentos'] ?? null,
            ':indicaciones'  => $d['indicaciones'] ?? null,
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function obtenerPorConsulta($idConsulta) {
        $stmt = $this->db->prepare(
            "SELECT id_receta, id_consulta, id_cita, medicamentos, indicaciones,
                    fecha_registro
               FROM receta
              WHERE id_consulta = :id
              ORDER BY id_receta DESC
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idConsulta]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorCita($idCita) {
        $stmt = $this->db->prepare(
            "SELECT id_receta, id_consulta, id_cita, medicamentos, indicaciones,
                    fecha_registro
               FROM receta
              WHERE id_cita = :id
              ORDER BY id_receta DESC
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idCita]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }
}
