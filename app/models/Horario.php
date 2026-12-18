<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `horario_atencion`.
 * Incluye utilidades estáticas para días/horas y la grilla semanal.
 */
class Horario {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function obtenerPorId($id) {
        $stmt = $this->db->prepare(
            "SELECT id_horario, id_medico_especialidad, dia_semana,
                    hora_inicio, hora_fin, duracion_cita, cantidad_fichas,
                    estado, fecha_inicio, fecha_fin
               FROM horario_atencion
              WHERE id_horario = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function listarTodos() {
        return $this->db->query(
            "SELECT id_horario, id_medico_especialidad, dia_semana,
                    hora_inicio, hora_fin, duracion_cita, cantidad_fichas,
                    estado, fecha_inicio, fecha_fin
               FROM horario_atencion
              ORDER BY dia_semana, hora_inicio, id_horario"
        )->fetchAll();
    }

    public function listarPorIdsMedicoEspecialidad(array $idsMedicoEspecialidad, array $filtros = []) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsMedicoEspecialidad))));
        if (!$ids) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $ph = ':me' . $i;
            $placeholders[] = $ph;
            $params[$ph] = $id;
        }
        $sql = "SELECT id_horario, id_medico_especialidad, dia_semana,
                       hora_inicio, hora_fin, duracion_cita, cantidad_fichas,
                       estado, fecha_inicio, fecha_fin
                  FROM horario_atencion
                 WHERE id_medico_especialidad IN (" . implode(', ', $placeholders) . ")";
        if (!empty($filtros['estado']) && in_array($filtros['estado'], ['Activo', 'Inactivo'], true)) {
            $sql .= " AND estado = :estado";
            $params[':estado'] = $filtros['estado'];
        }
        if (!empty($filtros['vigente'])) {
            $sql .= " AND (fecha_fin IS NULL OR fecha_fin >= CURRENT_DATE)";
        }
        $sql .= " ORDER BY dia_semana, hora_inicio, id_horario";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function crear(array $d) {
        $stmt = $this->db->prepare(
            "INSERT INTO horario_atencion
                    (id_medico_especialidad, dia_semana, hora_inicio, hora_fin,
                     duracion_cita, cantidad_fichas, estado, fecha_inicio, fecha_fin)
             VALUES (:me, :dia, :ini, :fin, :dur, :fichas, 'Activo', CURRENT_DATE, :fecha_fin)
             RETURNING id_horario"
        );
        $stmt->execute([
            ':me'        => (int)$d['id_medico_especialidad'],
            ':dia'       => (int)$d['dia_semana'],
            ':ini'       => $d['hora_inicio'],
            ':fin'       => $d['hora_fin'],
            ':dur'       => (int)$d['duracion_cita'],
            ':fichas'    => (int)$d['cantidad_fichas'],
            ':fecha_fin' => $d['fecha_fin'] ?? null,
        ]);
        return (int)$stmt->fetchColumn();
    }

    /** ¿Alguno de esos medico_especialidad tiene horario activo solapado ese día? */
    public function existeActivoEnRangoPorIds(array $idsMedicoEspecialidad, $diaNum, $horaInicio, $horaFin) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsMedicoEspecialidad))));
        if (!$ids) {
            return false;
        }
        $placeholders = [];
        $params = [
            ':dia' => (int)$diaNum,
            ':fin' => $horaFin,
            ':ini' => $horaInicio,
        ];
        foreach ($ids as $i => $id) {
            $ph = ':me' . $i;
            $placeholders[] = $ph;
            $params[$ph] = $id;
        }
        $sql = "SELECT 1
                  FROM horario_atencion
                 WHERE id_medico_especialidad IN (" . implode(', ', $placeholders) . ")
                   AND dia_semana = :dia
                   AND estado = 'Activo'
                   AND hora_inicio < :fin
                   AND hora_fin > :ini
                 LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (bool)$stmt->fetchColumn();
    }

    public function existePorMedicoEspecialidad($idMedicoEspecialidad) {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM horario_atencion
              WHERE id_medico_especialidad = :me
              LIMIT 1"
        );
        $stmt->execute([':me' => (int)$idMedicoEspecialidad]);
        return (bool)$stmt->fetchColumn();
    }

    public function contarActivos() {
        return (int)$this->db->query(
            "SELECT COUNT(*) FROM horario_atencion WHERE estado = 'Activo'"
        )->fetchColumn();
    }

    /** Días válidos (nombres; la BD guarda el número ISO 1..7). */
    public static function dias() {
        return ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
    }

    /**
     * Nombre del día -> número ISO (1 = lunes ... 7 = domingo).
     * Acepta también el número ya convertido (string o int).
     * Devuelve 0 si no reconoce el valor.
     */
    public static function diaANumero($dia) {
        if (is_int($dia) || (is_string($dia) && ctype_digit($dia))) {
            $n = (int)$dia;
            return ($n >= 1 && $n <= 7) ? $n : 0;
        }
        $n = array_search(trim((string)$dia), self::dias(), true);
        return $n === false ? 0 : $n + 1;
    }

    /** Número ISO -> nombre del día (para mostrar en vistas). */
    public static function diaANombre($numero) {
        $n = (int)$numero;
        return ($n >= 1 && $n <= 7) ? self::dias()[$n - 1] : '';
    }

    /**
     * ¿Está vigente hoy el horario?
     * fecha_fin NULL = sin vencimiento → siempre vigente.
     */
    public static function vigente($fechaFin) {
        return $fechaFin === null || $fechaFin >= date('Y-m-d');
    }

    /**
     * Convierte los horarios en una grilla semanal:
     *   filas      = tramos de una hora (08:00 - 09:00, ...)
     *   dias       = Lunes ... Domingo
     *   celdas     = [indiceDia][indiceFila] => items (doctor, especialidad, rango)
     *   reservadas = [indiceDia][indiceFila] => citas que ocupan esa hora
     * Si un horario abarca 08:00-10:00, ocupa las filas 08:00-09:00 y 09:00-10:00.
     *
     * Las citas son opcionales y ya deben traer dia_semana (nombre), hora_inicio,
     * hora_fin y los datos que se quieran mostrar. Así la agenda de un médico
     * reutiliza la misma grilla del dashboard y colorea distinto lo reservado.
     */
    public static function armarCalendario(array $horarios, array $citas = []) {
        $dias  = self::dias();
        $vacio = ['filas' => [], 'dias' => $dias, 'celdas' => [], 'reservadas' => [], 'doctores' => []];
        if (!$horarios && !$citas) {
            return $vacio;
        }

        $min = 24 * 60;
        $max = 0;
        foreach ($horarios as $h) {
            $min = min($min, self::aMinutos($h['hora_inicio']));
            $max = max($max, self::aMinutos($h['hora_fin']));
        }
        foreach ($citas as $c) {
            $min = min($min, self::aMinutos($c['hora_inicio']));
            $max = max($max, self::aMinutos($c['hora_fin']));
        }

        $ini = intdiv($min, 60) * 60;
        $fin = (intdiv($max, 60) + ($max % 60 > 0 ? 1 : 0)) * 60;

        $filas = [];
        for ($t = $ini; $t < $fin && $t < 24 * 60; $t += 60) {
            $filas[] = [
                'ini'      => $t,
                'fin'      => min($t + 60, 24 * 60),
                'etiqueta' => self::aHora($t) . ' - ' . self::aHora(min($t + 60, 24 * 60)),
            ];
        }

        $celdas   = [];
        $doctores = [];
        $paleta   = ['#0D9488', '#2563EB', '#DB2777', '#D97706', '#7C3AED', '#059669', '#DC2626', '#0891B2'];
        $orden    = 0;

        foreach ($horarios as $h) {
            $d = array_search($h['dia_semana'], $dias, true);
            if ($d === false) {
                continue;
            }

            $idMed = (int)$h['id_medico'];
            if (!isset($doctores[$idMed])) {
                $doctores[$idMed] = [
                    'nombre'        => 'Dr(a). ' . $h['nombres'] . ' ' . $h['apellidos'],
                    'color'         => $paleta[$orden % count($paleta)],
                    'especialidades' => [],
                ];
                $orden++;
            }
            $doctores[$idMed]['especialidades'][$h['especialidad']] = $h['especialidad'];

            $hi = self::aMinutos($h['hora_inicio']);
            $hf = self::aMinutos($h['hora_fin']);

            foreach ($filas as $i => $f) {
                if ($hi < $f['fin'] && $hf > $f['ini']) {
                    $celdas[$d][$i][] = [
                        'id_medico'     => $idMed,
                        'nombre'        => 'Dr(a). ' . $h['nombres'] . ' ' . $h['apellidos'],
                        'especialidad'  => $h['especialidad'],
                        'color'         => $doctores[$idMed]['color'],
                        'inicio'        => substr($h['hora_inicio'], 0, 5),
                        'fin'           => substr($h['hora_fin'], 0, 5),
                        'duracion'      => (int)$h['duracion_cita'],
                        'fichas'        => (int)$h['cantidad_fichas'],
                    ];
                }
            }
        }

        $reservadas = [];
        foreach ($citas as $c) {
            $d = array_search($c['dia_semana'], $dias, true);
            if ($d === false) {
                continue;
            }

            $hi = self::aMinutos($c['hora_inicio']);
            $hf = self::aMinutos($c['hora_fin']);

            foreach ($filas as $i => $f) {
                if ($hi < $f['fin'] && $hf > $f['ini']) {
                    $reservadas[$d][$i][] = $c;
                }
            }
        }

        uasort($doctores, fn($a, $b) => strcasecmp($a['nombre'], $b['nombre']));

        return [
            'filas'      => $filas,
            'dias'       => $dias,
            'celdas'     => $celdas,
            'reservadas' => $reservadas,
            'doctores'   => $doctores,
        ];
    }

    /** '08:30:00' -> 510 */
    private static function aMinutos($hora) {
        return (int)substr($hora, 0, 2) * 60 + (int)substr($hora, 3, 2);
    }

    /** 510 -> '08:30' */
    private static function aHora($minutos) {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }
}
