<?php
require_once __DIR__ . '/../../services/BitacoraAccionesService.php';

// Espera: $pag, $desde, $hasta, $modulo, $modulosDisponibles, $error, $errorRegistro, $hayFiltro, $colores
$attr = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$registros = $pag['items'] ?? [];
$hayFiltro = $hayFiltro ?? ($desde !== '' || $hasta !== '' || $modulo !== '');
$modulosDisponibles = $modulosDisponibles ?? BitacoraAccionesService::modulos();

$paramsPdf = ['route' => 'bitacora_acciones_pdf'];
if ($desde !== '')  { $paramsPdf['desde'] = $desde; }
if ($hasta !== '')  { $paramsPdf['hasta'] = $hasta; }
if ($modulo !== '') { $paramsPdf['modulo'] = $modulo; }
$urlPdf = 'index.php?' . http_build_query($paramsPdf);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bitácora de acciones - Configuración - Clínica Vida Salud</title>
    <link rel="stylesheet" href="css/admin.css?v=20261217-1">
    <style>
        :root {
            --primary: <?= $attr($colores['primary'] ?? '#0D9488') ?>;
            --sidebar-bg: <?= $attr($colores['sidebar_bg'] ?? '#0F172A') ?>;
            --neutral: <?= $attr($colores['neutral'] ?? '#64748B') ?>;
            --bg-main: <?= $attr($colores['bg_main'] ?? '#F8FAFC') ?>;
        }
        .sidebar { background-color: var(--sidebar-bg) !important; }

        .config-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 20px;
        }
        .config-tab {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 10px 16px;
            border: 1px solid #CBD5E1;
            border-radius: 6px;
            background: #fff;
            color: #334155;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: all .2s;
        }
        .config-tab:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        .config-tab.active {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }

        .bitacora-filtros {
            display: flex;
            flex-wrap: wrap;
            gap: 14px;
            align-items: flex-end;
            padding-bottom: 20px;
            margin-bottom: 20px;
            border-bottom: 1px solid #E2E8F0;
        }
        .bitacora-campo {
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .bitacora-campo label {
            font-size: 13px;
            font-weight: 700;
            color: #334155;
        }
        .bitacora-campo input[type="date"],
        .bitacora-campo select {
            padding: 8px 11px;
            border: 1px solid #CBD5E1;
            border-radius: 5px;
            font-size: 14px;
            font-family: inherit;
            outline: none;
            background: #fff;
        }
        .bitacora-campo input[type="date"]:focus,
        .bitacora-campo select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(13, 148, 136, .15);
        }
        .bitacora-acciones {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .bitacora-descripcion {
            color: #64748B;
            font-size: 13px;
            margin-bottom: 18px;
        }
        .badge-rol {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 12px;
            background: #E2E8F0;
            color: #334155;
            font-size: 12px;
            font-weight: 600;
            white-space: nowrap;
        }
        .badge-modulo {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }
        .badge-modulo-personal {
            background: #DBEAFE;
            color: #1E40AF;
        }
        .badge-modulo-especialidades {
            background: #EDE9FE;
            color: #5B21B6;
        }
        .badge-modulo-horarios {
            background: #DCFCE7;
            color: #166534;
        }
        .badge-accion {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 12px;
            background: #CCFBF1;
            color: #115E59;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }
        .bitacora-usuario {
            line-height: 1.45;
        }
        .bitacora-registro {
            line-height: 1.45;
        }
        @media (max-width: 720px) {
            .bitacora-filtros { align-items: stretch; }
            .bitacora-acciones { width: 100%; }
        }
    </style>
</head>
<body>
<div class="admin-wrapper">

    <?php $activo = 'bitacora_acciones'; require __DIR__ . '/../layouts/admin_sidebar.php'; ?>

    <main class="main-content">
        <header class="top-nav">
            <div class="top-title">Sistema de Gestión de Citas Médicas</div>
            <?php require __DIR__ . '/../layouts/user_menu.php'; ?>
        </header>

        <div class="content-body">
            <h1 class="page-title">Configuración</h1>

            <nav class="config-tabs" aria-label="Secciones de configuración">
                <a href="index.php?route=configuraciones" class="config-tab">🎨 Mi configuración</a>
                <a href="index.php?route=configuraciones_sistema" class="config-tab">⚙️ Configuración del sistema</a>
                <a href="index.php?route=bitacora_acceso" class="config-tab">📋 Bitácora de acceso</a>
                <a href="index.php?route=bitacora_acciones" class="config-tab active" aria-current="page">📝 Bitácora de acciones</a>
            </nav>

            <?php if (!empty($errorRegistro)): ?>
                <div class="alert-box alert-err">
                    La última acción no se pudo registrar en la bitácora.
                    Detalle: <?= $attr($errorRegistro) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert-box alert-err"><?= $attr($error) ?></div>
            <?php endif; ?>

            <div class="panel-box">
                <div class="panel-header">
                    <h4>Bitácora de acciones (<?= (int)($pag['total'] ?? 0) ?>)</h4>
                </div>
                <div class="panel-body">
                    <p class="bitacora-descripcion">
                        Registro de altas de personal (médicos y recepcionistas), especialidades y horarios,
                        con la fecha y hora, el usuario que realizó el registro y los atributos del registro.
                    </p>

                    <form method="GET" action="index.php" class="bitacora-filtros">
                        <input type="hidden" name="route" value="bitacora_acciones">

                        <div class="bitacora-campo">
                            <label for="filtro-desde">Desde</label>
                            <input type="date" id="filtro-desde" name="desde" value="<?= $attr($desde) ?>">
                        </div>

                        <div class="bitacora-campo">
                            <label for="filtro-hasta">Hasta</label>
                            <input type="date" id="filtro-hasta" name="hasta" value="<?= $attr($hasta) ?>">
                        </div>

                        <div class="bitacora-campo">
                            <label for="filtro-modulo">Módulo</label>
                            <select id="filtro-modulo" name="modulo">
                                <option value="">Todos</option>
                                <?php foreach ($modulosDisponibles as $mod): ?>
                                    <option value="<?= $attr($mod) ?>"<?= $modulo === $mod ? ' selected' : '' ?>><?= $attr($mod) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="bitacora-acciones">
                            <button type="submit" class="btn btn-main">🔎 Buscar</button>
                            <?php if ($hayFiltro): ?>
                                <a href="index.php?route=bitacora_acciones" class="btn btn-sec">Limpiar</a>
                            <?php endif; ?>
                            <a href="<?= $attr($urlPdf) ?>" class="btn btn-danger" title="Descargar PDF con los registros filtrados">⬇ Descargar PDF</a>
                        </div>
                    </form>

                    <?php if (empty($registros)): ?>
                        <p class="placeholder-text">
                            <?= $hayFiltro
                                ? 'No hay acciones registradas con los filtros seleccionados.'
                                : 'Aún no hay acciones registradas.' ?>
                        </p>
                    <?php else: ?>
                        <div class="tabla-wrap">
                        <table class="tabla">
                            <thead>
                                <tr>
                                    <th style="width:46px">#</th>
                                    <th style="width:125px">Fecha y hora</th>
                                    <th style="width:130px">Módulo</th>
                                    <th style="width:100px">Acción</th>
                                    <th>Registro</th>
                                    <th>Quién registró</th>
                                    <th style="width:120px">Rol</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($registros as $i => $registro): ?>
                                    <?php
                                        $p = BitacoraAccionesService::presentar($registro);
                                        $claseModulo = strtolower($p['modulo']);
                                    ?>
                                    <tr>
                                        <td><?= (int)$pag['desde'] + $i ?></td>
                                        <td>
                                            <strong><?= $attr($p['fecha']) ?></strong><br>
                                            <span class="muted"><?= $attr($p['hora']) ?></span>
                                        </td>
                                        <td>
                                            <span class="badge-modulo badge-modulo-<?= $attr($claseModulo) ?>"><?= $attr($p['modulo']) ?></span>
                                        </td>
                                        <td>
                                            <span class="badge-accion"><?= $attr($p['accion']) ?></span>
                                        </td>
                                        <td class="bitacora-registro">
                                            <?= $attr($p['descripcion']) ?>
                                            <?php if ($p['referencia'] !== ''): ?>
                                                <br><span class="muted"><?= $attr($p['referencia']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="bitacora-usuario">
                                            <strong><?= $attr($p['quien']) ?></strong>
                                            <?php if ($p['quien_detalle'] !== ''): ?>
                                                <br><span class="muted"><?= $attr($p['quien_detalle']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($p['rol'] !== '—'): ?>
                                                <span class="badge-rol"><?= $attr($p['rol']) ?></span>
                                            <?php else: ?>
                                                <span class="muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    <?php endif; ?>

                    <?php require __DIR__ . '/../layouts/paginacion.php'; ?>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>
