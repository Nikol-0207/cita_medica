<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `medico` (especialización de persona).
 */
class Medico {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function obtenerPorId($id) {
        $stmt = $this->db->prepare(
            "SELECT id_medico, id_persona, codigo, registro_profesional
               FROM medico
              WHERE id_medico = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorPersona($idPersona) {
        $stmt = $this->db->prepare(
            "SELECT id_medico, id_persona, codigo, registro_profesional
               FROM medico
              WHERE id_persona = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idPersona]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function listarTodos() {
        return $this->db->query(
            "SELECT id_medico, id_persona, codigo, registro_profesional
               FROM medico
              ORDER BY id_medico"
        )->fetchAll();
    }

    /** ¿Ya existe otro médico con ese registro profesional? */
    public function existeRegistro($registro, $idExcluir = null) {
        $sql = "SELECT 1 FROM medico WHERE LOWER(registro_profesional) = LOWER(:registro)";
        $params = [':registro' => $registro];
        if ($idExcluir !== null) {
            $sql .= " AND id_medico IS DISTINCT FROM :id";
            $params[':id'] = (int)$idExcluir;
        }
        $stmt = $this->db->prepare($sql . " LIMIT 1");
        $stmt->execute($params);
        return (bool)$stmt->fetchColumn();
    }

    /** Crea el médico generando su id y código MED-#####. */
    public function crear($idPersona, $registroProfesional) {
        $id = (int)$this->db->query(
            "SELECT nextval(pg_get_serial_sequence('medico', 'id_medico'))"
        )->fetchColumn();
        $codigo = 'MED-' . str_pad((string)$id, 5, '0', STR_PAD_LEFT);

        $stmt = $this->db->prepare(
            "INSERT INTO medico (id_medico, id_persona, codigo, registro_profesional)
             VALUES (:id, :persona, :codigo, :registro)"
        );
        $stmt->execute([
            ':id'       => $id,
            ':persona'  => (int)$idPersona,
            ':codigo'   => $codigo,
            ':registro' => $registroProfesional,
        ]);
        return $id;
    }

    public function actualizar($id, array $campos) {
        $permitidos = ['codigo', 'registro_profesional'];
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
            "UPDATE medico SET " . implode(', ', $sets) . " WHERE id_medico = :id"
        );
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
