<?php
require_once __DIR__ . '/../helpers/Permisos.php';
require_once __DIR__ . '/../helpers/ErroresBD.php';
require_once __DIR__ . '/../models/Cita.php';
require_once __DIR__ . '/../models/Especialidad.php';
require_once __DIR__ . '/../models/Horario.php';
require_once __DIR__ . '/../services/CitaService.php';
require_once __DIR__ . '/../services/HorarioService.php';
require_once __DIR__ . '/../services/MedicoService.php';
require_once __DIR__ . '/../services/PacienteService.php';
require_once __DIR__ . '/../services/ConfiguracionService.php';

class CitaController {
    private $model;

    public function __construct() {
        $this->model = new CitaService();
    }

    // ----------------------------------------------------------------
    // LISTADO
    // ----------------------------------------------------------------
    public function listar() {
        // Cualquiera que pueda ver O reservar citas entra al listado: es el
        // mismo any-of que usa Permisos::inicio() para elegir esta página
        // (si no, un rol con solo citas.reservar entraría en bucle de
        // redirecciones). El listado ya filtra por rol: el paciente ve solo
        // las suyas y el médico las de su agenda.
        Permisos::exigir(['citas.ver', 'citas.reservar']);

        $esMedico   = Permisos::esMedico();
        $esPaciente = Permisos::esPaciente();

        // --- Filtros de la URL, validados antes de tocar la BD ---
        $estado   = trim($_GET['estado'] ?? '');
        $fecha    = trim($_GET['fecha'] ?? '');
        $busqueda = trim($_GET['busqueda'] ?? '');
        $medico   = ctype_digit($_GET['medico'] ?? '') ? (int)$_GET['medico'] : 0;

        if (!in_array($estado, Cita::estados(), true)) {
            $estado = '';
        }
        if ($fecha !== '') {
            $d = DateTime::createFromFormat('Y-m-d', $fecha);
            if (!$d || $d->format('Y-m-d') !== $fecha) {
                $fecha = '';
            }
        }
        if (mb_strlen($busqueda) > 60) {
            $busqueda = mb_substr($busqueda, 0, 60);
        }

        // El médico solo ve SU agenda; el paciente solo las SUYAS.
        if ($esMedico) {
            $medico = (new MedicoService())->idDeCuenta($_SESSION['user_id']);
        }
        $paciente = 0;
        if ($esPaciente) {
            $paciente = (new PacienteService())->idDeCuenta($_SESSION['user_id']);
        }

        $filtros    = ['estado' => $estado, 'medico' => $medico, 'fecha' => $fecha,
                       'busqueda' => $busqueda, 'paciente' => $paciente];
        $hayFiltros = ($estado !== '' || $fecha !== '' || $busqueda !== ''
                       || (!$esMedico && $medico > 0));

        // Agenda semanal propia del médico (solo su horario y sus citas).
        $agendaSemanal = null;
        $semanaParam   = trim($_GET['semana'] ?? '');
        if ($semanaParam !== '') {
            $dSem = DateTime::createFromFormat('Y-m-d', $semanaParam);
            if (!$dSem || $dSem->format('Y-m-d') !== $semanaParam) {
                $semanaParam = '';
            }
        }
        if ($esMedico) {
            $agendaSemanal = (new HorarioService())->agendaSemanalMedico($medico, $semanaParam);
        }

        $colores      = (new ConfiguracionService())->getColoresPersonalizados();
        require_once __DIR__ . '/../helpers/Paginador.php';

        // El paciente no puede cancelar una ficha cuya hora ya pasó: si seguía
        // Pendiente, se marca «No asistió» al mostrarle su listado. El personal
        // y el médico conservan el botón para marcarla manualmente.
        // Si el trigger de la BD aún no está corregido, no se rompe el listado.
        if ($esPaciente && $paciente > 0) {
            try {
                $this->model->marcarInasistenciasVencidas($paciente);
            } catch (Throwable $e) {
                error_log('No se pudieron marcar inasistencias vencidas: ' . $e->getMessage());
            }
        }

        $pag          = Paginador::cortar($this->model->listar($filtros));
        $citas        = $pag['items'];
        $medicos      = $this->model->medicosActivos();
        $estados      = Cita::estados();
        $puedeCrear   = Permisos::tiene('citas.reservar');
        $esPersonal   = Permisos::esAdministrador() || Permisos::esRecepcionista();
        // Confirmar y cancelar en nombre del paciente es exclusivo del
        // personal (admin/recepcionista); el paciente solo cancela lo suyo.
        $puedeConfirmar   = $esPersonal && Permisos::tiene('citas.gestionar');
        $puedeReprogramar = $esPersonal && Permisos::tiene('citas.gestionar');
        $puedeCancelar  = !$esMedico && ($esPersonal || Permisos::esPaciente())
            && Permisos::tiene(['citas.gestionar', 'citas.reservar']);
        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/citas/index.php';
    }

    // ----------------------------------------------------------------
    // NUEVA CITA: elección de horario, fecha y ficha
    // ----------------------------------------------------------------
    public function crear() {
        Permisos::exigir('citas.reservar');

        $esPaciente  = Permisos::esPaciente();
        $colores     = (new ConfiguracionService())->getColoresPersonalizados();
        $horarioModel = new HorarioService();
        $todosLosHorarios = $horarioModel->activosParaCita();
        $hayHorarios = !empty($todosLosHorarios);

        // Paciente: reserva solo para sí mismo. Admin/recepcionista: elige paciente.
        $pacientePropio = null;
        $pacientes      = [];
        if ($esPaciente) {
            $pacientePropio = (new PacienteService())->idDeCuenta($_SESSION['user_id']);
        } else {
            $pacientes = (new PacienteService())->activos();
        }

        // Especialidades activas (el filtro siempre muestra todas las activas).
        $especialidades = (new Especialidad())->listarActivas();
        $especialidadesIds = array_map('intval', array_column($especialidades, 'id_especialidad'));

        // Médicos activos con su especialidad activa (el select de doctores
        // muestra todos los de la especialidad elegida, tengan o no horario).
        $opcionesMedicoEspecialidad = $horarioModel->opcionesMedicoEspecialidad();

        // --- Parámetros de la disponibilidad ---
        $idEspecialidad = ctype_digit($_GET['especialidad'] ?? '') ? (int)$_GET['especialidad'] : 0;
        $idMedico       = ctype_digit($_GET['medico'] ?? '') ? (int)$_GET['medico'] : 0;
        $idHorario      = ctype_digit($_GET['horario'] ?? '') ? (int)$_GET['horario'] : 0;
        $fecha          = trim($_GET['fecha'] ?? '');

        $horario   = null;
        $fichas    = [];
        $errorDisp = null;
        $diaBloqueado = false;

        // Si la URL trae un horario, se valida primero para conservar la
        // compatibilidad con enlaces antiguos que solo traen ?horario=...
        if ($idHorario > 0) {
            $horario = $horarioModel->porId($idHorario);
            if (!$horario) {
                $errorDisp = "Ese horario ya no está disponible.";
            } elseif (!Horario::vigente($horario['fecha_fin'])) {
                $errorDisp = "Ese horario venció el " . date('d/m/Y', strtotime($horario['fecha_fin'])) . ".";
                $horario = null;
            }
        }

        if ($horario) {
            if ($idEspecialidad === 0 && $idMedico === 0) {
                $idEspecialidad = (int)$horario['id_especialidad'];
                $idMedico       = (int)$horario['id_medico'];
            } elseif ($idEspecialidad === (int)$horario['id_especialidad'] && $idMedico === 0) {
                $idMedico = (int)$horario['id_medico'];
            }
        }

        if ($idEspecialidad > 0 && !in_array($idEspecialidad, $especialidadesIds, true)) {
            $idEspecialidad = 0;
        }

        // Doctores por especialidad.
        $medicosPorEspecialidad = [];
        foreach ($opcionesMedicoEspecialidad as $op) {
            $esp = (int)$op['id_especialidad'];
            $med = (int)$op['id_medico'];
            if (!isset($medicosPorEspecialidad[$esp][$med])) {
                $medicosPorEspecialidad[$esp][$med] = [
                    'id_medico' => $med,
                    'nombres'   => $op['nombres'],
                    'apellidos' => $op['apellidos'],
                ];
            }
        }

        $medicosEspecialidad = [];
        if ($idEspecialidad > 0 && isset($medicosPorEspecialidad[$idEspecialidad])) {
            $medicosEspecialidad = array_values($medicosPorEspecialidad[$idEspecialidad]);
            usort($medicosEspecialidad, function ($a, $b) {
                return strcasecmp($a['apellidos'] . ' ' . $a['nombres'], $b['apellidos'] . ' ' . $b['nombres']);
            });
        }

        if ($idEspecialidad <= 0) {
            $idMedico = 0;
        } elseif ($idMedico > 0 && !isset($medicosPorEspecialidad[$idEspecialidad][$idMedico])) {
            $idMedico = 0;
        }

        // El horario debe pertenecer a la especialidad y al doctor elegidos.
        // Si el usuario cambió alguno de los filtros, se descarta el horario anterior.
        if ($horario && (
            (int)$horario['id_especialidad'] !== $idEspecialidad ||
            (int)$horario['id_medico'] !== $idMedico
        )) {
            $horario = null;
        }

        // Solo se listan horarios cuando ya se eligió especialidad y doctor.
        $horarios = [];
        if ($idEspecialidad > 0 && $idMedico > 0) {
            foreach ($todosLosHorarios as $h) {
                if ((int)$h['id_especialidad'] === $idEspecialidad
                    && (int)$h['id_medico'] === $idMedico) {
                    $horarios[] = $h;
                }
            }
        }

        if ($horario) {
            if ($fecha === '') {
                $fecha = $this->proximaFecha($horario['dia_semana'], $horario['hora_fin'], (int)$horario['duracion_cita']);
            }
            $fechaOk = $this->validarFecha(
                $fecha, $horario['dia_semana'], $horario['fecha_fin'], $errorDisp,
                $horario['fecha_inicio'] ?? null
            );
            if ($fechaOk !== null) {
                $fecha = $fechaOk;
                $fichas = $this->model->disponibilidad($horario, $fecha);
                if (empty($fichas)
                    && $this->model->diaBloqueado(
                        (int)$horario['id_medico'],
                        $fecha,
                        $horario['hora_inicio'],
                        $horario['hora_fin']
                    )) {
                    $diaBloqueado = true;
                }
            }
        } else {
            $fecha = '';
        }

        $especialidadSel = $idEspecialidad;
        $medicoSel       = $idMedico;

        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/citas/crear.php';
    }

    // ----------------------------------------------------------------
    // REGISTRO (POST desde la ficha elegida)
    // ----------------------------------------------------------------
    public function guardar() {
        Permisos::exigir('citas.reservar');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=citas_crear");
            exit;
        }

        $esPaciente = Permisos::esPaciente();
        $idHorario  = ctype_digit($_POST['horario'] ?? '') ? (int)$_POST['horario'] : 0;
        $fecha      = trim($_POST['fecha'] ?? '');
        $ini        = trim($_POST['hora_inicio'] ?? '');
        $fin        = trim($_POST['hora_fin'] ?? '');
        $motivo     = trim($_POST['motivo'] ?? '');
        $idPaciente = ctype_digit($_POST['id_paciente'] ?? '') ? (int)$_POST['id_paciente'] : 0;

        $volver = "index.php?route=citas_crear&horario={$idHorario}&fecha=" . urlencode($fecha);

        $errores = [];

        // --- Horario ---
        $horario = $idHorario > 0 ? (new HorarioService())->porId($idHorario) : null;
        if (!$horario) {
            $errores[] = "Elija un horario válido.";
        } else {
            $volver .= '&especialidad=' . (int)$horario['id_especialidad']
                . '&medico=' . (int)$horario['id_medico'];
        }

        // --- Fecha: futura, del día del horario y dentro de su vigencia ---
        if ($horario) {
            if (!Horario::vigente($horario['fecha_fin'])) {
                $errores[] = "Ese horario venció el " . date('d/m/Y', strtotime($horario['fecha_fin'])) . ".";
            } else {
                if ($fecha === '') {
                    $fecha = $this->proximaFecha($horario['dia_semana'], $horario['hora_fin'], (int)$horario['duracion_cita']);
                }
                $err = null;
                $fechaOk = $this->validarFecha(
                    $fecha, $horario['dia_semana'], $horario['fecha_fin'], $err,
                    $horario['fecha_inicio'] ?? null
                );
                if ($err) {
                    $errores[] = $err;
                } else {
                    $fecha = $fechaOk;
                }
            }
        }

        // --- Motivo (la columna motivo de cita es VARCHAR(300)) ---
        if (mb_strlen($motivo) > 300) {
            $motivo = mb_substr($motivo, 0, 300);
        }

        // --- Paciente ---
        if ($esPaciente) {
            $idPaciente = (new PacienteService())->idDeCuenta($_SESSION['user_id']);
            if ($idPaciente <= 0) {
                $errores[] = "Su cuenta no tiene un paciente vinculado.";
            }
        } elseif ($idPaciente <= 0) {
            $errores[] = "Elija el paciente.";
        } else {
            $activos = array_column((new PacienteService())->activos(), 'id_paciente');
            if (!in_array($idPaciente, $activos, true)) {
                $errores[] = "Ese paciente no existe o no está activo.";
            }
        }

        // --- Ficha: debe existir, estar alineada al horario, no haber pasado y estar libre ---
        $fichaOk = false;
        if ($horario && $fecha !== '' && $ini !== '' && $fin !== '' && !$errores) {
            $inicioTs = strtotime($fecha . ' ' . $ini);

            if ($inicioTs !== false && $inicioTs < time()) {
                $errores[] = "Esa hora ya pasó. Elija una ficha disponible.";
            } else {
                foreach ($this->model->disponibilidad($horario, $fecha) as $f) {
                    if ($f['inicio'] === $ini && $f['fin'] === $fin) {
                        $fichaOk = true;
                        if ($f['ocupada']) {
                            $errores[] = "Esa ficha de {$ini} a {$fin} ya está ocupada ({$f['estado']}).";
                        }
                        break;
                    }
                }
                if (!$fichaOk && !$errores) {
                    $errores[] = "La hora elegida no corresponde a ninguna ficha de ese horario.";
                }
            }
        }

        // --- Día bloqueado: se avisa aquí para no llegar al error del trigger
        //     trg_validar_cita (fn_dia_bloqueado) ---
        if ($horario && $fecha !== '' && $ini !== '' && $fin !== '' && !$errores
            && $this->model->diaBloqueado($horario['id_medico'], $fecha, $ini, $fin)) {
            $errores[] = "El médico no atiende en esa fecha (día bloqueado).";
        }

        if ($errores) {
            $_SESSION['mensaje_error'] = implode(' ', $errores);
            header("Location: " . $volver);
            exit;
        }

        try {
            $this->model->crear([
                'id_horario'   => $horario['id_horario'],
                'id_paciente'  => $idPaciente,
                'id_medico'    => $horario['id_medico'],
                'id_cuenta_registro' => (int)$_SESSION['user_id'],
                'fecha'        => $fecha,
                'hora_inicio'  => substr($ini, 0, 5) . ':00',
                'hora_fin'     => substr($fin, 0, 5) . ':00',
                'motivo'       => $motivo,
            ]);
            $_SESSION['mensaje_exito'] = "Cita reservada correctamente (estado: Pendiente).";
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo programar la cita: " . ErroresBD::mensaje($e);
        }

        header("Location: " . $volver);
        exit;
    }

    // ----------------------------------------------------------------
    // CONFIRMAR (solo admin y recepcionista)
    // ----------------------------------------------------------------
    public function confirmar() {
        Permisos::exigir('citas.gestionar');
        if (!Permisos::esAdministrador() && !Permisos::esRecepcionista()) {
            $_SESSION['mensaje_error'] = "Solo el administrador o la recepcionista pueden confirmar citas.";
            header("Location: index.php?route=citas");
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=citas");
            exit;
        }

        $id = (int)($_POST['id_cita'] ?? 0);
        try {
            $ok = $id > 0 && $this->model->confirmar($id);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $ok = false;
        }
        if ($ok) {
            $_SESSION['mensaje_exito'] = "Cita confirmada correctamente.";
        } else {
            $_SESSION['mensaje_error'] = "La cita no existe o no está en estado Pendiente.";
        }

        header("Location: index.php?route=citas");
        exit;
    }

    // ----------------------------------------------------------------
    // MARCAR ATENDIDA (solo el médico, citas Confirmadas)
    // ----------------------------------------------------------------
    public function atender() {
        Permisos::exigir('citas.ver');
        if (!Permisos::esMedico()) {
            $_SESSION['mensaje_error'] = "Solo el médico puede atender una cita.";
            header("Location: index.php?route=citas");
            exit;
        }

        // «Atender» ya no marca la cita directamente: lleva al formulario de
        // registro de la consulta, que al guardarse la marca como Atendida.
        $id = ctype_digit($_POST['id_cita'] ?? '') ? (int)$_POST['id_cita']
            : (ctype_digit($_GET['id_cita'] ?? '') ? (int)$_GET['id_cita'] : 0);
        if ($id > 0) {
            header("Location: index.php?route=consulta_crear&id_cita=" . $id);
            exit;
        }

        header("Location: index.php?route=citas");
        exit;
    }

    // ----------------------------------------------------------------
    // MARCAR INASISTENCIA (médico con sus citas; personal administrativo)
    // ----------------------------------------------------------------
    public function inasistencia() {
        Permisos::exigir('citas.ver');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=citas");
            exit;
        }

        $esMedico = Permisos::esMedico();
        $esStaff  = !$esMedico && !Permisos::esPaciente();

        if (!$esMedico && !$esStaff) {
            $_SESSION['mensaje_error'] = "No tiene permiso para marcar inasistencias.";
            header("Location: index.php?route=citas");
            exit;
        }

        $id       = ctype_digit($_POST['id_cita'] ?? '') ? (int)$_POST['id_cita'] : 0;
        $idMedico = $esMedico ? (new MedicoService())->idDeCuenta($_SESSION['user_id']) : 0;

        try {
            $ok = $id > 0
                && (!$esMedico || $idMedico > 0)
                && $this->model->marcarInasistencia($id, $idMedico);
            if ($ok) {
                $_SESSION['mensaje_exito'] = "La cita se marcó como «No asistió».";
            } else {
                $_SESSION['mensaje_error'] = "No se pudo marcar la inasistencia: la cita no existe, "
                    . "ya cambió de estado, no es de su agenda o su hora aún no ha comenzado.";
            }
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo marcar la inasistencia: " . ErroresBD::mensaje($e);
        }

        header("Location: index.php?route=citas");
        exit;
    }

    // ----------------------------------------------------------------
    // CANCELAR (admin, recepcionista y el paciente solo de la suya)
    // ----------------------------------------------------------------
    public function cancelar() {
        Permisos::exigir(['citas.gestionar', 'citas.reservar']);
        if (!Permisos::esAdministrador() && !Permisos::esRecepcionista() && !Permisos::esPaciente()) {
            $_SESSION['mensaje_error'] = "No tiene permiso para cancelar citas.";
            header("Location: index.php?route=citas");
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=citas");
            exit;
        }

        $id   = ctype_digit($_POST['id_cita'] ?? '') ? (int)$_POST['id_cita'] : 0;
        $motivo = trim($_POST['motivo_cancelacion'] ?? '');
        if (mb_strlen($motivo) > 300) {
            $motivo = mb_substr($motivo, 0, 300);
        }

        // El motivo es obligatorio: es la justificación de la cancelación.
        if ($motivo === '') {
            $_SESSION['mensaje_error'] = "Indica el motivo de la cancelación.";
            header("Location: index.php?route=citas");
            exit;
        }

        // El paciente solo puede cancelar las citas que son suyas.
        $idPaciente = 0;
        if (Permisos::esPaciente()) {
            $idPaciente = (new PacienteService())->idDeCuenta($_SESSION['user_id']);
        }

        try {
            $resultado = ($id > 0 && ($idPaciente > 0 || !Permisos::esPaciente()))
                ? $this->model->cancelar($id, $idPaciente, $motivo)
                : 'no_existe';
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $resultado = 'error';
        }

        switch ($resultado) {
            case 'ok':
                $_SESSION['mensaje_exito'] = "Cita cancelada: se registró el motivo y la ficha quedó libre "
                    . "para volver a reservarse.";
                break;
            case 'inasistencia':
                $_SESSION['mensaje_exito'] = "Ya pasó la hora de la cita y seguía Pendiente: "
                    . "quedó registrada como «No asistió» y ya no se puede cancelar.";
                break;
            case 'estado':
                $_SESSION['mensaje_error'] = Permisos::esPaciente()
                    ? "Solo puede cancelar su cita mientras esté Programada (Pendiente)."
                    : "Solo se pueden cancelar citas en estado Pendiente o Confirmada.";
                break;
            case 'pasada':
                $_SESSION['mensaje_error'] = "Ya pasó la fecha y hora de atención: la cita ya no se puede cancelar.";
                break;
            case 'error':
                $_SESSION['mensaje_error'] = "No se pudo cancelar la cita. Intente nuevamente.";
                break;
            default:
                $_SESSION['mensaje_error'] = "La cita no existe o no le pertenece.";
                break;
        }

        header("Location: index.php?route=citas");
        exit;
    }

    // ----------------------------------------------------------------
    // REPROGRAMAR (admin y recepcionista)
    // ----------------------------------------------------------------
    public function reprogramar() {
        Permisos::exigir('citas.gestionar');
        if (!Permisos::esAdministrador() && !Permisos::esRecepcionista()) {
            $_SESSION['mensaje_error'] = "Solo el administrador o la recepcionista pueden reprogramar citas.";
            header("Location: index.php?route=citas");
            exit;
        }

        $idCita = ctype_digit($_GET['id_cita'] ?? '') ? (int)$_GET['id_cita'] : 0;
        $cita   = $idCita > 0 ? $this->model->obtenerDetalle($idCita) : null;
        if (!$cita) {
            $_SESSION['mensaje_error'] = "La cita que intenta reprogramar no existe.";
            header("Location: index.php?route=citas");
            exit;
        }

        $reprogramable = in_array($cita['estado'], ['Pendiente', 'Confirmada'], true)
            && strtotime($cita['fecha'] . ' ' . $cita['hora_inicio']) > time();

        $horarios = [];
        if ($reprogramable) {
            $horarios = (new HorarioService())->listar([
                'medico'       => (int)$cita['id_medico'],
                'especialidad' => (int)$cita['id_especialidad'],
                'estado'       => 'Activo',
                'vigente'      => true,
                'medicoActivo' => true,
            ]);
        }

        $idHorario = ctype_digit($_GET['horario'] ?? '') ? (int)$_GET['horario'] : 0;
        $fecha     = trim($_GET['fecha'] ?? '');
        $horario   = null;
        $fichas    = [];
        $errorDisp = null;
        $diaBloqueado = false;

        if ($idHorario > 0 && $reprogramable) {
            $horario = (new HorarioService())->porId($idHorario);
            if (!$horario
                || (int)$horario['id_medico'] !== (int)$cita['id_medico']
                || (int)$horario['id_especialidad'] !== (int)$cita['id_especialidad']
                || !Horario::vigente($horario['fecha_fin'] ?? null)) {
                $errorDisp = "El horario elegido no está disponible para este médico.";
                $horario = null;
            }
        }

        if ($horario) {
            if ($fecha === '') {
                $fecha = $this->proximaFecha($horario['dia_semana'], $horario['hora_fin'], (int)$horario['duracion_cita']);
            }
            $fechaOk = $this->validarFecha(
                $fecha, $horario['dia_semana'], $horario['fecha_fin'], $errorDisp,
                $horario['fecha_inicio'] ?? null
            );
            if ($fechaOk !== null) {
                $fecha  = $fechaOk;
                $fichas = $this->model->disponibilidad($horario, $fecha);
                if (empty($fichas)
                    && $this->model->diaBloqueado(
                        (int)$horario['id_medico'],
                        $fecha,
                        $horario['hora_inicio'],
                        $horario['hora_fin']
                    )) {
                    $diaBloqueado = true;
                }
            } else {
                $fecha = '';
            }
        } else {
            $fecha = '';
        }

        $colores      = (new ConfiguracionService())->getColoresPersonalizados();
        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/citas/reprogramar.php';
    }

    public function reprogramarGuardar() {
        Permisos::exigir('citas.gestionar');
        if (!Permisos::esAdministrador() && !Permisos::esRecepcionista()) {
            $_SESSION['mensaje_error'] = "Solo el administrador o la recepcionista pueden reprogramar citas.";
            header("Location: index.php?route=citas");
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=citas");
            exit;
        }

        $idCita    = ctype_digit($_POST['id_cita'] ?? '') ? (int)$_POST['id_cita'] : 0;
        $idHorario = ctype_digit($_POST['horario'] ?? '') ? (int)$_POST['horario'] : 0;
        $fecha     = trim($_POST['fecha'] ?? '');
        $ini       = trim($_POST['hora_inicio'] ?? '');
        $fin       = trim($_POST['hora_fin'] ?? '');

        $cita = $idCita > 0 ? $this->model->obtenerDetalle($idCita) : null;
        if (!$cita) {
            $_SESSION['mensaje_error'] = "La cita que intenta reprogramar no existe.";
            header("Location: index.php?route=citas");
            exit;
        }

        if (!in_array($cita['estado'], ['Pendiente', 'Confirmada'], true)
            || strtotime($cita['fecha'] . ' ' . $cita['hora_inicio']) <= time()) {
            $_SESSION['mensaje_error'] = "Solo se pueden reprogramar citas Pendientes o Confirmadas que aún no han comenzado.";
            header("Location: index.php?route=citas");
            exit;
        }

        $horario = $idHorario > 0 ? (new HorarioService())->porId($idHorario) : null;
        $errores = [];

        if (!$horario) {
            $errores[] = "Elija un horario válido.";
        } else {
            if ((int)$horario['id_medico'] !== (int)$cita['id_medico']
                || (int)$horario['id_especialidad'] !== (int)$cita['id_especialidad']) {
                $errores[] = "El nuevo horario debe ser del mismo médico y especialidad.";
            }
            if (!Horario::vigente($horario['fecha_fin'] ?? null)) {
                $errores[] = "Ese horario ya venció.";
            }
        }

        if ($horario && !$errores) {
            $errFecha = null;
            $fechaOk  = $this->validarFecha(
                $fecha, $horario['dia_semana'], $horario['fecha_fin'], $errFecha,
                $horario['fecha_inicio'] ?? null
            );
            if ($errFecha) {
                $errores[] = $errFecha;
            } else {
                $fecha = $fechaOk;
            }
        }

        if (!$errores && $horario) {
            $inicioTs = strtotime($fecha . ' ' . $ini);
            if ($inicioTs === false || $inicioTs <= time()) {
                $errores[] = "La nueva fecha y hora deben ser futuras.";
            } else {
                $fichaOk = false;
                foreach ($this->model->disponibilidad($horario, $fecha) as $f) {
                    if ($f['inicio'] === $ini && $f['fin'] === $fin) {
                        $fichaOk = true;
                        if ($f['ocupada']) {
                            $errores[] = "Esa ficha ya está ocupada ({$f['estado']}).";
                        }
                        break;
                    }
                }
                if (!$fichaOk && !$errores) {
                    $errores[] = "La hora elegida no corresponde a ninguna ficha de ese horario.";
                }
            }
        }

        if (!$errores && $horario
            && $this->model->diaBloqueado((int)$horario['id_medico'], $fecha, $ini, $fin)) {
            $errores[] = "El médico no atiende en esa fecha (día bloqueado).";
        }

        if ($errores) {
            $_SESSION['mensaje_error'] = implode(' ', $errores);
            $volver = "index.php?route=citas_reprogramar&id_cita={$idCita}"
                . "&horario={$idHorario}&fecha=" . urlencode($fecha);
            header("Location: " . $volver);
            exit;
        }

        try {
            $ok = $this->model->reprogramar(
                $idCita,
                (int)$horario['id_horario'],
                (int)$horario['id_medico'],
                $fecha,
                substr($ini, 0, 5) . ':00',
                substr($fin, 0, 5) . ':00',
                (int)$_SESSION['user_id']
            );
            if ($ok) {
                $_SESSION['mensaje_exito'] = "Cita reprogramada. Queda Pendiente hasta que recepción la confirme.";
            } else {
                $_SESSION['mensaje_error'] = "No se pudo reprogramar: la cita cambió de estado o ya no existe.";
            }
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo reprogramar la cita: " . ErroresBD::mensaje($e);
        }

        header("Location: index.php?route=citas");
        exit;
    }

    // ----------------------------------------------------------------
    // AUXILIARES
    // ----------------------------------------------------------------
    /** Próximo día (o el de hoy si aún queda alguna ficha por empezar) de la semana dada. */
    private function proximaFecha($diaSemana, $horaFin, $duracion = 0) {
        $dias = ['Domingo' => 0, 'Lunes' => 1, 'Martes' => 2, 'Miércoles' => 3,
                 'Jueves' => 4, 'Viernes' => 5, 'Sábado' => 6];
        $objetivo  = $dias[$diaSemana] ?? 1;
        $hoy       = new DateTime('today');
        $diferencia = ($objetivo - (int)$hoy->format('w') + 7) % 7;

        // Si hoy es el día pero ya empezó la última ficha (o el horario terminó),
        // se pasa a la próxima semana.
        if ($diferencia === 0) {
            $finHorario = new DateTime('today ' . substr($horaFin, 0, 5));
            $ultimaFicha = clone $finHorario;
            if ($duracion > 0) {
                $ultimaFicha->modify('-' . $duracion . ' minutes');
            }
            if (new DateTime('now') >= $ultimaFicha) {
                $diferencia = 7;
            }
        }
        return $hoy->modify("+$diferencia days")->format('Y-m-d');
    }

    /**
     * Valida que la fecha exista, no sea pasada, caiga en el día del horario
     * y no supere la fecha límite de vigencia del horario.
     * Devuelve la fecha (Y-m-d) o null; en $error deja el mensaje.
     */
    private function validarFecha($fecha, $diaSemana, $fechaFin, &$error, $fechaInicio = null) {
        $error = null;
        $d = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$fecha || !$d || $d->format('Y-m-d') !== $fecha) {
            $error = "La fecha no es válida.";
            return null;
        }

        $dias = ['Domingo' => 0, 'Lunes' => 1, 'Martes' => 2, 'Miércoles' => 3,
                 'Jueves' => 4, 'Viernes' => 5, 'Sábado' => 6];
        if ((int)$d->format('w') !== ($dias[$diaSemana] ?? -2)) {
            $error = "El horario es de {$diaSemana}: la fecha elegida debe ser un/a {$diaSemana}.";
            return null;
        }
        if ($d->format('Y-m-d') < date('Y-m-d')) {
            $error = "La fecha de la cita no puede ser pasada.";
            return null;
        }
        if ($fechaInicio !== null && $fecha < $fechaInicio) {
            $error = "Ese horario empieza el " . date('d/m/Y', strtotime($fechaInicio)) . ".";
            return null;
        }
        if ($fechaFin !== null && $fecha > $fechaFin) {
            $error = "Ese horario está disponible hasta el " . date('d/m/Y', strtotime($fechaFin)) . ".";
            return null;
        }
        return $fecha;
    }
}
