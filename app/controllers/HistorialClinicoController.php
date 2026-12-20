<?php
require_once __DIR__ . '/../helpers/Permisos.php';
require_once __DIR__ . '/../services/HistorialClinicoService.php';
require_once __DIR__ . '/../services/MedicoService.php';
require_once __DIR__ . '/../services/ConfiguracionService.php';

/**
 * Historial clínico de un paciente: listado de todas sus citas y vista de
 * solo lectura de la consulta y la receta registradas.
 */
class HistorialClinicoController {
    private $model;

    public function __construct() {
        $this->model = new HistorialClinicoService();
    }

    /** Listado de todas las citas del paciente con acceso a su consulta. */
    public function listar() {
        Permisos::exigir('pacientes.ver');
        if (Permisos::esPaciente()) {
            $_SESSION['mensaje_error'] = "No tiene permiso para consultar el historial clínico de otro paciente.";
            header("Location: index.php?route=citas");
            exit;
        }

        $idPaciente = ctype_digit($_GET['id_paciente'] ?? '') ? (int)$_GET['id_paciente'] : 0;
        $paciente   = $idPaciente > 0 ? $this->model->obtenerPaciente($idPaciente) : null;
        if (!$paciente) {
            $_SESSION['mensaje_error'] = "El paciente solicitado no existe.";
            header("Location: index.php?route=pacientes");
            exit;
        }
        $this->exigirAlcanceMedico($idPaciente);

        $citas   = $this->model->listarCitasDePaciente($idPaciente);
        $colores = (new ConfiguracionService())->getColoresPersonalizados();

        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/historial_clinico/listar.php';
    }

    /** Datos de la consulta y la receta de una cita (solo lectura). */
    public function ver() {
        Permisos::exigir('pacientes.ver');
        if (Permisos::esPaciente()) {
            $_SESSION['mensaje_error'] = "No tiene permiso para consultar el historial clínico de otro paciente.";
            header("Location: index.php?route=citas");
            exit;
        }

        $idCita   = ctype_digit($_GET['id_cita'] ?? '') ? (int)$_GET['id_cita'] : 0;
        $detalle  = $idCita > 0 ? $this->model->obtenerDetalleCita($idCita) : null;
        if (!$detalle) {
            $_SESSION['mensaje_error'] = "La cita solicitada no existe.";
            header("Location: index.php?route=pacientes");
            exit;
        }

        $cita       = $detalle['cita'];
        $idPaciente = (int)$cita['id_paciente'];
        $this->exigirAlcanceMedico($idPaciente);

        $paciente = $this->model->obtenerPaciente($idPaciente);
        if (!$paciente) {
            $_SESSION['mensaje_error'] = "El paciente solicitado no existe.";
            header("Location: index.php?route=pacientes");
            exit;
        }

        $consulta = $detalle['consulta'];
        $receta   = $detalle['receta'];
        $colores = (new ConfiguracionService())->getColoresPersonalizados();

        require_once __DIR__ . '/../views/historial_clinico/ver.php';
    }

    /** El médico solo puede ver pacientes que tengan alguna cita con él. */
    private function exigirAlcanceMedico($idPaciente) {
        if (!Permisos::esMedico()) {
            return;
        }
        $idMedico = (int)(new MedicoService())->idDeCuenta($_SESSION['user_id']);
        if ($idMedico <= 0 || !$this->model->tieneCitaConMedico($idPaciente, $idMedico)) {
            $_SESSION['mensaje_error'] = "Ese paciente no pertenece a su lista de pacientes.";
            header("Location: index.php?route=pacientes");
            exit;
        }
    }
}
