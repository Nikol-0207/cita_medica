<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/DiaBloqueado.php';
require_once __DIR__ . '/../models/Horario.php';
require_once __DIR__ . '/HorarioService.php';

/**
 * Módulo "Bloqueo de Agenda":
 *  - Calendario mensual con el día de hoy y los feriados.
 *  - Horarios disponibles (activos y vigentes) de cada médico.
 *  - Registro de días bloqueados en `dia_bloqueado` para un horario.
 *  - Bloqueos generales para todos los médicos o para médicos seleccionados.
 */
class BloqueoAgendaService {
    private $db;
    private $diaBloqueadoModel;
    private $horarioService;

    public function __construct() {
        $this->db                = Database::getConnection();
        $this->diaBloqueadoModel = new DiaBloqueado();
        $this->horarioService    = new HorarioService();
    }

    /** Médicos activos para el selector "Agenda de Médico". */
    public function medicos() {
        return $this->horarioService->medicosActivos();
    }

    /**
     * Horarios disponibles del médico: activos, vigentes (sin vencimientos
     * pasados), con médico y especialidad activos.
     */
    public function horariosDisponibles($idMedico) {
        $idMedico = (int)$idMedico;
        if ($idMedico <= 0) {
            return [];
        }

        $filas = [];
        foreach ($this->horarioService->activosParaCita() as $h) {
            if ((int)$h['id_medico'] !== $idMedico) {
                continue;
            }

            $hi = substr((string)$h['hora_inicio'], 0, 5);
            $hf = substr((string)$h['hora_fin'], 0, 5);
            $fi = !empty($h['fecha_inicio']) ? $h['fecha_inicio'] : date('Y-m-d');
            $ff = !empty($h['fecha_fin']) ? $h['fecha_fin'] : null;

            $h['hora_inicio_corta'] = $hi;
            $h['hora_fin_corta']    = $hf;
            $h['dia_semana_num']    = Horario::diaANumero($h['dia_semana']);
            $h['etiqueta_horario']  = mb_strtolower($h['dia_semana'])
                . ' ' . $hi . ' hasta ' . $hf;
            $h['fecha_inicio']      = $fi;
            $h['fecha_fin']         = $ff;
            $h['rango_fechas']      = 'Desde ' . date('d/m/Y', strtotime($fi))
                . ($ff !== null
                    ? ' hasta ' . date('d/m/Y', strtotime($ff))
                    : ' (sin vencimiento)');
            $h['estado_visible']    = 'Disponible';
            $filas[] = $h;
        }
        return $filas;
    }

    /** Feriados nacionales de Bolivia para el año indicado: [Y-m-d => nombre]. */
    public static function feriados($anio) {
        $anio = (int)$anio;
        $pascua = self::domingoPascua($anio);
        $base   = new DateTime($pascua);

        $fechas = [
            sprintf('%04d-01-01', $anio) => 'Año Nuevo',
            sprintf('%04d-01-22', $anio) => 'Día del Estado Plurinacional de Bolivia',
            (clone $base)->modify('-48 days')->format('Y-m-d') => 'Lunes de Carnaval',
            (clone $base)->modify('-47 days')->format('Y-m-d') => 'Martes de Carnaval',
            (clone $base)->modify('-2 days')->format('Y-m-d')  => 'Viernes Santo',
            sprintf('%04d-05-01', $anio) => 'Día del Trabajo',
            (clone $base)->modify('+60 days')->format('Y-m-d') => 'Corpus Christi',
            sprintf('%04d-06-21', $anio) => 'Año Nuevo Andino Amazónico y del Chaco',
            sprintf('%04d-08-06', $anio) => 'Día de la Independencia de Bolivia',
            sprintf('%04d-11-02', $anio) => 'Todos Santos',
            sprintf('%04d-12-25', $anio) => 'Navidad',
        ];
        ksort($fechas);
        return $fechas;
    }

    /** Domino de Pascua (algoritmo gregoriano anónimo), en formato Y-m-d. */
    private static function domingoPascua($anio) {
        $y = (int)$anio;
        $a = $y % 19;
        $b = intdiv($y, 100);
        $c = $y % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $mes = intdiv($h + $l - 7 * $m + 114, 31);
        $dia = (($h + $l - 7 * $m + 114) % 31) + 1;
        return sprintf('%04d-%02d-%02d', $y, $mes, $dia);
    }

    /** Feriados que caen en un mes concreto: [Y-m-d => nombre]. */
    public static function feriadosDelMes($anio, $mes) {
        $prefijo = sprintf('%04d-%02d-', (int)$anio, (int)$mes);
        $resultado = [];
        foreach (self::feriados($anio) as $fecha => $nombre) {
            if (strpos($fecha, $prefijo) === 0) {
                $resultado[$fecha] = $nombre;
            }
        }
        return $resultado;
    }

    /**
     * Calendario del mes con el día de hoy, feriados y bloqueos del médico
     * seleccionado (o bloqueos globales si no hay médico seleccionado).
     */
    public function calendarioMes($anio, $mes, $idMedico = 0) {
        $anio = (int)$anio;
        $mes  = max(1, min(12, (int)$mes));
        $inicioMes = sprintf('%04d-%02d-01', $anio, $mes);
        $diasEnMes = (int)date('t', strtotime($inicioMes));
        $primerDow = (int)date('N', strtotime($inicioMes));
        $finMes    = sprintf('%04d-%02d-%02d', $anio, $mes, $diasEnMes);
        $hoy       = date('Y-m-d');

        $feriadosMes = self::feriadosDelMes($anio, $mes);
        $bloqueos    = $this->diaBloqueadoModel->listarRelevantes($idMedico, $inicioMes, $finMes);

        $celdas = [];
        for ($i = 1; $i < $primerDow; $i++) {
            $celdas[] = null;
        }
        for ($d = 1; $d <= $diasEnMes; $d++) {
            $fecha = sprintf('%04d-%02d-%02d', $anio, $mes, $d);
            $motivoBloqueo = null;
            $bloqueoGlobal = false;

            foreach ($bloqueos as $b) {
                $desde = substr((string)$b['fecha_bloqueo'], 0, 10);
                $hasta = !empty($b['fecha_fin'])
                    ? substr((string)$b['fecha_fin'], 0, 10)
                    : $desde;
                if ($fecha >= $desde && $fecha <= $hasta) {
                    $esGlobal = $b['id_medico'] === null;
                    $motivo   = trim((string)($b['motivo'] ?? ''));
                    if ($motivo === '') {
                        $motivo = (string)($b['tipo'] ?? 'Bloqueado');
                    }

                    // Los bloqueos de todos los médicos tienen prioridad y se
                    // muestran como los feriados, con su motivo.
                    if ($motivoBloqueo === null || $esGlobal) {
                        $motivoBloqueo = $motivo;
                        $bloqueoGlobal = $esGlobal;
                    }
                    if ($esGlobal) {
                        break;
                    }
                }
            }

            $celdas[] = [
                'dia'            => $d,
                'fecha'          => $fecha,
                'hoy'            => $fecha === $hoy,
                'feriado'        => isset($feriadosMes[$fecha]),
                'feriado_nombre' => $feriadosMes[$fecha] ?? null,
                'bloqueado'      => $motivoBloqueo !== null,
                'bloqueo_global' => $bloqueoGlobal,
                'bloqueo_motivo' => $motivoBloqueo,
                'finde'          => in_array((int)date('N', strtotime($fecha)), [6, 7], true),
            ];
        }
        while (count($celdas) % 7 !== 0) {
            $celdas[] = null;
        }

        return [
            'anio'     => $anio,
            'mes'      => $mes,
            'inicio'   => $inicioMes,
            'fin'      => $finMes,
            'feriados' => $feriadosMes,
            'celdas'   => $celdas,
        ];
    }

    /** Bloqueos relevantes del médico (incluye globales) listos para el JS del modal. */
    public function bloqueosParaJs($idMedico = 0) {
        $filas = [];
        foreach ($this->diaBloqueadoModel->listarRelevantes((int)$idMedico) as $b) {
            $filas[] = [
                'id_medico'   => $b['id_medico'] !== null ? (int)$b['id_medico'] : null,
                'desde'       => substr((string)$b['fecha_bloqueo'], 0, 10),
                'hasta'       => !empty($b['fecha_fin'])
                    ? substr((string)$b['fecha_fin'], 0, 10)
                    : substr((string)$b['fecha_bloqueo'], 0, 10),
                'todo_dia'    => (bool)$b['todo_dia'],
                'hora_inicio' => !empty($b['hora_inicio'])
                    ? substr((string)$b['hora_inicio'], 0, 5)
                    : null,
                'hora_fin'    => !empty($b['hora_fin'])
                    ? substr((string)$b['hora_fin'], 0, 5)
                    : null,
                'motivo'      => trim((string)($b['motivo'] ?? '')) ?: (string)($b['tipo'] ?? 'Ausencia'),
            ];
        }
        return $filas;
    }

    /**
     * Guarda el bloqueo de un horario.
     * El formulario envía fechas individuales (`fechas[]`) o la casilla
     * `bloquear_todos` para bloquear todo el rango disponible del horario.
     *
     * En ambos casos el bloqueo guarda la hora de inicio y fin del horario y
     * `todo_dia = false`, porque solo afecta a ese horario. Cuando se bloquean
     * todos los días se registra un único rango: desde la primera hasta la
     * última fecha disponible del horario.
     *
     * Devuelve ['error' => ...] o ['insertados', 'omitidos', 'canceladas', 'todos'].
     */
    public function guardarBloqueos($idMedico, $idHorario, array $fechas, $bloquearTodos, $idCuenta, $motivo = '') {
        $idMedico  = (int)$idMedico;
        $idHorario = (int)$idHorario;

        $horario = $idHorario > 0 ? $this->horarioService->porId($idHorario) : null;
        if (!$horario) {
            return ['error' => 'El horario seleccionado no existe o no está disponible.'];
        }
        if ((int)$horario['id_medico'] !== $idMedico) {
            return ['error' => 'El horario no pertenece al médico seleccionado.'];
        }
        if (!Horario::vigente($horario['fecha_fin'] ?? null)) {
            return ['error' => 'El horario ya venció y no se puede bloquear.'];
        }

        $diaNum = Horario::diaANumero($horario['dia_semana']);
        if ($diaNum <= 0) {
            return ['error' => 'El horario no tiene un día de atención válido.'];
        }

        $hoy         = date('Y-m-d');
        $fechaInicio = !empty($horario['fecha_inicio']) ? $horario['fecha_inicio'] : $hoy;
        $fechaMin    = max($hoy, $fechaInicio);
        $fechaMax    = !empty($horario['fecha_fin']) ? $horario['fecha_fin'] : null;

        if ($fechaMax !== null && $fechaMin > $fechaMax) {
            return ['error' => 'El horario ya no tiene fechas disponibles para bloquear.'];
        }

        $horaInicio = $horario['hora_inicio'];
        $horaFin    = $horario['hora_fin'];
        $hiCorta    = substr((string)$horaInicio, 0, 5);
        $hfCorta    = substr((string)$horaFin, 0, 5);

        $motivo = trim((string)$motivo);
        if ($motivo === '') {
            $motivo = 'Bloqueo de agenda (' . mb_strtolower($horario['dia_semana'])
                . ' ' . $hiCorta . ' hasta ' . $hfCorta . ')';
        }
        $motivo   = mb_substr($motivo, 0, 200);
        $idCuenta = (int)$idCuenta;

        $omitidos = 0;

        if ($bloquearTodos) {
            // Primera fecha del horario dentro de su vigencia.
            $fechaInicioRango = null;
            for ($i = 0; $i < 7; $i++) {
                $fecha = date('Y-m-d', strtotime($fechaMin . ' +' . $i . ' days'));
                if ((int)date('N', strtotime($fecha)) === $diaNum) {
                    $fechaInicioRango = $fecha;
                    break;
                }
            }
            if ($fechaInicioRango === null) {
                return ['error' => 'El horario no tiene fechas disponibles para bloquear.'];
            }

            // Última fecha del horario dentro de su vigencia.
            if ($fechaMax === null) {
                $fechaFinRango = '9999-12-31';
            } else {
                $fechaFinRango = null;
                for ($i = 0; $i < 7; $i++) {
                    $fecha = date('Y-m-d', strtotime($fechaMax . ' -' . $i . ' days'));
                    if ((int)date('N', strtotime($fecha)) === $diaNum) {
                        $fechaFinRango = $fecha;
                        break;
                    }
                }
                if ($fechaFinRango === null || $fechaFinRango < $fechaInicioRango) {
                    return ['error' => 'El horario no tiene fechas disponibles para bloquear.'];
                }
            }

            if ($this->diaBloqueadoModel->existeBloqueoIgual(
                $idMedico,
                $fechaInicioRango,
                $fechaFinRango,
                false,
                $horaInicio,
                $horaFin
            )) {
                return [
                    'insertados' => 0,
                    'omitidos'   => 1,
                    'canceladas' => 0,
                    'todos'      => true,
                ];
            }

            try {
                $this->db->beginTransaction();
                $idBloqueo = $this->diaBloqueadoModel->crear([
                    'id_medico'          => $idMedico,
                    'fecha_bloqueo'      => $fechaInicioRango,
                    'fecha_fin'          => $fechaFinRango,
                    'todo_dia'           => false,
                    'hora_inicio'        => $horaInicio,
                    'hora_fin'           => $horaFin,
                    'tipo'               => 'Vacaciones',
                    'motivo'             => $motivo,
                    'id_cuenta_registro' => $idCuenta,
                ]);
                $canceladas = $this->cancelarCitasPorBloqueo($idBloqueo);
                $this->db->commit();
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $e;
            }

            return [
                'insertados' => 1,
                'omitidos'   => 0,
                'canceladas' => $canceladas,
                'todos'      => true,
            ];
        }

        $limpias = [];
        foreach ($fechas as $valor) {
            if (!is_string($valor) && !is_numeric($valor)) {
                return ['error' => 'Hay fechas con un formato inválido.'];
            }
            $fecha = trim((string)$valor);
            if ($fecha === '') {
                continue;
            }
            $d = DateTime::createFromFormat('Y-m-d', $fecha);
            if (!$d || $d->format('Y-m-d') !== $fecha) {
                return ['error' => 'Hay fechas con un formato inválido.'];
            }
            if ((int)$d->format('N') !== $diaNum) {
                return ['error' => 'Las fechas seleccionadas deben corresponder al día del horario.'];
            }
            if ($fecha < $fechaMin || ($fechaMax !== null && $fecha > $fechaMax)) {
                return ['error' => 'Las fechas seleccionadas deben estar dentro de la vigencia del horario.'];
            }
            $limpias[$fecha] = true;
        }
        if (!$limpias) {
            return ['error' => 'Seleccione al menos un día para bloquear.'];
        }
        if (count($limpias) > 500) {
            return ['error' => 'Seleccione como máximo 500 días por bloqueo.'];
        }
        ksort($limpias);

        $aInsertar = [];
        foreach (array_keys($limpias) as $fecha) {
            if ($this->diaBloqueadoModel->estaBloqueado($idMedico, $fecha, $horaInicio, $horaFin)) {
                $omitidos++;
            } else {
                $aInsertar[] = $fecha;
            }
        }

        $insertados = 0;
        $canceladas = 0;
        if ($aInsertar) {
            try {
                $this->db->beginTransaction();
                foreach ($aInsertar as $fecha) {
                    $idBloqueo = $this->diaBloqueadoModel->crear([
                        'id_medico'          => $idMedico,
                        'fecha_bloqueo'      => $fecha,
                        'fecha_fin'          => $fecha,
                        'todo_dia'           => false,
                        'hora_inicio'        => $horaInicio,
                        'hora_fin'           => $horaFin,
                        'tipo'               => 'Ausencia',
                        'motivo'             => $motivo,
                        'id_cuenta_registro' => $idCuenta,
                    ]);
                    $insertados++;
                    $canceladas += $this->cancelarCitasPorBloqueo($idBloqueo);
                }
                $this->db->commit();
            } catch (Throwable $e) {
                if ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
                throw $e;
            }
        }

        return [
            'insertados' => $insertados,
            'omitidos'   => $omitidos,
            'canceladas' => $canceladas,
            'todos'      => false,
        ];
    }

    /**
     * Bloqueo general creado desde el botón «Bloqueo +».
     * Si `$todosMedicos` es true se registra un bloqueo global (id_medico
     * NULL); en caso contrario se registra un bloqueo por cada médico
     * seleccionado. El motivo es obligatorio y se muestra en el calendario.
     */
    public function guardarBloqueoGeneral(
        $todosMedicos,
        array $idsMedicos,
        $fechaDesde,
        $fechaHasta,
        $todoDia,
        $horaInicio,
        $horaFin,
        $motivo,
        $idCuenta
    ) {
        $desde = trim((string)$fechaDesde);
        $hasta = trim((string)$fechaHasta);

        $dDesde = DateTime::createFromFormat('Y-m-d', $desde);
        if (!$dDesde || $dDesde->format('Y-m-d') !== $desde) {
            return ['error' => 'La fecha de inicio del bloqueo no es válida.'];
        }
        $dHasta = DateTime::createFromFormat('Y-m-d', $hasta);
        if (!$dHasta || $dHasta->format('Y-m-d') !== $hasta) {
            return ['error' => 'La fecha de fin del bloqueo no es válida.'];
        }
        if ($desde > $hasta) {
            return ['error' => 'La fecha de inicio no puede ser posterior a la fecha de fin.'];
        }
        if ((strtotime($hasta) - strtotime($desde)) / 86400 > 3660) {
            return ['error' => 'El rango de fechas del bloqueo es demasiado extenso.'];
        }

        $motivo = trim((string)$motivo);
        if ($motivo === '') {
            return ['error' => 'Ingrese el motivo del bloqueo.'];
        }
        $motivo = mb_substr($motivo, 0, 200);

        $todoDia = (bool)$todoDia;
        if ($todoDia) {
            // La restricción ck_diabloq_horas exige que un bloqueo de todo el
            // día no lleve horas; el formulario muestra 00:00 a 23:59.
            $horaInicio = null;
            $horaFin    = null;
        } else {
            $horaInicio = $this->normalizarHora($horaInicio);
            $horaFin    = $this->normalizarHora($horaFin);
            if ($horaInicio === null || $horaFin === null) {
                return ['error' => 'Ingrese una hora de inicio y fin válidas.'];
            }
            if ($horaInicio >= $horaFin) {
                return ['error' => 'La hora de inicio debe ser anterior a la hora de fin.'];
            }
        }

        $idsDestino = [];
        if ($todosMedicos) {
            $idsDestino = [null];
        } else {
            $activos = [];
            foreach ($this->medicos() as $m) {
                $activos[(int)$m['id_medico']] = true;
            }
            foreach ($idsMedicos as $id) {
                $id = ctype_digit((string)$id) ? (int)$id : 0;
                if ($id > 0 && isset($activos[$id])) {
                    $idsDestino[$id] = $id;
                }
            }
            $idsDestino = array_values($idsDestino);
            if (!$idsDestino) {
                return ['error' => 'Seleccione al menos un médico para bloquear su agenda.'];
            }
        }

        $fechaFin = $hasta;
        $idCuenta = (int)$idCuenta;

        $insertados = 0;
        $omitidos   = 0;
        $canceladas = 0;
        try {
            $this->db->beginTransaction();
            foreach ($idsDestino as $idMedico) {
                if ($this->diaBloqueadoModel->existeBloqueoIgual(
                    $idMedico,
                    $desde,
                    $fechaFin,
                    $todoDia,
                    $horaInicio,
                    $horaFin
                )) {
                    $omitidos++;
                    continue;
                }
                $idBloqueo = $this->diaBloqueadoModel->crear([
                    'id_medico'          => $idMedico,
                    'fecha_bloqueo'      => $desde,
                    'fecha_fin'          => $fechaFin,
                    'todo_dia'           => $todoDia,
                    'hora_inicio'        => $horaInicio,
                    'hora_fin'           => $horaFin,
                    'tipo'               => $todosMedicos ? 'Feriado' : 'Ausencia',
                    'motivo'             => $motivo,
                    'id_cuenta_registro' => $idCuenta,
                ]);
                $insertados++;
                $canceladas += $this->cancelarCitasPorBloqueo($idBloqueo);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        return [
            'insertados' => $insertados,
            'omitidos'   => $omitidos,
            'canceladas' => $canceladas,
            'global'     => $todosMedicos,
        ];
    }

    /** Normaliza una hora a H:i:s; devuelve null si no es válida. */
    private function normalizarHora($hora) {
        $hora = trim((string)$hora);
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $hora)) {
            return null;
        }
        if (strlen($hora) === 5) {
            $hora .= ':00';
        }
        [$h, $m, $s] = array_map('intval', explode(':', $hora));
        if ($h > 23 || $m > 59 || $s > 59) {
            return null;
        }
        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }

    /** Cancela las citas afectadas por un bloqueo usando la función de la BD. */
    private function cancelarCitasPorBloqueo($idBloqueo) {
        $stmt = $this->db->prepare("SELECT fn_cancelar_por_bloqueo(:id)");
        $stmt->execute([':id' => (int)$idBloqueo]);
        return (int)$stmt->fetchColumn();
    }
}
