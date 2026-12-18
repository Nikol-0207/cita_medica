<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `paciente` (especialización de persona).
 */
class Paciente {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function obtenerPorId($id) {
        $stmt = $this->db->prepare(
            "SELECT id_paciente, id_persona, codigo, nro_seguro, observaciones
               FROM paciente
              WHERE id_paciente = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorPersona($idPersona) {
        $stmt = $this->db->prepare(
            "SELECT id_paciente, id_persona, codigo, nro_seguro, observaciones
               FROM paciente
              WHERE id_persona = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idPersona]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorIds(array $ids) {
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
        $sql = "SELECT id_paciente, id_persona, codigo, nro_seguro, observaciones
                  FROM paciente
                 WHERE id_paciente IN (" . implode(', ', $placeholders) . ")";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $filas = [];
        foreach ($stmt->fetchAll() as $fila) {
            $filas[(int)$fila['id_paciente']] = $fila;
        }
        return $filas;
    }

    public function listarTodos() {
        return $this->db->query(
            "SELECT id_paciente, id_persona, codigo, nro_seguro, observaciones
               FROM paciente
              ORDER BY id_paciente"
        )->fetchAll();
    }

    /** Crea el paciente generando su id y código PAC-#####. */
    public function crear($idPersona, $nroSeguro = null, $observaciones = null) {
        $id = (int)$this->db->query(
            "SELECT nextval(pg_get_serial_sequence('paciente', 'id_paciente'))"
        )->fetchColumn();
        $codigo = 'PAC-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);

        $stmt = $this->db->prepare(
            "INSERT INTO paciente (id_paciente, id_persona, codigo, nro_seguro, observaciones)
             VALUES (:id, :persona, :codigo, :seguro, :observaciones)"
        );
        $stmt->execute([
            ':id'            => $id,
            ':persona'       => (int)$idPersona,
            ':codigo'        => $codigo,
            ':seguro'        => $nroSeguro,
            ':observaciones' => $observaciones,
        ]);
        return $id;
    }

    public function actualizar($id, array $campos) {
        $permitidos = ['codigo', 'nro_seguro', 'observaciones'];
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
            "UPDATE paciente SET " . implode(', ', $sets) . " WHERE id_paciente = :id"
        );
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
