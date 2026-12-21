<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/BitacoraAcciones.php';
require_once __DIR__ . '/../models/CuentaUsuario.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/Rol.php';

/**
 * Bitácora de acciones: registra únicamente las altas de personal
 * (médicos y recepcionistas), especialidades y horarios, junto con la
 * cuenta que realizó el registro y los atributos del registro creado.
 */
class BitacoraAccionesService {
    private $bitacoraModel;
    private $cuentaModel;
    private $personaModel;
    private $rolModel;

    public function __construct() {
        $this->bitacoraModel = new BitacoraAcciones();
        $this->cuentaModel   = new CuentaUsuario();
        $this->personaModel  = new Persona();
        $this->rolModel      = new Rol();
    }

    /** Módulos válidos de esta bitácora. */
    public static function modulos() {
        return BitacoraAcciones::MODULOS;
    }

    /** Devuelve el módulo canónico o '' si no pertenece a la bitácora. */
    public static function normalizarModulo($modulo) {
        $texto = mb_strtolower(trim((string)$modulo));
        foreach (self::modulos() as $valido) {
            if (mb_strtolower($valido) === $texto) {
                return $valido;
            }
        }
        return '';
    }

    /**
     * Registra una acción de alta. Nunca interrumpe el flujo principal:
     * cualquier error de bitácora queda en el log (y en sesión) y devuelve false.
     *
     * @param string $modulo             Personal | Especialidades | Horarios
     * @param string $tablaAfectada      tabla donde se creó el registro
     * @param int    $idRegistroAfectado id del registro creado
     * @param array  $valorNuevo         atributos del registro creado
     * @param int    $idCuenta           cuenta que realizó el registro (o sesión actual)
     */
    public function registrarRegistro($modulo, $tablaAfectada, $idRegistroAfectado,
                                      array $valorNuevo, $idCuenta = null) {
        try {
            $modulo = self::normalizarModulo($modulo);
            if ($modulo === '') {
                throw new InvalidArgumentException('Módulo no válido para la bitácora de acciones.');
            }

            if ($idCuenta === null || (int)$idCuenta <= 0) {
                $idCuenta = (int)($_SESSION['user_id'] ?? 0);
            } else {
                $idCuenta = (int)$idCuenta;
            }

            $cuenta  = null;
            $persona = null;
            $rol     = null;
            try {
                $cuenta  = $idCuenta > 0 ? $this->cuentaModel->obtenerPorId($idCuenta) : null;
                $persona = $cuenta ? $this->personaModel->obtenerPorId($cuenta['id_persona']) : null;
                $rol     = ($cuenta && !empty($cuenta['id_rol']))
                    ? $this->rolModel->obtenerPorId($cuenta['id_rol'])
                    : null;
            } catch (Throwable $e) {
                error_log('Bitácora de acciones: datos del usuario no disponibles: ' . $e->getMessage());
            }

            $nombreCompleto = trim(
                (string)($persona['nombres'] ?? '') . ' ' . (string)($persona['apellidos'] ?? '')
            );

            $json = null;
            if ($valorNuevo) {
                $codificado = json_encode(
                    $valorNuevo,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
                );
                $json = $codificado !== false ? $codificado : null;
            }

            $datos = [
                'id_cuenta_usuario'    => $cuenta ? (int)$cuenta['id_cuenta_usuario'] : ($idCuenta ?: null),
                'usuario'              => $cuenta['nombre_usuario'] ?? ($_SESSION['user_name'] ?? null),
                'nombre_completo'      => $nombreCompleto !== '' ? $nombreCompleto : null,
                'rol'                  => $rol['nombre'] ?? ($_SESSION['user_role'] ?? null),
                'correo'               => $persona['correo'] ?? null,
                'ci'                   => $persona['ci'] ?? null,
                'accion'               => 'Registrar',
                'modulo'               => $modulo,
                'tabla_afectada'       => $tablaAfectada,
                'id_registro_afectado' => (int)$idRegistroAfectado > 0 ? (int)$idRegistroAfectado : null,
                'descripcion'          => self::construirDescripcion($modulo, $valorNuevo),
                'valor_anterior'       => null,
                'valor_nuevo'          => $json,
                'fecha_accion'         => date('Y-m-d H:i:s'),
            ];

            try {
                $id = $this->bitacoraModel->registrar($datos);
            } catch (Throwable $e) {
                $this->bitacoraModel->asegurarEsquema();
                $id = $this->bitacoraModel->registrar($datos);
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                unset($_SESSION['bitacora_acciones_ultimo_error']);
            }
            return $id;
        } catch (Throwable $e) {
            $mensaje = 'Bitácora de acciones: no se pudo registrar la acción: ' . $e->getMessage();
            error_log($mensaje);
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['bitacora_acciones_ultimo_error'] = $e->getMessage();
            }
            return false;
        }
    }

    /**
     * Devuelve el listado con filtros normalizados. Fechas inválidas, un rango
     * invertido o un módulo desconocido se informan en `error` y no se aplican.
     *
     * @return array{registros: array, desde: string, hasta: string, modulo: string, error: ?string}
     */
    public function obtenerListado($desde = '', $hasta = '', $modulo = '') {
        $desdeOriginal  = trim((string)$desde);
        $hastaOriginal  = trim((string)$hasta);
        $moduloOriginal = trim((string)$modulo);
        $error          = null;

        $fechaDesde = self::normalizarFecha($desdeOriginal);
        $fechaHasta = self::normalizarFecha($hastaOriginal);
        $moduloNorm = self::normalizarModulo($moduloOriginal);

        if ($desdeOriginal !== '' && $fechaDesde === null) {
            $error = 'La fecha "desde" no es válida.';
        } elseif ($hastaOriginal !== '' && $fechaHasta === null) {
            $error = 'La fecha "hasta" no es válida.';
        } elseif ($fechaDesde !== null && $fechaHasta !== null && $fechaDesde > $fechaHasta) {
            $error = 'La fecha "desde" no puede ser posterior a la fecha "hasta".';
        } elseif ($moduloOriginal !== '' && $moduloNorm === '') {
            $error = 'El módulo seleccionado no es válido.';
        }

        $filtros = [];
        if ($error === null) {
            if ($fechaDesde !== null) {
                $filtros['fecha_desde'] = $fechaDesde;
            }
            if ($fechaHasta !== null) {
                $filtros['fecha_hasta'] = $fechaHasta;
            }
            if ($moduloNorm !== '') {
                $filtros['modulo'] = $moduloNorm;
            }
        }

        if ($error === null) {
            try {
                $registros = $this->bitacoraModel->listar($filtros);
            } catch (Throwable $e) {
                $this->bitacoraModel->asegurarEsquema();
                $registros = $this->bitacoraModel->listar($filtros);
            }
        } else {
            try {
                $registros = $this->bitacoraModel->listar([]);
            } catch (Throwable $e) {
                $this->bitacoraModel->asegurarEsquema();
                $registros = $this->bitacoraModel->listar([]);
            }
        }

        return [
            'registros' => $registros,
            'desde'     => $error === null ? $desdeOriginal : '',
            'hasta'     => $error === null ? $hastaOriginal : '',
            'modulo'    => $error === null ? $moduloNorm : '',
            'error'     => $error,
        ];
    }

    /**
     * Convierte un registro de la bitácora en los campos que muestran la
     * tabla y el PDF, para garantizar que ambos contengan los mismos datos.
     */
    public static function presentar(array $r) {
        $ts    = strtotime((string)($r['fecha_accion'] ?? ''));
        $fecha = $ts ? date('d/m/Y', $ts) : '—';
        $hora  = $ts ? date('H:i:s', $ts) : '';

        $descripcion = trim((string)($r['descripcion'] ?? ''));
        if ($descripcion === '' && !empty($r['valor_nuevo'])) {
            $decodificado = json_decode((string)$r['valor_nuevo'], true);
            if (is_array($decodificado)) {
                $moduloDesc = self::normalizarModulo($r['modulo'] ?? '');
                if ($moduloDesc !== '') {
                    $descripcion = self::construirDescripcion($moduloDesc, $decodificado);
                }
            }
        }
        if ($descripcion === '') {
            $descripcion = trim((string)($r['modulo'] ?? '')) ?: '—';
        }

        $tabla = trim((string)($r['tabla_afectada'] ?? ''));
        $idRef = $r['id_registro_afectado'] ?? null;
        $referencia = '';
        if ($tabla !== '' && $idRef !== null && $idRef !== '') {
            $referencia = $tabla . ' #' . (int)$idRef;
        } elseif ($tabla !== '') {
            $referencia = $tabla;
        }

        $usuario = trim((string)($r['usuario'] ?? ''));
        $nombre  = trim((string)($r['nombre_completo'] ?? ''));
        $ci      = trim((string)($r['ci'] ?? ''));
        $correo  = trim((string)($r['correo'] ?? ''));
        $rol     = trim((string)($r['rol'] ?? ''));

        $quien = $nombre !== '' ? $nombre : ($usuario !== '' ? $usuario : '—');
        $detalleQuien = [];
        if ($usuario !== '') { $detalleQuien[] = '@' . $usuario; }
        if ($ci !== '')      { $detalleQuien[] = 'CI ' . $ci; }
        if ($correo !== '')  { $detalleQuien[] = $correo; }

        return [
            'fecha'         => $fecha,
            'hora'          => $hora,
            'fecha_hora'    => trim($fecha . ' ' . $hora),
            'modulo'        => trim((string)($r['modulo'] ?? '')) ?: '—',
            'accion'        => trim((string)($r['accion'] ?? '')) ?: 'Registrar',
            'descripcion'   => $descripcion,
            'referencia'    => $referencia,
            'quien'         => $quien,
            'quien_detalle' => implode(' · ', $detalleQuien),
            'rol'           => $rol !== '' ? $rol : '—',
        ];
    }

    /** Texto legible con los atributos del registro creado. */
    public static function construirDescripcion($modulo, array $v) {
        $modulo = self::normalizarModulo($modulo);
        $texto  = function ($clave) use ($v) {
            return isset($v[$clave]) && is_scalar($v[$clave]) ? trim((string)$v[$clave]) : '';
        };
        $unir = function ($izq, $der) {
            return trim(trim((string)$izq) . ' ' . trim((string)$der));
        };

        if ($modulo === 'Personal') {
            $tipo   = $texto('tipo') !== '' ? $texto('tipo') : 'Personal';
            $nombre = $unir($texto('nombres'), $texto('apellidos'));
            $partes = [$tipo . ': ' . ($nombre !== '' ? $nombre : '—')];

            if ($texto('ci') !== '') {
                $partes[] = 'CI ' . $texto('ci');
            }
            if ($texto('usuario') !== '') {
                $partes[] = 'Usuario @' . $texto('usuario');
            }
            if ($texto('correo') !== '') {
                $partes[] = 'Correo ' . $texto('correo');
            }
            if ($texto('telefono') !== '') {
                $partes[] = 'Teléfono ' . $texto('telefono');
            }
            if ($texto('registro_profesional') !== '') {
                $partes[] = 'Reg. profesional ' . $texto('registro_profesional');
            }
            $especialidades = $v['especialidades'] ?? [];
            if (is_string($especialidades)) {
                $especialidades = array_filter(array_map('trim', explode(',', $especialidades)));
            }
            if (is_array($especialidades) && $especialidades) {
                $partes[] = 'Especialidades: ' . implode(', ', array_map('strval', $especialidades));
            }
            return implode(' · ', $partes);
        }

        if ($modulo === 'Especialidades') {
            $nombre = $texto('nombre');
            $desc   = $texto('descripcion');
            return 'Especialidad: ' . ($nombre !== '' ? $nombre : '—')
                . ($desc !== '' ? ' · ' . $desc : '');
        }

        if ($modulo === 'Horarios') {
            $medico = $texto('medico');
            if ($medico === '') {
                $medico = $unir($texto('nombres'), $texto('apellidos'));
            }
            $partes = [];
            if ($medico !== '') {
                $partes[] = 'Médico: ' . $medico;
            }
            if ($texto('especialidad') !== '') {
                $partes[] = 'Especialidad: ' . $texto('especialidad');
            }

            $dia = $texto('dia_semana');
            $ini = $texto('hora_inicio');
            $fin = $texto('hora_fin');
            if ($ini !== '') { $ini = substr($ini, 0, 5); }
            if ($fin !== '') { $fin = substr($fin, 0, 5); }
            if ($dia !== '' || ($ini !== '' && $fin !== '')) {
                $partes[] = trim($dia . ($ini !== '' && $fin !== '' ? ' ' . $ini . '-' . $fin : ''));
            }
            if ($texto('duracion_cita') !== '') {
                $partes[] = $texto('duracion_cita') . ' min';
            }
            if ($texto('cantidad_fichas') !== '') {
                $partes[] = $texto('cantidad_fichas') . ' fichas';
            }
            if ($texto('fecha_fin') !== '') {
                $partes[] = 'Hasta ' . $texto('fecha_fin');
            }
            return $partes ? 'Horario: ' . implode(' · ', $partes) : 'Horario registrado';
        }

        return '';
    }

    /** Valida una fecha Y-m-d real; devuelve null si está vacía o es inválida. */
    private static function normalizarFecha($fecha) {
        if ($fecha === '') {
            return null;
        }
        $dt = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$dt || $dt->format('Y-m-d') !== $fecha) {
            return null;
        }
        return $fecha;
    }
}
