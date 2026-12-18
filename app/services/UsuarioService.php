<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/CuentaUsuario.php';
require_once __DIR__ . '/../models/Rol.php';
require_once __DIR__ . '/../models/Especialidad.php';

/**
 * Flujos de autenticación, cuenta y perfil.
 * Compone los modelos de persona, cuenta_usuario, rol y especialidades.
 */
class UsuarioService {
    private $db;
    private $personaModel;
    private $cuentaModel;
    private $rolModel;
    private $especialidadModel;

    public function __construct() {
        $this->db                = Database::getConnection();
        $this->personaModel      = new Persona();
        $this->cuentaModel       = new CuentaUsuario();
        $this->rolModel          = new Rol();
        $this->especialidadModel = new Especialidad();
    }

    /**
     * Login por correo, nombre de usuario o CI.
     * Devuelve:
     *   ['ok' => true,  'usuario' => fila]
     *   ['ok' => false, 'error' => 'vacio_identificador'|'vacio_clave']
     *   ['ok' => false, 'error' => 'no_existe', 'tipo' => 'correo'|'ci'|'usuario']
     *   ['ok' => false, 'error' => 'clave', 'nombre' => nombre de usuario hallado]
     */
    public function autenticar($identificador, $password) {
        $identificador = trim((string)$identificador);
        if ($identificador === '') {
            return ['ok' => false, 'error' => 'vacio_identificador'];
        }
        if ((string)$password === '') {
            return ['ok' => false, 'error' => 'vacio_clave'];
        }

        $cuenta = null;

        // Buscar por correo de la persona vinculada a una cuenta.
        $personaCorreo = $this->personaModel->obtenerPorCorreo($identificador);
        if ($personaCorreo) {
            $encontrada = $this->cuentaModel->obtenerPorPersona($personaCorreo['id_persona']);
            if ($encontrada) {
                $cuenta = $encontrada;
            }
        }

        // Buscar por nombre de usuario.
        if (!$cuenta) {
            $encontrada = $this->cuentaModel->obtenerPorNombreUsuario($identificador);
            if ($encontrada) {
                $cuenta = $encontrada;
            }
        }

        // Buscar por CI de la persona.
        if (!$cuenta) {
            $personaCi = $this->personaModel->obtenerPorCi($identificador);
            if ($personaCi) {
                $encontrada = $this->cuentaModel->obtenerPorPersona($personaCi['id_persona']);
                if ($encontrada) {
                    $cuenta = $encontrada;
                }
            }
        }

        $persona = null;
        $rol     = null;
        if ($cuenta) {
            $persona = $this->personaModel->obtenerPorId($cuenta['id_persona']);
            $rol     = $this->rolModel->obtenerPorId($cuenta['id_rol']);
        }

        if (!$cuenta || !$persona || !$rol) {
            if (filter_var($identificador, FILTER_VALIDATE_EMAIL)) {
                $tipo = 'correo';
            } elseif (preg_match('/^\d+$/', $identificador)) {
                $tipo = 'ci';
            } else {
                $tipo = 'usuario';
            }
            return ['ok' => false, 'error' => 'no_existe', 'tipo' => $tipo];
        }

        $usuario = [
            'id_cuenta_usuario' => $cuenta['id_cuenta_usuario'],
            'nombre'            => $cuenta['nombre_usuario'],
            'correo'            => $persona['correo'],
            'contrasena_hash'   => $cuenta['contrasena_hash'],
            'rol'               => $rol['nombre'],
            'ci'                => $persona['ci'],
        ];

        if (!password_verify((string)$password, (string)$usuario['contrasena_hash'])) {
            return ['ok' => false, 'error' => 'clave', 'nombre' => $usuario['nombre']];
        }

        return ['ok' => true, 'usuario' => $usuario];
    }

    /** Datos básicos de la cuenta para recargar la sesión o mostrar el perfil. */
    public function obtenerPorId($idCuentaUsuario) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuentaUsuario);
        if (!$cuenta) {
            return false;
        }
        $persona = $this->personaModel->obtenerPorId($cuenta['id_persona']);
        $rol     = $this->rolModel->obtenerPorId($cuenta['id_rol']);
        if (!$persona || !$rol) {
            return false;
        }
        return [
            'id_cuenta_usuario' => $cuenta['id_cuenta_usuario'],
            'nombre'            => $cuenta['nombre_usuario'],
            'correo'            => $persona['correo'],
            'rol'               => $rol['nombre'],
        ];
    }

    public function obtenerEspecialidadesActivas() {
        return $this->especialidadModel->listarActivas();
    }

    public function obtenerHash($id) {
        return $this->cuentaModel->obtenerHash($id);
    }

    public function obtenerFoto($idCuentaUsuario) {
        return $this->cuentaModel->obtenerFoto($idCuentaUsuario);
    }

    /** ¿Ya usa otro usuario ese nombre o esa persona ese correo? */
    public function existeDuplicado($nombre, $correo, $idExcluir) {
        if ($this->cuentaModel->existeNombreUsuario($nombre, $idExcluir)) {
            return true;
        }

        $cuentaActual = $this->cuentaModel->obtenerPorId($idExcluir);
        $idPersona    = $cuentaActual ? (int)$cuentaActual['id_persona'] : null;
        return $this->personaModel->existeCorreo($correo, $idPersona);
    }

    /** Datos personales de la persona vinculada a cualquier cuenta. */
    public function datosPersonales($idCuenta) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return null;
        }
        $p = $this->personaModel->obtenerPorId($cuenta['id_persona']);
        if (!$p) {
            return null;
        }
        return [
            'id_persona'       => $p['id_persona'],
            'nombres'          => $p['nombres'],
            'apellidos'        => $p['apellidos'],
            'ci'               => $p['ci'],
            'fecha_nacimiento' => $p['fecha_nacimiento'],
            'sexo'             => $p['sexo'],
            'telefono'         => $p['telefono'],
            'correo'           => $p['correo'],
            'direccion'        => $p['direccion'],
            'estado'           => $p['estado'],
        ];
    }

    /** ¿Otra persona ya usa ese CI? (se excluye la persona de la cuenta actual). */
    public function existeCiDeOtro($ci, $idCuenta) {
        $cuenta   = $this->cuentaModel->obtenerPorId($idCuenta);
        $idPersona = $cuenta ? (int)$cuenta['id_persona'] : null;
        return $this->personaModel->existeCi($ci, $idPersona);
    }

    /** Actualiza los datos personales de la persona vinculada a la cuenta. */
    public function actualizarDatosPersonales($idCuenta, array $d) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return 0;
        }
        return $this->personaModel->actualizar($cuenta['id_persona'], [
            'nombres'          => $d['nombres'],
            'apellidos'        => $d['apellidos'],
            'ci'               => $d['ci'],
            'fecha_nacimiento' => $d['fecha_nacimiento'],
            'sexo'             => $d['sexo'],
            'telefono'         => $d['telefono'],
            'direccion'        => $d['direccion'],
        ]);
    }

    /**
     * Actualiza el nombre de usuario y el correo (persona); contraseña y foto
     * solo si se envían (no null).
     */
    public function actualizarPerfil($id, $nombre, $correo, $hash = null, $foto = null) {
        $cuenta = $this->cuentaModel->obtenerPorId($id);

        $this->db->beginTransaction();
        try {
            $campos = ['nombre_usuario' => $nombre];
            if ($hash !== null) {
                $campos['contrasena_hash'] = $hash;
            }
            if ($foto !== null) {
                $campos['foto_perfil'] = $foto;
            }
            $this->cuentaModel->actualizar($id, $campos);

            if ($cuenta) {
                $this->personaModel->actualizar($cuenta['id_persona'], [
                    'correo' => $correo,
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
}
