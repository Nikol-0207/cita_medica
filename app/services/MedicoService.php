<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/CuentaUsuario.php';
require_once __DIR__ . '/../models/Rol.php';
require_once __DIR__ . '/../models/Medico.php';
require_once __DIR__ . '/../models/MedicoEspecialidad.php';
require_once __DIR__ . '/../models/Especialidad.php';
require_once __DIR__ . '/../models/Horario.php';

/**
 * Flujos de médicos: ficha, especialidades, cuenta y activación.
 * Compone los modelos de persona, cuenta_usuario, rol, medico,
 * medico_especialidad, especialidades y horario_atencion.
 */
class MedicoService {
    private $db;
    private $personaModel;
    private $cuentaModel;
    private $rolModel;
    private $medicoModel;
    private $medicoEspecialidadModel;
    private $especialidadModel;
    private $horarioModel;

    public function __construct() {
        $this->db                      = Database::getConnection();
        $this->personaModel            = new Persona();
        $this->cuentaModel             = new CuentaUsuario();
        $this->rolModel                = new Rol();
        $this->medicoModel             = new Medico();
        $this->medicoEspecialidadModel = new MedicoEspecialidad();
        $this->especialidadModel       = new Especialidad();
        $this->horarioModel            = new Horario();
    }

    public function especialidadesActivas() {
        $filas = $this->especialidadModel->listarActivas();
        return array_map(function ($e) {
            return [
                'id_especialidad' => $e['id_especialidad'],
                'nombre'          => $e['nombre'],
            ];
        }, $filas);
    }

    /** Id del médico vinculado a una cuenta de usuario (0 si no está vinculado). */
    public function idDeCuenta($idCuenta) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return 0;
        }
        $medico = $this->medicoModel->obtenerPorPersona($cuenta['id_persona']);
        return $medico ? (int)$medico['id_medico'] : 0;
    }

    /** Datos profesionales del médico de la cuenta (para su perfil). */
    public function datosDeCuenta($idCuenta) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return null;
        }
        $persona = $this->personaModel->obtenerPorId($cuenta['id_persona']);
        if (!$persona) {
            return null;
        }
        $medico = $this->medicoModel->obtenerPorPersona($persona['id_persona']);
        if (!$medico) {
            return null;
        }

        $especialidades = $this->nombresEspecialidadesActivas((int)$medico['id_medico']);
        return [
            'id_medico'            => $medico['id_medico'],
            'codigo'               => $medico['codigo'],
            'nombres'              => $persona['nombres'],
            'apellidos'            => $persona['apellidos'],
            'registro_profesional' => $medico['registro_profesional'],
            'telefono'             => $persona['telefono'],
            'correo'               => $persona['correo'],
            'ci'                   => $persona['ci'],
            'estado'               => $persona['estado'],
            'especialidades'       => $especialidades ? implode(' | ', $especialidades) : null,
        ];
    }

    public function existeRegistro($registro) {
        return $this->medicoModel->existeRegistro($registro);
    }

    public function existeCi($ci) {
        return $this->personaModel->existeCi($ci);
    }

    /** ¿Otra persona médica ya usa ese CI? */
    public function existeCiDeOtro($ci, $idMedico) {
        $persona = $this->personaModel->obtenerPorCi($ci);
        if (!$persona) {
            return false;
        }
        $medico = $this->medicoModel->obtenerPorPersona($persona['id_persona']);
        return $medico && (int)$medico['id_medico'] !== (int)$idMedico;
    }

    /** ¿Otra persona médica ya usa ese correo? */
    public function existeCorreoDeOtro($correo, $idMedico) {
        $persona = $this->personaModel->obtenerPorCorreo($correo);
        if (!$persona) {
            return false;
        }
        $medico = $this->medicoModel->obtenerPorPersona($persona['id_persona']);
        return $medico && (int)$medico['id_medico'] !== (int)$idMedico;
    }

    /** El médico solo actualiza su celular desde su perfil. */
    public function actualizarContacto($idCuenta, $telefono) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return 0;
        }
        return $this->personaModel->actualizar($cuenta['id_persona'], [
            'telefono' => $telefono,
        ]);
    }

    /** Ficha completa para la pantalla "Ver información". */
    public function obtenerDetalle($idMedico) {
        $medico = $this->medicoModel->obtenerPorId($idMedico);
        if (!$medico) {
            return null;
        }
        $persona = $this->personaModel->obtenerPorId($medico['id_persona']);
        if (!$persona) {
            return null;
        }
        $cuenta = $this->cuentaModel->obtenerPorPersona($persona['id_persona']);

        return [
            'id_medico'            => $medico['id_medico'],
            'id_persona'           => $medico['id_persona'],
            'id_cuenta_usuario'    => $cuenta['id_cuenta_usuario'] ?? null,
            'codigo'               => $medico['codigo'],
            'nombres'              => $persona['nombres'],
            'apellidos'            => $persona['apellidos'],
            'ci'                   => $persona['ci'],
            'registro_profesional' => $medico['registro_profesional'],
            'telefono'             => $persona['telefono'],
            'correo'               => $persona['correo'],
            'estado'               => $persona['estado'],
            'fecha_registro'       => $persona['fecha_registro'],
            'usuario'              => $cuenta['nombre_usuario'] ?? null,
            'correo_cuenta'        => $persona['correo'],
        ];
    }

    /** Especialidades activas asignadas al médico. */
    public function especialidadesDe($idMedico) {
        $asignadas = $this->medicoEspecialidadModel->listarPorMedico($idMedico, true);
        $especialidades = $this->mapaEspecialidades();
        $filas = [];
        foreach ($asignadas as $me) {
            $esp = $especialidades[(int)$me['id_especialidad']] ?? null;
            if (!$esp) {
                continue;
            }
            $filas[] = [
                'id_especialidad' => $esp['id_especialidad'],
                'nombre'          => $esp['nombre'],
            ];
        }
        usort($filas, function ($a, $b) {
            return strcmp((string)$a['nombre'], (string)$b['nombre']);
        });
        return $filas;
    }

    /**
     * Opciones para el formulario: especialidades activas y también las que el
     * médico ya tiene asignadas (aunque estén inactivas).
     */
    public function especialidadesParaEditar($idMedico) {
        $asignadas = [];
        foreach ($this->medicoEspecialidadModel->listarPorMedico($idMedico, false) as $me) {
            $asignadas[(int)$me['id_especialidad']] = true;
        }

        $filas = [];
        foreach ($this->especialidadModel->listarTodas() as $esp) {
            $id = (int)$esp['id_especialidad'];
            if ($esp['estado'] === 'Activo' || isset($asignadas[$id])) {
                $filas[] = [
                    'id_especialidad' => $esp['id_especialidad'],
                    'nombre'          => $esp['nombre'],
                    'estado'          => $esp['estado'],
                ];
            }
        }
        usort($filas, function ($a, $b) {
            return strcmp((string)$a['nombre'], (string)$b['nombre']);
        });
        return $filas;
    }

    public function existeRegistroDeOtro($registro, $idMedico) {
        return $this->medicoModel->existeRegistro($registro, $idMedico);
    }

    /**
     * Actualiza los datos de la ficha y sincroniza sus especialidades.
     * Una asignación con horarios no se elimina: se marca Inactiva.
     */
    public function actualizar($idMedico, array $d, array $especialidades) {
        $this->db->beginTransaction();
        try {
            $medico = $this->medicoModel->obtenerPorId($idMedico);
            if ($medico) {
                $this->personaModel->actualizar($medico['id_persona'], [
                    'nombres'   => $d['nombres'],
                    'apellidos' => $d['apellidos'],
                    'telefono'  => $d['telefono'],
                    'correo'    => $d['correo'],
                ]);
                $this->medicoModel->actualizar($idMedico, [
                    'registro_profesional' => $d['registro_profesional'],
                ]);
            }

            $actuales = [];
            foreach ($this->medicoEspecialidadModel->listarPorMedico($idMedico, false) as $me) {
                $actuales[] = (int)$me['id_especialidad'];
            }
            $actuales = array_values(array_unique($actuales));
            $nuevos   = array_values(array_unique(array_map('intval', $especialidades)));

            // Ya no seleccionadas: eliminar, o desactivar si tienen horarios.
            foreach (array_diff($actuales, $nuevos) as $idEsp) {
                $asignacion = $this->medicoEspecialidadModel->obtener($idMedico, $idEsp);
                $tieneHorarios = $asignacion
                    && $this->horarioModel->existePorMedicoEspecialidad($asignacion['id_medico_especialidad']);
                if ($tieneHorarios) {
                    $this->medicoEspecialidadModel->actualizarEstado($idMedico, $idEsp, 'Inactivo');
                } else {
                    $this->medicoEspecialidadModel->eliminar($idMedico, $idEsp);
                }
            }

            // Nuevas o reactivadas.
            foreach (array_diff($nuevos, $actuales) as $idEsp) {
                $this->medicoEspecialidadModel->asignar($idMedico, $idEsp);
            }

            // Las que siguen seleccionadas pero estaban inactivas se reactivan.
            foreach (array_intersect($actuales, $nuevos) as $idEsp) {
                $this->medicoEspecialidadModel->actualizarEstado($idMedico, $idEsp, 'Activo');
            }

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function existeCorreoCuenta($correo, $excluirIdPersona = 0) {
        return $this->personaModel->existeCorreo($correo, $excluirIdPersona);
    }

    public function existeNombreCuenta($nombre) {
        return $this->cuentaModel->existeNombreUsuario($nombre);
    }

    /** Crea la cuenta de un médico ya registrado. */
    public function crearCuentaParaMedico($idMedico, $usuario, $correo, $hash) {
        $this->db->beginTransaction();
        try {
            $medico = $this->medicoModel->obtenerPorId($idMedico);
            if (!$medico) {
                throw new RuntimeException('El médico ya no existe.');
            }
            $idPersona = (int)$medico['id_persona'];

            if ($this->cuentaModel->existePorPersona($idPersona)) {
                throw new RuntimeException('Ese médico ya tiene una cuenta de usuario vinculada.');
            }

            $rol = $this->rolModel->primeroPorPrefijos(['medic', 'doctor']);
            if (!$rol) {
                throw new RuntimeException('No existe el rol Médico en la tabla rol.');
            }

            $this->personaModel->actualizar($idPersona, ['correo' => $correo]);
            $idCuenta = $this->cuentaModel->crear(
                $idPersona,
                (int)$rol['id_rol'],
                $usuario,
                $hash
            );

            $this->db->commit();
            return $idCuenta;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Lista médicos con sus especialidades activas. Si se filtra por
     * especialidad, solo trae los médicos que la tengan activa.
     */
    public function listar($idEspecialidad = null) {
        $medicos            = $this->medicoModel->listarTodos();
        $personas           = $this->personaModel->obtenerPorIds(array_column($medicos, 'id_persona'));
        $especialidades     = $this->mapaEspecialidades();
        $asignacionesPorMed = [];
        foreach ($this->medicoEspecialidadModel->listarTodos() as $me) {
            $asignacionesPorMed[(int)$me['id_medico']][] = $me;
        }

        $filas = [];
        foreach ($medicos as $medico) {
            $persona = $personas[(int)$medico['id_persona']] ?? null;
            if (!$persona) {
                continue;
            }

            $asignaciones = $asignacionesPorMed[(int)$medico['id_medico']] ?? [];
            $cumpleFiltro = $idEspecialidad === null;
            $nombresEsp   = [];

            foreach ($asignaciones as $me) {
                if ($me['estado'] !== 'Activo') {
                    continue;
                }
                if ($idEspecialidad !== null && (int)$me['id_especialidad'] === (int)$idEspecialidad) {
                    $cumpleFiltro = true;
                }
                $esp = $especialidades[(int)$me['id_especialidad']] ?? null;
                if ($esp) {
                    $nombresEsp[] = $esp['nombre'];
                }
            }

            if (!$cumpleFiltro) {
                continue;
            }

            sort($nombresEsp);
            $filas[] = [
                'id_medico'            => $medico['id_medico'],
                'codigo'               => $medico['codigo'],
                'nombres'              => $persona['nombres'],
                'apellidos'            => $persona['apellidos'],
                'registro_profesional' => $medico['registro_profesional'],
                'telefono'             => $persona['telefono'],
                'correo'               => $persona['correo'],
                'estado'               => $persona['estado'],
                'especialidades'       => $nombresEsp ? implode('|', $nombresEsp) : null,
            ];
        }

        usort($filas, function ($a, $b) {
            $cmp = strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['nombres'], (string)$b['nombres']);
        });
        return $filas;
    }

    /** Activa o desactiva un médico (el estado vive en persona). */
    public function cambiarEstado($idMedico) {
        $medico = $this->medicoModel->obtenerPorId($idMedico);
        if (!$medico) {
            return null;
        }
        return $this->personaModel->alternarEstado($medico['id_persona']);
    }

    /** Crea persona + cuenta + médico + especialidades en una transacción. */
    public function crear(array $d, $hash) {
        $this->db->beginTransaction();
        try {
            $rol = $this->rolModel->primeroPorPrefijos(['medic', 'doctor']);
            if (!$rol) {
                throw new RuntimeException('No existe el rol Médico en la tabla rol.');
            }

            $idPersona = $this->personaModel->crear([
                'ci'        => $d['ci'],
                'nombres'   => $d['nombres'],
                'apellidos' => $d['apellidos'],
                'telefono'  => $d['telefono'],
                'correo'    => $d['correo'],
                'estado'    => 'Activo',
            ]);

            $this->cuentaModel->crear(
                $idPersona,
                (int)$rol['id_rol'],
                $d['usuario_nombre'],
                $hash
            );

            $idMedico = $this->medicoModel->crear($idPersona, $d['registro_profesional']);

            foreach (($d['especialidades'] ?? []) as $idEsp) {
                $this->medicoEspecialidadModel->asignar($idMedico, $idEsp);
            }

            $this->db->commit();
            return $idMedico;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function mapaEspecialidades() {
        $mapa = [];
        foreach ($this->especialidadModel->listarTodas() as $esp) {
            $mapa[(int)$esp['id_especialidad']] = $esp;
        }
        return $mapa;
    }

    private function nombresEspecialidadesActivas($idMedico) {
        $especialidades = $this->mapaEspecialidades();
        $nombres = [];
        foreach ($this->medicoEspecialidadModel->listarPorMedico($idMedico, true) as $me) {
            $esp = $especialidades[(int)$me['id_especialidad']] ?? null;
            if ($esp) {
                $nombres[] = $esp['nombre'];
            }
        }
        sort($nombres);
        return $nombres;
    }
}
