<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/CuentaUsuario.php';
require_once __DIR__ . '/../models/Rol.php';
require_once __DIR__ . '/../models/Paciente.php';
require_once __DIR__ . '/../models/Medico.php';
require_once __DIR__ . '/../models/Especialidad.php';
require_once __DIR__ . '/../models/Horario.php';
require_once __DIR__ . '/../models/Cita.php';

/**
 * Datos agregados del panel de administración.
 */
class DashboardService {
    private $personaModel;
    private $cuentaModel;
    private $rolModel;
    private $pacienteModel;
    private $medicoModel;
    private $especialidadModel;
    private $horarioModel;
    private $citaModel;

    public function __construct() {
        $this->personaModel      = new Persona();
        $this->cuentaModel       = new CuentaUsuario();
        $this->rolModel          = new Rol();
        $this->pacienteModel     = new Paciente();
        $this->medicoModel       = new Medico();
        $this->especialidadModel = new Especialidad();
        $this->horarioModel      = new Horario();
        $this->citaModel         = new Cita();
    }

    /** Totales de los widgets del dashboard. */
    public function totales() {
        $recepcionistas = 0;
        $cuentasPorPersona = [];
        foreach ($this->rolModel->listarTodos() as $rol) {
            if (strpos(mb_strtolower((string)$rol['nombre']), 'recepc') === 0) {
                foreach ($this->cuentaModel->listarPorRol($rol['id_rol']) as $c) {
                    $cuentasPorPersona[(int)$c['id_persona']][] = (int)$c['id_cuenta_usuario'];
                }
            }
        }
        if ($cuentasPorPersona) {
            $personas = $this->personaModel->obtenerPorIds(array_keys($cuentasPorPersona));
            foreach ($cuentasPorPersona as $idPersona => $cuentas) {
                if (($personas[(int)$idPersona]['estado'] ?? '') === 'Activo') {
                    $recepcionistas += count($cuentas);
                }
            }
        }

        $pacientes = $this->pacienteModel->listarTodos();
        $personasPacientes = $this->personaModel->obtenerPorIds(array_column($pacientes, 'id_persona'));
        $pacientesActivos = 0;
        foreach ($pacientes as $pa) {
            if (($personasPacientes[(int)$pa['id_persona']]['estado'] ?? '') === 'Activo') {
                $pacientesActivos++;
            }
        }

        $medicos = $this->medicoModel->listarTodos();
        $personasMedicos = $this->personaModel->obtenerPorIds(array_column($medicos, 'id_persona'));
        $medicosActivos = 0;
        foreach ($medicos as $m) {
            if (($personasMedicos[(int)$m['id_persona']]['estado'] ?? '') === 'Activo') {
                $medicosActivos++;
            }
        }

        $especialidades = 0;
        foreach ($this->especialidadModel->listarTodas() as $e) {
            if ($e['estado'] === 'Activo') {
                $especialidades++;
            }
        }

        $horarios = 0;
        foreach ($this->horarioModel->listarTodos() as $h) {
            if ($h['estado'] === 'Activo') {
                $horarios++;
            }
        }

        return [
            'recepcionistas' => $recepcionistas,
            'pacientes'      => $pacientesActivos,
            'medicos'        => $medicosActivos,
            'especialidades' => $especialidades,
            'horarios'       => $horarios,
            'citas'          => $this->citaModel->contarNoCanceladas(),
        ];
    }

    /** Médicos activos para el filtro del calendario. */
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
            return strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
        });
        return $filas;
    }
}
