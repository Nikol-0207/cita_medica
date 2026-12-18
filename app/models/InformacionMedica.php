<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `informacion_medica` (ficha médica del paciente).
 */
class InformacionMedica {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    public function obtenerPorPaciente($idPaciente) {
        $stmt = $this->db->prepare(
            "SELECT id_info_medica, id_paciente, tipo_sangre, alergias,
                    enfermedades_cronicas, medicamentos, antecedentes,
                    fecha_actualizacion
               FROM informacion_medica
              WHERE id_paciente = :id
              ORDER BY fecha_actualizacion DESC NULLS LAST
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$idPaciente]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /** Devuelve la ficha médica de cada paciente indexada por id_paciente. */
    public function listarPorPacientes(array $idsPaciente) {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsPaciente))));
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
        $sql = "SELECT DISTINCT ON (id_paciente)
                       id_info_medica, id_paciente, tipo_sangre, alergias,
                       enfermedades_cronicas, medicamentos, antecedentes,
                       fecha_actualizacion
                  FROM informacion_medica
                 WHERE id_paciente IN (" . implode(', ', $placeholders) . ")
                 ORDER BY id_paciente, fecha_actualizacion DESC NULLS LAST";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $filas = [];
        foreach ($stmt->fetchAll() as $fila) {
            $filas[(int)$fila['id_paciente']] = $fila;
        }
        return $filas;
    }

    public function crear($idPaciente, $tipoSangre = null, $alergias = null,
                          $enfermedadesCronicas = null, $medicamentos = null,
                          $antecedentes = null) {
        $stmt = $this->db->prepare(
            "INSERT INTO informacion_medica
                    (id_paciente, tipo_sangre, alergias, enfermedades_cronicas,
                     medicamentos, antecedentes, fecha_actualizacion)
             VALUES (:id, :sangre, :alergias, :cronicas, :medicamentos, :antecedentes, NOW())
             RETURNING id_info_medica"
        );
        $stmt->execute([
            ':id'           => (int)$idPaciente,
            ':sangre'       => $tipoSangre,
            ':alergias'     => $alergias,
            ':cronicas'     => $enfermedadesCronicas,
            ':medicamentos' => $medicamentos,
            ':antecedentes' => $antecedentes,
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function actualizarPorPaciente($idPaciente, array $campos) {
        $permitidos = ['tipo_sangre', 'alergias', 'enfermedades_cronicas',
                       'medicamentos', 'antecedentes'];
        $sets = [];
        $params = [':id' => (int)$idPaciente];
        foreach ($permitidos as $columna) {
            if (array_key_exists($columna, $campos)) {
                $sets[] = "{$columna} = :{$columna}";
                $params[":{$columna}"] = $campos[$columna];
            }
        }
        if (!$sets) {
            return 0;
        }
        $sets[] = "fecha_actualizacion = NOW()";
        $stmt = $this->db->prepare(
            "UPDATE informacion_medica SET " . implode(', ', $sets)
            . " WHERE id_paciente = :id"
        );
        $stmt->execute($params);
        return $stmt->rowCount();
    }
}
