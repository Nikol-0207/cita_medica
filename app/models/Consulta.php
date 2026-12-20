<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `consulta`: datos clínicos registrados por el médico
 * al atender una cita.
 */
class Consulta {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /** Registra la consulta de una cita y devuelve su id. */
    public function crear(array $d) {
        $stmt = $this->db->prepare(
            "INSERT INTO consulta
                    (id_cita, sintomas, peso_kg, talla_cm, presion_arterial,
                     temperatura, diagnostico, tratamiento, indicaciones,
                     observaciones, proxima_cita)
             VALUES (:cita, :sintomas, :peso, :talla, :presion,
                     :temperatura, :diagnostico, :tratamiento, :indicaciones,
                     :observaciones, :proxima)
             RETURNING id_consulta"
        );
        $stmt->execute([
            ':cita'          => (int)$d['id_cita'],
            ':sintomas'      => $d['sintomas'],
            ':peso'          => $d['peso_kg'],
            ':talla'         => $d['talla_cm'],
            ':presion'       => $d['presion_arterial'],
            ':temperatura'   => $d['temperatura'],
            ':diagnostico'   => $d['diagnostico'],
            ':tratamiento'   => $d['tratamiento'],
            ':indicaciones'  => $d['indicaciones'],
            ':observaciones' => $d['observaciones'],
            ':proxima'       => $d['proxima_cita'],
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function obtenerPorCita($idCita) {
        $stmt = $this->db->prepare(
            "SELECT id_consulta, id_cita, sintomas, peso_kg, talla_cm,
                    presion_arterial, temperatura, diagnostico, tratamiento,
                    indicaciones, observaciones, proxima_cita, fecha_registro
               FROM consulta
              WHERE id_cita = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idCita]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /**
     * Consultas registradas para una lista de citas, indexadas por id_cita.
     * Si una cita tuviera más de una consulta se conserva la más reciente.
     */
    public function listarPorCitas(array $idsCitas) {
        $ids = [];
        foreach ($idsCitas as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }
        if (!$ids) {
            return [];
        }

        $ids = array_values($ids);
        $marcadores = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare(
            "SELECT id_consulta, id_cita, sintomas, peso_kg, talla_cm,
                    presion_arterial, temperatura, diagnostico, tratamiento,
                    indicaciones, observaciones, proxima_cita, fecha_registro
               FROM consulta
              WHERE id_cita IN ($marcadores)
              ORDER BY id_consulta DESC"
        );
        $stmt->execute($ids);

        $porCita = [];
        foreach ($stmt->fetchAll() as $fila) {
            $idCita = (int)$fila['id_cita'];
            if (!isset($porCita[$idCita])) {
                $porCita[$idCita] = $fila;
            }
        }
        return $porCita;
    }

    public function existePorCita($idCita) {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM consulta WHERE id_cita = :id LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idCita]);
        return (bool)$stmt->fetchColumn();
    }
}
