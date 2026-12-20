<?php
// Espera: $pacientes, $pag, $colores, $mensajeExito, $mensajeError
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

            <?php if (!empty($mensajeExito)): ?>
                <div class="alert-box alert-ok">✓ <?= htmlspecialchars($mensajeExito) ?></div>
            <?php endif; ?>
            <?php if (!empty($mensajeError)): ?>
                <div class="alert-box alert-err"><?= htmlspecialchars($mensajeError) ?></div>
            <?php endif; ?>

            <div class="panel-box panel-azul">
                <div class="panel-header">
                    <h4>Pacientes registrados (<?= (int)$pag['total'] ?>)</h4>
                </div>
                <div class="panel-body">
                    <?php if (empty($pacientes)): ?>
                        <p class="placeholder-text">Aún no hay pacientes registrados.</p>
                    <?php else: ?>
                        <div class="tabla-wrap">
                        <table class="tabla">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Código</th>
                                    <th>Nombre</th>
                                    <th>CI</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pacientes as $i => $p): ?>
                                    <tr>
                                        <td><?= (int)$pag['desde'] + $i ?></td>
                                        <td><?= htmlspecialchars($p['codigo']) ?></td>
                                        <td><?= htmlspecialchars($p['nombres'] . ' ' . $p['apellidos']) ?></td>
                                        <td><?= htmlspecialchars($p['ci']) ?></td>
                                        <td>
                                            <span class="badge-estado <?= $p['estado'] === 'Activo' ? 'badge-activo' : 'badge-inactivo' ?>">
                                                <?= htmlspecialchars($p['estado']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="index.php?route=historial_ver&id_paciente=<?= (int)$p['id_paciente'] ?>"
                                               class="btn-editar">Ver historial</a>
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
