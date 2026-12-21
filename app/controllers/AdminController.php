<?php
require_once __DIR__ . '/../helpers/Permisos.php';
require_once __DIR__ . '/../services/ConfiguracionService.php';
require_once __DIR__ . '/../services/DashboardService.php';
require_once __DIR__ . '/../services/HorarioService.php';
require_once __DIR__ . '/../services/BitacoraAccesoService.php';
require_once __DIR__ . '/../services/BitacoraAccionesService.php';
require_once __DIR__ . '/../helpers/ReportePdf.php';

class AdminController {
    private $configService;

    public function __construct() {
        $this->configService = new ConfiguracionService();
    }

    public function dashboard() {
        Permisos::exigir('dashboard');

        // Colores de la cuenta actual (o los del sistema si no personalizó).
        $colores = $this->configService->getColoresPersonalizados();

        // Totales para los widgets (personas reales activas, no cuentas sueltas):
        // se calculan en DashboardService componiendo los modelos de cada tabla.
        $dashboard = new DashboardService();
        $totales   = $dashboard->totales();
        $medicos   = $dashboard->medicosActivos();

        // --- Calendario de atención: filtros por especialidad y por médico ---
        require_once __DIR__ . '/../models/Especialidad.php';
        require_once __DIR__ . '/../models/Horario.php';

        $espFiltro = ctype_digit($_GET['esp'] ?? '') ? (int)$_GET['esp'] : 0;
        $medFiltro = ctype_digit($_GET['medico'] ?? '') ? (int)$_GET['medico'] : 0;

        // Todas las especialidades activas (no solo las que ya tienen horario).
        $especialidades = (new Especialidad())->listarActivas();

        // Si el filtro no corresponde a una especialidad activa, se ignora.
        if ($espFiltro && !in_array($espFiltro, array_map('intval', array_column($especialidades, 'id_especialidad')), true)) {
            $espFiltro = 0;
        }
        if ($medFiltro && !in_array($medFiltro, array_map('intval', array_column($medicos, 'id_medico')), true)) {
            $medFiltro = 0;
        }

        $horariosCal = (new HorarioService())->listar([
            'estado'       => 'Activo',
            'vigente'      => true,      // los vencidos ya no se atienden
            'medicoActivo' => true,      // un médico desactivado no se atiende
            'especialidad' => $espFiltro,
            'medico'       => $medFiltro,
        ]);
        $calendario = Horario::armarCalendario($horariosCal);

        $filtrosCal = ['esp' => $espFiltro, 'medico' => $medFiltro];
        $hayFiltrosCal = ($espFiltro > 0 || $medFiltro > 0);

        require_once __DIR__ . '/../views/admin/dashboard.php';
    }

    /** Configuración personal de cualquier usuario autenticado. */
    public function configuraciones() {
        Permisos::exigirSesion();

        $idCuenta      = (int)$_SESSION['user_id'];
        $mensaje       = null;
        $mensajeError  = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                if (isset($_POST['restablecer'])) {
                    $this->configService->restablecerColoresUsuario($idCuenta);
                    $mensaje = 'Se restauraron los colores del sistema para tu cuenta.';
                } else {
                    $guardado = $this->guardarPaletaDesdePost('personal');
                    if ($guardado !== null) {
                        $mensaje = $guardado;
                    }
                }
            } catch (Throwable $e) {
                error_log('Configuración personal: ' . $e->getMessage());
                $mensajeError = 'No se pudieron guardar tus colores. Detalle: ' . $e->getMessage();
            }
        }

        $colores        = $this->configService->getColoresPersonalizados($idCuenta);
        $coloresSistema = $this->configService->obtenerColoresSistema();
        $tienePersonal  = $this->configService->tieneColoresUsuario($idCuenta);
        $ambito         = 'personal';
        $accion         = 'index.php?route=configuraciones';
        $esAdmin        = Permisos::esAdministrador();

        require_once __DIR__ . '/../views/admin/configuraciones.php';
    }

    /** Configuración general del sistema (solo administrador). */
    public function configuracionesSistema() {
        Permisos::exigirAdministrador();

        $mensaje      = null;
        $mensajeError = null;

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $guardado = $this->guardarPaletaDesdePost('sistema');
                if ($guardado !== null) {
                    $mensaje = $guardado;
                }
            } catch (Throwable $e) {
                error_log('Configuración del sistema: ' . $e->getMessage());
                $mensajeError = 'No se pudieron guardar los colores del sistema. Detalle: ' . $e->getMessage();
            }
        }

        $colores        = $this->configService->obtenerColoresSistema();
        $coloresSistema = $colores;
        $tienePersonal  = false;
        $ambito         = 'sistema';
        $accion         = 'index.php?route=configuraciones_sistema';
        $esAdmin        = true;

        require_once __DIR__ . '/../views/admin/configuraciones.php';
    }

    /** Aplica una paleta rápida o los colores enviados por el formulario. */
    private function guardarPaletaDesdePost($ambito) {
        $entrada = null;
        $nombre  = null;

        if (isset($_POST['preset'])) {
            $presets = ConfiguracionService::presets();
            $tipo    = (string)$_POST['preset'];
            if (!isset($presets[$tipo])) {
                throw new InvalidArgumentException('La plantilla seleccionada no existe.');
            }
            $entrada = $presets[$tipo];
            $nombre  = $presets[$tipo]['nombre'];
        } elseif (isset($_POST['primary'])) {
            $entrada = $_POST;
        }

        if ($entrada === null) {
            return null;
        }

        if ($ambito === 'sistema') {
            $this->configService->guardarColoresSistema($entrada, 'Colores del sistema');
        } else {
            $this->configService->guardarColoresUsuario(
                (int)($_SESSION['user_id'] ?? 0),
                $entrada
            );
        }

        return $nombre !== null
            ? 'Plantilla «' . $nombre . '» aplicada correctamente.'
            : 'Colores guardados correctamente.';
    }

    /** Configuración > Bitácora de acceso (solo administrador). */
    public function bitacoraAcceso() {
        Permisos::exigirAdministrador();
        require_once __DIR__ . '/../helpers/Paginador.php';

        $desde = trim((string)($_GET['desde'] ?? ''));
        $hasta = trim((string)($_GET['hasta'] ?? ''));
        $error = null;
        $errorRegistro = $_SESSION['bitacora_ultimo_error'] ?? null;
        unset($_SESSION['bitacora_ultimo_error']);
        $bitacora = [];

        try {
            $resultado = (new BitacoraAccesoService())->obtenerListado($desde, $hasta);
            $bitacora  = $resultado['registros'];
            $desde     = $resultado['desde'];
            $hasta     = $resultado['hasta'];
            $error     = $resultado['error'];
        } catch (Throwable $e) {
            error_log('Bitácora de acceso: ' . $e->getMessage());
            $error = 'No se pudo consultar la bitácora de acceso. '
                . 'Detalle: ' . trim($e->getMessage());
        }

        $pag       = Paginador::cortar($bitacora);
        $colores   = $this->configService->getColoresPersonalizados();
        $seccion   = 'bitacora';
        $hayFiltro = ($desde !== '' || $hasta !== '');

        require_once __DIR__ . '/../views/admin/bitacora_acceso.php';
    }

    /** Configuración > Bitácora de acciones (solo administrador). */
    public function bitacoraAcciones() {
        Permisos::exigirAdministrador();
        require_once __DIR__ . '/../helpers/Paginador.php';

        $desde = trim((string)($_GET['desde'] ?? ''));
        $hasta = trim((string)($_GET['hasta'] ?? ''));
        $modulo = trim((string)($_GET['modulo'] ?? ''));
        $error = null;
        $errorRegistro = $_SESSION['bitacora_acciones_ultimo_error'] ?? null;
        unset($_SESSION['bitacora_acciones_ultimo_error']);
        $bitacora = [];

        try {
            $resultado = (new BitacoraAccionesService())->obtenerListado($desde, $hasta, $modulo);
            $bitacora  = $resultado['registros'];
            $desde     = $resultado['desde'];
            $hasta     = $resultado['hasta'];
            $modulo    = $resultado['modulo'];
            $error     = $resultado['error'];
        } catch (Throwable $e) {
            error_log('Bitácora de acciones: ' . $e->getMessage());
            $error = 'No se pudo consultar la bitácora de acciones. '
                . 'Detalle: ' . trim($e->getMessage());
        }

        $pag       = Paginador::cortar($bitacora);
        $colores   = $this->configService->getColoresPersonalizados();
        $seccion   = 'bitacora';
        $hayFiltro = ($desde !== '' || $hasta !== '' || $modulo !== '');
        $modulosDisponibles = BitacoraAccionesService::modulos();

        require_once __DIR__ . '/../views/admin/bitacora_acciones.php';
    }

    /** Descarga en PDF exactamente los registros filtrados de la bitácora de acciones. */
    public function bitacoraAccionesPdf() {
        Permisos::exigirAdministrador();

        $desde  = trim((string)($_GET['desde'] ?? ''));
        $hasta  = trim((string)($_GET['hasta'] ?? ''));
        $modulo = trim((string)($_GET['modulo'] ?? ''));

        $resultado = (new BitacoraAccionesService())->obtenerListado($desde, $hasta, $modulo);
        $registros = $resultado['registros'];
        $desde     = $resultado['desde'];
        $hasta     = $resultado['hasta'];
        $modulo    = $resultado['modulo'];
        $error     = $resultado['error'];

        $filas = [];
        foreach ($registros as $i => $registro) {
            $p = BitacoraAccionesService::presentar($registro);
            $textoRegistro = $p['descripcion'];
            if ($p['referencia'] !== '') {
                $textoRegistro .= ' [' . $p['referencia'] . ']';
            }
            $quien = $p['quien'];
            if ($p['quien_detalle'] !== '') {
                $quien .= ' - ' . $p['quien_detalle'];
            }
            $filas[] = [
                (string)($i + 1),
                $p['fecha_hora'],
                $p['modulo'],
                $p['accion'],
                $textoRegistro,
                $quien,
                $p['rol'],
            ];
        }

        $filtrosPdf = [];
        if ($desde !== '') {
            $filtrosPdf[] = 'Desde: ' . date('d/m/Y', strtotime($desde));
        }
        if ($hasta !== '') {
            $filtrosPdf[] = 'Hasta: ' . date('d/m/Y', strtotime($hasta));
        }
        if ($modulo !== '') {
            $filtrosPdf[] = 'Módulo: ' . $modulo;
        }
        $subtitulo = 'Altas de personal, especialidades y horarios · '
            . ($filtrosPdf ? implode(' · ', $filtrosPdf) : 'Sin filtros')
            . ' · Total: ' . count($registros)
            . ' · Generado: ' . date('d/m/Y H:i');
        if ($error !== null) {
            $subtitulo .= ' · Filtro no aplicado: ' . $error;
        }

        $pdf = ReportePdf::tabla(
            'Bitácora de acciones',
            $subtitulo,
            ['#', 'Fecha y hora', 'Módulo', 'Acción', 'Registro', 'Quién registró', 'Rol'],
            $filas,
            [30, 82, 75, 58, 275, 190, 75.89]
        );

        $nombreArchivo = 'bitacora_acciones_' . date('Ymd_His') . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
        header('Content-Length: ' . strlen($pdf));
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo $pdf;
        exit;
    }
}
