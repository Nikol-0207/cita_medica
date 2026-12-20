<?php
// Espera: $paciente, $citas, $colores, $mensajeExito, $mensajeError
$paciente      = $paciente ?? [];
$citas         = $citas ?? [];
$mensajeExito  = $mensajeExito ?? null;
$mensajeError  = $mensajeError ?? null;
$nombreCompleto = trim(($paciente['nombres'] ?? '') . ' ' . ($paciente['apellidos'] ?? ''));

$fechaCorta = function ($fecha) {
    $ts = !empty($fecha) ? strtotime((string)$fecha) : false;
    return $ts ? date('d/m/Y', $ts) : '—';
};
$fechaHora = function ($fecha) {
    $ts = !empty($fecha) ? strtotime((string)$fecha) : false;
    return $ts ? date('d/m/Y H:i', $ts) : '—';
};
$claseEstado = function ($e) {
    $e = strtr(mb_strtolower((string)$e), [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n',
    ]);
    return 'badge-estado badge-' . str_replace(' ', '-', $e);
};
$hora = function ($ini, $fin = '') {
    $ini = substr((string)$ini, 0, 5);
    $fin = substr((string)$fin, 0, 5);
    return $ini !== '' && $fin !== '' ? $ini . ' - ' . $fin : ($ini !== '' ? $ini : '—');
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial de Citas - Clínica Vida Salud</title>
    <link rel="stylesheet" href="css/admin.css?v=20261217-1">
    <style>
        :root {
            --primary: <?= htmlspecialchars($colores['primary'] ?? '#0D9488') ?>;
            --sidebar-bg: <?= htmlspecialchars($colores['sidebar_bg'] ?? '#0F172A') ?>;
            --neutral: <?= htmlspecialchars($colores['neutral'] ?? '#64748B') ?>;
            --bg-main: <?= htmlspecialchars($colores['bg_main'] ?? '#F8FAFC') ?>;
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
        .historial-detalles summary {
            cursor: pointer; color: var(--primary); font-weight: 600; font-size: 13px;
        }
        .historial-detalles ul {
            margin: 8px 0 0; padding-left: 18px; font-size: 12px; color: #475569;
        }
        .historial-detalles li { margin-bottom: 4px; }
        .btn-volver { margin-bottom: 16px; display: inline-block; }
    </style>
</head>
<body>
<div class="admin-wrapper">

    <?php $activo = 'historial'; require __DIR__ . '/../layouts/admin_sidebar.php'; ?>

    <main class="main-content">
        <header class="top-nav">
            <div class="top-title">Sistema de Gestión de Citas Médicas</div>
            <?php require __DIR__ . '/../layouts/user_menu.php'; ?>
        </header>

        <div class="content-body">
            <h1 class="page-title">Historial de Citas</h1>

            <a href="index.php?route=historial" class="btn btn-sec btn-volver">← Volver al listado de pacientes</a>

            <?php if (!empty($mensajeExito)): ?>
                <div class="alert-box alert-ok">✓ <?= htmlspecialchars($mensajeExito) ?></div>
            <?php endif; ?>
            <?php if (!empty($mensajeError)): ?>
                <div class="alert-box alert-err"><?= htmlspecialchars($mensajeError) ?></div>
            <?php endif; ?>

            <div class="panel-box panel-azul" style="margin-bottom:22px">
                <div class="panel-header">
                    <h4>Paciente <?= htmlspecialchars($nombreCompleto) ?></h4>
                </div>
                <div class="panel-body">
                    <div class="paciente-resumen">
                        <div><span>Código</span><?= htmlspecialchars($paciente['codigo'] ?? '—') ?></div>
                        <div><span>Nombre</span><?= htmlspecialchars($nombreCompleto) ?></div>
                        <div><span>CI</span><?= htmlspecialchars($paciente['ci'] ?? '—') ?></div>
                        <div>
                            <span>Estado</span>
                            <span class="badge-estado <?= ($paciente['estado'] ?? '') === 'Activo' ? 'badge-activo' : 'badge-inactivo' ?>">
                                <?= htmlspecialchars($paciente['estado'] ?? '—') ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="panel-box panel-azul">
                <div class="panel-header">
                    <h4>Citas del paciente (<?= count($citas) ?>)</h4>
                </div>
                <div class="panel-body">
                    <?php if (empty($citas)): ?>
                        <p class="placeholder-text">Este paciente no programó ninguna cita por ahora.</p>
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
                                    <th>Historial de cambios</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($citas as $i => $c): ?>
                                    <?php
                                        $medico = trim(($c['medico_nombres'] ?? '') . ' ' . ($c['medico_apellidos'] ?? ''));
                                        $cambios = is_array($c['historial'] ?? null) ? $c['historial'] : [];
                                    ?>
                                    <tr>
                                        <td><?= $i + 1 ?></td>
                                        <td><?= htmlspecialchars($c['codigo'] ?? '') ?></td>
                                        <td><?= htmlspecialchars($fechaCorta($c['fecha'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars($hora($c['hora_inicio'] ?? '', $c['hora_fin'] ?? '')) ?></td>
                                        <td><?= htmlspecialchars($medico !== '' ? 'Dr(a). ' . $medico : '—') ?></td>
                                        <td><?= htmlspecialchars($c['especialidad'] ?? '—') ?></td>
                                        <td>
                                            <?= htmlspecialchars(($c['motivo'] ?? '') !== '' ? $c['motivo'] : '—') ?>
                                            <?php if (!empty($c['motivo_cancelacion'])): ?>
                                                <br><small style="color:#9F1239">Cancelación: <?= htmlspecialchars($c['motivo_cancelacion']) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="<?= $claseEstado($c['estado'] ?? '') ?>">
                                                <?= htmlspecialchars($c['estado'] ?? '') ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!$cambios): ?>
                                                <span style="color:#94A3B8;font-size:12px">Sin cambios</span>
                                            <?php else: ?>
                                                <details class="historial-detalles">
                                                    <summary><?= count($cambios) ?> cambio<?= count($cambios) === 1 ? '' : 's' ?></summary>
                                                    <ul>
                                                        <?php foreach ($cambios as $h): ?>
                                                            <li>
                                                                <strong><?= htmlspecialchars($fechaHora($h['fecha_cambio'] ?? '')) ?></strong>:
                                                                <?= htmlspecialchars(($h['estado_anterior'] ?? '—') ?: '—') ?>
                                                                → <?= htmlspecialchars(($h['estado_nuevo'] ?? '—') ?: '—') ?>
                                                                <?php if (!empty($h['fecha_anterior'])): ?>
                                                                    · Horario anterior: <?= htmlspecialchars($fechaCorta($h['fecha_anterior'])) ?>
                                                                    <?= htmlspecialchars($hora($h['hora_inicio_anterior'] ?? '', $h['hora_fin_anterior'] ?? '')) ?>
                                                                <?php endif; ?>
                                                                <?php if (!empty($h['motivo'])): ?>
                                                                    · <?= htmlspecialchars($h['motivo']) ?>
                                                                <?php endif; ?>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </details>
                                            <?php endif; ?>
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
