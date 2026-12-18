<?php
require_once __DIR__ . '/../../config/Database.php';


class DiaBloqueado {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /**
     * ¿Está bloqueado ese médico (o toda la clínica si id_medico es NULL)
     * en esa fecha y rango horario?
     */
    public function estaBloqueado($idMedico, $fecha, $horaInicio, $horaFin) {
        $stmt = $this->db->prepare(
            "SELECT 1
               FROM dia_bloqueado b
              WHERE CAST(:fecha AS DATE) BETWEEN b.fecha_bloqueo
                                             AND COALESCE(b.fecha_fin, b.fecha_bloqueo)
                AND (b.id_medico IS NULL OR b.id_medico = :med)
                AND (b.todo_dia
                     OR (CAST(:ini AS TIME) < b.hora_fin
                         AND CAST(:fin AS TIME) > b.hora_inicio))
              LIMIT 1"
        );
        $stmt->execute([
            ':fecha' => $fecha,
            ':med'   => (int)$idMedico,
            ':ini'   => $horaInicio,
            ':fin'   => $horaFin,
        ]);
        return (bool)$stmt->fetchColumn();
    }
}
