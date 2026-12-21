<?php
require_once __DIR__ . '/../helpers/Permisos.php';
require_once __DIR__ . '/../helpers/ErroresBD.php';
require_once __DIR__ . '/../models/Horario.php';
require_once __DIR__ . '/../models/Especialidad.php';
require_once __DIR__ . '/../services/HorarioService.php';
require_once __DIR__ . '/../services/MedicoService.php';
require_once __DIR__ . '/../services/ConfiguracionService.php';
require_once __DIR__ . '/../services/BitacoraAccionesService.php';

class HorarioController {
    private $model;

    public function __construct() {
        $this->model = new HorarioService();
    }

    /**
     * Admin y recepcionista ven todos los horarios, el paciente puede filtrar
     * por especialidad o doctor, y el médico solo ve los suyos.
     */
    public function listar() {
        // El médico solo trae horarios.ver_propios en el seed; por eso es any-of.
        Permisos::exigir(['horarios.ver', 'horarios.ver_propios']);

        $esMedico      = Permisos::esMedico();
        $esPaciente    = Permisos::esPaciente();
        $estado        = trim($_GET['estado'] ?? '');
        $medico        = ctype_digit($_GET['medico'] ?? '') ? (int)$_GET['medico'] : 0;
        $especialidad  = ctype_digit($_GET['especialidad'] ?? '') ? (int)$_GET['especialidad'] : 0;

        if (!in_array($estado, ['Activo', 'Inactivo'], true)) {
            $estado = '';
        }
        // El médico solo ve su propio horario: se ignora el filtro ?medico= de la URL.
        if ($esMedico) {
            $medico = (new MedicoService())->idDeCuenta($_SESSION['user_id']);
        }

        // Especialidades activas: sirven para el filtro y para validar la URL.
        // Antes se limitaban a las que ya tenían un horario activo, así que el
        // filtro aparecía vacío si todavía no había horarios o si solo había
        // horarios vencidos/inactivos.
        require_once __DIR__ . '/../models/Especialidad.php';
        $especialidades = (new Especialidad())->listarActivas();
        if ($especialidad && !in_array($especialidad, array_map('intval', array_column($especialidades, 'id_especialidad')), true)) {
            $especialidad = 0;
        }

        $filtros    = ['estado'=>$estado, 'medico'=>$medico, 'especialidad'=>$especialidad];
        $hayFiltros = ($estado !== '' || $especialidad > 0 || (!$esMedico && $medico > 0));

        // Agenda semanal del médico (también visible desde "Mi horario").
        $agendaSemanal = null;
        $semanaParam   = trim($_GET['semana'] ?? '');
        if ($semanaParam !== '') {
            $dSem = DateTime::createFromFormat('Y-m-d', $semanaParam);
            if (!$dSem || $dSem->format('Y-m-d') !== $semanaParam) {
                $semanaParam = '';
            }
        }
        if ($esMedico) {
            $agendaSemanal = $this->model->agendaSemanalMedico($medico, $semanaParam);
        }

        $colores      = (new ConfiguracionService())->getColoresPersonalizados();
        require_once __DIR__ . '/../helpers/Paginador.php';
        $pag          = Paginador::cortar($this->model->listar($filtros));
        $horarios     = $pag['items'];
        $medicos      = $this->model->medicosActivos();
        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/horarios/listar.php';
    }

    /** Formulario de alta: solo administrador. */
    public function crear() {
        Permisos::exigir('horarios.gestionar');

        $colores      = (new ConfiguracionService())->getColoresPersonalizados();
        $especialidades = (new Especialidad())->listarActivas();
        $opciones     = $this->model->opcionesMedicoEspecialidad();
        $dias         = Horario::dias();
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        $old          = $_SESSION['old'] ?? [];
        unset($_SESSION['mensaje_error'], $_SESSION['old']);

        require_once __DIR__ . '/../views/horarios/crear.php';
    }

    public function guardar() {
        Permisos::exigir('horarios.gestionar');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=horarios_crear");
            exit;
        }

        $especialidadRaw = trim($_POST['especialidad'] ?? '');
        $doctorRaw       = trim($_POST['doctor'] ?? '');
        $dia    = trim($_POST['dia'] ?? '');
        $ini    = trim($_POST['hora_inicio'] ?? '');
        $fin    = trim($_POST['hora_fin'] ?? '');
        $dur    = trim($_POST['duracion'] ?? '30');
        $fechaFin = trim($_POST['fecha_fin'] ?? '');

        $old    = ['especialidad' => $especialidadRaw, 'doctor' => $doctorRaw,
                   'dia' => $dia, 'hora_inicio' => $ini, 'hora_fin' => $fin,
                   'duracion' => $dur, 'fecha_fin' => $fechaFin];
        $errores = [];

        // --- Especialidad + doctor: el doctor debe pertenecer a la especialidad ---
        $idEsp    = ctype_digit($especialidadRaw) ? (int)$especialidadRaw : 0;
        $idMedico = ctype_digit($doctorRaw) ? (int)$doctorRaw : 0;
        if ($idEsp <= 0) {
            $errores[] = "Selecciona una especialidad válida.";
        } elseif (!(new Especialidad())->existeActiva($idEsp)) {
            $errores[] = "La especialidad seleccionada no está activa.";
        } elseif ($idMedico <= 0) {
            $errores[] = "Selecciona un doctor de esa especialidad.";
        } else {
            $existe = false;
            foreach ($this->model->opcionesMedicoEspecialidad() as $op) {
                if ((int)$op['id_medico'] === $idMedico && (int)$op['id_especialidad'] === $idEsp) {
                    $existe = true;
                    break;
                }
            }
            if (!$existe) {
                $errores[] = "Ese doctor no pertenece a la especialidad seleccionada.";
            }
        }

        // --- Día ---
        if (!in_array($dia, Horario::dias(), true)) {
            $errores[] = "Selecciona un día de atención válido.";
        }

        // --- Horas ---
        $patron = '/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';
        if (!preg_match($patron, $ini)) {
            $errores[] = "La hora de inicio no es válida.";
        }
        if (!preg_match($patron, $fin)) {
            $errores[] = "La hora final no es válida.";
        }

        // --- Duración de la cita ---
        if ($dur === '') {
            $dur = '30';
        }
        if (!ctype_digit($dur) || (int)$dur < 5 || (int)$dur > 240) {
            $errores[] = "La duración de la cita debe estar entre 5 y 240 minutos.";
        }

        // --- Hasta qué fecha estará disponible el horario (opcional:
        //     vacío = sin vencimiento, la BD lo guarda como NULL) ---
        $fFin = null;
        if ($fechaFin !== '') {
            $fFin = DateTime::createFromFormat('Y-m-d', $fechaFin);
            if (!$fFin || $fFin->format('Y-m-d') !== $fechaFin) {
                $errores[] = "La fecha límite del horario no es válida.";
            } elseif ($fechaFin < date('Y-m-d')) {
                $errores[] = "La fecha límite del horario no puede ser pasada.";
            }
        }

        // --- Reglas de negocio (solo si lo básico está bien) ---
        if (!$errores) {
            $ini = substr($ini, 0, 5) . ':00';
            $fin = substr($fin, 0, 5) . ':00';
            if ($fin <= $ini) {
                $errores[] = "La hora final debe ser posterior a la hora de inicio.";
            } elseif ($this->model->haySolape($idMedico, $dia, $ini, $fin)) {
                $errores[] = "Ese doctor ya tiene un horario activo que se solapa en ese día y rango de horas.";
            }
        }

        if ($errores) {
            $_SESSION['mensaje_error'] = implode(' ', $errores);
            $_SESSION['old'] = $old;
            header("Location: index.php?route=horarios_crear");
            exit;
        }

        try {
            $idHorario = $this->model->crear([
                'id_medico'      => $idMedico,
                'id_especialidad' => $idEsp,
                'dia_semana'     => $dia,
                'hora_inicio'    => $ini,
                'hora_fin'       => $fin,
                'duracion_cita'  => (int)$dur,
                'fecha_fin'      => $fechaFin,
            ]);

            try {
                $detalle = $this->model->porId($idHorario) ?: [];
                $medicoNombre = trim(
                    (string)($detalle['nombres'] ?? '') . ' ' . (string)($detalle['apellidos'] ?? '')
                );
                $diaNombre = $detalle['dia_semana']
                    ?? Horario::diaANombre(Horario::diaANumero($dia));

                (new BitacoraAccionesService())->registrarRegistro(
                    'Horarios',
                    'horario_atencion',
                    $idHorario,
                    [
                        'id_horario'             => $idHorario,
                        'id_medico'              => $idMedico,
                        'id_especialidad'        => $idEsp,
                        'id_medico_especialidad' => $detalle['id_medico_especialidad'] ?? null,
                        'medico'                 => $medicoNombre,
                        'nombres'                => $detalle['nombres'] ?? null,
                        'apellidos'              => $detalle['apellidos'] ?? null,
                        'especialidad'           => $detalle['especialidad'] ?? null,
                        'dia_semana'             => $diaNombre,
                        'hora_inicio'            => $detalle['hora_inicio'] ?? $ini,
                        'hora_fin'               => $detalle['hora_fin'] ?? $fin,
                        'duracion_cita'          => (int)($detalle['duracion_cita'] ?? $dur),
                        'cantidad_fichas'        => (int)($detalle['cantidad_fichas'] ?? 0),
                        'fecha_inicio'           => $detalle['fecha_inicio'] ?? date('Y-m-d'),
                        'fecha_fin'              => $detalle['fecha_fin'] ?? ($fechaFin !== '' ? $fechaFin : null),
                    ],
                    (int)($_SESSION['user_id'] ?? 0)
                );
            } catch (Throwable $eBitacora) {
                error_log('Bitácora de acciones (horario): ' . $eBitacora->getMessage());
            }

            $_SESSION['mensaje_exito'] = "Horario registrado correctamente.";
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo registrar el horario: " . ErroresBD::mensaje($e);
            $_SESSION['old'] = $old;
            header("Location: index.php?route=horarios_crear");
            exit;
        }

        header("Location: index.php?route=horarios");
        exit;
    }
}
