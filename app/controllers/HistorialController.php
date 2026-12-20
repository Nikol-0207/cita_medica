<?php
require_once __DIR__ . '/../helpers/Permisos.php';
require_once __DIR__ . '/../helpers/Paginador.php';
require_once __DIR__ . '/../services/HistorialCitaService.php';
require_once __DIR__ . '/../services/ConfiguracionService.php';

class HistorialController {
    private $model;

    public function __construct() {
        $this->model = new HistorialCitaService();
    }

    /** Listado de pacientes para consultar el historial de sus citas. */
    public function listar() {
        $this->exigirAcceso();

        $pag        = Paginador::cortar($this->model->listarPacientes());
        $pacientes  = $pag['items'];
        $colores    = (new ConfiguracionService())->getColoresPersonalizados();

        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/historial/listar.php';
    }

    /** Listado de citas de un paciente con sus cambios de estado. */
    public function ver() {
        $this->exigirAcceso();

        $idPaciente = ctype_digit($_GET['id_paciente'] ?? '') ? (int)$_GET['id_paciente'] : 0;
        $paciente   = $idPaciente > 0 ? $this->model->obtenerPaciente($idPaciente) : null;

        if (!$paciente) {
            $_SESSION['mensaje_error'] = "El paciente solicitado no existe.";
            header("Location: index.php?route=historial");
            exit;
        }

        $citas   = $this->model->listarCitasDePaciente($idPaciente);
        $colores = (new ConfiguracionService())->getColoresPersonalizados();

        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/historial/ver.php';
    }

    /**
     * El historial de citas lista a todos los pacientes, por lo que se reserva
     * al personal (administrador y recepcionista); médico y paciente tienen
     * sus propios listados acotados.
     */
    private function exigirAcceso() {
        Permisos::exigir('historial.ver');
        if (Permisos::esMedico() || Permisos::esPaciente()) {
            $_SESSION['mensaje_error'] = "No tiene permiso para consultar el historial de citas.";
            header("Location: index.php?route=" . Permisos::inicio());
            exit;
        }
    }
}
