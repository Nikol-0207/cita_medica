<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `cita`.
 */
class Cita {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /** Estados válidos (coinciden con el CHECK de la tabla cita). */
    public static function estados() {
        return ['Pendiente', 'Confirmada', 'Atendida', 'Cancelada', 'No asistió'];
    }

    /**
     * Ejecuta una escritura sobre `cita` definiendo el usuario actual
     * (app.user_id) dentro de la misma transacción: los triggers
     * trg_historial_cita y trg_auditoria_citas llaman a fn_usuario_actual()
     * y fallan si la variable no está definida.
     */
    private function conUsuario($idCuenta, callable $operacion) {
        $id = (int)$idCuenta > 0 ? (int)$idCuenta : (int)($_SESSION['user_id'] ?? 0);
        if ($id <= 0) {
            throw new RuntimeException('No se definió el usuario de la operación (app.user_id).');
        }

        $propia = !$this->db->inTransaction();
        if ($propia) {
            $this->db->beginTransaction();
        }
        try {
            $stmt = $this->db->prepare("SELECT set_config('app.user_id', :uid, true)");
            $stmt->execute([':uid' => (string)$id]);
            $resultado = $operacion();
            if ($propia) {
                $this->db->commit();
            }
            return $resultado;
        } catch (Throwable $e) {
            if ($propia && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function obtenerPorId($id) {
        $stmt = $this->db->prepare(
            "SELECT id_cita, codigo, id_paciente, id_medico, id_horario,
                    id_cuenta_registro, fecha, hora_inicio, hora_fin, motivo,
                    estado, fecha_reserva, fecha_actualizacion, motivo_cancelacion
               FROM cita
              WHERE id_cita = :id
              LIMIT 1"
        );
        $stmt->execute([':id' => (int)$id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /**
     * Listado de citas filtrando solo columnas propias de la tabla.
     * Los filtros por texto que cruzan paciente/médico se hacen en el servicio.
     */
    public function listar(array $filtros = []) {
        $sql = "SELECT id_cita, codigo, id_paciente, id_medico, id_horario,
                       id_cuenta_registro, fecha, hora_inicio, hora_fin, motivo,
                       estado, fecha_reserva, fecha_actualizacion, motivo_cancelacion
                  FROM cita
                 WHERE 1 = 1";
        $params = [];

        if (!empty($filtros['id_cita'])) {
            $sql .= " AND id_cita = :id_cita";
            $params[':id_cita'] = (int)$filtros['id_cita'];
        }
        if (!empty($filtros['estado']) && in_array($filtros['estado'], self::estados(), true)) {
            $sql .= " AND estado = :estado";
            $params[':estado'] = $filtros['estado'];
        }
        if (!empty($filtros['medico'])) {
            $sql .= " AND id_medico = :medico";
            $params[':medico'] = (int)$filtros['medico'];
        }
        if (!empty($filtros['paciente'])) {
            $sql .= " AND id_paciente = :paciente";
            $params[':paciente'] = (int)$filtros['paciente'];
        }
        if (!empty($filtros['fecha'])) {
            $sql .= " AND fecha = :fecha";
            $params[':fecha'] = $filtros['fecha'];
        }
        $sql .= " ORDER BY fecha ASC, hora_inicio ASC, id_cita ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listarPorMedicoFechaActivas($idMedico, $fecha) {
        $stmt = $this->db->prepare(
            "SELECT hora_inicio, hora_fin, estado
               FROM cita
              WHERE id_medico = :med AND fecha = :fecha
                AND estado <> 'Cancelada'"
        );
        $stmt->execute([
            ':med'   => (int)$idMedico,
            ':fecha' => $fecha,
        ]);
        return $stmt->fetchAll();
    }

    /**
     * Citas de un médico dentro de un rango de fechas. Se excluyen las
     * canceladas porque esa hora volvió a quedar libre.
     */
    public function listarPorMedicoRango($idMedico, $desde, $hasta) {
        $stmt = $this->db->prepare(
            "SELECT id_cita, codigo, id_paciente, fecha, hora_inicio, hora_fin, estado
               FROM cita
              WHERE id_medico = :med
                AND fecha BETWEEN :desde AND :hasta
                AND estado <> 'Cancelada'
              ORDER BY fecha ASC, hora_inicio ASC, id_cita ASC"
        );
        $stmt->execute([
            ':med'   => (int)$idMedico,
            ':desde' => $desde,
            ':hasta' => $hasta,
        ]);
        return $stmt->fetchAll();
    }

    public function listarNoCanceladas() {
        return $this->db->query(
            "SELECT id_cita, id_horario, hora_inicio, hora_fin
               FROM cita
              WHERE estado <> 'Cancelada'"
        )->fetchAll();
    }

    public function tieneCitaConMedico($idPaciente, $idMedico) {
        $stmt = $this->db->prepare(
            "SELECT 1 FROM cita
              WHERE id_paciente = :pac AND id_medico = :med
              LIMIT 1"
        );
        $stmt->execute([
            ':pac' => (int)$idPaciente,
            ':med' => (int)$idMedico,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Resumen de citas por paciente para un médico:
     * id_paciente => ['total_citas' => int, 'proxima_fecha' => date|null]
     */
    public function resumenPacientesDeMedico($idMedico) {
        $stmt = $this->db->prepare(
            "SELECT id_paciente,
                    COUNT(*) AS total_citas,
                    MIN(CASE WHEN fecha >= CURRENT_DATE THEN fecha END) AS proxima_fecha
               FROM cita
              WHERE id_medico = :med
              GROUP BY id_paciente"
        );
        $stmt->execute([':med' => (int)$idMedico]);
        $resumen = [];
        foreach ($stmt->fetchAll() as $fila) {
            $resumen[(int)$fila['id_paciente']] = [
                'total_citas'   => (int)$fila['total_citas'],
                'proxima_fecha' => $fila['proxima_fecha'],
            ];
        }
        return $resumen;
    }

    public function contarNoCanceladas() {
        return (int)$this->db->query(
            "SELECT COUNT(*) FROM cita WHERE estado <> 'Cancelada'"
        )->fetchColumn();
    }

    /**
     * Programa la cita en estado "Pendiente" y devuelve su id.
     * No se inserta `codigo`: es columna generada.
     */
    public function crear(array $d) {
        $motivo = trim((string)($d['motivo'] ?? ''));
        if ($motivo === '') {
            $motivo = null;
        } elseif (mb_strlen($motivo) > 300) {
            $motivo = mb_substr($motivo, 0, 300);
        }

        try {
            return $this->conUsuario($d['id_cuenta_registro'] ?? 0, function () use ($d, $motivo) {
                $stmt = $this->db->prepare(
                    "INSERT INTO cita (id_horario, id_paciente, id_medico, id_cuenta_registro,
                                       fecha, hora_inicio, hora_fin, motivo, estado)
                     VALUES (:horario, :paciente, :medico, :registro, :fecha, :ini, :fin, :motivo, 'Pendiente')
                 RETURNING id_cita"
                );
                $stmt->execute([
                    ':horario'  => (int)$d['id_horario'],
                    ':paciente' => (int)$d['id_paciente'],
                    ':medico'   => (int)$d['id_medico'],
                    ':registro' => (int)($d['id_cuenta_registro'] ?? ($_SESSION['user_id'] ?? 0)),
                    ':fecha'    => $d['fecha'],
                    ':ini'      => $d['hora_inicio'],
                    ':fin'      => $d['hora_fin'],
                    ':motivo'   => $motivo,
                ]);
                return (int)$stmt->fetchColumn();
            });
        } catch (PDOException $e) {
            $sqlstate = $e->errorInfo[0] ?? $e->getCode();
            if ($sqlstate === '23505') {
                throw new RuntimeException(
                    'Esa ficha acaba de ser ocupada por otra reserva. Refresque y elija otra.'
                );
            }
            throw $e;
        }
    }

    public function confirmar($idCita) {
        return $this->conUsuario(0, function () use ($idCita) {
            $stmt = $this->db->prepare(
                "UPDATE cita
                    SET estado = 'Confirmada', fecha_actualizacion = NOW()
                  WHERE id_cita = :id AND estado = 'Pendiente'
             RETURNING id_cita"
            );
            $stmt->execute([':id' => (int)$idCita]);
            return (bool)$stmt->fetchColumn();
        });
    }

    /**
     * Cambia fecha, hora y horario de una cita Pendiente o Confirmada.
     * Vuelve a dejarla en Pendiente para que recepción la confirme de nuevo.
     */
    public function reprogramar($idCita, $idHorario, $idMedico, $fecha, $horaInicio, $horaFin, $idCuenta = 0) {
        try {
            return $this->conUsuario($idCuenta, function () use ($idCita, $idHorario, $idMedico, $fecha, $horaInicio, $horaFin) {
                $motivo = $this->db->prepare("SELECT set_config('app.motivo', :motivo, true)");
                $motivo->execute([':motivo' => 'Reprogramación de cita']);

                $stmt = $this->db->prepare(
                    "UPDATE cita
                        SET id_horario = :horario,
                            id_medico = :medico,
                            fecha = :fecha,
                            hora_inicio = :ini,
                            hora_fin = :fin,
                            estado = 'Pendiente',
                            motivo_cancelacion = NULL,
                            fecha_actualizacion = NOW()
                      WHERE id_cita = :id
                        AND estado IN ('Pendiente', 'Confirmada')
                 RETURNING id_cita"
                );
                $stmt->execute([
                    ':horario' => (int)$idHorario,
                    ':medico'  => (int)$idMedico,
                    ':fecha'   => $fecha,
                    ':ini'     => $horaInicio,
                    ':fin'     => $horaFin,
                    ':id'      => (int)$idCita,
                ]);
                return (bool)$stmt->fetchColumn();
            });
        } catch (PDOException $e) {
            $sqlstate = $e->errorInfo[0] ?? $e->getCode();
            if ($sqlstate === '23505') {
                throw new RuntimeException(
                    'Esa ficha acaba de ser ocupada por otra reserva. Refresque y elija otra.'
                );
            }
            throw $e;
        }
    }

    public function marcarInasistenciasVencidas($idPaciente = 0) {
        return $this->conUsuario(0, function () use ($idPaciente) {
            $sql = "UPDATE cita
                       SET estado = 'No asistió', fecha_actualizacion = NOW()
                     WHERE estado = 'Pendiente'
                       AND ((fecha + hora_inicio) AT TIME ZONE 'America/La_Paz') <= NOW()";
            $params = [];
            if ($idPaciente > 0) {
                $sql .= " AND id_paciente = :pac";
                $params[':pac'] = (int)$idPaciente;
            }
            $sql .= " RETURNING id_cita";

            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_COLUMN);
        });
    }

    public function marcarAtendida($idCita, $idMedico = 0) {
        return $this->conUsuario(0, function () use ($idCita, $idMedico) {
            $sql = "UPDATE cita
                       SET estado = 'Atendida', fecha_actualizacion = NOW()
                     WHERE id_cita = :id
                       AND estado = 'Confirmada'";
            $params = [':id' => (int)$idCita];
            if ($idMedico > 0) {
                $sql .= " AND id_medico = :med";
                $params[':med'] = (int)$idMedico;
            }
            $sql .= " RETURNING id_cita";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return (bool)$stmt->fetchColumn();
        });
    }

    public function marcarInasistencia($idCita, $idMedico = 0) {
        return $this->conUsuario(0, function () use ($idCita, $idMedico) {
            $sql = "UPDATE cita
                       SET estado = 'No asistió', fecha_actualizacion = NOW()
                     WHERE id_cita = :id
                       AND estado IN ('Pendiente', 'Confirmada')
                       AND ((fecha + hora_inicio) AT TIME ZONE 'America/La_Paz') <= NOW()";
            $params = [':id' => (int)$idCita];
            if ($idMedico > 0) {
                $sql .= " AND id_medico = :med";
                $params[':med'] = (int)$idMedico;
            }
            $sql .= " RETURNING id_cita";
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return (bool)$stmt->fetchColumn();
        });
    }

    /**
     * Cancela una cita antes de que empiece.
     * Devuelve 'ok' | 'no_existe' | 'estado' | 'pasada' | 'inasistencia' | 'error'.
     */
    public function cancelar($idCita, $idPaciente = 0, $motivo = '') {
        $motivo = trim((string)$motivo);
        if ($motivo === '') {
            $motivo = 'Sin motivo indicado';
        } elseif (mb_strlen($motivo) > 300) {
            $motivo = mb_substr($motivo, 0, 300);
        }

        $cita = $this->obtenerPorId($idCita);
        if (!$cita) {
            return 'no_existe';
        }
        if ($idPaciente > 0 && (int)$cita['id_paciente'] !== (int)$idPaciente) {
            return 'no_existe';
        }
        // El paciente solo puede cancelar su propia cita mientras esté
        // programada (Pendiente); una vez confirmada, solo el personal puede
        // cancelarla. El personal administrativo puede cancelar Pendiente o
        // Confirmada antes de que empiece.
        $estadosPermitidos = ((int)$idPaciente > 0)
            ? ['Pendiente']
            : ['Pendiente', 'Confirmada'];
        if (!in_array($cita['estado'], $estadosPermitidos, true)) {
            return 'estado';
        }
        if (strtotime($cita['fecha'] . ' ' . $cita['hora_inicio']) <= time()) {
            if ($cita['estado'] === 'Pendiente') {
                return $this->marcarInasistencia($idCita) ? 'inasistencia' : 'pasada';
            }
            return 'pasada';
        }

        $usuario = (int)($_SESSION['user_id'] ?? 0);
        if ($usuario <= 0) {
            return 'error';
        }

        try {
            $stmt = $this->db->prepare("CALL sp_cancelar_cita(:cita, :usuario, :motivo)");
            $stmt->execute([
                ':cita'    => (int)$idCita,
                ':usuario' => $usuario,
                ':motivo'  => $motivo,
            ]);
        } catch (PDOException $e) {
            $msg = $e->getMessage();
            if (strpos($msg, 'no existe') !== false) {
                return 'no_existe';
            }
            if (strpos($msg, 'estado') !== false || strpos($msg, 'cancelada') !== false) {
                return 'estado';
            }
            throw $e;
        }
        return 'ok';
    }
}
