<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `rol`.
 */
class Rol {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function listarTodos() {
        return $this->db->query(
            "SELECT id_rol, nombre, descripcion, estado
               FROM rol
              ORDER BY id_rol"
        )->fetchAll();
    }

    public function obtenerPorId($id) {
        $stmt = $this->db->prepare(
            "SELECT id_rol, nombre, descripcion, estado
               FROM rol
              WHERE id_rol = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorNombre($nombre) {
        $stmt = $this->db->prepare(
            "SELECT id_rol, nombre, descripcion, estado
               FROM rol
              WHERE LOWER(nombre) = LOWER(:nombre)
              LIMIT 1"
        );
        $stmt->execute([':nombre' => $nombre]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /**
     * Busca el primer rol cuyo nombre normalizado (sin tildes, minúsculas)
     * empiece con alguno de los prefijos indicados. Sirve para tolerar
     * variantes como "Médico"/"Medico" o "Doctor".
     */
    public function primeroPorPrefijos(array $prefijos) {
        $prefijos = array_map(function ($p) {
            return strtolower((string)$p);
        }, $prefijos);

        foreach ($this->listarTodos() as $rol) {
            $nombre = strtr(mb_strtolower((string)$rol['nombre']), [
                'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
                'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u',
                'ñ' => 'n', 'ü' => 'u',
            ]);
            foreach ($prefijos as $prefijo) {
                if ($prefijo !== '' && strpos($nombre, $prefijo) === 0) {
                    return $rol;
                }
            }
        }
        return null;
    }

    public function crear($nombre, $descripcion = null, $estado = 'Activo') {
        $stmt = $this->db->prepare(
            "INSERT INTO rol (nombre, descripcion, estado)
             VALUES (:nombre, :descripcion, :estado)
             RETURNING id_rol"
        );
        $stmt->execute([
            ':nombre'      => $nombre,
            ':descripcion' => $descripcion,
            ':estado'      => $estado,
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function actualizar($id, array $campos) {
        $permitidos = ['nombre', 'descripcion', 'estado'];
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
        $stmt = $this->db->prepare(
            "UPDATE rol SET " . implode(', ', $sets) . " WHERE id_rol = :id"
        );
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
