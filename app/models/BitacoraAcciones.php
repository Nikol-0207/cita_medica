<?php
require_once __DIR__ . '/../../config/Database.php';

/**
 * Modelo de la tabla `bitacora_acciones`.
 * Solo consulta y escribe su propia tabla; la composición con cuentas,
 * personas y roles se resuelve en BitacoraAccionesService.
 */
class BitacoraAcciones {
    private $db;

    /** Módulos que pertenecen a esta bitácora (solo acciones de registro). */
    public const MODULOS = ['Personal', 'Especialidades', 'Horarios'];

    public function __construct() {
        $this->db = Database::getConnection();
    }

    /**
     * Crea la tabla si no existe y normaliza una versión anterior/incompatible:
     * agrega columnas faltantes, corrige tipos, quita restricciones heredadas
     * que impedirían insertar más de un registro y asegura la secuencia del id.
     * Solo opera sobre `bitacora_acciones`.
     */
    public function asegurarEsquema() {
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS bitacora_acciones (
                id_accion             BIGSERIAL PRIMARY KEY,
                id_cuenta_usuario     INT REFERENCES cuenta_usuario(id_cuenta_usuario) ON DELETE SET NULL,
                usuario               TEXT,
                nombre_completo       TEXT,
                rol                   TEXT,
                correo                TEXT,
                ci                    TEXT,
                accion                VARCHAR(30) NOT NULL DEFAULT 'Registrar',
                modulo                VARCHAR(40) NOT NULL,
                tabla_afectada        VARCHAR(80),
                id_registro_afectado  BIGINT,
                descripcion           TEXT,
                valor_anterior        JSONB,
                valor_nuevo           JSONB,
                fecha_accion          TIMESTAMP NOT NULL DEFAULT (NOW() AT TIME ZONE 'America/La_Paz')
            )"
        );

        $columnas = $this->columnasActuales();
        $this->quitarRestriccionesDeUnicidadYChequeo();

        $objetivo = [
            'id_accion'            => ['add' => 'BIGSERIAL', 'tipo' => 'entero'],
            'id_cuenta_usuario'    => ['add' => 'INT',       'tipo' => 'entero'],
            'usuario'              => ['add' => 'TEXT',      'tipo' => 'texto'],
            'nombre_completo'      => ['add' => 'TEXT',      'tipo' => 'texto'],
            'rol'                  => ['add' => 'TEXT',      'tipo' => 'texto'],
            'correo'               => ['add' => 'TEXT',      'tipo' => 'texto'],
            'ci'                   => ['add' => 'TEXT',      'tipo' => 'texto'],
            'accion'               => ['add' => "VARCHAR(30) NOT NULL DEFAULT 'Registrar'", 'tipo' => 'texto'],
            'modulo'               => ['add' => 'VARCHAR(40)', 'tipo' => 'texto'],
            'tabla_afectada'       => ['add' => 'VARCHAR(80)', 'tipo' => 'texto'],
            'id_registro_afectado' => ['add' => 'BIGINT',    'tipo' => 'entero'],
            'descripcion'          => ['add' => 'TEXT',      'tipo' => 'texto'],
            'valor_anterior'       => ['add' => 'JSONB',     'tipo' => 'json'],
            'valor_nuevo'          => ['add' => 'JSONB',     'tipo' => 'json'],
            'fecha_accion'         => ['add' => "TIMESTAMP DEFAULT (NOW() AT TIME ZONE 'America/La_Paz')", 'tipo' => 'fecha'],
        ];

        foreach ($objetivo as $columna => $def) {
            $id = $this->identificador($columna);
            if (!isset($columnas[$columna])) {
                $this->db->exec("ALTER TABLE bitacora_acciones ADD COLUMN {$id} {$def['add']}");
                continue;
            }

            $actual   = $columnas[$columna];
            $dataType = (string)($actual['data_type'] ?? '');

            if ($def['tipo'] === 'texto') {
                if (!in_array($dataType, ['text', 'character varying', 'character', 'citext'], true)) {
                    $this->db->exec(
                        "ALTER TABLE bitacora_acciones ALTER COLUMN {$id} TYPE TEXT USING ({$id})::text"
                    );
                }
            } elseif ($def['tipo'] === 'entero') {
                if (!in_array($dataType, ['smallint', 'integer', 'bigint'], true)) {
                    if ($columna !== 'id_accion' && ($actual['is_nullable'] ?? 'YES') === 'NO') {
                        $this->db->exec("ALTER TABLE bitacora_acciones ALTER COLUMN {$id} DROP NOT NULL");
                    }
                    $this->db->exec(
                        "ALTER TABLE bitacora_acciones ALTER COLUMN {$id} TYPE BIGINT
                         USING (CASE WHEN ({$id})::text ~ '^-?[0-9]+$' THEN ({$id})::text::bigint ELSE NULL END)"
                    );
                }
            } elseif ($def['tipo'] === 'json') {
                if ($dataType !== 'jsonb') {
                    if (($actual['is_nullable'] ?? 'YES') === 'NO') {
                        $this->db->exec("ALTER TABLE bitacora_acciones ALTER COLUMN {$id} DROP NOT NULL");
                    }
                    $expresion = in_array($dataType, ['json'], true)
                        ? "({$id})::jsonb"
                        : "to_jsonb(({$id})::text)";
                    $this->db->exec(
                        "ALTER TABLE bitacora_acciones ALTER COLUMN {$id} TYPE JSONB USING {$expresion}"
                    );
                }
            } elseif ($def['tipo'] === 'fecha') {
                if (strpos($dataType, 'timestamp') !== 0) {
                    if (($actual['is_nullable'] ?? 'YES') === 'NO') {
                        $this->db->exec("ALTER TABLE bitacora_acciones ALTER COLUMN {$id} DROP NOT NULL");
                    }
                    $expresion = $dataType === 'date'
                        ? "({$id})::timestamp"
                        : "(CASE WHEN ({$id})::text ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}'
                                  THEN ({$id})::text::timestamp ELSE NULL END)";
                    $this->db->exec(
                        "ALTER TABLE bitacora_acciones ALTER COLUMN {$id} TYPE TIMESTAMP WITHOUT TIME ZONE USING {$expresion}"
                    );
                }
            }
        }

        $this->db->exec(
            "UPDATE bitacora_acciones
                SET accion = 'Registrar'
              WHERE accion IS NULL OR TRIM(accion) = ''"
        );
        $this->db->exec(
            "ALTER TABLE bitacora_acciones ALTER COLUMN accion SET DEFAULT 'Registrar'"
        );
        $this->db->exec(
            "ALTER TABLE bitacora_acciones
             ALTER COLUMN fecha_accion SET DEFAULT (NOW() AT TIME ZONE 'America/La_Paz')"
        );

        // Columnas heredadas que no usamos: si eran obligatorias y sin valor
        // por defecto, bloquearían los INSERT. Se dejan opcionales.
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
                    "ALTER TABLE bitacora_acciones ALTER COLUMN " . $this->identificador($columna) . " DROP NOT NULL"
                );
            }
        }

        // El id debe generarse solo aunque la tabla viniera de otra versión.
        $columnas = $this->columnasActuales();
        if (isset($columnas['id_accion'])) {
            $idAccion     = $columnas['id_accion'];
            $tieneDefault = ($idAccion['column_default'] ?? null) !== null
                || ($idAccion['is_identity'] ?? 'NO') === 'YES';
            if (!$tieneDefault) {
                $this->db->exec("CREATE SEQUENCE IF NOT EXISTS bitacora_acciones_id_accion_seq");
                $this->db->exec(
                    "ALTER TABLE bitacora_acciones
                     ALTER COLUMN id_accion SET DEFAULT nextval('bitacora_acciones_id_accion_seq')"
                );
                $this->db->exec(
                    "ALTER SEQUENCE bitacora_acciones_id_accion_seq OWNED BY bitacora_acciones.id_accion"
                );
                $this->db->exec(
                    "SELECT setval(
                        'bitacora_acciones_id_accion_seq',
                        COALESCE((SELECT MAX(id_accion) FROM bitacora_acciones), 0) + 1,
                        false
                    )"
                );
            }
        }

        $this->db->exec(
            "CREATE INDEX IF NOT EXISTS idx_bitacora_acciones_fecha
                ON bitacora_acciones (fecha_accion DESC, id_accion DESC)"
        );
        $this->db->exec(
            "CREATE INDEX IF NOT EXISTS idx_bitacora_acciones_modulo
                ON bitacora_acciones (modulo)"
        );
        $this->db->exec(
            "CREATE INDEX IF NOT EXISTS idx_bitacora_acciones_cuenta
                ON bitacora_acciones (id_cuenta_usuario)"
        );
    }

    /** Inserta una acción y devuelve su id. */
    public function registrar(array $d) {
        $stmt = $this->db->prepare(
            "INSERT INTO bitacora_acciones
                (id_cuenta_usuario, usuario, nombre_completo, rol, correo, ci,
                 accion, modulo, tabla_afectada, id_registro_afectado,
                 descripcion, valor_anterior, valor_nuevo, fecha_accion)
             VALUES
                (:id_cuenta, :usuario, :nombre, :rol, :correo, :ci,
                 :accion, :modulo, :tabla, :id_registro,
                 :descripcion, CAST(:valor_anterior AS JSONB), CAST(:valor_nuevo AS JSONB), :fecha)
             RETURNING id_accion"
        );
        $stmt->execute([
            ':id_cuenta'      => isset($d['id_cuenta_usuario']) && $d['id_cuenta_usuario'] !== null
                                    ? (int)$d['id_cuenta_usuario'] : null,
            ':usuario'        => $d['usuario'] ?? null,
            ':nombre'         => $d['nombre_completo'] ?? null,
            ':rol'            => $d['rol'] ?? null,
            ':correo'         => $d['correo'] ?? null,
            ':ci'             => $d['ci'] ?? null,
            ':accion'         => (string)($d['accion'] ?? 'Registrar'),
            ':modulo'         => (string)$d['modulo'],
            ':tabla'          => $d['tabla_afectada'] ?? null,
            ':id_registro'    => isset($d['id_registro_afectado']) && $d['id_registro_afectado'] !== null
                                    ? (int)$d['id_registro_afectado'] : null,
            ':descripcion'    => $d['descripcion'] ?? null,
            ':valor_anterior' => $d['valor_anterior'] ?? null,
            ':valor_nuevo'    => $d['valor_nuevo'] ?? null,
            ':fecha'          => $d['fecha_accion'],
        ]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Lista únicamente los registros de alta de personal, especialidades y
     * horarios, del más reciente al más antiguo.
     * Filtros opcionales: fecha_desde, fecha_hasta (Y-m-d, inclusivas) y modulo.
     */
    public function listar(array $filtros = []) {
        $marcadores = [];
        foreach (self::MODULOS as $i => $modulo) {
            $marcadores[] = ':mod' . $i;
        }

        $sql = "SELECT id_accion, id_cuenta_usuario, usuario, nombre_completo, rol,
                       correo, ci, accion, modulo, tabla_afectada,
                       id_registro_afectado, descripcion,
                       valor_anterior::text AS valor_anterior,
                       valor_nuevo::text AS valor_nuevo,
                       fecha_accion
                  FROM bitacora_acciones
                 WHERE accion = 'Registrar'
                   AND modulo IN (" . implode(', ', $marcadores) . ")";
        $params = [];
        foreach (self::MODULOS as $i => $modulo) {
            $params[':mod' . $i] = $modulo;
        }

        if (!empty($filtros['fecha_desde'])) {
            $sql .= " AND fecha_accion >= CAST(:fecha_desde AS DATE)";
            $params[':fecha_desde'] = $filtros['fecha_desde'];
        }
        if (!empty($filtros['fecha_hasta'])) {
            $sql .= " AND fecha_accion < CAST(:fecha_hasta AS DATE) + INTERVAL '1 day'";
            $params[':fecha_hasta'] = $filtros['fecha_hasta'];
        }
        if (!empty($filtros['modulo']) && in_array($filtros['modulo'], self::MODULOS, true)) {
            $sql .= " AND modulo = :modulo";
            $params[':modulo'] = $filtros['modulo'];
        }

        $sql .= " ORDER BY fecha_accion DESC, id_accion DESC";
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
                AND table_name = 'bitacora_acciones'"
        );
        $columnas = [];
        foreach ($stmt->fetchAll() as $fila) {
            $columnas[$fila['column_name']] = $fila;
        }
        return $columnas;
    }

    /** Elimina checks y unicidades heredadas que no aplican a una bitácora. */
    private function quitarRestriccionesDeUnicidadYChequeo() {
        $stmt = $this->db->query(
            "SELECT conname
               FROM pg_constraint
              WHERE conrelid = 'bitacora_acciones'::regclass
                AND contype = 'p'
                AND NOT EXISTS (
                    SELECT 1
                      FROM unnest(conkey) AS k
                      JOIN pg_attribute a
                        ON a.attrelid = conrelid AND a.attnum = k
                     WHERE a.attname = 'id_accion'
                )"
        );
        foreach ($stmt->fetchAll() as $fila) {
            $this->db->exec(
                "ALTER TABLE bitacora_acciones DROP CONSTRAINT IF EXISTS "
                . $this->identificador($fila['conname'])
            );
        }

        $stmt = $this->db->query(
            "SELECT conname, contype
               FROM pg_constraint
              WHERE conrelid = 'bitacora_acciones'::regclass
                AND contype IN ('u', 'c', 'x')"
        );
        foreach ($stmt->fetchAll() as $fila) {
            $this->db->exec(
                "ALTER TABLE bitacora_acciones DROP CONSTRAINT IF EXISTS "
                . $this->identificador($fila['conname'])
            );
        }

        $stmt = $this->db->query(
            "SELECT c.relname
               FROM pg_index i
               JOIN pg_class c ON c.oid = i.indexrelid
              WHERE i.indrelid = 'bitacora_acciones'::regclass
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
