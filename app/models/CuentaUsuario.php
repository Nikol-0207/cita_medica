<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `cuenta_usuario`.
 */
class CuentaUsuario {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function obtenerPorId($id) {
        $stmt = $this->db->prepare(
            "SELECT id_cuenta_usuario, id_persona, id_rol, nombre_usuario,
                    contrasena_hash, fecha_creado, notificaciones_activas,
                    ultimo_acceso, foto_perfil
               FROM cuenta_usuario
              WHERE id_cuenta_usuario = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorPersona($idPersona) {
        $stmt = $this->db->prepare(
            "SELECT id_cuenta_usuario, id_persona, id_rol, nombre_usuario,
                    contrasena_hash, fecha_creado, notificaciones_activas,
                    ultimo_acceso, foto_perfil
               FROM cuenta_usuario
              WHERE id_persona = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idPersona]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorNombreUsuario($nombre) {
        $stmt = $this->db->prepare(
            "SELECT id_cuenta_usuario, id_persona, id_rol, nombre_usuario,
                    contrasena_hash, fecha_creado, notificaciones_activas,
                    ultimo_acceso, foto_perfil
               FROM cuenta_usuario
              WHERE LOWER(nombre_usuario) = LOWER(:nombre)
              LIMIT 1"
        );
        $stmt->execute([':nombre' => $nombre]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function existePorPersona($idPersona) {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM cuenta_usuario WHERE id_persona = :id LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idPersona]);
        return (bool)$stmt->fetchColumn();
    }

    /** ¿Ya está usado ese nombre de usuario? $idExcluir omite la cuenta actual. */
    public function existeNombreUsuario($nombre, $idExcluir = null) {
        $sql = "SELECT 1 FROM cuenta_usuario WHERE LOWER(nombre_usuario) = LOWER(:nombre)";
        $params = [':nombre' => $nombre];
        if ($idExcluir !== null) {
            $sql .= " AND id_cuenta_usuario <> :id";
            $params[':id'] = (int)$idExcluir;
        }
        $stmt = $this->db->prepare($sql . " LIMIT 1");
        $stmt->execute($params);
        return (bool)$stmt->fetchColumn();
    }

    public function obtenerHash($id) {
        $stmt = $this->db->prepare(
            "SELECT contrasena_hash FROM cuenta_usuario WHERE id_cuenta_usuario = :id"
        );
        $stmt->execute([':id' => (int)$id]);
        return $stmt->fetchColumn();
    }

    public function obtenerFoto($id) {
        $stmt = $this->db->prepare(
            "SELECT foto_perfil FROM cuenta_usuario WHERE id_cuenta_usuario = :id"
        );
        $stmt->execute([':id' => (int)$id]);
        $foto = $stmt->fetchColumn();
        return $foto === false ? null : $foto;
    }

    /** Cuentas que tienen el rol indicado. */
    public function listarPorRol($idRol) {
        $stmt = $this->db->prepare(
            "SELECT id_cuenta_usuario, id_persona, id_rol, nombre_usuario,
                    fecha_creado, notificaciones_activas, ultimo_acceso, foto_perfil
               FROM cuenta_usuario
              WHERE id_rol = :rol
              ORDER BY id_cuenta_usuario"
        );
        $stmt->execute([':rol' => (int)$idRol]);
        return $stmt->fetchAll();
    }

    public function crear($idPersona, $idRol, $nombreUsuario, $hash) {
        $stmt = $this->db->prepare(
            "INSERT INTO cuenta_usuario (id_persona, id_rol, nombre_usuario, contrasena_hash)
             VALUES (:persona, :rol, :usuario, :hash)
             RETURNING id_cuenta_usuario"
        );
        $stmt->execute([
            ':persona' => (int)$idPersona,
            ':rol'     => (int)$idRol,
            ':usuario' => $nombreUsuario,
            ':hash'    => $hash,
        ]);
        return (int)$stmt->fetchColumn();
    }

    /** Actualiza solo los campos presentes en $campos (lista blanca). */
    public function actualizar($id, array $campos) {
        $permitidos = ['id_rol', 'nombre_usuario', 'contrasena_hash',
                       'notificaciones_activas', 'ultimo_acceso', 'foto_perfil'];
        $sets = [];
        $params = [':id' => (int)$id];
        foreach ($permitidos as $columna) {
            if (array_key_exists($columna, $campos)) {
                $sets[] = "{$columna} = :{$columna}";
                $params[":{$columna}"] = $campos[$columna];
            }
        }
        if (!$sets) {
            return 0;
        }
        $sql = "UPDATE cuenta_usuario SET " . implode(', ', $sets)
             . " WHERE id_cuenta_usuario = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
