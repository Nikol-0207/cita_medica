<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Consulta.php';
require_once __DIR__ . '/../models/Receta.php';
require_once __DIR__ . '/../models/Cita.php';
require_once __DIR__ . '/../models/Paciente.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/CitaService.php';

/**
 * Flujo de atención médica: registrar la consulta de una cita Confirmada y
 * marcarla como Atendida en la misma transacción. La receta, si se ingresó,
 * se guarda en su propia tabla a través del modelo Receta.
 */
class ConsultaService {
    private $db;
    private $consultaModel;
    private $recetaModel;
    private $citaModel;
    private $citaService;
    private $pacienteModel;
    private $personaModel;

    public function __construct() {
        $this->db            = Database::getConnection();
        $this->consultaModel = new Consulta();
        $this->recetaModel   = new Receta();
        $this->citaModel     = new Cita();
        $this->citaService   = new CitaService();
        $this->pacienteModel = new Paciente();
        $this->personaModel  = new Persona();
    }

    /**
     * Cita que el médico puede atender, con los datos del paciente y la
     * especialidad que se muestran en el formulario y en la receta.
     */
    public function obtenerCitaParaConsulta($idCita, $idMedico) {
        $cita = $this->citaService->obtenerDetalle((int)$idCita);
        if (!$cita || (int)$cita['id_medico'] !== (int)$idMedico) {
            return null;
        }
        $pa = $this->pacienteModel->obtenerPorId((int)$cita['id_paciente']);
        if (!$pa) {
            return null;
        }
        $persona = $this->personaModel->obtenerPorId($pa['id_persona']);
        if (!$persona) {
            return null;
        }
        $paciente = array_merge($pa, $persona);
        $cita['paciente']        = $paciente;
        $cita['paciente_edad']   = $this->calcularEdad($persona['fecha_nacimiento'] ?? null);
        $cita['paciente_nombre'] = trim(($persona['nombres'] ?? '') . ' ' . ($persona['apellidos'] ?? ''));
        return $cita;
    }

    /** ¿Ya se registró la consulta de esta cita? */
    public function existeConsulta($idCita) {
        return $this->consultaModel->existePorCita((int)$idCita);
    }

    /**
     * Inserta la consulta, registra la receta (si tiene contenido) y marca
     * la cita como Atendida. La consulta se inserta primero porque el trigger
     * solo permite registrar consultas de citas Pendientes o Confirmadas.
     */
    public function registrar($idCita, $idMedico, array $d) {
        $cita = $this->obtenerCitaParaConsulta($idCita, $idMedico);
        if (!$cita) {
            throw new RuntimeException('La cita no existe o no pertenece a su agenda.');
        }
        if (($cita['estado'] ?? '') !== 'Confirmada') {
            throw new RuntimeException('Solo se puede registrar la consulta de una cita Confirmada.');
        }
        if ($this->consultaModel->existePorCita($idCita)) {
            throw new RuntimeException('Esta cita ya tiene una consulta registrada.');
        }

        $this->db->beginTransaction();
        try {
            $datos = $d;
            $datos['id_cita'] = (int)$idCita;
            $idConsulta = $this->consultaModel->crear($datos);

            $medicamentos = trim((string)($d['receta_medicamentos'] ?? ''));
            $indicacionesReceta = trim((string)($d['receta_indicaciones'] ?? ''));
            if ($medicamentos !== '' || $indicacionesReceta !== '') {
                $this->recetaModel->crear([
                    'id_consulta'   => $idConsulta,
                    'id_cita'       => (int)$idCita,
                    'medicamentos'  => $medicamentos !== '' ? $medicamentos : null,
                    'indicaciones'  => $indicacionesReceta !== '' ? $indicacionesReceta : null,
                ]);
            }

            if (!$this->citaModel->marcarAtendida((int)$idCita, (int)$idMedico)) {
                throw new RuntimeException('La cita ya no está Confirmada.');
            }

            $this->db->commit();
            return $idConsulta;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Edad en años cumplidos a la fecha de hoy (null si no hay fecha). */
    public function calcularEdad($fechaNacimiento) {
        if (empty($fechaNacimiento)) {
            return null;
        }
        try {
            $nacimiento = new DateTime((string)$fechaNacimiento);
            $hoy        = new DateTime('today');
            if ($nacimiento > $hoy) {
                return null;
            }
            return $nacimiento->diff($hoy)->y;
        } catch (Throwable $e) {
            return null;
        }
    }
}
