<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/BitacoraAcceso.php';
require_once __DIR__ . '/../models/CuentaUsuario.php';
require_once __DIR__ . '/../models/Persona.php';
require_once __DIR__ . '/../models/Rol.php';

/**
 * Bitácora de acceso: registra cada inicio de sesión con la identidad
 * del usuario y los atributos del equipo desde el que accede, y provee
 * el listado filtrable por rango de fechas para Configuración.
 */
class BitacoraAccesoService {
    private $bitacoraModel;
    private $cuentaModel;
    private $personaModel;
    private $rolModel;

    public function __construct() {
        $this->bitacoraModel = new BitacoraAcceso();
        $this->cuentaModel   = new CuentaUsuario();
        $this->personaModel  = new Persona();
        $this->rolModel      = new Rol();
    }

    /**
     * Registra un acceso. Nunca interrumpe el login si la tabla aún no
     * fue creada: el error queda en el log del servidor.
     *
     * @param int    $idCuenta    cuenta que inició o cerró sesión
     * @param array  $datosLogin  datos devueltos por el autenticador
     * @param string $tipoEvento  'login' para ingreso, 'logout' para cierre
     */
    public function registrarAcceso($idCuenta, array $datosLogin = [], $tipoEvento = 'login') {
        try {
            $tipoEvento = strtolower(trim((string)$tipoEvento));
            if (!in_array($tipoEvento, ['login', 'logout'], true)) {
                $tipoEvento = 'login';
            }
            $idCuenta = (int)$idCuenta;
            $cuenta   = null;
            $persona  = null;
            $rol      = null;
            try {
                $cuenta  = $idCuenta > 0 ? $this->cuentaModel->obtenerPorId($idCuenta) : null;
                $persona = $cuenta ? $this->personaModel->obtenerPorId($cuenta['id_persona']) : null;
                $rol     = ($cuenta && !empty($cuenta['id_rol']))
                    ? $this->rolModel->obtenerPorId($cuenta['id_rol'])
                    : null;
            } catch (Throwable $e) {
                // Los datos del login alcanzan para registrar el acceso
                // aunque falle la consulta de enriquecimiento.
                error_log('Bitácora de acceso: datos extra no disponibles: ' . $e->getMessage());
            }

            $nombreCompleto = trim(
                (string)($persona['nombres'] ?? '') . ' ' . (string)($persona['apellidos'] ?? '')
            );
            $equipo = self::detectarEquipo();

            $datos = [
                'id_cuenta_usuario' => $cuenta ? (int)$cuenta['id_cuenta_usuario'] : null,
                'tipo_evento'       => $tipoEvento,
                'usuario'           => (string)($cuenta['nombre_usuario']
                                            ?? $datosLogin['nombre']
                                            ?? 'Desconocido'),
                'nombre_completo'   => $nombreCompleto !== '' ? $nombreCompleto : null,
                'rol'               => $rol['nombre'] ?? ($datosLogin['rol'] ?? null),
                'correo'            => $persona['correo'] ?? ($datosLogin['correo'] ?? null),
                'ci'                => $persona['ci'] ?? ($datosLogin['ci'] ?? null),
                'fecha_acceso'      => date('Y-m-d H:i:s'),
                'ip'                => $equipo['ip'],
                'tipo_dispositivo'  => $equipo['tipo_dispositivo'],
                'sistema_operativo' => $equipo['sistema_operativo'],
                'navegador'         => $equipo['navegador'],
                'user_agent'        => $equipo['user_agent'],
            ];

            try {
                $id = $this->bitacoraModel->registrar($datos);
            } catch (Throwable $e) {
                // Cualquier fallo del INSERT (tabla faltante, columnas
                // heredadas, tipos, restricciones) se intenta reparar una vez.
                $this->bitacoraModel->asegurarEsquema();
                $id = $this->bitacoraModel->registrar($datos);
            }

            if (session_status() === PHP_SESSION_ACTIVE) {
                unset($_SESSION['bitacora_ultimo_error']);
            }
            return $id;
        } catch (Throwable $e) {
            $mensaje = 'Bitácora de acceso: no se pudo registrar el acceso: ' . $e->getMessage();
            error_log($mensaje);
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['bitacora_ultimo_error'] = $e->getMessage();
            }
            return false;
        }
    }

    /**
     * Devuelve el listado para la vista de Configuración con sus filtros
     * normalizados. Fechas inválidas o un rango invertido se informan en
     * `error` y no se aplican al SQL.
     *
     * @return array{registros: array, desde: string, hasta: string, error: ?string}
     */
    public function obtenerListado($desde = '', $hasta = '') {
        $desdeOriginal = trim((string)$desde);
        $hastaOriginal = trim((string)$hasta);
        $error         = null;

        $fechaDesde = self::normalizarFecha($desdeOriginal);
        $fechaHasta = self::normalizarFecha($hastaOriginal);

        if ($desdeOriginal !== '' && $fechaDesde === null) {
            $error = 'La fecha "desde" no es válida.';
        } elseif ($hastaOriginal !== '' && $fechaHasta === null) {
            $error = 'La fecha "hasta" no es válida.';
        } elseif ($fechaDesde !== null && $fechaHasta !== null && $fechaDesde > $fechaHasta) {
            $error = 'La fecha "desde" no puede ser posterior a la fecha "hasta".';
        }

        $filtros = [];
        if ($error === null) {
            if ($fechaDesde !== null) {
                $filtros['fecha_desde'] = $fechaDesde;
            }
            if ($fechaHasta !== null) {
                $filtros['fecha_hasta'] = $fechaHasta;
            }
        }

        if ($error === null) {
            try {
                $registros = $this->bitacoraModel->listar($filtros);
            } catch (Throwable $e) {
                // Cualquier fallo de la consulta se intenta reparar una vez.
                $this->bitacoraModel->asegurarEsquema();
                $registros = $this->bitacoraModel->listar($filtros);
            }
        } else {
            $registros = $this->bitacoraModel->listar([]);
        }

        return [
            'registros' => $registros,
            'desde'     => $error === null ? $desdeOriginal : '',
            'hasta'     => $error === null ? $hastaOriginal : '',
            'error'     => $error,
        ];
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

    /**
     * Extrae los atributos del equipo desde la petición actual (o desde
     * los valores recibidos, útil para pruebas).
     *
     * @return array{ip: string, tipo_dispositivo: string, sistema_operativo: string, navegador: string, user_agent: ?string}
     */
    public static function detectarEquipo($userAgent = null, $ip = null) {
        if ($userAgent === null) {
            $userAgent = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        }
        if ($ip === null) {
            $ip = self::obtenerIp();
        }
        $attrs = self::analizarUserAgent((string)$userAgent);

        return [
            'ip'                => $ip,
            'tipo_dispositivo'  => $attrs['tipo_dispositivo'],
            'sistema_operativo' => $attrs['sistema_operativo'],
            'navegador'         => $attrs['navegador'],
            'user_agent'        => $userAgent !== '' ? mb_substr($userAgent, 0, 2000) : null,
        ];
    }

    /** IP del cliente; en Render llega en X-Forwarded-For / CF-Connecting-IP. */
    public static function obtenerIp() {
        $candidatas = [];
        foreach (['HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP'] as $clave) {
            if (!empty($_SERVER[$clave])) {
                $candidatas[] = (string)$_SERVER[$clave];
            }
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            foreach (explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']) as $parte) {
                $candidatas[] = trim($parte);
            }
        }
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $candidatas[] = (string)$_SERVER['REMOTE_ADDR'];
        }

        foreach ($candidatas as $ip) {
            $ip = trim($ip);
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return $ip;
            }
        }
        return 'Desconocida';
    }

    /**
     * Clasifica el User-Agent en dispositivo, sistema operativo y navegador.
     * Atributos derivados de la cadena que envía el equipo al navegador.
     */
    public static function analizarUserAgent($ua) {
        $ua = trim((string)$ua);

        if ($ua === '') {
            return [
                'tipo_dispositivo'  => 'Desconocido',
                'sistema_operativo' => 'Desconocido',
                'navegador'         => 'Desconocido',
            ];
        }

        // Tipo de dispositivo
        if (preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua)
            || (stripos($ua, 'Android') !== false && stripos($ua, 'Mobile') === false)) {
            $dispositivo = 'Tablet';
        } elseif (preg_match('/Mobile|iPhone|iPod|Android|Windows Phone|BlackBerry|Opera Mini/i', $ua)) {
            $dispositivo = 'Móvil';
        } else {
            $dispositivo = 'Computadora';
        }

        // Sistema operativo
        $version = function ($valor) {
            $partes = explode('.', str_replace('_', '.', (string)$valor));
            return $partes[0] !== '' ? $partes[0] : '';
        };

        if (preg_match('/Windows NT 10\.0/i', $ua)) {
            $so = 'Windows 10/11';
        } elseif (preg_match('/Windows NT 6\.3/i', $ua)) {
            $so = 'Windows 8.1';
        } elseif (preg_match('/Windows NT 6\.2/i', $ua)) {
            $so = 'Windows 8';
        } elseif (preg_match('/Windows NT 6\.1/i', $ua)) {
            $so = 'Windows 7';
        } elseif (preg_match('/Windows Phone(?: OS)?\s*([\d.]+)?/i', $ua, $m)) {
            $so = 'Windows Phone' . (!empty($m[1]) ? ' ' . $version($m[1]) : '');
        } elseif (preg_match('/Android\s+([\d.]+)/i', $ua, $m)) {
            $so = 'Android ' . $version($m[1]);
        } elseif (preg_match('/(?:iPhone OS|CPU OS|iPad[^;]*OS)\s+([\d_]+)/i', $ua, $m)) {
            $so = 'iOS ' . $version($m[1]);
        } elseif (preg_match('/Mac OS X\s+([\d_]+)/i', $ua, $m)) {
            $so = 'macOS ' . $version($m[1]);
        } elseif (preg_match('/CrOS/i', $ua)) {
            $so = 'Chrome OS';
        } elseif (preg_match('/Linux/i', $ua)) {
            $so = 'Linux';
        } else {
            $so = 'Otro';
        }

        // Navegador (Edge y Opera antes que Chrome por compartir token)
        if (preg_match('/Edg(?:e|A|iOS)?\/([\d.]+)/i', $ua, $m)) {
            $nav = 'Microsoft Edge ' . $version($m[1]);
        } elseif (preg_match('/OPR\/([\d.]+)/i', $ua, $m)) {
            $nav = 'Opera ' . $version($m[1]);
        } elseif (preg_match('/SamsungBrowser\/([\d.]+)/i', $ua, $m)) {
            $nav = 'Samsung Internet ' . $version($m[1]);
        } elseif (preg_match('/Firefox\/([\d.]+)/i', $ua, $m) || preg_match('/FxiOS\/([\d.]+)/i', $ua, $m)) {
            $nav = 'Mozilla Firefox ' . $version($m[1]);
        } elseif (preg_match('/Chrome\/([\d.]+)/i', $ua, $m) || preg_match('/CriOS\/([\d.]+)/i', $ua, $m)) {
            $nav = 'Google Chrome ' . $version($m[1]);
        } elseif (preg_match('/Version\/([\d.]+).*Safari\//i', $ua, $m)) {
            $nav = 'Safari ' . $version($m[1]);
        } elseif (preg_match('/MSIE\s+([\d.]+)/i', $ua, $m) || stripos($ua, 'Trident/') !== false) {
            $nav = 'Internet Explorer';
        } else {
            $nav = 'Otro';
        }

        return [
            'tipo_dispositivo'  => $dispositivo,
            'sistema_operativo' => $so,
            'navegador'         => trim($nav),
        ];
    }
}
