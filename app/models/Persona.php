<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `persona`.
 * Solo contiene operaciones sobre esta tabla: los cruces con medico,
 * paciente o cuenta_usuario se hacen en los servicios.
 */
class Persona {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function obtenerPorId($id) {
        $stmt = $this->db->prepare(
            "SELECT id_persona, ci, nombres, apellidos, fecha_nacimiento, sexo,
                    telefono, correo, direccion, estado, fecha_registro
               FROM persona
              WHERE id_persona = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorCi($ci) {
        $stmt = $this->db->prepare(
            "SELECT id_persona, ci, nombres, apellidos, fecha_nacimiento, sexo,
                    telefono, correo, direccion, estado, fecha_registro
               FROM persona
              WHERE ci = :ci
              LIMIT 1"
        );
        $stmt->execute([':ci' => $ci]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    public function obtenerPorCorreo($correo) {
        $stmt = $this->db->prepare(
            "SELECT id_persona, ci, nombres, apellidos, fecha_nacimiento, sexo,
                    telefono, correo, direccion, estado, fecha_registro
               FROM persona
              WHERE LOWER(correo) = LOWER(:correo)
              LIMIT 1"
        );
        $stmt->execute([':correo' => $correo]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /** Devuelve las personas indicadas indexadas por id_persona. */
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
        $sql = "SELECT id_persona, ci, nombres, apellidos, fecha_nacimiento, sexo,
                       telefono, correo, direccion, estado, fecha_registro
                  FROM persona
                 WHERE id_persona IN (" . implode(', ', $placeholders) . ")";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $filas = [];
        foreach ($stmt->fetchAll() as $fila) {
            $filas[(int)$fila['id_persona']] = $fila;
        }
        return $filas;
    }

    public function listarTodas() {
        return $this->db->query(
            "SELECT id_persona, ci, nombres, apellidos, fecha_nacimiento, sexo,
                    telefono, correo, direccion, estado, fecha_registro
               FROM persona"
        )->fetchAll();
    }

    /** ¿Existe otra persona con ese CI? $idExcluir es la persona que se está editando. */
    public function existeCi($ci, $idExcluir = null) {
        $sql = "SELECT 1 FROM persona WHERE ci = :ci";
        $params = [':ci' => $ci];
        if ($idExcluir !== null) {
            $sql .= " AND id_persona IS DISTINCT FROM :id";
            $params[':id'] = (int)$idExcluir;
        }
        $stmt = $this->db->prepare($sql . " LIMIT 1");
        $stmt->execute($params);
        return (bool)$stmt->fetchColumn();
    }

    /** ¿Existe otra persona con ese correo? (correo único sin distinguir mayúsculas). */
    public function existeCorreo($correo, $idExcluir = null) {
        $sql = "SELECT 1 FROM persona WHERE LOWER(correo) = LOWER(:correo)";
        $params = [':correo' => $correo];
        if ($idExcluir !== null) {
            $sql .= " AND id_persona IS DISTINCT FROM :id";
            $params[':id'] = (int)$idExcluir;
        }
        $stmt = $this->db->prepare($sql . " LIMIT 1");
        $stmt->execute($params);
        return (bool)$stmt->fetchColumn();
    }

    public function crear(array $d) {
        $stmt = $this->db->prepare(
            "INSERT INTO persona (ci, nombres, apellidos, fecha_nacimiento, sexo,
                                  telefono, correo, direccion, estado)
             VALUES (:ci, :nombres, :apellidos, :fecha_nacimiento, :sexo,
                     :telefono, :correo, :direccion, :estado)
             RETURNING id_persona"
        );
        $stmt->execute([
            ':ci'               => $d['ci'],
            ':nombres'          => $d['nombres'],
            ':apellidos'        => $d['apellidos'],
            ':fecha_nacimiento' => $d['fecha_nacimiento'] ?? null,
            ':sexo'             => $d['sexo'] ?? null,
            ':telefono'         => $d['telefono'] ?? null,
            ':correo'           => $d['correo'] ?? null,
            ':direccion'        => $d['direccion'] ?? null,
            ':estado'           => $d['estado'] ?? 'Activo',
        ]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Actualiza solo los campos presentes en $campos (lista blanca).
     * Devuelve las filas afectadas.
     */
    public function actualizar($id, array $campos) {
        $permitidos = ['ci', 'nombres', 'apellidos', 'fecha_nacimiento', 'sexo',
                       'telefono', 'correo', 'direccion', 'estado'];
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
        $sql = "UPDATE persona SET " . implode(', ', $sets) . " WHERE id_persona = :id";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /** Activa o desactiva una persona y devuelve su nuevo estado (null si no existe). */
    public function alternarEstado($id) {
        $stmt = $this->db->prepare(
            "UPDATE persona
                SET estado = CASE WHEN estado = 'Activo' THEN 'Inactivo' ELSE 'Activo' END
              WHERE id_persona = :id
         RETURNING estado"
        );
        $stmt->execute([':id' => (int)$id]);
        $estado = $stmt->fetchColumn();
        return $estado === false ? null : $estado;
    }
}
