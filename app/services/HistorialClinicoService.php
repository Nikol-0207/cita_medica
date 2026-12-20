<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Consulta.php';
require_once __DIR__ . '/../models/Receta.php';
require_once __DIR__ . '/CitaService.php';
require_once __DIR__ . '/PacienteService.php';

/**
 * Flujo "Historial clínico": citas de un paciente con su consulta y receta
 * en modo de solo lectura. Compone los modelos de cita, consulta, receta,
 * paciente y persona.
 */
class HistorialClinicoService {
    private $consultaModel;
    private $recetaModel;
    private $citaService;
    private $pacienteService;

    public function __construct() {
        $this->consultaModel   = new Consulta();
        $this->recetaModel     = new Receta();
        $this->citaService     = new CitaService();
        $this->pacienteService = new PacienteService();
    }

    /** Datos básicos del paciente para la cabecera de su historial clínico. */
    public function obtenerPaciente($idPaciente) {
        $pa = $this->pacienteService->obtenerDetalle((int)$idPaciente);
        if (!$pa) {
            return null;
        }
        return [
            'id_paciente'      => (int)$pa['id_paciente'],
            'codigo'           => $pa['codigo'],
            'nombres'          => $pa['nombres'],
            'apellidos'        => $pa['apellidos'],
            'ci'               => $pa['ci'],
            'fecha_nacimiento' => $pa['fecha_nacimiento'],
            'sexo'             => $pa['sexo'],
            'telefono'         => $pa['telefono'],
            'estado'           => $pa['estado'],
        ];
    }

    /** ¿El paciente tiene alguna cita con ese médico? */
    public function tieneCitaConMedico($idPaciente, $idMedico) {
        return $this->pacienteService->tieneCitaConMedico((int)$idPaciente, (int)$idMedico);
    }

    /**
     * Todas las citas del paciente (de la más reciente a la más antigua),
     * indicando si cada una tiene una consulta registrada.
     */
    public function listarCitasDePaciente($idPaciente) {
        $citas = $this->citaService->listar(['paciente' => (int)$idPaciente]);
        if (!$citas) {
            return [];
        }

        usort($citas, function ($a, $b) {
            $cmp = strcmp((string)$b['fecha'], (string)$a['fecha']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp((string)$b['hora_inicio'], (string)$a['hora_inicio']);
            return $cmp !== 0 ? $cmp : ((int)$b['id_cita'] <=> (int)$a['id_cita']);
        });

        $consultas = $this->consultaModel->listarPorCitas(array_column($citas, 'id_cita'));
        foreach ($citas as &$cita) {
            $consulta = $consultas[(int)$cita['id_cita']] ?? null;
            $cita['tiene_consulta'] = $consulta !== null;
            $cita['id_consulta']    = $consulta['id_consulta'] ?? null;
        }
        unset($cita);

        return $citas;
    }

    /**
     * Detalle de una cita con su consulta y receta (si existen).
     * Devuelve null si la cita no existe.
     */
    public function obtenerDetalleCita($idCita) {
        $cita = $this->citaService->obtenerDetalle((int)$idCita);
        if (!$cita) {
            return null;
        }

        $consulta = $this->consultaModel->obtenerPorCita((int)$idCita);
        $receta   = null;
        if ($consulta) {
            $receta = $this->recetaModel->obtenerPorCita((int)$idCita);
            if (!$receta && !empty($consulta['id_consulta'])) {
                $receta = $this->recetaModel->obtenerPorConsulta((int)$consulta['id_consulta']);
            }
        }

        return [
            'cita'     => $cita,
            'consulta' => $consulta,
            'receta'   => $receta,
        ];
    }
}
