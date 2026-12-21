<?php
// Espera: $pag, $desde, $hasta, $error, $hayFiltro, $colores
$attr = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$accesos = $pag['items'] ?? [];
$hayFiltro = $hayFiltro ?? ($desde !== '' || $hasta !== '');
$iconoEquipo = function ($tipo) {
    $t = mb_strtolower(trim((string)$tipo));
    if ($t === 'móvil' || $t === 'movil') {
        return '📱';
    }
    if ($t === 'tablet') {
        return '💻';
    }
    if ($t === 'computadora') {
        return '🖥️';
    }
    return '❓';
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bitácora de acceso - Configuración - Clínica Vida Salud</title>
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
        .bitacora-campo input[type="date"] {
            padding: 8px 11px;
            border: 1px solid #CBD5E1;
            border-radius: 5px;
            font-size: 14px;
            font-family: inherit;
            outline: none;
            background: #fff;
        }
        .bitacora-campo input[type="date"]:focus {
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
        .badge-evento {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }
        .badge-evento-login {
            background: #DCFCE7;
            color: #166534;
        }
        .badge-evento-logout {
            background: #FEE2E2;
            color: #991B1B;
        }
        .bitacora-equipo {
            white-space: nowrap;
        }
        .bitacora-usuario {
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

    <?php $activo = 'bitacora_acceso'; require __DIR__ . '/../layouts/admin_sidebar.php'; ?>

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
                <a href="index.php?route=bitacora_acceso" class="config-tab active" aria-current="page">📋 Bitácora de acceso</a>
                <a href="index.php?route=bitacora_acciones" class="config-tab">📝 Bitácora de acciones</a>
            </nav>

            <?php if (!empty($errorRegistro)): ?>
                <div class="alert-box alert-err">
                    El último inicio de sesión no se pudo registrar en la bitácora.
                    Detalle: <?= $attr($errorRegistro) ?>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert-box alert-err"><?= $attr($error) ?></div>
            <?php endif; ?>

            <div class="panel-box">
                <div class="panel-header">
                    <h4>Bitácora de acceso (<?= (int)($pag['total'] ?? 0) ?>)</h4>
                </div>
                <div class="panel-body">
                    <p class="bitacora-descripcion">
                        Registro de usuarios que iniciaron sesión, fecha y hora de acceso y atributos del equipo
                        (tipo de dispositivo, sistema operativo, navegador e IP).
                    </p>

                    <form method="GET" action="index.php" class="bitacora-filtros">
                        <input type="hidden" name="route" value="bitacora_acceso">

                        <div class="bitacora-campo">
                            <label for="filtro-desde">Desde</label>
                            <input type="date" id="filtro-desde" name="desde" value="<?= $attr($desde) ?>">
                        </div>

                        <div class="bitacora-campo">
                            <label for="filtro-hasta">Hasta</label>
                            <input type="date" id="filtro-hasta" name="hasta" value="<?= $attr($hasta) ?>">
                        </div>

                        <div class="bitacora-acciones">
                            <button type="submit" class="btn btn-main">🔎 Buscar</button>
                            <?php if ($hayFiltro): ?>
                                <a href="index.php?route=bitacora_acceso" class="btn btn-sec">Limpiar</a>
                            <?php endif; ?>
                        </div>
                    </form>

                    <?php if (empty($accesos)): ?>
                        <p class="placeholder-text">
                            <?= $hayFiltro
                                ? 'No hay accesos registrados en el rango de fechas seleccionado.'
                                : 'Aún no hay accesos registrados.' ?>
                        </p>
                    <?php else: ?>
                        <div class="tabla-wrap">
                        <table class="tabla">
                            <thead>
                                <tr>
                                    <th style="width:46px">#</th>
                                    <th style="width:125px">Fecha y hora</th>
                                    <th>Evento</th>
                                    <th>Quién accedió</th>
                                    <th>Rol</th>
                                    <th>Equipo</th>
                                    <th>Navegador</th>
                                    <th>IP</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($accesos as $i => $a): ?>
                                    <?php
                                        $ts          = strtotime((string)($a['fecha_acceso'] ?? ''));
                                        $fecha       = $ts ? date('d/m/Y', $ts) : '—';
                                        $hora        = $ts ? date('H:i:s', $ts) : '';
                                        $usuario     = trim((string)($a['usuario'] ?? ''));
                                        $nombre      = trim((string)($a['nombre_completo'] ?? ''));
                                        $quien       = $nombre !== '' ? $nombre : ($usuario !== '' ? $usuario : '—');
                                        $evento      = strtolower(trim((string)($a['tipo_evento'] ?? ''))) ?: 'login';
                                        $ci          = trim((string)($a['ci'] ?? ''));
                                        $correo      = trim((string)($a['correo'] ?? ''));
                                        $rol         = trim((string)($a['rol'] ?? ''));
                                        $dispositivo = trim((string)($a['tipo_dispositivo'] ?? '')) ?: 'Desconocido';
                                        $so          = trim((string)($a['sistema_operativo'] ?? '')) ?: 'Desconocido';
                                        $navegador   = trim((string)($a['navegador'] ?? '')) ?: 'Desconocido';
                                        $ip          = trim((string)($a['ip'] ?? '')) ?: 'Desconocida';
                                        $ua          = trim((string)($a['user_agent'] ?? ''));
                                        $detalle     = [];
                                        if ($usuario !== '') { $detalle[] = '@' . $usuario; }
                                        if ($ci !== '')      { $detalle[] = 'CI ' . $ci; }
                                        if ($correo !== '')  { $detalle[] = $correo; }
                                    ?>
                                    <tr>
                                        <td><?= (int)$pag['desde'] + $i ?></td>
                                        <td>
                                            <strong><?= $attr($fecha) ?></strong><br>
                                            <span class="muted"><?= $attr($hora) ?></span>
                                        </td>
                                        <td>
                                            <span class="badge-evento badge-evento-<?= $attr($evento) ?>"><?= $attr($evento) ?></span>
                                        </td>
                                        <td class="bitacora-usuario">
                                            <strong><?= $attr($quien) ?></strong>
                                            <?php if ($detalle): ?>
                                                <br><span class="muted"><?= $attr(implode(' · ', $detalle)) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($rol !== ''): ?>
                                                <span class="badge-rol"><?= $attr($rol) ?></span>
                                            <?php else: ?>
                                                <span class="muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="bitacora-equipo" title="<?= $attr($ua !== '' ? 'User-Agent: ' . $ua : 'Sin User-Agent') ?>">
                                            <strong><?= $iconoEquipo($dispositivo) ?> <?= $attr($dispositivo) ?></strong><br>
                                            <span class="muted"><?= $attr($so) ?></span>
                                        </td>
                                        <td title="<?= $attr($ua !== '' ? 'User-Agent: ' . $ua : 'Sin User-Agent') ?>">
                                            <?= $attr($navegador) ?>
                                        </td>
                                        <td><?= $attr($ip) ?></td>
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
