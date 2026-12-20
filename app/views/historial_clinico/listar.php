<?php
// Espera: $paciente, $citas, $colores, $mensajeExito, $mensajeError
$paciente       = $paciente ?? [];
$citas          = $citas ?? [];
$colores        = $colores ?? [];
$mensajeExito   = $mensajeExito ?? null;
$mensajeError   = $mensajeError ?? null;
$h              = fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES);
$nombreCompleto = trim(($paciente['nombres'] ?? '') . ' ' . ($paciente['apellidos'] ?? ''));

$fechaCorta = function ($fecha) {
    $ts = !empty($fecha) ? strtotime((string)$fecha) : false;
    return $ts ? date('d/m/Y', $ts) : '—';
};
$hora = function ($ini, $fin = '') {
    $ini = substr((string)$ini, 0, 5);
    $fin = substr((string)$fin, 0, 5);
    return $ini !== '' && $fin !== '' ? $ini . ' - ' . $fin : ($ini !== '' ? $ini : '—');
};
$claseEstado = function ($e) {
    $e = strtr(mb_strtolower((string)$e), [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n',
    ]);
    return 'badge-estado badge-' . str_replace(' ', '-', $e);
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial clínico - Clínica Vida Salud</title>
    <link rel="stylesheet" href="css/admin.css?v=20261217-1">
    <style>
        :root {
            --primary: <?= $h($colores['primary'] ?? '#0D9488') ?>;
            --sidebar-bg: <?= $h($colores['sidebar_bg'] ?? '#0F172A') ?>;
            --neutral: <?= $h($colores['neutral'] ?? '#64748B') ?>;
            --bg-main: <?= $h($colores['bg_main'] ?? '#F8FAFC') ?>;
        }
        .sidebar { background-color: var(--sidebar-bg) !important; }
        .badge-pendiente  { background: #DBEAFE; color: #1E3A8A; }
        .badge-confirmada { background: #CCFBF1; color: #115E59; }
        .badge-atendida   { background: #DCFCE7; color: #166534; }
        .badge-cancelada  { background: #FFE4E6; color: #9F1239; }
        .badge-no-asistio { background: #FEF3C7; color: #92400E; }
        .paciente-resumen {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 10px 20px;
        }
        .paciente-resumen div {
            background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 6px;
            padding: 9px 12px; font-size: 14px;
        }
        .paciente-resumen span {
            display: block; color: #64748B; font-size: 12px; margin-bottom: 2px;
        }
        .btn-volver { margin-bottom: 16px; display: inline-block; }
        .sin-consulta { color: #94A3B8; font-size: 12px; }
    </style>
</head>
<body>
<div class="admin-wrapper">

    <?php $activo = 'pacientes'; require __DIR__ . '/../layouts/admin_sidebar.php'; ?>

    <main class="main-content">
        <header class="top-nav">
            <div class="top-title">Sistema de Gestión de Citas Médicas</div>
            <?php require __DIR__ . '/../layouts/user_menu.php'; ?>
        </header>

        <div class="content-body">
            <h1 class="page-title">Historial clínico</h1>

            <a href="index.php?route=pacientes" class="btn btn-sec btn-volver">← Volver al listado de pacientes</a>

            <?php if (!empty($mensajeExito)): ?>
                <div class="alert-box alert-ok">✓ <?= $h($mensajeExito) ?></div>
            <?php endif; ?>
            <?php if (!empty($mensajeError)): ?>
                <div class="alert-box alert-err"><?= $h($mensajeError) ?></div>
            <?php endif; ?>

            <div class="panel-box panel-azul" style="margin-bottom:22px">
                <div class="panel-header">
                    <h4>Paciente <?= $h($nombreCompleto) ?></h4>
                </div>
                <div class="panel-body">
                    <div class="paciente-resumen">
                        <div><span>Código</span><?= $h($paciente['codigo'] ?? '—') ?></div>
                        <div><span>Nombre</span><?= $h($nombreCompleto) ?></div>
                        <div><span>CI</span><?= $h($paciente['ci'] ?? '—') ?></div>
                        <div>
                            <span>Estado</span>
                            <span class="badge-estado <?= ($paciente['estado'] ?? '') === 'Activo' ? 'badge-activo' : 'badge-inactivo' ?>">
                                <?= $h($paciente['estado'] ?? '—') ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="panel-box panel-azul">
                <div class="panel-header">
                    <h4>Citas del paciente (<?= count($citas) ?>)</h4>
                    <span class="hint">Consulta y receta en modo de solo lectura.</span>
                </div>
                <div class="panel-body">
                    <?php if (empty($citas)): ?>
                        <p class="placeholder-text">Este paciente no tiene citas registradas.</p>
                    <?php else: ?>
                        <div class="tabla-wrap">
                        <table class="tabla">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Código</th>
                                    <th>Fecha</th>
                                    <th>Hora</th>
                                    <th>Médico</th>
                                    <th>Especialidad</th>
                                    <th>Motivo</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($citas as $i => $c): ?>
                                    <?php
                                        $medico = trim(($c['medico_nombres'] ?? '') . ' ' . ($c['medico_apellidos'] ?? ''));
                                    ?>
                                    <tr>
                                        <td><?= $i + 1 ?></td>
                                        <td><?= $h($c['codigo'] ?? '') ?></td>
                                        <td><?= $h($fechaCorta($c['fecha'] ?? '')) ?></td>
                                        <td><?= $h($hora($c['hora_inicio'] ?? '', $c['hora_fin'] ?? '')) ?></td>
                                        <td><?= $h($medico !== '' ? 'Dr(a). ' . $medico : '—') ?></td>
                                        <td><?= $h(($c['especialidad'] ?? '') !== '' ? $c['especialidad'] : '—') ?></td>
                                        <td><?= $h(($c['motivo'] ?? '') !== '' ? $c['motivo'] : '—') ?></td>
                                        <td>
                                            <span class="<?= $h($claseEstado($c['estado'] ?? '')) ?>">
                                                <?= $h($c['estado'] ?? '') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="index.php?route=historial_clinico_ver&id_cita=<?= (int)$c['id_cita'] ?>"
                                               class="btn-editar">Ver</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>
