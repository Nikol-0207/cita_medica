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

    /**
     * Bloqueos que afectan a un médico (propios o globales de la clínica).
     * Si se indica un rango de fechas, devuelve solo los que se cruzan con él.
     */
    public function listarRelevantes($idMedico = 0, $fechaInicio = null, $fechaFin = null) {
        $where  = [];
        $params = [];

        if ((int)$idMedico > 0) {
            $where[] = "(id_medico = :med OR id_medico IS NULL)";
            $params[':med'] = (int)$idMedico;
        } else {
            $where[] = "id_medico IS NULL";
        }
        if ($fechaInicio !== null && $fechaFin !== null) {
            $where[] = "fecha_bloqueo <= CAST(:rango_fin AS DATE)";
            $where[] = "COALESCE(fecha_fin, fecha_bloqueo) >= CAST(:rango_ini AS DATE)";
            $params[':rango_ini'] = $fechaInicio;
            $params[':rango_fin'] = $fechaFin;
        }

        $sql = "SELECT id_dia_bloqueado, id_medico, fecha_bloqueo, fecha_fin,
                       todo_dia, hora_inicio, hora_fin, tipo, motivo,
                       id_cuenta_registro
                  FROM dia_bloqueado
                 WHERE " . implode(' AND ', $where) . "
                 ORDER BY fecha_bloqueo ASC, id_dia_bloqueado ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** ¿Ya existe exactamente el mismo bloqueo (médico, fechas, horas y tipo)? */
    public function existeBloqueoIgual($idMedico, $fechaInicio, $fechaFin, $todoDia, $horaInicio, $horaFin) {
        $stmt = $this->db->prepare(
            "SELECT 1
               FROM dia_bloqueado
              WHERE id_medico IS NOT DISTINCT FROM CAST(:med AS INTEGER)
                AND fecha_bloqueo = CAST(:ini AS DATE)
                AND COALESCE(fecha_fin, fecha_bloqueo) = CAST(:fin AS DATE)
                AND todo_dia = CAST(:todo AS BOOLEAN)
                AND (todo_dia
                     OR (hora_inicio = CAST(:hora_ini AS TIME)
                         AND hora_fin = CAST(:hora_fin AS TIME)))
              LIMIT 1"
        );
        $stmt->execute([
            ':med'      => $idMedico !== null ? (int)$idMedico : null,
            ':ini'      => $fechaInicio,
            ':fin'      => $fechaFin !== null ? $fechaFin : $fechaInicio,
            ':todo'     => !empty($todoDia) ? 'true' : 'false',
            ':hora_ini' => $horaInicio,
            ':hora_fin' => $horaFin,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    /** Registra un bloqueo y devuelve su id. */
    public function crear(array $d) {
        $stmt = $this->db->prepare(
            "INSERT INTO dia_bloqueado
                    (id_medico, fecha_bloqueo, fecha_fin, todo_dia,
                     hora_inicio, hora_fin, tipo, motivo, id_cuenta_registro)
             VALUES (:med, CAST(:fecha AS DATE), CAST(:fecha_fin AS DATE),
                     CAST(:todo AS BOOLEAN), CAST(:hora_inicio AS TIME),
                     CAST(:hora_fin AS TIME), :tipo, :motivo, :cuenta)
             RETURNING id_dia_bloqueado"
        );
        $stmt->execute([
            ':med'          => $d['id_medico'] !== null ? (int)$d['id_medico'] : null,
            ':fecha'        => $d['fecha_bloqueo'],
            ':fecha_fin'    => $d['fecha_fin'] ?? null,
            ':todo'         => !empty($d['todo_dia']) ? 'true' : 'false',
            ':hora_inicio'  => $d['hora_inicio'] ?? null,
            ':hora_fin'     => $d['hora_fin'] ?? null,
            ':tipo'         => $d['tipo'] ?? 'Ausencia',
            ':motivo'       => $d['motivo'] ?? null,
            ':cuenta'       => !empty($d['id_cuenta_registro'])
                ? (int)$d['id_cuenta_registro']
                : null,
        ]);
        return (int)$stmt->fetchColumn();
    }
}
