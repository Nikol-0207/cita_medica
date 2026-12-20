<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Cita.php';
require_once __DIR__ . '/../models/DiaBloqueado.php';
require_once __DIR__ . '/../models/Medico.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/Paciente.php';
require_once __DIR__ . '/../models/Horario.php';
require_once __DIR__ . '/../models/MedicoEspecialidad.php';
require_once __DIR__ . '/../models/Especialidad.php';

/**
 * Flujos de citas: listado con datos relacionados, disponibilidad de fichas,
 * bloqueos de día, reserva y cambios de estado.
 * Compone los modelos de cita y de las tablas que la rodean.
 */
class CitaService {
    private $citaModel;
    private $diaBloqueadoModel;
    private $medicoModel;
    private $personaModel;
    private $pacienteModel;
    private $horarioModel;
    private $medicoEspecialidadModel;
    private $especialidadModel;

    public function __construct() {
        $this->citaModel               = new Cita();
        $this->diaBloqueadoModel       = new DiaBloqueado();
        $this->medicoModel             = new Medico();
        $this->personaModel            = new Persona();
        $this->pacienteModel           = new Paciente();
        $this->horarioModel            = new Horario();
        $this->medicoEspecialidadModel = new MedicoEspecialidad();
        $this->especialidadModel       = new Especialidad();
    }

    /** Estados válidos (coinciden con el CHECK de la tabla cita). */
    public static function estados() {
        return Cita::estados();
    }

    /** ¿Está bloqueado ese rango de atención del médico en esa fecha? */
    public function diaBloqueado($idMedico, $fecha, $ini, $fin) {
        try {
            return $this->diaBloqueadoModel->estaBloqueado($idMedico, $fecha, $ini, $fin);
        } catch (Throwable $e) {
            error_log('No se pudo consultar día bloqueado: ' . $e->getMessage());
            return false;
        }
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
     * Listado de citas con filtros opcionales:
     *  - estado   : alguna clave de estados()
     *  - medico   : id del médico
     *  - paciente : id del paciente
     *  - fecha    : fecha exacta (Y-m-d)
     *  - busqueda : código de cita, código/CI o nombre del paciente
     */
    public function listar(array $f = []) {
        $filtrosCita = [
            'id_cita'  => $f['id_cita'] ?? 0,
            'estado'   => $f['estado'] ?? '',
            'medico'   => $f['medico'] ?? 0,
            'paciente' => $f['paciente'] ?? 0,
            'fecha'    => $f['fecha'] ?? '',
        ];
        $citas = $this->citaModel->listar($filtrosCita);

        if (!$citas) {
            return [];
        }

        $pacientes = [];
        foreach ($this->pacienteModel->listarTodos() as $pa) {
            $pacientes[(int)$pa['id_paciente']] = $pa;
        }
        $medicos = [];
        foreach ($this->medicoModel->listarTodos() as $m) {
            $medicos[(int)$m['id_medico']] = $m;
        }
        $personas = $this->personaModel->obtenerPorIds(array_merge(
            array_column($pacientes, 'id_persona'),
            array_column($medicos, 'id_persona')
        ));
        $horarios = [];
        foreach ($this->horarioModel->listarTodos() as $h) {
            $horarios[(int)$h['id_horario']] = $h;
        }
        $mes = [];
        foreach ($this->medicoEspecialidadModel->listarTodos() as $me) {
            $mes[(int)$me['id_medico_especialidad']] = $me;
        }
        $esps = [];
        foreach ($this->especialidadModel->listarTodas() as $e) {
            $esps[(int)$e['id_especialidad']] = $e;
        }

        $busqueda = trim((string)($f['busqueda'] ?? ''));
        $busca    = $busqueda !== '' ? mb_strtolower($busqueda) : null;

        $filas = [];
        foreach ($citas as $c) {
            $h = $horarios[(int)$c['id_horario']] ?? null;
            if (!$h) {
                continue;
            }
            $me = $mes[(int)$h['id_medico_especialidad']] ?? null;
            if (!$me) {
                continue;
            }
            $m = $medicos[(int)$c['id_medico']] ?? null;
            if (!$m) {
                continue;
            }
            $pa = $pacientes[(int)$c['id_paciente']] ?? null;
            if (!$pa) {
                continue;
            }
            $mp = $personas[(int)$m['id_persona']] ?? null;
            $pp = $personas[(int)$pa['id_persona']] ?? null;
            if (!$mp || !$pp) {
                continue;
            }
            $esp = $esps[(int)$me['id_especialidad']] ?? null;

            if ($busca !== null) {
                $encontrado = false;
                foreach ([
                    $c['codigo'],
                    $pa['codigo'],
                    $pp['ci'],
                    $pp['nombres'],
                    $pp['apellidos'],
                ] as $valor) {
                    if ($valor !== null && $valor !== ''
                        && mb_stripos((string)$valor, $busca) !== false) {
                        $encontrado = true;
                        break;
                    }
                }
                if (!$encontrado) {
                    continue;
                }
            }

            $filas[] = [
                'id_cita'           => $c['id_cita'],
                'codigo'            => $c['codigo'],
                'id_paciente'       => (int)$c['id_paciente'],
                'id_medico'         => (int)$c['id_medico'],
                'id_horario'        => (int)$c['id_horario'],
                'id_especialidad'   => (int)$me['id_especialidad'],
                'fecha'             => $c['fecha'],
                'hora_inicio'       => $c['hora_inicio'],
                'hora_fin'          => $c['hora_fin'],
                'motivo'            => $c['motivo'],
                'estado'            => $c['estado'],
                'motivo_cancelacion'=> $c['motivo_cancelacion'],
                'paciente_codigo'   => $pa['codigo'],
                'paciente_ci'       => $pp['ci'],
                'paciente_nombres'  => $pp['nombres'],
                'paciente_apellidos'=> $pp['apellidos'],
                'medico_nombres'    => $mp['nombres'],
                'medico_apellidos'  => $mp['apellidos'],
                'especialidad'      => $esp['nombre'] ?? null,
            ];
        }

        usort($filas, function ($a, $b) {
            $cmp = strcmp((string)$a['fecha'], (string)$b['fecha']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp((string)$a['hora_inicio'], (string)$b['hora_inicio']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['medico_apellidos'], (string)$b['medico_apellidos']);
        });
        return $filas;
    }

    /** Una cita con sus datos relacionados (paciente, médico, especialidad). */
    public function obtenerDetalle($idCita) {
        $filas = $this->listar(['id_cita' => (int)$idCita]);
        return $filas[0] ?? null;
    }

    /**
     * Reprograma una cita: cambia horario, fecha y hora, y la deja en
     * Pendiente para que recepción deba confirmarla nuevamente.
     */
    public function reprogramar($idCita, $idHorario, $idMedico, $fecha, $horaInicio, $horaFin, $idCuenta = 0) {
        return $this->citaModel->reprogramar(
            $idCita, $idHorario, $idMedico, $fecha, $horaInicio, $horaFin, $idCuenta
        );
    }

    /**
     * Las fichas de un horario para una fecha concreta: cada tramo de
     * duracion_cita minutos, indicando cuáles ya están ocupadas.
     */
    public function disponibilidad(array $horario, $fecha) {
        $citadas = [];
        foreach ($this->citaModel->listarPorMedicoFechaActivas($horario['id_medico'], $fecha) as $c) {
            $citadas[] = [
                'ini'    => self::aMinutos($c['hora_inicio']),
                'fin'    => self::aMinutos($c['hora_fin']),
                'estado' => $c['estado'],
            ];
        }

        $dur = (int)$horario['duracion_cita'];
        $ini = self::aMinutos($horario['hora_inicio']);
        $fin = self::aMinutos($horario['hora_fin']);

        $esHoy    = ($fecha === date('Y-m-d'));
        $ahoraMin = (int)date('H') * 60 + (int)date('i') + (int)date('s') / 60;

        $fichas = [];
        if ($dur > 0) {
            for ($t = $ini; $t + $dur <= $fin; $t += $dur) {
                if ($esHoy && $t < $ahoraMin) {
                    continue;
                }

                $hIni = self::aHora($t);
                $hFin = self::aHora($t + $dur);

                // Las fechas bloqueadas para el médico no ofrecen fichas.
                if ($this->diaBloqueado($horario['id_medico'], $fecha, $hIni, $hFin)) {
                    continue;
                }

                $ocupada = null;
                foreach ($citadas as $c) {
                    if ($c['ini'] < $t + $dur && $c['fin'] > $t) {
                        $ocupada = $c['estado'];
                        break;
                    }
                }
                $fichas[] = [
                    'inicio'  => $hIni,
                    'fin'     => $hFin,
                    'ocupada' => $ocupada !== null,
                    'estado'  => $ocupada,
                ];
            }
        }
        return $fichas;
    }

    /** Programa la cita en estado "Pendiente" y devuelve su id. */
    public function crear(array $d) {
        return $this->citaModel->crear($d);
    }

    /** Pasa una cita de "Pendiente" a "Confirmada". */
    public function confirmar($idCita) {
        return $this->citaModel->confirmar($idCita);
    }

    /** Marca como "No asistió" las citas Pendientes cuya hora de inicio ya pasó. */
    public function marcarInasistenciasVencidas($idPaciente = 0) {
        return $this->citaModel->marcarInasistenciasVencidas($idPaciente);
    }

    /** El médico marca como Atendida una cita Confirmada. */
    public function marcarAtendida($idCita, $idMedico = 0) {
        return $this->citaModel->marcarAtendida($idCita, $idMedico);
    }

    /** Marca una cita como "No asistió". */
    public function marcarInasistencia($idCita, $idMedico = 0) {
        return $this->citaModel->marcarInasistencia($idCita, $idMedico);
    }

    /**
     * Cancela una cita mientras su fecha + hora de inicio NO haya pasado.
     * Devuelve 'ok' | 'no_existe' | 'estado' | 'pasada' | 'inasistencia' | 'error'.
     */
    public function cancelar($idCita, $idPaciente = 0, $motivo = '') {
        return $this->citaModel->cancelar($idCita, $idPaciente, $motivo);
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
