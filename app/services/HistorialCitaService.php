<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Paciente.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/Historial_de_cita.php';
require_once __DIR__ . '/CitaService.php';

/**
 * Flujo "Historial de Citas": listado de pacientes y, para cada uno, sus
 * citas con el detalle de los cambios registrados en `historial_cita`.
 * Compone los modelos de paciente, persona, cita e historial de cita.
 */
class HistorialCitaService {
    private $pacienteModel;
    private $personaModel;
    private $historialModel;
    private $citaService;

    public function __construct() {
        $this->pacienteModel  = new Paciente();
        $this->personaModel   = new Persona();
        $this->historialModel = new Historial_de_cita();
        $this->citaService    = new CitaService();
    }

    /** Listado de pacientes con los datos que muestra la tabla principal. */
    public function listarPacientes() {
        $pacientes = $this->pacienteModel->listarTodos();
        $personas  = $this->personaModel->obtenerPorIds(array_column($pacientes, 'id_persona'));

        $filas = [];
        foreach ($pacientes as $pa) {
            $p = $personas[(int)$pa['id_persona']] ?? null;
            if (!$p) {
                continue;
            }
            $filas[] = [
                'id_paciente' => (int)$pa['id_paciente'],
                'codigo'      => $pa['codigo'],
                'nombres'     => $p['nombres'],
                'apellidos'   => $p['apellidos'],
                'ci'          => $p['ci'],
                'estado'      => $p['estado'],
            ];
        }

        usort($filas, function ($a, $b) {
            $cmp = strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['nombres'], (string)$b['nombres']);
        });
        return $filas;
    }

    /** Datos básicos del paciente para la cabecera de su historial. */
    public function obtenerPaciente($idPaciente) {
        $pa = $this->pacienteModel->obtenerPorId($idPaciente);
        if (!$pa) {
            return null;
        }
        $p = $this->personaModel->obtenerPorId($pa['id_persona']);
        if (!$p) {
            return null;
        }
        return [
            'id_paciente' => (int)$pa['id_paciente'],
            'codigo'      => $pa['codigo'],
            'nombres'     => $p['nombres'],
            'apellidos'   => $p['apellidos'],
            'ci'          => $p['ci'],
            'telefono'    => $p['telefono'],
            'estado'      => $p['estado'],
        ];
    }

    /**
     * Citas del paciente (de la más reciente a la más antigua), cada una con
     * su lista de cambios registrados en `historial_cita`.
     */
    public function listarCitasDePaciente($idPaciente) {
        $citas = $this->citaService->listar(['paciente' => (int)$idPaciente]);
        if (!$citas) {
            return [];
        }

        $historial = $this->historialModel->listarPorCitas(array_column($citas, 'id_cita'));
        foreach ($citas as &$cita) {
            $cita['historial'] = $historial[(int)$cita['id_cita']] ?? [];
        }
        unset($cita);

        usort($citas, function ($a, $b) {
            $cmp = strcmp((string)$b['fecha'], (string)$a['fecha']);
            if ($cmp !== 0) {
                return $cmp;
            }
            $cmp = strcmp((string)$b['hora_inicio'], (string)$a['hora_inicio']);
            return $cmp !== 0 ? $cmp : ((int)$b['id_cita'] <=> (int)$a['id_cita']);
        });
        return $citas;
    }
}
