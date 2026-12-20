<?php
require_once __DIR__ . '/../helpers/Permisos.php';
require_once __DIR__ . '/../helpers/ErroresBD.php';
require_once __DIR__ . '/../services/BloqueoAgendaService.php';
require_once __DIR__ . '/../services/ConfiguracionService.php';

/**
 * Módulo "Bloqueo de Agenda" (solo personal: administrador y recepcionista).
 */
class BloqueoAgendaController {
    private $model;

    public function __construct() {
        $this->model = new BloqueoAgendaService();
    }

    public function index() {
        $this->exigirAcceso();

        $hoy  = date('Y-m-d');
        $anio = (int)date('Y');
        $mes  = (int)date('n');

        $mesParam = trim($_GET['mes'] ?? '');
        if (preg_match('/^(\d{4})-(\d{2})$/', $mesParam, $m)) {
            $anioParam = (int)$m[1];
            $mesParamN = (int)$m[2];
            if ($anioParam >= 2000 && $anioParam <= 2100 && $mesParamN >= 1 && $mesParamN <= 12) {
                $anio = $anioParam;
                $mes  = $mesParamN;
            }
        }

        $idMedico = ctype_digit($_GET['medico'] ?? '') ? (int)$_GET['medico'] : 0;
        $medicos  = $this->model->medicos();
        if ($idMedico > 0) {
            $idsValidos = array_map('intval', array_column($medicos, 'id_medico'));
            if (!in_array($idMedico, $idsValidos, true)) {
                $idMedico = 0;
            }
        }

        $horarios     = $idMedico > 0 ? $this->model->horariosDisponibles($idMedico) : [];
        $calendario   = $this->model->calendarioMes($anio, $mes, $idMedico);
        $bloqueosJs   = $this->model->bloqueosParaJs($idMedico);

        $horariosJs = [];
        foreach ($horarios as $h) {
            $horariosJs[] = [
                'id_horario'      => (int)$h['id_horario'],
                'id_medico'       => (int)$h['id_medico'],
                'dia_semana_num'  => (int)$h['dia_semana_num'],
                'dia_semana'      => mb_strtolower($h['dia_semana']),
                'hora_inicio'     => $h['hora_inicio_corta'],
                'hora_fin'        => $h['hora_fin_corta'],
                'especialidad'    => $h['especialidad'],
                'etiqueta'        => $h['etiqueta_horario'],
                'fecha_inicio'    => $h['fecha_inicio'],
                'fecha_fin'       => $h['fecha_fin'],
                'rango_fechas'    => $h['rango_fechas'],
            ];
        }

        $feriadosJs = [];
        for ($y = $anio - 1; $y <= $anio + 2; $y++) {
            $feriadosJs += BloqueoAgendaService::feriados($y);
        }

        $medicoSel = null;
        foreach ($medicos as $m) {
            if ((int)$m['id_medico'] === $idMedico) {
                $medicoSel = $m;
                break;
            }
        }

        $colores      = (new ConfiguracionService())->getColoresPersonalizados();
        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/bloqueo_agenda/index.php';
    }

    public function guardar() {
        $this->exigirAcceso();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=bloqueo_agenda");
            exit;
        }

        $idMedico      = ctype_digit($_POST['id_medico'] ?? '') ? (int)$_POST['id_medico'] : 0;
        $idHorario     = ctype_digit($_POST['id_horario'] ?? '') ? (int)$_POST['id_horario'] : 0;
        $bloquearTodos = !empty($_POST['bloquear_todos']);
        $motivo        = trim((string)($_POST['motivo'] ?? ''));
        $fechas        = $_POST['fechas'] ?? [];
        if (!is_array($fechas)) {
            $fechas = [];
        }

        $volver = 'index.php?route=bloqueo_agenda';
        if ($idMedico > 0) {
            $volver .= '&medico=' . $idMedico;
        }
        $volver = $this->agregarMesVolver($volver);

        try {
            $res = $this->model->guardarBloqueos(
                $idMedico,
                $idHorario,
                $fechas,
                $bloquearTodos,
                (int)($_SESSION['user_id'] ?? 0),
                $motivo
            );

            if (!empty($res['error'])) {
                $_SESSION['mensaje_error'] = $res['error'];
            } else {
                $partes = [];
                if (!empty($res['todos'])) {
                    $partes[] = 'Se bloquearon todos los días disponibles del horario.';
                } elseif ((int)($res['insertados'] ?? 0) > 0) {
                    $partes[] = 'Se bloquearon ' . (int)$res['insertados'] . ' día(s) del horario.';
                }
                if ((int)($res['omitidos'] ?? 0) > 0) {
                    $partes[] = (int)$res['omitidos'] . ' fecha(s) ya estaban bloqueadas.';
                }
                if ((int)($res['canceladas'] ?? 0) > 0) {
                    $partes[] = 'Se cancelaron ' . (int)$res['canceladas'] . ' cita(s) en esas fechas.';
                }
                if (!$partes) {
                    $partes[] = 'No se registraron nuevos bloqueos.';
                }
                $_SESSION['mensaje_exito'] = implode(' ', $partes);
            }
        } catch (Throwable $e) {
            error_log('Bloqueo de agenda: ' . $e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo guardar el bloqueo: " . ErroresBD::mensaje($e);
        }

        header("Location: " . $volver);
        exit;
    }

    /** Guarda el bloqueo general creado con el botón «Bloqueo +». */
    public function guardarGeneral() {
        $this->exigirAcceso();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=bloqueo_agenda");
            exit;
        }

        $todosMedicos = !empty($_POST['bloquear_todos_medicos']);
        $idsMedicos   = $_POST['medicos'] ?? [];
        if (!is_array($idsMedicos)) {
            $idsMedicos = [];
        }
        $fechaDesde = trim((string)($_POST['fecha_desde'] ?? ''));
        $fechaHasta = trim((string)($_POST['fecha_hasta'] ?? ''));
        $todoDia    = !empty($_POST['todo_dia']);
        $horaInicio = trim((string)($_POST['hora_inicio'] ?? ''));
        $horaFin    = trim((string)($_POST['hora_fin'] ?? ''));
        $motivo     = trim((string)($_POST['motivo'] ?? ''));

        $volver = 'index.php?route=bloqueo_agenda';
        $volver = $this->agregarMesVolver($volver);
        $idMedicoVolver = ctype_digit($_POST['volver_medico'] ?? '') ? (int)$_POST['volver_medico'] : 0;
        if ($idMedicoVolver > 0) {
            $volver .= '&medico=' . $idMedicoVolver;
        }

        try {
            $res = $this->model->guardarBloqueoGeneral(
                $todosMedicos,
                $idsMedicos,
                $fechaDesde,
                $fechaHasta,
                $todoDia,
                $horaInicio,
                $horaFin,
                $motivo,
                (int)($_SESSION['user_id'] ?? 0)
            );

            if (!empty($res['error'])) {
                $_SESSION['mensaje_error'] = $res['error'];
            } else {
                $partes = [];
                if ((int)($res['insertados'] ?? 0) > 0) {
                    if (!empty($res['global'])) {
                        $partes[] = 'Se bloqueó la agenda de todos los médicos.';
                    } else {
                        $partes[] = 'Se registró el bloqueo para ' . (int)$res['insertados'] . ' médico(s).';
                    }
                }
                if ((int)($res['omitidos'] ?? 0) > 0) {
                    $partes[] = (int)$res['omitidos'] . ' bloqueo(s) ya existían.';
                }
                if ((int)($res['canceladas'] ?? 0) > 0) {
                    $partes[] = 'Se cancelaron ' . (int)$res['canceladas'] . ' cita(s) en esas fechas.';
                }
                if (!$partes) {
                    $partes[] = 'No se registraron nuevos bloqueos.';
                }
                $_SESSION['mensaje_exito'] = implode(' ', $partes);
            }
        } catch (Throwable $e) {
            error_log('Bloqueo general de agenda: ' . $e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo guardar el bloqueo: " . ErroresBD::mensaje($e);
        }

        header("Location: " . $volver);
        exit;
    }

    /** Agrega el mes de la vista actual al redireccionamiento, si es válido. */
    private function agregarMesVolver($volver) {
        $mes = trim((string)($_POST['volver_mes'] ?? ''));
        if (preg_match('/^\d{4}-\d{2}$/', $mes)) {
            $anioMes = (int)substr($mes, 0, 4);
            $numMes  = (int)substr($mes, 5, 2);
            if ($anioMes >= 2000 && $anioMes <= 2100 && $numMes >= 1 && $numMes <= 12) {
                $volver .= '&mes=' . rawurlencode($mes);
            }
        }
        return $volver;
    }

    /** Solo administrador y recepcionista pueden gestionar bloqueos de agenda. */
    private function exigirAcceso() {
        Permisos::exigir('citas.gestionar');
        if (!Permisos::esAdministrador() && !Permisos::esRecepcionista()) {
            $_SESSION['mensaje_error'] = "No tiene permiso para gestionar el bloqueo de agenda.";
            header("Location: index.php?route=" . Permisos::inicio());
            exit;
        }
    }
}
