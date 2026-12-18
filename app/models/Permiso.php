<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `permiso`.
 */
class Permiso {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function listarTodos() {
        return $this->db->query(
            "SELECT id_permiso, codigo, nombre, descripcion
               FROM permiso
              ORDER BY id_permiso"
        )->fetchAll();
    }

    public function obtenerPorId($id) {
        $stmt = $this->db->prepare(
            "SELECT id_permiso, codigo, nombre, descripcion
               FROM permiso
              WHERE id_permiso = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorCodigo($codigo) {
        $stmt = $this->db->prepare(
            "SELECT id_permiso, codigo, nombre, descripcion
               FROM permiso
              WHERE codigo = :codigo
              LIMIT 1"
        );
        $stmt->execute([':codigo' => $codigo]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /** Devuelve los códigos de permiso de una lista de id_permiso. */
    public function codigosPorIds(array $ids) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $placeholders = [];
        $params = [];
        foreach ($ids as $i => $id) {
            $ph = ':id' . $i;
            $placeholders[] = $ph;
            $params[$ph] = $id;
        }
        $sql = "SELECT codigo
                  FROM permiso
                 WHERE id_permiso IN (" . implode(', ', $placeholders) . ")
                 ORDER BY id_permiso";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function crear($codigo, $nombre, $descripcion = null) {
        $stmt = $this->db->prepare(
            "INSERT INTO permiso (codigo, nombre, descripcion)
             VALUES (:codigo, :nombre, :descripcion)
             RETURNING id_permiso"
        );
        $stmt->execute([
            ':codigo'      => $codigo,
            ':nombre'      => $nombre,
            ':descripcion' => $descripcion,
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function actualizar($id, array $campos) {
        $permitidos = ['codigo', 'nombre', 'descripcion'];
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
            "UPDATE permiso SET " . implode(', ', $sets) . " WHERE id_permiso = :id"
        );
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
