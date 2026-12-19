<?php
// Espera: $citas, $medicos, $estados, $filtros, $hayFiltros, $colores, $mensajeExito, $mensajeError
$esMedico      = $esMedico ?? false;     // el médico solo ve su propia agenda
$esPaciente    = $esPaciente ?? false;   // el paciente solo ve las suyas
$esStaff       = !$esMedico && !$esPaciente; // admin o recepcionista
$agendaSemanal = $agendaSemanal ?? null;
$puedeCrear        = $puedeCrear ?? false;
$puedeConfirmar    = $puedeConfirmar ?? false;
$puedeReprogramar  = $puedeReprogramar ?? false;
$puedeCancelar     = $puedeCancelar ?? false;
$titulo      = $esMedico ? 'Mi agenda' : ($esPaciente ? 'Mis citas' : 'Citas médicas');
$claseEstado = function ($e) {
    // "No asistió" -> badge-no-asistio (sin tildes, para que la clase CSS exista)
    $e = strtr(mb_strtolower((string)$e), [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n',
    ]);
    return 'badge-estado badge-' . str_replace(' ', '-', $e);
};
$f           = fn($k) => htmlspecialchars($filtros[$k] ?? '', ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $titulo ?> - Clínica Vida Salud</title>
    <link rel="stylesheet" href="css/admin.css?v=20261217-1">
    <style>
        :root {
            --primary: <?= htmlspecialchars($colores['primary'] ?? '#0D9488') ?>;
            --sidebar-bg: <?= htmlspecialchars($colores['sidebar_bg'] ?? '#0F172A') ?>;
            --neutral: <?= htmlspecialchars($colores['neutral'] ?? '#64748B') ?>;
            --bg-main: <?= htmlspecialchars($colores['bg_main'] ?? '#F8FAFC') ?>;
        }
        .sidebar { background-color: var(--sidebar-bg) !important; }
        .badge-pendiente   { background: #DBEAFE; color: #1E3A8A; }
        .badge-confirmada   { background: #CCFBF1; color: #115E59; }
        .badge-atendida     { background: #DCFCE7; color: #166534; }
        .badge-cancelada    { background: #FFE4E6; color: #9F1239; }
        .badge-no-asistio   { background: #FEF3C7; color: #92400E; }
        .filtro-busqueda { display: flex; gap: 6px; align-items: center; }
        .filtro-busqueda input[type="text"] {
            padding: 7px 10px; border: 1px solid #D1D5DB; border-radius: 6px; font-size: 13px; min-width: 190px;
        }
        .motivo-cancelacion { color: #9F1239; font-size: 12px; display: block; margin-top: 3px; }
        .btn-inasistencia { background: #B45309; }

        /* Modal para escribir el motivo de la cancelación */
        .modal-cancelar {
            position: fixed; inset: 0; z-index: 1000; display: none;
            align-items: center; justify-content: center; padding: 20px;
        }
        .modal-cancelar.abierto { display: flex; }
        .modal-cancelar-fondo {
            position: absolute; inset: 0; background: rgba(15, 23, 42, .55);
        }
        .modal-cancelar-caja {
            position: relative; width: 100%; max-width: 460px; background: #fff;
            border-radius: 10px; padding: 22px; box-shadow: 0 20px 50px rgba(15, 23, 42, .28);
        }
        .modal-cancelar-caja h3 { margin: 0 0 6px; font-size: 20px; color: #0F172A; }
        .modal-cancelar-detalle { margin: 0 0 16px; color: #475569; font-size: 14px; }
        .modal-cancelar-caja label {
            display: block; font-size: 14px; font-weight: 700; color: #1E293B; margin-bottom: 8px;
        }
        .modal-cancelar-caja textarea {
            width: 100%; padding: 9px 12px; border: 1px solid #CED4DA; border-radius: 6px;
            font-size: 14px; font-family: inherit; resize: vertical; outline: none;
        }
        .modal-cancelar-caja textarea:focus {
            border-color: var(--primary); box-shadow: 0 0 0 3px rgba(13, 148, 136, .15);
        }
        .modal-cancelar-acciones {
            display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap; margin-top: 18px;
        }
        body.modal-abierto { overflow: hidden; }
    </style>
</head>
<body>
<div class="admin-wrapper">

    <?php $activo = 'citas'; require __DIR__ . '/../layouts/admin_sidebar.php'; ?>

    <main class="main-content">
        <header class="top-nav">
            <div class="top-title">Sistema de Gestión de Citas Médicas</div>
            <?php require __DIR__ . '/../layouts/user_menu.php'; ?>
        </header>

        <div class="content-body">
            <h1 class="page-title"><?= $esMedico ? 'Mi agenda de citas' : $titulo ?></h1>

            <?php if (!empty($mensajeExito)): ?>
                <div class="alert-box alert-ok">✓ <?= htmlspecialchars($mensajeExito) ?></div>
            <?php endif; ?>
            <?php if (!empty($mensajeError)): ?>
                <div class="alert-box alert-err"><?= htmlspecialchars($mensajeError) ?></div>
            <?php endif; ?>

            <?php if ($esMedico && $agendaSemanal): ?>
                <?php
                    $agendaRuta  = 'citas';
                    $agendaQuery = [
                        'estado'   => $filtros['estado'] ?? '',
                        'fecha'    => $filtros['fecha'] ?? '',
                        'busqueda' => $filtros['busqueda'] ?? '',
                    ];
                    require __DIR__ . '/../partials/agenda_semanal_medico.php';
                ?>
            <?php endif; ?>

            <div class="panel-box panel-azul">
                <div class="panel-header">
                    <h4><?= $esMedico ? 'Citas asignadas a mí' : ($esPaciente ? 'Mis citas' : 'Citas registradas') ?> (<?= (int)$pag['total'] ?>)</h4>

                    <form method="GET" action="index.php" class="panel-filter">
                        <input type="hidden" name="route" value="citas">

                        <label for="filtro-estado">Estado:</label>
                        <select id="filtro-estado" name="estado" class="form-select" onchange="this.form.submit()">
                            <option value="">Todos</option>
                            <?php foreach ($estados as $est): ?>
                                <option value="<?= htmlspecialchars($est) ?>" <?= $filtros['estado'] === $est ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($est) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <?php if (!$esMedico): ?>
                        <label for="filtro-medico">Médico:</label>
                        <select id="filtro-medico" name="medico" class="form-select" onchange="this.form.submit()">
                            <option value="">Todos</option>
                            <?php foreach ($medicos as $m): ?>
                                <option value="<?= (int)$m['id_medico'] ?>" <?= $filtros['medico'] === (int)$m['id_medico'] ? 'selected' : '' ?>>
                                    Dr(a). <?= htmlspecialchars($m['nombres'] . ' ' . $m['apellidos']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php endif; ?>

                        <label for="filtro-fecha">Fecha:</label>
                        <input type="date" id="filtro-fecha" name="fecha" class="form-select"
                               value="<?= $f('fecha') ?>" onchange="this.form.submit()">

                        <span class="filtro-busqueda">
                            <input type="text" name="busqueda" value="<?= $f('busqueda') ?>"
                                   placeholder="Código, CI o paciente">
                            <button type="submit" class="btn btn-main">Buscar</button>
                        </span>

                        <?php if ($hayFiltros): ?>
                            <a href="index.php?route=citas" class="link-volver">Quitar filtros</a>
                        <?php endif; ?>
                    </form>

                    <?php if ($puedeCrear): ?>
                        <a href="index.php?route=citas_crear" class="btn btn-main">Nueva cita</a>
                    <?php endif; ?>
                </div>

                <div class="panel-body">
                    <?php if (empty($citas)): ?>
                        <p class="placeholder-text">
                            <?= $hayFiltros ? 'No hay citas que coincidan con los filtros.' : 'Aún no hay citas registradas.' ?>
                        </p>
                    <?php else: ?>
                        <div class="tabla-wrap">
                        <table class="tabla">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Código</th>
                                    <th>Fecha</th>
                                    <th>Horario</th>
                                    <th>Paciente</th>
                                    <th>Médico</th>
                                    <th>Especialidad</th>
                                    <th>Motivo</th>
                                    <th>Estado</th>
                                    <?php if ($puedeConfirmar || $puedeReprogramar || $puedeCancelar || $esMedico || $esStaff): ?><th>Acciones</th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($citas as $i => $c): ?>
                                    <?php
                                        $fecha    = date('d/m/Y', strtotime($c['fecha']));
                                        $horario  = substr($c['hora_inicio'], 0, 5) . ' - ' . substr($c['hora_fin'], 0, 5);
                                        $motivo   = trim($c['motivo'] ?? '');
                                        $motivo   = $motivo === '' ? '—' : (mb_strlen($motivo) > 45 ? mb_substr($motivo, 0, 45) . '…' : $motivo);
                                        $paciente = $c['paciente_nombres'] . ' ' . $c['paciente_apellidos'];
                                        // ¿Ya empezó la hora de la cita? Desde ese momento
                                        // el paciente ya no puede cancelar.
                                        $yaEmpezo = strtotime($c['fecha'] . ' ' . $c['hora_inicio']) <= time();
                                    ?>
                                    <tr>
                                        <td><?= (int)$pag['desde'] + $i ?></td>
                                        <td><strong><?= htmlspecialchars($c['codigo']) ?></strong></td>
                                        <td><?= $fecha ?></td>
                                        <td><?= $horario ?></td>
                                        <td>
                                            <?= htmlspecialchars($paciente) ?>
                                            <br><span class="muted">CI <?= htmlspecialchars($c['paciente_ci']) ?></span>
                                        </td>
                                        <td>Dr(a). <?= htmlspecialchars($c['medico_nombres'] . ' ' . $c['medico_apellidos']) ?></td>
                                        <td><?= htmlspecialchars($c['especialidad'] ?? '—') ?></td>
                                        <td><?= htmlspecialchars($motivo) ?>
                                            <?php if ($c['estado'] === 'Cancelada' && !empty($c['motivo_cancelacion'])): ?>
                                                <span class="motivo-cancelacion">
                                                    Cancelación: <?= htmlspecialchars($c['motivo_cancelacion']) ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="<?= $claseEstado($c['estado']) ?>">
                                                <?= htmlspecialchars($c['estado']) ?>
                                            </span>
                                        </td>
                                        <?php if ($puedeConfirmar || $puedeReprogramar || $puedeCancelar || $esMedico || $esStaff): ?>
                                        <td>
                                            <?php
                                                $estado = $c['estado'];
                                                $muestraConfirmar = $puedeConfirmar && $estado === 'Pendiente' && !$yaEmpezo;
                                                $muestraReprogramar = $puedeReprogramar && !$yaEmpezo
                                                    && in_array($estado, ['Pendiente', 'Confirmada'], true);
                                                $muestraCancelar  = $puedeCancelar && !$yaEmpezo
                                                    && ($esPaciente
                                                        ? $estado === 'Pendiente'
                                                        : in_array($estado, ['Pendiente', 'Confirmada'], true));

                                                // Una vez confirmada por recepción, el médico ya
                                                // puede marcarla como Atendida desde su agenda.
                                                $muestraAtender = $esMedico && $estado === 'Confirmada';

                                                // «No asistió»: el médico en sus citas vencidas sin
                                                // atención; el administrador puede marcarla cuando el
                                                // paciente no canceló ni confirmó (seguía Pendiente).
                                                // La recepcionista solo confirma, reprograma y cancela.
                                                $muestraInasistencia = $yaEmpezo && (
                                                    ($esMedico && in_array($estado, ['Pendiente', 'Confirmada'], true))
                                                    || (Permisos::esAdministrador() && $estado === 'Pendiente')
                                                );
                                            ?>
                                            <?php if ($muestraConfirmar): ?>
                                                <form action="index.php?route=citas_confirmar" method="POST" style="display:inline"
                                                      onsubmit="return confirm('¿Confirmar la cita <?= htmlspecialchars($c['codigo']) ?>?');">
                                                    <input type="hidden" name="id_cita" value="<?= (int)$c['id_cita'] ?>">
                                                    <button type="submit" class="btn btn-main" style="padding:5px 10px;font-size:12px">Confirmar</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($muestraReprogramar): ?>
                                                <a href="index.php?route=citas_reprogramar&id_cita=<?= (int)$c['id_cita'] ?>"
                                                   class="btn btn-sec" style="padding:5px 10px;font-size:12px">Reprogramar</a>
                                            <?php endif; ?>

                                            <?php if ($muestraAtender): ?>
                                                <form action="index.php?route=citas_atender" method="POST" style="display:inline"
                                                      onsubmit="return confirm('¿Marcar la cita <?= htmlspecialchars($c['codigo']) ?> como Atendida?');">
                                                    <input type="hidden" name="id_cita" value="<?= (int)$c['id_cita'] ?>">
                                                    <button type="submit" class="btn btn-main" style="padding:5px 10px;font-size:12px">Atender</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($muestraInasistencia): ?>
                                                <form action="index.php?route=citas_inasistencia" method="POST" style="display:inline"
                                                      onsubmit="return confirm('¿Marcar la cita <?= htmlspecialchars($c['codigo']) ?> como «No asistió»?');">
                                                    <input type="hidden" name="id_cita" value="<?= (int)$c['id_cita'] ?>">
                                                    <button type="submit" class="btn btn-inasistencia" style="padding:5px 10px;font-size:12px">No asistió</button>
                                                </form>
                                            <?php endif; ?>

                                            <?php if ($muestraCancelar): ?>
                                                <button type="button" class="btn btn-danger btn-cancelar-cita"
                                                        style="padding:5px 10px;font-size:12px"
                                                        data-id-cita="<?= (int)$c['id_cita'] ?>"
                                                        data-codigo="<?= htmlspecialchars($c['codigo'], ENT_QUOTES) ?>"
                                                        data-paciente="<?= htmlspecialchars($paciente, ENT_QUOTES) ?>"
                                                        data-fecha="<?= htmlspecialchars($fecha, ENT_QUOTES) ?>"
                                                        data-horario="<?= htmlspecialchars($horario, ENT_QUOTES) ?>">
                                                    Cancelar
                                                </button>
                                            <?php endif; ?>

                                            <?php if (!$muestraConfirmar && !$muestraReprogramar && !$muestraCancelar && !$muestraAtender && !$muestraInasistencia): ?>
                                                <span class="muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <?php endif; ?>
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

<div class="modal-cancelar" id="modal-cancelar-cita" aria-hidden="true">
    <div class="modal-cancelar-fondo" data-cerrar-modal></div>
    <div class="modal-cancelar-caja" role="dialog" aria-modal="true" aria-labelledby="modal-cancelar-titulo">
        <h3 id="modal-cancelar-titulo">Cancelar cita</h3>
        <p class="modal-cancelar-detalle" id="modal-cancelar-detalle"></p>
        <form action="index.php?route=citas_cancelar" method="POST" id="form-cancelar-cita">
            <input type="hidden" name="id_cita" id="cancelar-id-cita" value="">
            <label for="cancelar-motivo">Motivo de la cancelación *</label>
            <textarea id="cancelar-motivo" name="motivo_cancelacion" rows="4" maxlength="300" required
                      placeholder="Escribe el motivo de la cancelación"></textarea>
            <div class="modal-cancelar-acciones">
                <button type="button" class="btn btn-sec" data-cerrar-modal>Volver</button>
                <button type="submit" class="btn btn-danger">Confirmar cancelación</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('modal-cancelar-cita');
    if (!modal) { return; }

    const form     = document.getElementById('form-cancelar-cita');
    const idCita   = document.getElementById('cancelar-id-cita');
    const motivo   = document.getElementById('cancelar-motivo');
    const detalle  = document.getElementById('modal-cancelar-detalle');
    const botones  = document.querySelectorAll('.btn-cancelar-cita');

    function abrir(btn) {
        idCita.value = btn.dataset.idCita || '';
        detalle.textContent = 'Cita ' + (btn.dataset.codigo || '')
            + ' · ' + (btn.dataset.paciente || '')
            + ' · ' + (btn.dataset.fecha || '') + ' ' + (btn.dataset.horario || '');
        motivo.value = '';
        motivo.setCustomValidity('');
        modal.classList.add('abierto');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-abierto');
        window.setTimeout(function () { motivo.focus(); }, 30);
    }

    function cerrar() {
        modal.classList.remove('abierto');
        modal.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('modal-abierto');
        motivo.setCustomValidity('');
    }

    Array.prototype.forEach.call(botones, function (btn) {
        btn.addEventListener('click', function () { abrir(btn); });
    });

    Array.prototype.forEach.call(modal.querySelectorAll('[data-cerrar-modal]'), function (el) {
        el.addEventListener('click', cerrar);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && modal.classList.contains('abierto')) {
            cerrar();
        }
    });

    motivo.addEventListener('input', function () {
        motivo.setCustomValidity('');
    });

    form.addEventListener('submit', function (e) {
        if (motivo.value.trim() === '') {
            e.preventDefault();
            motivo.setCustomValidity('Escribe el motivo de la cancelación.');
            motivo.reportValidity();
            motivo.focus();
        }
    });
})();
</script>
</body>
</html>
