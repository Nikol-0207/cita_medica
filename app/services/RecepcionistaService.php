<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/CuentaUsuario.php';
require_once __DIR__ . '/../models/Rol.php';

/**
 * Flujos de recepcionistas.
 * En el modelo de BD no existe la tabla recepcionista: un recepcionista es
 * una persona con una cuenta_usuario cuyo rol es Recepcionista.
 * Los alias (id_recepcionista = id_persona, celular = telefono) mantienen
 * sin cambios las vistas y los controladores existentes.
 */
class RecepcionistaService {
    private $db;
    private $personaModel;
    private $cuentaModel;
    private $rolModel;

    public function __construct() {
        $this->db           = Database::getConnection();
        $this->personaModel = new Persona();
        $this->cuentaModel  = new CuentaUsuario();
        $this->rolModel     = new Rol();
    }

    public function existeCorreo($correo) {
        return $this->personaModel->existeCorreo($correo);
    }

    public function existeCi($ci) {
        return $this->personaModel->existeCi($ci);
    }

    /** Datos personales del recepcionista vinculado a la cuenta. */
    public function datosDeCuenta($idCuenta) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return null;
        }
        $p = $this->personaModel->obtenerPorId($cuenta['id_persona']);
        if (!$p) {
            return null;
        }
        return [
            'id_recepcionista' => $p['id_persona'],
            'nombres'          => $p['nombres'],
            'apellidos'        => $p['apellidos'],
            'ci'               => $p['ci'],
            'celular'          => $p['telefono'],
            'fecha_nacimiento' => $p['fecha_nacimiento'],
            'direccion'        => $p['direccion'],
            'estado'           => $p['estado'],
            'fecha_registro'   => $p['fecha_registro'],
            'correo'           => $p['correo'],
        ];
    }

    /** ¿Otra persona (con cuenta) ya usa ese CI? */
    public function existeCiDeOtro($ci, $idCuenta) {
        $persona = $this->personaModel->obtenerPorCi($ci);
        if (!$persona) {
            return false;
        }
        $cuenta = $this->cuentaModel->obtenerPorPersona($persona['id_persona']);
        return $cuenta && (int)$cuenta['id_cuenta_usuario'] !== (int)$idCuenta;
    }

    /** ¿Otra persona (con cuenta) ya usa ese correo? */
    public function existeCorreoDeOtro($correo, $idCuenta) {
        $persona = $this->personaModel->obtenerPorCorreo($correo);
        if (!$persona) {
            return false;
        }
        $cuenta = $this->cuentaModel->obtenerPorPersona($persona['id_persona']);
        return $cuenta && (int)$cuenta['id_cuenta_usuario'] !== (int)$idCuenta;
    }

    /** Actualiza los datos personales de la ficha del recepcionista por cuenta. */
    public function actualizarDatos($idCuenta, array $d) {
        $cuenta = $this->cuentaModel->obtenerPorId($idCuenta);
        if (!$cuenta) {
            return 0;
        }
        $celular = $d['celular'] ?? ($d['telefono'] ?? '');
        return $this->personaModel->actualizar($cuenta['id_persona'], [
            'nombres'          => $d['nombres'],
            'apellidos'        => $d['apellidos'],
            'ci'               => $d['ci'],
            'telefono'         => $celular,
            'fecha_nacimiento' => $d['fecha_nacimiento'],
            'direccion'        => $d['direccion'],
        ]);
    }

    /** Ficha completa para la pantalla "Ver información". */
    public function obtenerDetalle($idRecepcionista) {
        $p = $this->personaModel->obtenerPorId($idRecepcionista);
        if (!$p) {
            return null;
        }
        $cuenta = $this->cuentaModel->obtenerPorPersona($p['id_persona']);
        if (!$cuenta) {
            return null;
        }
        $rol = $this->rolModel->obtenerPorId($cuenta['id_rol']);
        if (!$rol || strpos(mb_strtolower((string)$rol['nombre']), 'recepc') !== 0) {
            return null;
        }
        return [
            'id_recepcionista'  => $p['id_persona'],
            'id_cuenta_usuario' => $cuenta['id_cuenta_usuario'],
            'nombres'           => $p['nombres'],
            'apellidos'         => $p['apellidos'],
            'ci'                => $p['ci'],
            'celular'           => $p['telefono'],
            'fecha_nacimiento'  => $p['fecha_nacimiento'],
            'direccion'         => $p['direccion'],
            'estado'            => $p['estado'],
            'fecha_registro'    => $p['fecha_registro'],
            'correo_cuenta'     => $p['correo'],
            'usuario'           => $cuenta['nombre_usuario'],
        ];
    }

    public function existeCiDeOtroId($ci, $idRecepcionista) {
        return $this->personaModel->existeCi($ci, $idRecepcionista);
    }

    public function existeCorreoDeOtroId($correo, $idRecepcionista) {
        return $this->personaModel->existeCorreo($correo, $idRecepcionista);
    }

    /** Actualiza los datos personales de la ficha del recepcionista por su id. */
    public function actualizarPorId($idRecepcionista, array $d) {
        $celular = $d['celular'] ?? ($d['telefono'] ?? '');
        return $this->personaModel->actualizar($idRecepcionista, [
            'nombres'          => $d['nombres'],
            'apellidos'        => $d['apellidos'],
            'ci'               => $d['ci'],
            'telefono'         => $celular,
            'fecha_nacimiento' => $d['fecha_nacimiento'],
            'direccion'        => $d['direccion'],
        ]);
    }

    /** Crea la persona + la cuenta de acceso en una sola transacción. */
    public function crear(array $d, $hash) {
        $idRol = $this->rolConPrefijoContenido('recepc');
        if (!$idRol) {
            throw new RuntimeException('No existe el rol de recepcionista en la tabla rol.');
        }

        $this->db->beginTransaction();
        try {
            $idPersona = $this->personaModel->crear([
                'ci'               => $d['ci'],
                'nombres'          => $d['nombres'],
                'apellidos'        => $d['apellidos'],
                'fecha_nacimiento' => $d['fecha_nacimiento'] ?? null,
                'telefono'         => $d['celular'] ?? null,
                'correo'           => $d['correo'] ?? null,
                'direccion'        => $d['direccion'] ?? null,
                'estado'           => 'Activo',
            ]);

            $idCuenta = $this->cuentaModel->crear(
                $idPersona,
                $idRol,
                $d['usuario_nombre'],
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

    /** Solo las personas con cuenta del rol Recepcionista. */
    public function listar() {
        $roles = [];
        foreach ($this->rolModel->listarTodos() as $rol) {
            if (strpos(mb_strtolower((string)$rol['nombre']), 'recepc') === 0) {
                $roles[] = (int)$rol['id_rol'];
            }
        }
        if (!$roles) {
            return [];
        }

        $filas = [];
        foreach ($roles as $idRol) {
            foreach ($this->cuentaModel->listarPorRol($idRol) as $cuenta) {
                $p = $this->personaModel->obtenerPorId($cuenta['id_persona']);
                if (!$p) {
                    continue;
                }
                $filas[(int)$p['id_persona']] = [
                    'id_recepcionista' => $p['id_persona'],
                    'nombres'          => $p['nombres'],
                    'apellidos'        => $p['apellidos'],
                    'ci'               => $p['ci'],
                    'celular'          => $p['telefono'],
                    'correo'           => $p['correo'],
                    'estado'           => $p['estado'],
                    'fecha_registro'   => $p['fecha_registro'],
                ];
            }
        }

        $lista = array_values($filas);
        usort($lista, function ($a, $b) {
            $cmp = strcasecmp((string)$a['apellidos'], (string)$b['apellidos']);
            return $cmp !== 0 ? $cmp : strcasecmp((string)$a['nombres'], (string)$b['nombres']);
        });
        return $lista;
    }

    public function existeNombreCuenta($nombre) {
        return $this->cuentaModel->existeNombreUsuario($nombre);
    }

    /** Primer rol cuyo nombre contiene el fragmento (sin distinguir mayúsculas). */
    private function rolConPrefijoContenido($fragmento) {
        foreach ($this->rolModel->listarTodos() as $rol) {
            if (mb_stripos((string)$rol['nombre'], $fragmento) !== false) {
                return (int)$rol['id_rol'];
            }
        }
        return 0;
    }
}
