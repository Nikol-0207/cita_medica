<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `bitacora_acceso`.
 */
class BitacoraAcceso {
    private $db;

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /**
     * Crea la tabla si no existe y normaliza una versión anterior/incompatible
     * de `bitacora_acceso`: agrega columnas faltantes, corrige tipos, quita
     * columnas obligatorias heredadas que impiden insertar, elimina unicidad
     * que impediría registrar varios accesos y asegura la secuencia del id.
     * Solo opera sobre esta tabla.
     */
    public function asegurarEsquema() {
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS bitacora_acceso (
                id_acceso          BIGSERIAL PRIMARY KEY,
                id_cuenta_usuario  INT REFERENCES cuenta_usuario(id_cuenta_usuario) ON DELETE SET NULL,
                tipo_evento        VARCHAR(20)   NOT NULL DEFAULT 'login',
                usuario            TEXT          NOT NULL,
                nombre_completo    TEXT,
                rol                TEXT,
                correo             TEXT,
                ci                 TEXT,
                fecha_acceso       TIMESTAMP     NOT NULL DEFAULT (NOW() AT TIME ZONE 'America/La_Paz'),
                ip                 TEXT,
                tipo_dispositivo   TEXT,
                sistema_operativo  TEXT,
                navegador          TEXT,
                user_agent         TEXT
            )"
        );

        $columnas = $this->columnasActuales();

        // La bitácora debe permitir varios accesos por usuario y no debe
        // arrastrar checks/unicidades de una versión anterior. Se quitan
        // antes de cambiar tipos para que no interfieran con la conversión.
        $this->quitarRestriccionesDeUnicidadYChequeo();

        $objetivo = [
            'id_acceso'         => ['add' => 'BIGSERIAL', 'tipo' => 'entero'],
            'id_cuenta_usuario' => ['add' => 'INT',       'tipo' => 'entero'],
            'tipo_evento'       => ['add' => "VARCHAR(20) NOT NULL DEFAULT 'login'", 'tipo' => 'texto'],
            'usuario'           => ['add' => 'TEXT',      'tipo' => 'texto'],
            'nombre_completo'   => ['add' => 'TEXT',      'tipo' => 'texto'],
            'rol'               => ['add' => 'TEXT',      'tipo' => 'texto'],
            'correo'            => ['add' => 'TEXT',      'tipo' => 'texto'],
            'ci'                => ['add' => 'TEXT',      'tipo' => 'texto'],
            'fecha_acceso'      => ['add' => "TIMESTAMP DEFAULT (NOW() AT TIME ZONE 'America/La_Paz')", 'tipo' => 'fecha'],
            'ip'                => ['add' => 'TEXT',      'tipo' => 'texto'],
            'tipo_dispositivo'  => ['add' => 'TEXT',      'tipo' => 'texto'],
            'sistema_operativo' => ['add' => 'TEXT',      'tipo' => 'texto'],
            'navegador'         => ['add' => 'TEXT',      'tipo' => 'texto'],
            'user_agent'        => ['add' => 'TEXT',      'tipo' => 'texto'],
        ];

        foreach ($objetivo as $columna => $def) {
            $id = $this->identificador($columna);
            if (!isset($columnas[$columna])) {
                $this->db->exec("ALTER TABLE bitacora_acceso ADD COLUMN {$id} {$def['add']}");
                continue;
            }

            $actual = $columnas[$columna];
            $dataType = (string)($actual['data_type'] ?? '');
            $necesitaCambio = false;

            if ($def['tipo'] === 'texto') {
                $necesitaCambio = !in_array($dataType, ['text', 'character varying', 'character', 'citext'], true);
                if ($necesitaCambio) {
                    $this->db->exec(
                        "ALTER TABLE bitacora_acceso ALTER COLUMN {$id} TYPE TEXT USING ({$id})::text"
                    );
                }
            } elseif ($def['tipo'] === 'entero') {
                $necesitaCambio = !in_array($dataType, ['smallint', 'integer', 'bigint'], true);
                if ($necesitaCambio) {
                    if ($columna !== 'id_acceso' && ($actual['is_nullable'] ?? 'YES') === 'NO') {
                        $this->db->exec("ALTER TABLE bitacora_acceso ALTER COLUMN {$id} DROP NOT NULL");
                    }
                    $this->db->exec(
                        "ALTER TABLE bitacora_acceso ALTER COLUMN {$id} TYPE BIGINT
                         USING (CASE WHEN ({$id})::text ~ '^-?[0-9]+$' THEN ({$id})::text::bigint ELSE NULL END)"
                    );
                }
            } elseif ($def['tipo'] === 'fecha') {
                $necesitaCambio = strpos($dataType, 'timestamp') !== 0;
                if ($necesitaCambio) {
                    if (($actual['is_nullable'] ?? 'YES') === 'NO') {
                        $this->db->exec("ALTER TABLE bitacora_acceso ALTER COLUMN {$id} DROP NOT NULL");
                    }
                    $expresion = $dataType === 'date'
                        ? "({$id})::timestamp"
                        : "(CASE WHEN ({$id})::text ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                                  THEN ({$id})::text::timestamp ELSE NULL END)";
                    $this->db->exec(
                        "ALTER TABLE bitacora_acceso ALTER COLUMN {$id} TYPE TIMESTAMP WITHOUT TIME ZONE USING {$expresion}"
                    );
                }
            }
        }

        // Los registros anteriores solo se creaban al iniciar sesión, así que
        // un tipo de evento vacío corresponde a un ingreso.
        $this->db->exec(
            "UPDATE bitacora_acceso
                SET tipo_evento = 'login'
              WHERE tipo_evento IS NULL OR TRIM(tipo_evento) = ''"
        );
        $this->db->exec(
            "ALTER TABLE bitacora_acceso ALTER COLUMN tipo_evento SET DEFAULT 'login'"
        );

        // Columnas heredadas que no usamos: si eran obligatorias y sin valor
        // por defecto, bloquearían todos los INSERT. Se dejan opcionales para
        // conservar los registros anteriores.
        foreach ($columnas as $columna => $actual) {
            if (isset($objetivo[$columna])) {
                continue;
            }
            $esObligatoria = ($actual['is_nullable'] ?? 'YES') === 'NO';
            $sinDefault    = ($actual['column_default'] ?? null) === null;
            $noGenerada    = ($actual['is_generated'] ?? 'NEVER') === 'NEVER';
            $noIdentidad   = ($actual['is_identity'] ?? 'NO') === 'NO';
            if ($esObligatoria && $sinDefault && $noGenerada && $noIdentidad) {
                $this->db->exec(
                    "ALTER TABLE bitacora_acceso ALTER COLUMN " . $this->identificador($columna) . " DROP NOT NULL"
                );
            }
        }

        // El id debe generarse solo aunque la tabla viniera de otra versión.
        $columnas = $this->columnasActuales();
        if (isset($columnas['id_acceso'])) {
            $idAcceso = $columnas['id_acceso'];
            $tieneDefault = ($idAcceso['column_default'] ?? null) !== null
                || ($idAcceso['is_identity'] ?? 'NO') === 'YES';
            if (!$tieneDefault) {
                $this->db->exec("CREATE SEQUENCE IF NOT EXISTS bitacora_acceso_id_acceso_seq");
                $this->db->exec(
                    "ALTER TABLE bitacora_acceso
                     ALTER COLUMN id_acceso SET DEFAULT nextval('bitacora_acceso_id_acceso_seq')"
                );
                $this->db->exec(
                    "ALTER SEQUENCE bitacora_acceso_id_acceso_seq OWNED BY bitacora_acceso.id_acceso"
                );
                $this->db->exec(
                    "SELECT setval(
                        'bitacora_acceso_id_acceso_seq',
                        COALESCE((SELECT MAX(id_acceso) FROM bitacora_acceso), 0) + 1,
                        false
                    )"
                );
            }
        }

        $this->db->exec(
            "CREATE INDEX IF NOT EXISTS idx_bitacora_acceso_fecha
                ON bitacora_acceso (fecha_acceso DESC, id_acceso DESC)"
        );
        $this->db->exec(
            "CREATE INDEX IF NOT EXISTS idx_bitacora_acceso_cuenta
                ON bitacora_acceso (id_cuenta_usuario)"
        );
    }

    /** Inserta un acceso y devuelve su id. */
    public function registrar(array $d) {
        $stmt = $this->db->prepare(
            "INSERT INTO bitacora_acceso
                (id_cuenta_usuario, tipo_evento, usuario, nombre_completo, rol, correo, ci,
                 fecha_acceso, ip, tipo_dispositivo, sistema_operativo, navegador, user_agent)
             VALUES
                (:id_cuenta, :tipo_evento, :usuario, :nombre, :rol, :correo, :ci,
                 :fecha, :ip, :dispositivo, :so, :navegador, :user_agent)
             RETURNING id_acceso"
        );
        $stmt->execute([
            ':id_cuenta'   => isset($d['id_cuenta_usuario']) && $d['id_cuenta_usuario'] !== null
                                ? (int)$d['id_cuenta_usuario'] : null,
            ':tipo_evento' => (string)($d['tipo_evento'] ?? 'login'),
            ':usuario'     => (string)$d['usuario'],
            ':nombre'      => $d['nombre_completo'] ?? null,
            ':rol'         => $d['rol'] ?? null,
            ':correo'      => $d['correo'] ?? null,
            ':ci'          => $d['ci'] ?? null,
            ':fecha'       => $d['fecha_acceso'],
            ':ip'          => $d['ip'] ?? null,
            ':dispositivo' => $d['tipo_dispositivo'] ?? null,
            ':so'          => $d['sistema_operativo'] ?? null,
            ':navegador'   => $d['navegador'] ?? null,
            ':user_agent'  => $d['user_agent'] ?? null,
        ]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Lista accesos ordenados del más reciente al más antiguo.
     * Filtros opcionales: fecha_desde (Y-m-d, inclusiva) y fecha_hasta (Y-m-d, inclusiva).
     */
    public function listar(array $filtros = []) {
        $sql    = "SELECT id_acceso, id_cuenta_usuario, tipo_evento, usuario, nombre_completo, rol,
                          correo, ci, fecha_acceso, ip, tipo_dispositivo,
                          sistema_operativo, navegador, user_agent
                     FROM bitacora_acceso
                    WHERE 1 = 1";
        $params = [];

        if (!empty($filtros['fecha_desde'])) {
            $sql .= " AND fecha_acceso >= CAST(:fecha_desde AS DATE)";
            $params[':fecha_desde'] = $filtros['fecha_desde'];
        }
        if (!empty($filtros['fecha_hasta'])) {
            $sql .= " AND fecha_acceso < CAST(:fecha_hasta AS DATE) + INTERVAL '1 day'";
            $params[':fecha_hasta'] = $filtros['fecha_hasta'];
        }

        $sql .= " ORDER BY fecha_acceso DESC, id_acceso DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Columnas actuales de la tabla en el esquema activo. */
    private function columnasActuales() {
        $stmt = $this->db->query(
            "SELECT column_name, data_type, is_nullable, column_default,
                    is_identity, is_generated
               FROM information_schema.columns
              WHERE table_schema = current_schema()
                AND table_name = 'bitacora_acceso'"
        );
        $columnas = [];
        foreach ($stmt->fetchAll() as $fila) {
            $columnas[$fila['column_name']] = $fila;
        }
        return $columnas;
    }

    /** Elimina checks y unicidades heredadas que no aplican a una bitácora. */
    private function quitarRestriccionesDeUnicidadYChequeo() {
        // Una llave primaria heredada sobre otra columna (p. ej. usuario)
        // impediría registrar más de un acceso por usuario.
        $stmt = $this->db->query(
            "SELECT conname
               FROM pg_constraint
              WHERE conrelid = 'bitacora_acceso'::regclass
                AND contype = 'p'
                AND NOT EXISTS (
                    SELECT 1
                      FROM unnest(conkey) AS k
                      JOIN pg_attribute a
                        ON a.attrelid = conrelid AND a.attnum = k
                     WHERE a.attname = 'id_acceso'
                )"
        );
        foreach ($stmt->fetchAll() as $fila) {
            $this->db->exec(
                "ALTER TABLE bitacora_acceso DROP CONSTRAINT IF EXISTS "
                . $this->identificador($fila['conname'])
            );
        }

        $stmt = $this->db->query(
            "SELECT conname, contype
               FROM pg_constraint
              WHERE conrelid = 'bitacora_acceso'::regclass
                AND contype IN ('u', 'c', 'x')"
        );
        foreach ($stmt->fetchAll() as $fila) {
            $this->db->exec(
                "ALTER TABLE bitacora_acceso DROP CONSTRAINT IF EXISTS "
                . $this->identificador($fila['conname'])
            );
        }

        $stmt = $this->db->query(
            "SELECT c.relname
               FROM pg_index i
               JOIN pg_class c ON c.oid = i.indexrelid
              WHERE i.indrelid = 'bitacora_acceso'::regclass
                AND i.indisunique
                AND NOT i.indisprimary
                AND NOT EXISTS (
                    SELECT 1 FROM pg_constraint con
                     WHERE con.conindid = i.indexrelid
                )"
        );
        foreach ($stmt->fetchAll() as $fila) {
            $this->db->exec("DROP INDEX IF EXISTS " . $this->identificador($fila['relname']));
        }
    }

    /** Escapa un identificador para usarlo en DDL. */
    private function identificador($nombre) {
        return '"' . str_replace('"', '""', (string)$nombre) . '"';
    }
}
