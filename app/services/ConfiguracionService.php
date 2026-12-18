<?php
require_once __DIR__ . '/../../config/Database.php';
require_once __DIR__ . '/../models/Configuracion.php';
require_once __DIR__ . '/../models/ConfiguracionUsuario.php';

/**
 * Configuración de apariencia.
 *
 * - La configuración del sistema (`configuracion_sistema`) es la base global.
 * - Cada cuenta puede guardar sus propios colores en `configuracion_usuario`.
 * - Si la cuenta no personalizó, se usan los colores del sistema.
 */
class ConfiguracionService {
    private const COLORES_POR_DEFECTO = [
        'primary'     => '#0D9488',
        'sidebar_bg'  => '#0F172A',
        'tertiary'    => '#6366F1',
        'neutral'     => '#64748B',
        'bg_main'     => '#F8FAFC',
        'card_stat_1' => '#0D9488',
        'card_stat_2' => '#10B981',
        'card_stat_3' => '#6366F1',
        'card_stat_4' => '#F59E0B',
        'card_stat_5' => '#64748B',
        'card_stat_6' => '#0284C7',
    ];

    private const PRESETS = [
        'saludcore' => [
            'nombre'      => 'SaludCore',
            'primary'     => '#0D9488',
            'sidebar_bg'  => '#0F172A',
            'tertiary'    => '#6366F1',
            'neutral'     => '#64748B',
            'bg_main'     => '#F8FAFC',
            'card_stat_1' => '#0D9488',
            'card_stat_2' => '#10B981',
            'card_stat_3' => '#6366F1',
            'card_stat_4' => '#F59E0B',
            'card_stat_5' => '#64748B',
            'card_stat_6' => '#0284C7',
        ],
        'azul' => [
            'nombre'      => 'Azul Médico',
            'primary'     => '#1565C0',
            'sidebar_bg'  => '#1E293B',
            'tertiary'    => '#3B82F6',
            'neutral'     => '#6B7280',
            'bg_main'     => '#F1F5F9',
            'card_stat_1' => '#1565C0',
            'card_stat_2' => '#16A34A',
            'card_stat_3' => '#EA580C',
            'card_stat_4' => '#CA8A04',
            'card_stat_5' => '#475569',
            'card_stat_6' => '#0891B2',
        ],
        'dark' => [
            'nombre'      => 'Dark Clinic',
            'primary'     => '#14B8A6',
            'sidebar_bg'  => '#020617',
            'tertiary'    => '#818CF8',
            'neutral'     => '#94A3B8',
            'bg_main'     => '#0B0F17',
            'card_stat_1' => '#0F766E',
            'card_stat_2' => '#047857',
            'card_stat_3' => '#4338CA',
            'card_stat_4' => '#B45309',
            'card_stat_5' => '#334155',
            'card_stat_6' => '#0369A1',
        ],
    ];

    private $sistemaModel;
    private $usuarioModel;

    public function __construct() {
        $this->sistemaModel = new Configuracion();
        $this->usuarioModel = new ConfiguracionUsuario();
    }

    /** Catálogo de paletas rápidas. */
    public static function presets() {
        return self::PRESETS;
    }

    /** Colores base definidos por el administrador para todo el sistema. */
    public function obtenerColoresSistema() {
        return $this->normalizarColores($this->sistemaModel->getColoresPersonalizados());
    }

    /**
     * Colores de una cuenta. Si no tiene preferencias propias, hereda los
     * colores del sistema. Sin argumento usa la sesión actual.
     */
    public function getColoresPersonalizados($idCuenta = null) {
        if ($idCuenta === null) {
            $idCuenta = (int)($_SESSION['user_id'] ?? 0);
        }
        $idCuenta = (int)$idCuenta;
        $sistema  = $this->obtenerColoresSistema();

        if ($idCuenta <= 0) {
            return $sistema;
        }

        try {
            $fila = $this->conEsquema(function () use ($idCuenta) {
                return $this->usuarioModel->obtenerPorCuenta($idCuenta);
            });
            $colores = $this->decodificar($fila['colores'] ?? null);
            if ($colores !== null) {
                return $this->normalizarColores($colores, $sistema);
            }
        } catch (Throwable $e) {
            // La apariencia personal nunca debe romper el resto del sistema.
            error_log('Configuración personal: ' . $e->getMessage());
        }

        return $sistema;
    }

    /** ¿La cuenta ya guardó una apariencia propia? */
    public function tieneColoresUsuario($idCuenta) {
        $idCuenta = (int)$idCuenta;
        if ($idCuenta <= 0) {
            return false;
        }
        try {
            $fila = $this->conEsquema(function () use ($idCuenta) {
                return $this->usuarioModel->obtenerPorCuenta($idCuenta);
            });
            return $fila !== null && $this->decodificar($fila['colores'] ?? null) !== null;
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Guarda la apariencia personal de una cuenta. */
    public function guardarColoresUsuario($idCuenta, array $entrada) {
        $idCuenta = (int)$idCuenta;
        if ($idCuenta <= 0) {
            throw new InvalidArgumentException('La cuenta no es válida.');
        }

        $base = $this->getColoresPersonalizados($idCuenta);
        $colores = $this->normalizarColores($entrada, $base);

        $this->conEsquema(function () use ($idCuenta, $colores) {
            return $this->usuarioModel->guardar($idCuenta, json_encode($colores));
        });

        return $colores;
    }

    /** Guarda la apariencia base del sistema (solo administrador). */
    public function guardarColoresSistema(array $entrada, $descripcion = '') {
        $base    = $this->obtenerColoresSistema();
        $colores = $this->normalizarColores($entrada, $base);

        $this->sistemaModel->setValor(
            'colores_personalizados',
            json_encode($colores),
            $descripcion
        );

        return $colores;
    }

    /** Elimina la apariencia personal para volver a la del sistema. */
    public function restablecerColoresUsuario($idCuenta) {
        $idCuenta = (int)$idCuenta;
        if ($idCuenta <= 0) {
            return false;
        }
        $this->conEsquema(function () use ($idCuenta) {
            return $this->usuarioModel->eliminarPorCuenta($idCuenta);
        });
        return true;
    }

    /**
     * Completa y valida una paleta. Solo acepta colores hexadecimales para
     * que no puedan inyectarse reglas CSS desde el formulario.
     */
    public function normalizarColores(array $entrada, array $base = []) {
        $base = array_merge(self::COLORES_POR_DEFECTO, $base);

        // Campos que no aparecen en el formulario heredan su color relacionado.
        if (!array_key_exists('card_stat_1', $entrada) && isset($entrada['primary'])) {
            $entrada['card_stat_1'] = $entrada['primary'];
        }
        if (!array_key_exists('card_stat_3', $entrada) && isset($entrada['tertiary'])) {
            $entrada['card_stat_3'] = $entrada['tertiary'];
        }
        if (!array_key_exists('card_stat_5', $entrada) && isset($entrada['neutral'])) {
            $entrada['card_stat_5'] = $entrada['neutral'];
        }

        $colores = [];
        foreach (array_keys(self::COLORES_POR_DEFECTO) as $clave) {
            $valor = null;
            if (isset($entrada[$clave]) && trim((string)$entrada[$clave]) !== '') {
                $valor = self::normalizarHex($entrada[$clave]);
                if ($valor === null) {
                    throw new InvalidArgumentException(
                        'El color de «' . $clave . '» no es válido. Usa formato #RGB o #RRGGBB.'
                    );
                }
            }
            $colores[$clave] = $valor ?? ($base[$clave] ?? self::COLORES_POR_DEFECTO[$clave]);
        }
        return $colores;
    }

    /** Acepta #RGB o #RRGGBB; devuelve #RRGGBB en mayúsculas o null. */
    private static function normalizarHex($valor) {
        $valor = trim((string)$valor);
        if (!preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $valor)) {
            return null;
        }
        if (strlen($valor) === 4) {
            $valor = '#' . $valor[1] . $valor[1]
                           . $valor[2] . $valor[2]
                           . $valor[3] . $valor[3];
        }
        return strtoupper($valor);
    }

    private function decodificar($json) {
        if (!is_string($json) || trim($json) === '') {
            return null;
        }
        $datos = json_decode($json, true);
        return is_array($datos) ? $datos : null;
    }

    /** Repara la tabla personal una vez si falta o viene de otra versión. */
    private function conEsquema(callable $fn) {
        try {
            return $fn();
        } catch (Throwable $e) {
            $codigo = (string)$e->getCode();
            $esquema = in_array($codigo, ['42P01', '42703'], true)
                || stripos($e->getMessage(), 'configuracion_usuario') !== false;
            if (!$esquema) {
                throw $e;
            }
            $this->usuarioModel->asegurarEsquema();
            return $fn();
        }
    }
}
