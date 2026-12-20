<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `historial_cita`: registra los cambios de estado,
 * fecha y hora que los triggers guardan cada vez que se modifica una cita.
 */
class Historial_de_cita {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /** Cambios registrados para una cita, del más antiguo al más reciente. */
    public function listarPorCita($idCita) {
        $stmt = $this->db->prepare(
            "SELECT id_historial, id_cita, id_cuenta_usuario,
                    estado_anterior, estado_nuevo,
                    fecha_anterior, hora_inicio_anterior, hora_fin_anterior,
                    motivo, fecha_cambio
               FROM historial_cita
              WHERE id_cita = :id
              ORDER BY fecha_cambio ASC, id_historial ASC"
        );
        $stmt->execute([':id' => (int)$idCita]);
        return $stmt->fetchAll();
    }

    /**
     * Cambios de varias citas agrupados por id_cita:
     *   [id_cita => [fila, fila, ...]]
     */
    public function listarPorCitas(array $idsCitas) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsCitas))));
        if (!$ids) {
            return [];
        }

        $placeholders = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $ph = ':id' . $i;
            $placeholders[] = $ph;
            $params[$ph] = $id;
        }

        $sql = "SELECT id_historial, id_cita, id_cuenta_usuario,
                       estado_anterior, estado_nuevo,
                       fecha_anterior, hora_inicio_anterior, hora_fin_anterior,
                       motivo, fecha_cambio
                  FROM historial_cita
                 WHERE id_cita IN (" . implode(', ', $placeholders) . ")
                 ORDER BY id_cita ASC, fecha_cambio ASC, id_historial ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $agrupado = [];
        foreach ($stmt->fetchAll() as $fila) {
            $agrupado[(int)$fila['id_cita']][] = $fila;
        }
        return $agrupado;
    }
}
