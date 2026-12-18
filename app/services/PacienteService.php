<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/CuentaUsuario.php';
require_once __DIR__ . '/../models/Rol.php';
require_once __DIR__ . '/../models/Paciente.php';
require_once __DIR__ . '/../models/InformacionMedica.php';
require_once __DIR__ . '/../models/ContactoEmergencia.php';
require_once __DIR__ . '/../models/Cita.php';

/**
 * Flujos de pacientes: ficha personal, información médica, contactos de
 * emergencia, cuenta de usuario y listados con datos de persona.
 * Compone los modelos de cada tabla involucrada.
 */
class PacienteService {
    private $db;
    private $personaModel;
    private $cuentaModel;
    private $rolModel;
    private $pacienteModel;
    private $infoMedicaModel;
    private $contactoModel;
    private $citaModel;

    public function __construct() {
        $this->db              = Database::getConnection();
        $this->personaModel    = new Persona();
        $this->cuentaModel     = new CuentaUsuario();
        $this->rolModel        = new Rol();
        $this->pacienteModel   = new Paciente();
        $this->infoMedicaModel = new InformacionMedica();
        $this->contactoModel   = new ContactoEmergencia();
        $this->citaModel       = new Cita();
    }

    public function existeCi($ci) {
        return $this->personaModel->existeCi($ci);
    }

    public function existeCorreo($correo) {
        return $this->personaModel->existeCorreo($correo);
    }

    /** Id del paciente vinculado a una cuenta de usuario (0 si no está vinculado). */
    public function idDeCuenta($idCuenta) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return 0;
        }
        $paciente = $this->pacienteModel->obtenerPorPersona($cuenta['id_persona']);
        return $paciente ? (int)$paciente['id_paciente'] : 0;
    }

    /**
     * Datos personales del paciente vinculado a la cuenta.
     * No incluye información médica ni contacto de emergencia.
     */
    public function datosDeCuenta($idCuenta) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return null;
        }
        $p = $this->personaModel->obtenerPorId($cuenta['id_persona']);
        if (!$p) {
            return null;
        }
        $pa = $this->pacienteModel->obtenerPorPersona($p['id_persona']);
        if (!$pa) {
            return null;
        }
        return [
            'id_paciente'      => $pa['id_paciente'],
            'codigo'           => $pa['codigo'],
            'nombres'          => $p['nombres'],
            'apellidos'        => $p['apellidos'],
            'ci'               => $p['ci'],
            'fecha_nacimiento' => $p['fecha_nacimiento'],
            'sexo'             => $p['sexo'],
            'telefono'         => $p['telefono'],
            'correo'           => $p['correo'],
            'direccion'        => $p['direccion'],
            'nro_seguro'       => $pa['nro_seguro'],
            'estado'           => $p['estado'],
        ];
    }

    /** ¿Otra persona con cuenta ya usa ese CI? (se excluye la de la cuenta actual). */
    public function existeCiDeOtro($ci, $idCuenta) {
        $persona = $this->personaModel->obtenerPorCi($ci);
        if (!$persona) {
            return false;
        }
        $cuenta = $this->cuentaModel->obtenerPorPersona($persona['id_persona']);
        return $cuenta && (int)$cuenta['id_cuenta_usuario'] !== (int)$idCuenta;
    }

    /** Actualiza solo los datos personales de la ficha del paciente. */
    public function actualizarDatos($idCuenta, array $d) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return false;
        }

        $this->db->beginTransaction();
        try {
            $this->personaModel->actualizar($cuenta['id_persona'], [
                'nombres'          => $d['nombres'],
                'apellidos'        => $d['apellidos'],
                'ci'               => $d['ci'],
                'fecha_nacimiento' => $d['fecha_nacimiento'],
                'sexo'             => $d['sexo'],
                'telefono'         => $d['telefono'],
                'direccion'        => $d['direccion'],
            ]);

            $paciente = $this->pacienteModel->obtenerPorPersona($cuenta['id_persona']);
            if ($paciente) {
                $seguro = ($d['nro_seguro'] ?? '') !== '' ? $d['nro_seguro'] : null;
                $this->pacienteModel->actualizar($paciente['id_paciente'], [
                    'nro_seguro' => $seguro,
                ]);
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

    /**
     * Ficha completa para la pantalla "Historial médico": datos personales,
     * información médica y datos de la cuenta (si tiene una vinculada).
     */
    public function obtenerDetalle($idPaciente) {
        $pa = $this->pacienteModel->obtenerPorId($idPaciente);
        if (!$pa) {
            return null;
        }
        $p = $this->personaModel->obtenerPorId($pa['id_persona']);
        if (!$p) {
            return null;
        }
        $cuenta = $this->cuentaModel->obtenerPorPersona($p['id_persona']);
        $info   = $this->infoMedicaModel->obtenerPorPaciente($pa['id_paciente']);

        return [
            'id_paciente'                => $pa['id_paciente'],
            'id_persona'                 => $pa['id_persona'],
            'id_cuenta_usuario'          => $cuenta['id_cuenta_usuario'] ?? null,
            'codigo'                     => $pa['codigo'],
            'nombres'                    => $p['nombres'],
            'apellidos'                  => $p['apellidos'],
            'ci'                         => $p['ci'],
            'fecha_nacimiento'           => $p['fecha_nacimiento'],
            'sexo'                       => $p['sexo'],
            'telefono'                   => $p['telefono'],
            'correo'                     => $p['correo'],
            'direccion'                  => $p['direccion'],
            'estado'                     => $p['estado'],
            'fecha_registro'             => $p['fecha_registro'],
            'nro_seguro'                 => $pa['nro_seguro'],
            'observaciones'              => $pa['observaciones'],
            'usuario'                    => $cuenta['nombre_usuario'] ?? null,
            'correo_cuenta'              => $p['correo'],
            'tipo_sangre'                => $info['tipo_sangre'] ?? null,
            'alergias'                   => $info['alergias'] ?? null,
            'enfermedades_cronicas'      => $info['enfermedades_cronicas'] ?? null,
            'medicamentos'               => $info['medicamentos'] ?? null,
            'antecedentes'               => $info['antecedentes'] ?? null,
            'fecha_actualizacion_medica' => $info['fecha_actualizacion'] ?? null,
        ];
    }

    /**
     * Convierte lo guardado en `antecedentes` a una lista de entradas.
     * Acepta el formato nuevo (JSON) y el texto plano de versiones anteriores.
     */
    public function parsearAntecedentes($valor) {
        $valor = trim((string)$valor);
        if ($valor === '') {
            return [];
        }

        $datos = json_decode($valor, true);
        if (is_array($datos)) {
            $lista = [];
            foreach ($datos as $item) {
                if (is_array($item)) {
                    $descripcion = trim((string)($item['descripcion'] ?? ''));
                    $tiempo      = trim((string)($item['tiempo'] ?? ''));
                } else {
                    $descripcion = trim((string)$item);
                    $tiempo      = '';
                }
                if ($descripcion !== '' || $tiempo !== '') {
                    $lista[] = ['descripcion' => $descripcion, 'tiempo' => $tiempo];
                }
            }
            return $lista;
        }

        // Texto plano heredado: cada línea se muestra como un antecedente.
        $lista = [];
        foreach (preg_split('/\r\n|\r|\n/', $valor) as $linea) {
            $linea = trim($linea);
            if ($linea !== '') {
                $lista[] = ['descripcion' => $linea, 'tiempo' => ''];
            }
        }
        return $lista;
    }

    /** Contactos de emergencia registrados para el paciente. */
    public function contactosEmergencia($idPaciente) {
        $filas = $this->contactoModel->listarPorPaciente($idPaciente);
        return array_map(function ($c) {
            return [
                'nombre'     => $c['nombre'],
                'parentesco' => $c['parentesco'],
                'telefono'   => $c['telefono'],
            ];
        }, $filas);
    }

    /** ¿El paciente tiene alguna cita (pasada o futura) con ese médico? */
    public function tieneCitaConMedico($idPaciente, $idMedico) {
        if ((int)$idMedico <= 0) {
            return false;
        }
        return $this->citaModel->tieneCitaConMedico($idPaciente, $idMedico);
    }

    /** ¿Otra persona ya usa ese CI? (excluye la ficha que se está editando). */
    public function existeCiDeOtroPaciente($ci, $idPaciente) {
        $persona = $this->personaModel->obtenerPorCi($ci);
        if (!$persona) {
            return false;
        }
        $paciente = $this->pacienteModel->obtenerPorPersona($persona['id_persona']);
        return $paciente && (int)$paciente['id_paciente'] !== (int)$idPaciente;
    }

    /** ¿Otra persona ya usa ese correo? (excluye la ficha que se está editando). */
    public function existeCorreoDeOtroPaciente($correo, $idPaciente) {
        $persona = $this->personaModel->obtenerPorCorreo($correo);
        if (!$persona) {
            return false;
        }
        $paciente = $this->pacienteModel->obtenerPorPersona($persona['id_persona']);
        return $paciente && (int)$paciente['id_paciente'] !== (int)$idPaciente;
    }

    /**
     * Actualiza la ficha completa del paciente (datos personales, información
     * médica y contactos de emergencia) en una sola transacción.
     */
    public function actualizarDetalle($idPaciente, array $d, array $contactos) {
        $nul = fn($x) => ($x !== '' && $x !== null) ? $x : null;

        $paciente = $this->pacienteModel->obtenerPorId($idPaciente);
        if (!$paciente) {
            throw new RuntimeException('El paciente no existe.');
        }

        $this->db->beginTransaction();
        try {
            $this->personaModel->actualizar($paciente['id_persona'], [
                'nombres'          => $d['nombres'],
                'apellidos'        => $d['apellidos'],
                'ci'               => $d['ci'],
                'fecha_nacimiento' => $d['fecha_nacimiento'],
                'sexo'             => $d['sexo'],
                'telefono'         => $d['telefono'],
                'correo'           => $nul($d['correo']),
                'direccion'        => $d['direccion'],
            ]);

            $this->pacienteModel->actualizar($idPaciente, [
                'nro_seguro'    => $nul($d['nro_seguro']),
                'observaciones' => $nul($d['observaciones']),
            ]);

            if (array_key_exists('tipo_sangre', $d)) {
                $camposMedicos = [
                    'tipo_sangre'           => $d['tipo_sangre'],
                    'alergias'              => $nul($d['alergias'] ?? ''),
                    'enfermedades_cronicas' => $nul($d['enfermedades_cronicas'] ?? ''),
                    'medicamentos'          => $nul($d['medicamentos'] ?? ''),
                    'antecedentes'          => $nul($d['antecedentes'] ?? ''),
                ];
                $info = $this->infoMedicaModel->obtenerPorPaciente($idPaciente);
                if (!$info) {
                    $this->infoMedicaModel->crear(
                        $idPaciente,
                        $camposMedicos['tipo_sangre'],
                        $camposMedicos['alergias'],
                        $camposMedicos['enfermedades_cronicas'],
                        $camposMedicos['medicamentos'],
                        $camposMedicos['antecedentes']
                    );
                } else {
                    $this->infoMedicaModel->actualizarPorPaciente($idPaciente, $camposMedicos);
                }
            }

            $this->contactoModel->eliminarPorPaciente($idPaciente);
            foreach ($contactos as $c) {
                $this->contactoModel->crear(
                    $idPaciente,
                    $c['nombre'],
                    $nul($c['parentesco'] ?? null),
                    $c['telefono']
                );
            }

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Actualiza solo la información médica del paciente. Se usa cuando un
     * médico agrega datos clínicos sin tocar la ficha personal ni contactos.
     */
    public function actualizarInformacionMedica($idPaciente, array $d) {
        $nul = fn($x) => ($x !== '' && $x !== null) ? $x : null;

        $campos = [
            'tipo_sangre'           => $d['tipo_sangre'] ?? null,
            'alergias'              => $nul($d['alergias'] ?? ''),
            'enfermedades_cronicas' => $nul($d['enfermedades_cronicas'] ?? ''),
            'medicamentos'          => $nul($d['medicamentos'] ?? ''),
            'antecedentes'          => $nul($d['antecedentes'] ?? ''),
        ];

        $info = $this->infoMedicaModel->obtenerPorPaciente($idPaciente);
        if (!$info) {
            $this->infoMedicaModel->crear(
                $idPaciente,
                $campos['tipo_sangre'],
                $campos['alergias'],
                $campos['enfermedades_cronicas'],
                $campos['medicamentos'],
                $campos['antecedentes']
            );
            return;
        }
        $this->infoMedicaModel->actualizarPorPaciente($idPaciente, $campos);
    }

    /** Pacientes activos para elegir en el formulario de nueva cita. */
    public function activos() {
        $pacientes = $this->pacienteModel->listarTodos();
        $personas  = $this->personaModel->obtenerPorIds(array_column($pacientes, 'id_persona'));

        $filas = [];
        foreach ($pacientes as $pa) {
            $p = $personas[(int)$pa['id_persona']] ?? null;
            if (!$p || $p['estado'] !== 'Activo') {
                continue;
            }
            $filas[] = [
                'id_paciente' => $pa['id_paciente'],
                'codigo'      => $pa['codigo'],
                'nombres'     => $p['nombres'],
                'apellidos'   => $p['apellidos'],
                'ci'          => $p['ci'],
            ];
        }

        usort($filas, function ($a, $b) {
            $cmp = strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['nombres'], (string)$b['nombres']);
        });
        return $filas;
    }

    public function listar() {
        $pacientes = $this->pacienteModel->listarTodos();
        $personas  = $this->personaModel->obtenerPorIds(array_column($pacientes, 'id_persona'));
        $info      = $this->infoMedicaModel->listarPorPacientes(array_column($pacientes, 'id_paciente'));

        $filas = [];
        foreach ($pacientes as $pa) {
            $p = $personas[(int)$pa['id_persona']] ?? null;
            if (!$p) {
                continue;
            }
            $im = $info[(int)$pa['id_paciente']] ?? null;
            $filas[] = [
                'id_paciente' => $pa['id_paciente'],
                'codigo'      => $pa['codigo'],
                'nombres'     => $p['nombres'],
                'apellidos'   => $p['apellidos'],
                'ci'          => $p['ci'],
                'telefono'    => $p['telefono'],
                'correo'      => $p['correo'],
                'estado'      => $p['estado'],
                'tipo_sangre' => $im['tipo_sangre'] ?? null,
            ];
        }

        usort($filas, function ($a, $b) {
            $cmp = strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['nombres'], (string)$b['nombres']);
        });
        return $filas;
    }

    /**
     * Solo los pacientes que tienen (o tuvieron) una cita con ese médico,
     * con el total de sus citas y la próxima fecha.
     */
    public function listarDelMedico($idMedico) {
        $resumen   = $this->citaModel->resumenPacientesDeMedico($idMedico);
        if (!$resumen) {
            return [];
        }

        $pacientes = $this->pacienteModel->obtenerPorIds(array_keys($resumen));
        $personas  = $this->personaModel->obtenerPorIds(array_column($pacientes, 'id_persona'));
        $info      = $this->infoMedicaModel->listarPorPacientes(array_keys($resumen));

        $filas = [];
        foreach ($pacientes as $idPaciente => $pa) {
            $p = $personas[(int)$pa['id_persona']] ?? null;
            if (!$p) {
                continue;
            }
            $im  = $info[(int)$idPaciente] ?? null;
            $res = $resumen[(int)$idPaciente] ?? ['total_citas' => 0, 'proxima_fecha' => null];
            $filas[] = [
                'id_paciente'  => $pa['id_paciente'],
                'codigo'       => $pa['codigo'],
                'nombres'      => $p['nombres'],
                'apellidos'    => $p['apellidos'],
                'ci'           => $p['ci'],
                'telefono'     => $p['telefono'],
                'correo'       => $p['correo'],
                'estado'       => $p['estado'],
                'tipo_sangre'  => $im['tipo_sangre'] ?? null,
                'total_citas'  => (int)$res['total_citas'],
                'proxima_fecha'=> $res['proxima_fecha'],
            ];
        }

        usort($filas, function ($a, $b) {
            $cmp = strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['nombres'], (string)$b['nombres']);
        });
        return $filas;
    }

    public function existeCorreoCuenta($correo, $excluirIdPersona = 0) {
        return $this->personaModel->existeCorreo($correo, (int)$excluirIdPersona);
    }

    public function existeNombreCuenta($nombre) {
        return $this->cuentaModel->existeNombreUsuario($nombre);
    }

    /**
     * Crea la cuenta de usuario de un paciente ya registrado que aún no tiene
     * cuenta vinculada. Actualiza el correo de su persona y asigna el rol Paciente.
     */
    public function crearCuentaParaPaciente($idPaciente, $usuario, $correo, $hash) {
        $this->db->beginTransaction();
        try {
            $paciente = $this->pacienteModel->obtenerPorId($idPaciente);
            if (!$paciente) {
                throw new RuntimeException('El paciente ya no existe.');
            }
            $idPersona = (int)$paciente['id_persona'];

            if ($this->cuentaModel->existePorPersona($idPersona)) {
                throw new RuntimeException('Ese paciente ya tiene una cuenta de usuario vinculada.');
            }

            $rol = $this->rolModel->primeroPorPrefijos(['pacient']);
            if (!$rol) {
                throw new RuntimeException('No existe el rol Paciente en la tabla rol.');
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
     * Crea persona + (cuenta opcional) + paciente + información médica +
     * contacto de emergencia en una transacción.
     */
    public function crear(array $d, $hash = null) {
        $nul = fn($x) => ($x !== '' && $x !== null) ? $x : null;

        $this->db->beginTransaction();
        try {
            $idPersona = $this->personaModel->crear([
                'ci'               => $d['ci'],
                'nombres'          => $d['nombres'],
                'apellidos'        => $d['apellidos'],
                'fecha_nacimiento' => $d['fecha_nacimiento'],
                'sexo'             => $d['sexo'],
                'telefono'         => $d['telefono'],
                'correo'           => $nul($d['correo']),
                'direccion'        => $d['direccion'],
                'estado'           => 'Activo',
            ]);

            if ($hash !== null) {
                $rol = $this->rolModel->primeroPorPrefijos(['pacient']);
                if (!$rol) {
                    throw new RuntimeException('No existe el rol Paciente en la tabla rol.');
                }
                $this->cuentaModel->crear(
                    $idPersona,
                    (int)$rol['id_rol'],
                    $d['usuario_nombre'],
                    $hash
                );
            }

            $idPaciente = $this->pacienteModel->crear(
                $idPersona,
                $nul($d['nro_seguro']),
                $nul($d['observaciones'])
            );

            $this->infoMedicaModel->crear(
                $idPaciente,
                $d['tipo_sangre'],
                $nul($d['alergias']),
                $nul($d['enfermedades_cronicas'] ?? ''),
                $nul($d['medicamentos'] ?? ''),
                $nul($d['antecedentes'] ?? '')
            );

            if ($d['contacto_nombre'] !== '') {
                $this->contactoModel->crear(
                    $idPaciente,
                    $d['contacto_nombre'],
                    $nul($d['contacto_parentesco']),
                    $d['contacto_telefono']
                );
            }

            $this->db->commit();
            return $idPaciente;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
