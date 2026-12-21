<?php
// Espera: $colores, $coloresSistema, $tienePersonal, $ambito, $accion, $esAdmin,
//         $mensaje, $mensajeError
$attr         = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$ambito       = $ambito ?? 'personal';
$esSistema    = ($ambito === 'sistema');
$esAdmin      = $esAdmin ?? Permisos::esAdministrador();
$accion       = $accion ?? ($esSistema ? 'index.php?route=configuraciones_sistema' : 'index.php?route=configuraciones');
$tienePersonal = !empty($tienePersonal);
$coloresSistema = $coloresSistema ?? $colores;
$presets      = ConfiguracionService::presets();
$tituloPagina = $esSistema ? 'Configuración del sistema' : 'Mi configuración';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $attr($tituloPagina) ?> - Clínica Vida Salud</title>
    <link rel="stylesheet" href="css/admin.css?v=20261217-1">
    <style>
        :root {
            --primary: <?= $attr($colores['primary'] ?? '#0D9488') ?>;
            --sidebar-bg: <?= $attr($colores['sidebar_bg'] ?? '#0F172A') ?>;
            --tertiary: <?= $attr($colores['tertiary'] ?? '#6366F1') ?>;
            --neutral: <?= $attr($colores['neutral'] ?? '#64748B') ?>;
            --bg-main: <?= $attr($colores['bg_main'] ?? '#F8FAFC') ?>;
        }
        .color-picker-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        .color-item {
            background: #fff;
            border: 1px solid #E2E8F0;
            border-radius: 8px;
            padding: 15px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .color-item label {
            font-size: 14px;
            font-weight: 600;
            color: #334155;
        }
        .color-input-wrapper {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .color-input-wrapper input[type="color"] {
            -webkit-appearance: none;
            border: none;
            width: 38px;
            height: 38px;
            border-radius: 6px;
            cursor: pointer;
            background: none;
        }
        .color-input-wrapper input[type="color"]::-webkit-color-swatch-wrapper {
            padding: 0;
        }
        .color-input-wrapper input[type="color"]::-webkit-color-swatch {
            border: 1px solid #CBD5E1;
            border-radius: 6px;
        }
        .hex-code {
            font-family: monospace;
            font-size: 13px;
            color: #64748B;
            width: 70px;
        }
        .preset-buttons {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }
        .btn-preset {
            padding: 10px 18px;
            border-radius: 6px;
            border: 1px solid #CBD5E1;
            background: #fff;
            cursor: pointer;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.2s;
        }
        .btn-preset:hover {
            border-color: var(--primary);
            background: #F1F5F9;
        }
        .circle-dot {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            display: inline-block;
        }
        .btn-save-colors {
            margin-top: 25px;
            background-color: var(--primary);
            color: #fff;
            border: none;
            padding: 12px 24px;
            border-radius: 6px;
            font-size: 15px;
            font-weight: 600;
            cursor: pointer;
            transition: opacity 0.2s;
        }
        .btn-save-colors:hover { opacity: 0.9; }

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
        .config-aviso {
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 20px;
            font-size: 14px;
            line-height: 1.45;
        }
        .config-aviso-info {
            background: #EFF6FF;
            color: #1E40AF;
            border: 1px solid #BFDBFE;
        }
        .config-aviso-ok {
            background: #D1FAE5;
            color: #065F46;
        }
        .config-aviso-error {
            background: #FEE2E2;
            color: #991B1B;
        }
        .config-acciones {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: center;
        }
        .btn-reset-colors {
            margin-top: 25px;
            background: #fff;
            color: #334155;
            border: 1px solid #CBD5E1;
            padding: 12px 20px;
            border-radius: 6px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-reset-colors:hover {
            border-color: #991B1B;
            color: #991B1B;
        }
        .config-preview {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
        }
        .config-preview span {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            color: #475569;
        }
        .config-preview i {
            width: 18px;
            height: 18px;
            border-radius: 4px;
            border: 1px solid #CBD5E1;
            display: inline-block;
        }
    </style>
</head>
<body>

<div class="admin-wrapper">
    <?php $activo = $esSistema ? 'configuraciones_sistema' : 'configuraciones'; require __DIR__ . '/../layouts/admin_sidebar.php'; ?>

    <main class="main-content">
        <header class="top-nav">
           <div class="top-title">Sistema de Gestión de Citas Médicas</div>
          <?php require __DIR__ . '/../layouts/user_menu.php'; ?>
        </header>

        <div class="content-body">
            <h1 class="page-title"><?= $attr($tituloPagina) ?></h1>

            <nav class="config-tabs" aria-label="Secciones de configuración">
                <a href="index.php?route=configuraciones"
                   class="config-tab<?= !$esSistema ? ' active' : '' ?>"
                   <?= !$esSistema ? 'aria-current="page"' : '' ?>>🎨 Mi configuración</a>
                <?php if ($esAdmin): ?>
                <a href="index.php?route=configuraciones_sistema"
                   class="config-tab<?= $esSistema ? ' active' : '' ?>"
                   <?= $esSistema ? 'aria-current="page"' : '' ?>>⚙️ Configuración del sistema</a>
                <a href="index.php?route=bitacora_acceso" class="config-tab">📋 Bitácora de acceso</a>
                <a href="index.php?route=bitacora_acciones" class="config-tab">📝 Bitácora de acciones</a>
                <?php endif; ?>
            </nav>

            <?php if (!empty($mensaje)): ?>
                <div class="config-aviso config-aviso-ok">✓ <?= $attr($mensaje) ?></div>
            <?php endif; ?>
            <?php if (!empty($mensajeError)): ?>
                <div class="config-aviso config-aviso-error"><?= $attr($mensajeError) ?></div>
            <?php endif; ?>

            <?php if ($esSistema): ?>
                <div class="config-aviso config-aviso-info">
                    Estos son los colores generales del sistema. Se aplican a todas las cuentas
                    que todavía no guardaron una configuración personal.
                </div>
            <?php elseif ($tienePersonal): ?>
                <div class="config-aviso config-aviso-info">
                    Estás usando tus colores personales. Solo afectan a tu cuenta.
                </div>
            <?php else: ?>
                <div class="config-aviso config-aviso-info">
                    Estás usando los colores del sistema. Puedes elegir tus propios colores y
                    guardarlos solo para tu cuenta.
                </div>
            <?php endif; ?>

            <?php if (!$esSistema): ?>
                <div class="panel-box">
                    <h4 style="margin-bottom: 12px; color: var(--primary);">Colores del sistema actuales</h4>
                    <div class="config-preview">
                        <span><i style="background: <?= $attr($coloresSistema['primary'] ?? '#0D9488') ?>"></i>Principal</span>
                        <span><i style="background: <?= $attr($coloresSistema['sidebar_bg'] ?? '#0F172A') ?>"></i>Barra lateral</span>
                        <span><i style="background: <?= $attr($coloresSistema['tertiary'] ?? '#6366F1') ?>"></i>Terciario</span>
                        <span><i style="background: <?= $attr($coloresSistema['neutral'] ?? '#64748B') ?>"></i>Neutro</span>
                        <span><i style="background: <?= $attr($coloresSistema['bg_main'] ?? '#F8FAFC') ?>"></i>Fondo</span>
                    </div>
                </div>
            <?php endif; ?>

            <!-- BOTONES DE TEMAS RÁPIDOS -->
            <div class="panel-box">
                <h4 style="margin-bottom: 15px; color: var(--primary);">Plantillas Rápidas</h4>
                <div class="preset-buttons">
                    <?php foreach ($presets as $clave => $preset): ?>
                        <?php
                        $colorPreset = $preset['primary'] ?? '#0D9488';
                        if ($clave === 'dark') {
                            $colorPreset = $preset['sidebar_bg'] ?? '#020617';
                        }
                        ?>
                        <form method="POST" action="<?= $attr($accion) ?>" style="display:inline;">
                            <input type="hidden" name="preset" value="<?= $attr($clave) ?>">
                            <button type="submit" class="btn-preset">
                                <span class="circle-dot" style="background: <?= $attr($colorPreset) ?>;"></span>
                                <?= $attr($preset['nombre'] ?? $clave) ?>
                                <?php if ($clave === 'saludcore'): ?> (Oficial)<?php endif; ?>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- FORMULARIO LIBRE DE SELECCIÓN DE COLOR -->
            <div class="panel-box">
                <h4 style="margin-bottom: 8px; color: var(--primary);">Selector Libre de Colores</h4>
                <p style="color: #64748B; font-size: 14px; margin-bottom: 15px;">
                    <?= $esSistema
                        ? 'Haz clic en cada recuadro para escoger los colores generales del sistema:'
                        : 'Haz clic en cada recuadro para escoger los colores que verás en tu cuenta:' ?>
                </p>

                <form action="<?= $attr($accion) ?>" method="POST">
                    <div class="color-picker-grid">

                        <div class="color-item">
                            <div>
                                <label for="primary">Color Principal (Primary)</label>
                                <div style="font-size: 12px; color: #888;">Botones, bordes activos y logo</div>
                            </div>
                            <div class="color-input-wrapper">
                                <span class="hex-code" id="hex-primary"><?= $attr($colores['primary'] ?? '#0D9488') ?></span>
                                <input type="color" id="primary" name="primary" value="<?= $attr($colores['primary'] ?? '#0D9488') ?>" onchange="updateHex(this, 'hex-primary')">
                            </div>
                        </div>

                        <div class="color-item">
                            <div>
                                <label for="sidebar_bg">Fondo Sidebar</label>
                                <div style="font-size: 12px; color: #888;">Barra lateral de navegación</div>
                            </div>
                            <div class="color-input-wrapper">
                                <span class="hex-code" id="hex-sidebar"><?= $attr($colores['sidebar_bg'] ?? '#0F172A') ?></span>
                                <input type="color" id="sidebar_bg" name="sidebar_bg" value="<?= $attr($colores['sidebar_bg'] ?? '#0F172A') ?>" onchange="updateHex(this, 'hex-sidebar')">
                            </div>
                        </div>

                        <div class="color-item">
                            <div>
                                <label for="tertiary">Color Terciario</label>
                                <div style="font-size: 12px; color: #888;">Tarjetas de médicos y acentos</div>
                            </div>
                            <div class="color-input-wrapper">
                                <span class="hex-code" id="hex-tertiary"><?= $attr($colores['tertiary'] ?? '#6366F1') ?></span>
                                <input type="color" id="tertiary" name="tertiary" value="<?= $attr($colores['tertiary'] ?? '#6366F1') ?>" onchange="updateHex(this, 'hex-tertiary')">
                            </div>
                        </div>

                        <div class="color-item">
                            <div>
                                <label for="neutral">Texto Neutro / Iconos</label>
                                <div style="font-size: 12px; color: #888;">Subtítulos y etiquetas secundarias</div>
                            </div>
                            <div class="color-input-wrapper">
                                <span class="hex-code" id="hex-neutral"><?= $attr($colores['neutral'] ?? '#64748B') ?></span>
                                <input type="color" id="neutral" name="neutral" value="<?= $attr($colores['neutral'] ?? '#64748B') ?>" onchange="updateHex(this, 'hex-neutral')">
                            </div>
                        </div>

                        <div class="color-item">
                            <div>
                                <label for="bg_main">Fondo General</label>
                                <div style="font-size: 12px; color: #888;">Fondo del contenido principal</div>
                            </div>
                            <div class="color-input-wrapper">
                                <span class="hex-code" id="hex-bg"><?= $attr($colores['bg_main'] ?? '#F8FAFC') ?></span>
                                <input type="color" id="bg_main" name="bg_main" value="<?= $attr($colores['bg_main'] ?? '#F8FAFC') ?>" onchange="updateHex(this, 'hex-bg')">
                            </div>
                        </div>

                        <div class="color-item">
                            <div>
                                <label for="card_stat_2">Tarjeta Pacientes</label>
                                <div style="font-size: 12px; color: #888;">Fondo de la tarjeta 2</div>
                            </div>
                            <div class="color-input-wrapper">
                                <span class="hex-code" id="hex-card2"><?= $attr($colores['card_stat_2'] ?? '#10B981') ?></span>
                                <input type="color" id="card_stat_2" name="card_stat_2" value="<?= $attr($colores['card_stat_2'] ?? '#10B981') ?>" onchange="updateHex(this, 'hex-card2')">
                            </div>
                        </div>

                    </div>

                    <div class="config-acciones">
                        <button type="submit" class="btn-save-colors">
                            💾 Guardar y Aplicar Colores
                        </button>
                        <?php if (!$esSistema && $tienePersonal): ?>
                            <button type="submit" name="restablecer" value="1" class="btn-reset-colors"
                                    formnovalidate
                                    onclick="return confirm('¿Restaurar los colores del sistema para tu cuenta?');">
                                ↺ Restablecer colores del sistema
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </main>
</div>

<script>
    function updateHex(input, targetId) {
        document.getElementById(targetId).textContent = input.value.toUpperCase();
    }
</script>

</body>
</html>
