<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Horario.php';
require_once __DIR__ . '/../models/Medico.php';
require_once __DIR__ . '/../models/MedicoEspecialidad.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/Paciente.php';
require_once __DIR__ . '/../models/Especialidad.php';
require_once __DIR__ . '/../models/Cita.php';
require_once __DIR__ . '/../models/DiaBloqueado.php';

/**
 * Flujos de horarios de atención.
 * Compone los modelos de horario_atencion, medico, medico_especialidad,
 * persona, especialidades, cita y dia_bloqueado para listados y validaciones cruzadas.
 */
class HorarioService {
    private $db;
    private $horarioModel;
    private $medicoModel;
    private $medicoEspecialidadModel;
    private $personaModel;
    private $pacienteModel;
    private $especialidadModel;
    private $citaModel;
    private $diaBloqueadoModel;

    public function __construct() {
        $this->db                      = Database::getConnection();
        $this->horarioModel            = new Horario();
        $this->medicoModel             = new Medico();
        $this->medicoEspecialidadModel = new MedicoEspecialidad();
        $this->personaModel            = new Persona();
        $this->pacienteModel           = new Paciente();
        $this->especialidadModel       = new Especialidad();
        $this->citaModel               = new Cita();
        $this->diaBloqueadoModel       = new DiaBloqueado();
    }

    public function medicosActivos() {
        $medicos  = $this->medicoModel->listarTodos();
        $personas = $this->personaModel->obtenerPorIds(array_column($medicos, 'id_persona'));

        $filas = [];
        foreach ($medicos as $m) {
            $p = $personas[(int)$m['id_persona']] ?? null;
            if (!$p || $p['estado'] !== 'Activo') {
                continue;
            }
            $filas[] = [
                'id_medico' => $m['id_medico'],
                'nombres'   => $p['nombres'],
                'apellidos' => $p['apellidos'],
            ];
        }

        usort($filas, function ($a, $b) {
            $cmp = strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['nombres'], (string)$b['nombres']);
        });
        return $filas;
    }

    /**
     * Opciones del formulario: cada médico con cada una de sus especialidades
     * activas.
     */
    public function opcionesMedicoEspecialidad() {
        $asignaciones = $this->medicoEspecialidadModel->listarTodos();
        $medicos      = [];
        foreach ($this->medicoModel->listarTodos() as $m) {
            $medicos[(int)$m['id_medico']] = $m;
        }
        $personas = $this->personaModel->obtenerPorIds(array_column($medicos, 'id_persona'));
        $esps     = [];
        foreach ($this->especialidadModel->listarTodas() as $e) {
            $esps[(int)$e['id_especialidad']] = $e;
        }

        $filas = [];
        foreach ($asignaciones as $me) {
            if ($me['estado'] !== 'Activo') {
                continue;
            }
            $m = $medicos[(int)$me['id_medico']] ?? null;
            if (!$m) {
                continue;
            }
            $p = $personas[(int)$m['id_persona']] ?? null;
            $e = $esps[(int)$me['id_especialidad']] ?? null;
            if (!$p || !$e || $p['estado'] !== 'Activo' || $e['estado'] !== 'Activo') {
                continue;
            }
            $filas[] = [
                'id_medico'      => $m['id_medico'],
                'id_especialidad'=> $e['id_especialidad'],
                'nombres'        => $p['nombres'],
                'apellidos'      => $p['apellidos'],
                'especialidad'   => $e['nombre'],
            ];
        }

        usort($filas, function ($a, $b) {
            $cmp = strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcasecmp((string)$a['nombres'], (string)$b['nombres']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['especialidad'], (string)$b['especialidad']);
        });
        return $filas;
    }

    /** ¿Ya tiene ese médico un horario activo ese día que se solape con el rango? */
    public function haySolape($idMedico, $dia, $ini, $fin) {
        $diaNum = Horario::diaANumero($dia);
        if ($diaNum <= 0) {
            return false;
        }

        $ids = array_map(
            function ($me) {
                return (int)$me['id_medico_especialidad'];
            },
            $this->medicoEspecialidadModel->listarPorMedico($idMedico, false)
        );
        if (!$ids) {
            return false;
        }

        $iniSeg = self::aSegundos($ini);
        $finSeg = self::aSegundos($fin);
        foreach ($this->horarioModel->listarPorIdsMedicoEspecialidad($ids, ['estado' => 'Activo']) as $h) {
            if ((int)$h['dia_semana'] !== $diaNum) {
                continue;
            }
            if (self::aSegundos($h['hora_inicio']) < $finSeg
                && self::aSegundos($h['hora_fin']) > $iniSeg) {
                return true;
            }
        }
        return false;
    }

    /**
     * Registra un horario. dia_semana se guarda como número ISO (1..7) y
     * cantidad_fichas se calcula con fichas completas de duracion_cita.
     */
    public function crear(array $d) {
        $diaNum = Horario::diaANumero($d['dia_semana'] ?? 0);
        if ($diaNum <= 0) {
            throw new InvalidArgumentException('Día de la semana no válido.');
        }

        $idMe = (int)($d['id_medico_especialidad'] ?? 0);
        if ($idMe <= 0) {
            $asignacion = $this->medicoEspecialidadModel->obtener(
                (int)($d['id_medico'] ?? 0),
                (int)($d['id_especialidad'] ?? 0)
            );
            if (!$asignacion || $asignacion['estado'] !== 'Activo') {
                throw new InvalidArgumentException('El médico no tiene esa especialidad asignada.');
            }
            $idMe = (int)$asignacion['id_medico_especialidad'];
        }

        $ini = substr((string)$d['hora_inicio'], 0, 5);
        $fin = substr((string)$d['hora_fin'], 0, 5);
        $dur = max(1, (int)$d['duracion_cita']);

        $minIni = (int)substr($ini, 0, 2) * 60 + (int)substr($ini, 3, 2);
        $minFin = (int)substr($fin, 0, 2) * 60 + (int)substr($fin, 3, 2);
        if ($minFin <= $minIni) {
            throw new InvalidArgumentException('La hora final debe ser posterior a la hora inicial.');
        }
        $fichas = intdiv($minFin - $minIni, $dur);
        if ($fichas < 1) {
            throw new InvalidArgumentException('La duración de la cita excede el horario de atención.');
        }

        $fechaFin = trim((string)($d['fecha_fin'] ?? ''));
        if ($fechaFin === '' || $fechaFin === '0000-00-00') {
            $fechaFin = null;
        }

        return $this->horarioModel->crear([
            'id_medico_especialidad' => $idMe,
            'dia_semana'             => $diaNum,
            'hora_inicio'            => $ini . ':00',
            'hora_fin'               => $fin . ':00',
            'duracion_cita'          => $dur,
            'cantidad_fichas'        => $fichas,
            'fecha_fin'              => $fechaFin,
        ]);
    }

    /** Un horario activo con su doctor y especialidad (para elegir al reservar). */
    public function porId($idHorario) {
        $h = $this->horarioModel->obtenerPorId($idHorario);
        if (!$h || $h['estado'] !== 'Activo') {
            return null;
        }

        $me = $this->medicoEspecialidadModel->obtenerPorId($h['id_medico_especialidad']);
        if (!$me) {
            return null;
        }
        $m = $this->medicoModel->obtenerPorId($me['id_medico']);
        if (!$m) {
            return null;
        }
        $p = $this->personaModel->obtenerPorId($m['id_persona']);
        if (!$p || $p['estado'] !== 'Activo') {
            return null;
        }
        $e = $this->especialidadModel->obtenerPorId($me['id_especialidad']);
        if (!$e || $e['estado'] !== 'Activo') {
            return null;
        }

        return [
            'id_horario'            => $h['id_horario'],
            'id_medico'             => $m['id_medico'],
            'id_medico_especialidad'=> $h['id_medico_especialidad'],
            'id_especialidad'       => $me['id_especialidad'],
            'dia_semana'            => Horario::diaANombre($h['dia_semana']),
            'hora_inicio'           => $h['hora_inicio'],
            'hora_fin'              => $h['hora_fin'],
            'duracion_cita'         => $h['duracion_cita'],
            'cantidad_fichas'       => self::cantidadFichas($h['hora_inicio'], $h['hora_fin'], $h['duracion_cita']),
            'fecha_inicio'          => $h['fecha_inicio'],
            'fecha_fin'             => $h['fecha_fin'],
            'nombres'               => $p['nombres'],
            'apellidos'             => $p['apellidos'],
            'especialidad'          => $e['nombre'],
        ];
    }

    /** Horarios activos, listos para mostrar en el selector de nueva cita. */
    public function activosParaCita() {
        $medicos      = [];
        foreach ($this->medicoModel->listarTodos() as $m) {
            $medicos[(int)$m['id_medico']] = $m;
        }
        $personas = $this->personaModel->obtenerPorIds(array_column($medicos, 'id_persona'));
        $esps     = [];
        foreach ($this->especialidadModel->listarTodas() as $e) {
            $esps[(int)$e['id_especialidad']] = $e;
        }
        $mes = [];
        foreach ($this->medicoEspecialidadModel->listarTodos() as $me) {
            $mes[(int)$me['id_medico_especialidad']] = $me;
        }

        $hoy   = date('Y-m-d');
        $filas = [];
        foreach ($this->horarioModel->listarTodos() as $h) {
            if ($h['estado'] !== 'Activo') {
                continue;
            }
            if ($h['fecha_fin'] !== null && $h['fecha_fin'] < $hoy) {
                continue;
            }
            $me = $mes[(int)$h['id_medico_especialidad']] ?? null;
            if (!$me) {
                continue;
            }
            $m = $medicos[(int)$me['id_medico']] ?? null;
            if (!$m) {
                continue;
            }
            $p = $personas[(int)$m['id_persona']] ?? null;
            $e = $esps[(int)$me['id_especialidad']] ?? null;
            if (!$p || !$e || $p['estado'] !== 'Activo' || $e['estado'] !== 'Activo') {
                continue;
            }

            $filas[] = [
                'id_horario'      => $h['id_horario'],
                'id_medico'       => $m['id_medico'],
                'id_especialidad' => $me['id_especialidad'],
                'dia_semana'      => Horario::diaANombre($h['dia_semana']),
                'hora_inicio'     => $h['hora_inicio'],
                'hora_fin'        => $h['hora_fin'],
                'duracion_cita'   => $h['duracion_cita'],
                'cantidad_fichas' => self::cantidadFichas($h['hora_inicio'], $h['hora_fin'], $h['duracion_cita']),
                'fecha_inicio'    => $h['fecha_inicio'],
                'fecha_fin'       => $h['fecha_fin'],
                'nombres'         => $p['nombres'],
                'apellidos'       => $p['apellidos'],
                'especialidad'    => $e['nombre'],
            ];
        }

        usort($filas, function ($a, $b) {
            $da = Horario::diaANumero($a['dia_semana']);
            $db = Horario::diaANumero($b['dia_semana']);
            if ($da !== $db) {
                return $da <=> $db;
            }
            $cmp = strcmp((string)$a['hora_inicio'], (string)$b['hora_inicio']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
        });
        return $filas;
    }

    /**
     * Horarios de atención con filtros opcionales:
     *  - estado : 'Activo' | 'Inactivo' | '' (todos)
     *  - medico : id del médico
     *  - especialidad : id de la especialidad
     *  - vigente : solo horarios vigentes
     *  - medicoActivo : solo médicos activos
     */
    public function listar(array $f = []) {
        $medicos      = [];
        foreach ($this->medicoModel->listarTodos() as $m) {
            $medicos[(int)$m['id_medico']] = $m;
        }
        $personas = $this->personaModel->obtenerPorIds(array_column($medicos, 'id_persona'));
        $esps     = [];
        foreach ($this->especialidadModel->listarTodas() as $e) {
            $esps[(int)$e['id_especialidad']] = $e;
        }
        $mes = [];
        foreach ($this->medicoEspecialidadModel->listarTodos() as $me) {
            $mes[(int)$me['id_medico_especialidad']] = $me;
        }

        $reservadas = [];
        foreach ($this->citaModel->listarNoCanceladas() as $c) {
            $reservadas[(int)$c['id_horario']][] = $c;
        }

        $hoy    = date('Y-m-d');
        $filas  = [];
        foreach ($this->horarioModel->listarTodos() as $h) {
            if (!empty($f['estado']) && in_array($f['estado'], ['Activo', 'Inactivo'], true)
                && $h['estado'] !== $f['estado']) {
                continue;
            }
            if (!empty($f['vigente']) && $h['fecha_fin'] !== null && $h['fecha_fin'] < $hoy) {
                continue;
            }

            $me = $mes[(int)$h['id_medico_especialidad']] ?? null;
            if (!$me) {
                continue;
            }
            $m = $medicos[(int)$me['id_medico']] ?? null;
            if (!$m) {
                continue;
            }
            if (!empty($f['medico']) && (int)$me['id_medico'] !== (int)$f['medico']) {
                continue;
            }
            if (!empty($f['especialidad']) && (int)$me['id_especialidad'] !== (int)$f['especialidad']) {
                continue;
            }
            $p = $personas[(int)$m['id_persona']] ?? null;
            $e = $esps[(int)$me['id_especialidad']] ?? null;
            if (!$p || !$e) {
                continue;
            }
            if (!empty($f['medicoActivo']) && $p['estado'] !== 'Activo') {
                continue;
            }

            $fichasReservadas = 0;
            $durH = max(1, (int)$h['duracion_cita']);
            foreach ($reservadas[(int)$h['id_horario']] ?? [] as $c) {
                $minCita = (self::aSegundos($c['hora_fin']) - self::aSegundos($c['hora_inicio'])) / 60.0;
                $fichasReservadas += max(1, (int)floor($minCita / $durH));
            }

            $filas[] = [
                'id_horario'      => $h['id_horario'],
                'id_medico'       => $m['id_medico'],
                'dia_semana'      => Horario::diaANombre($h['dia_semana']),
                'hora_inicio'     => $h['hora_inicio'],
                'hora_fin'        => $h['hora_fin'],
                'duracion_cita'   => $h['duracion_cita'],
                'cantidad_fichas' => self::cantidadFichas($h['hora_inicio'], $h['hora_fin'], $h['duracion_cita']),
                'estado'          => $h['estado'],
                'fecha_inicio'    => $h['fecha_inicio'],
                'fecha_fin'       => $h['fecha_fin'],
                'nombres'         => $p['nombres'],
                'apellidos'       => $p['apellidos'],
                'especialidad'    => $e['nombre'],
                'fichas_reservadas'=> $fichasReservadas,
            ];
        }

        usort($filas, function ($a, $b) {
            $da = Horario::diaANumero($a['dia_semana']);
            $db = Horario::diaANumero($b['dia_semana']);
            if ($da !== $db) {
                return $da <=> $db;
            }
            $cmp = strcmp((string)$a['hora_inicio'], (string)$b['hora_inicio']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
        });
        return $filas;
    }

    /**
     * Agenda semanal de un solo médico: sus horarios activos (bloques de
     * disponibilidad) más las citas no canceladas de la semana elegida
     * (bloques de horas reservadas).
     *
     * $fechaSemana es cualquier fecha Y-m-d de la semana; si no se indica
     * se usa la semana actual. La semana corre de lunes a domingo.
     */
    public function agendaSemanalMedico($idMedico, $fechaSemana = '') {
        $idMedico = (int)$idMedico;

        $fechaRef = trim((string)$fechaSemana);
        $ts = $fechaRef !== '' ? strtotime($fechaRef) : false;
        if ($ts === false) {
            $ts = time();
        }
        $dow     = (int)date('N', $ts);
        $lunes   = date('Y-m-d', strtotime('-' . ($dow - 1) . ' days', $ts));
        $domingo = date('Y-m-d', strtotime('+6 days', strtotime($lunes)));

        if ($idMedico <= 0) {
            $calendario = Horario::armarCalendario([]);
            $calendario['lunes']    = $lunes;
            $calendario['domingo']  = $domingo;
            $calendario['horarios'] = [];
            $calendario['citas']    = [];
            return $calendario;
        }

        $horarios = $this->listar([
            'medico'       => $idMedico,
            'estado'       => 'Activo',
            'vigente'      => true,
            'medicoActivo' => true,
        ]);

        // Si una fecha concreta de la semana está bloqueada para el médico,
        // su horario no se muestra como disponibilidad en esa semana.
        $horariosSemana = [];
        foreach ($horarios as $h) {
            $diaNum = Horario::diaANumero($h['dia_semana']);
            if ($diaNum > 0) {
                $fechaDia = date('Y-m-d', strtotime($lunes . ' +' . ($diaNum - 1) . ' days'));
                try {
                    if ($this->diaBloqueadoModel->estaBloqueado(
                        $idMedico,
                        $fechaDia,
                        $h['hora_inicio'],
                        $h['hora_fin']
                    )) {
                        continue;
                    }
                } catch (Throwable $e) {
                    error_log('No se pudo consultar día bloqueado en agenda: ' . $e->getMessage());
                }
            }
            $horariosSemana[] = $h;
        }

        $citasRaw = $this->citaModel->listarPorMedicoRango($idMedico, $lunes, $domingo);

        $pacientes = [];
        if ($citasRaw) {
            $idsPac = array_values(array_unique(array_map(
                fn($c) => (int)$c['id_paciente'],
                $citasRaw
            )));
            $pacientes = $this->pacienteModel->obtenerPorIds($idsPac);
            $personas  = $this->personaModel->obtenerPorIds(array_column($pacientes, 'id_persona'));
        } else {
            $personas = [];
        }

        $citas = [];
        foreach ($citasRaw as $c) {
            $pa = $pacientes[(int)$c['id_paciente']] ?? null;
            $pp = $pa ? ($personas[(int)$pa['id_persona']] ?? null) : null;
            $numeroDia = (int)date('N', strtotime($c['fecha']));

            $citas[] = [
                'id_cita'      => (int)$c['id_cita'],
                'codigo'       => $c['codigo'],
                'fecha'        => $c['fecha'],
                'dia_semana'   => Horario::diaANombre($numeroDia),
                'hora_inicio'  => $c['hora_inicio'],
                'hora_fin'     => $c['hora_fin'],
                'estado'       => $c['estado'],
                'paciente'     => $pp ? trim($pp['nombres'] . ' ' . $pp['apellidos']) : 'Paciente',
                'paciente_ci'  => $pp['ci'] ?? '',
            ];
        }

        $calendario = Horario::armarCalendario($horariosSemana, $citas);
        $calendario['lunes']    = $lunes;
        $calendario['domingo']  = $domingo;
        $calendario['horarios'] = $horariosSemana;
        $calendario['citas']    = $citas;
        return $calendario;
    }

    /** Especialidades activas que al menos tienen un horario de atención. */
    public function especialidadesConHorario() {
        $hoy       = date('Y-m-d');
        $usadasIds = [];
        $horarios  = $this->horarioModel->listarTodos();
        $usadasMe  = [];
        foreach ($horarios as $h) {
            if ($h['estado'] !== 'Activo') {
                continue;
            }
            if ($h['fecha_fin'] !== null && $h['fecha_fin'] < $hoy) {
                continue;
            }
            $usadasMe[(int)$h['id_medico_especialidad']] = true;
        }
        if (!$usadasMe) {
            return [];
        }
        foreach ($this->medicoEspecialidadModel->listarTodos() as $me) {
            if (isset($usadasMe[(int)$me['id_medico_especialidad']])) {
                $usadasIds[(int)$me['id_especialidad']] = true;
            }
        }
        if (!$usadasIds) {
            return [];
        }

        $filas = [];
        foreach ($this->especialidadModel->listarTodas() as $e) {
            if ($e['estado'] !== 'Activo' || !isset($usadasIds[(int)$e['id_especialidad']])) {
                continue;
            }
            $filas[] = [
                'id_especialidad' => $e['id_especialidad'],
                'nombre'          => $e['nombre'],
            ];
        }
        usort($filas, function ($a, $b) {
            return strcasecmp((string)$a['nombre'], (string)$b['nombre']);
        });
        return $filas;
    }

    /** Fichas completas de duracion_cita que caben en el rango. */
    private static function cantidadFichas($horaInicio, $horaFin, $duracion) {
        $seg = self::aSegundos($horaFin) - self::aSegundos($horaInicio);
        return (int)floor(($seg / 60.0) / max(1, (int)$duracion));
    }

    private static function aSegundos($hora) {
        $partes = explode(':', (string)$hora);
        $h = (int)($partes[0] ?? 0);
        $m = (int)($partes[1] ?? 0);
        $s = (int)($partes[2] ?? 0);
        return $h * 3600 + $m * 60 + $s;
    }
}
