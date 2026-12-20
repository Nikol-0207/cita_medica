<?php
// Espera: $colores, $medicos, $idMedico, $medicoSel, $horarios, $calendario,
//         $bloqueosJs, $horariosJs, $feriadosJs, $mensajeExito, $mensajeError
$colores      = is_array($colores ?? null) ? $colores : [];
$medicos      = $medicos ?? [];
$idMedico     = (int)($idMedico ?? 0);
$horarios     = $horarios ?? [];
$calendario   = $calendario ?? ['anio' => (int)date('Y'), 'mes' => (int)date('n'), 'celdas' => [], 'feriados' => []];
$mensajeExito = $mensajeExito ?? null;
$mensajeError = $mensajeError ?? null;

$anio = (int)$calendario['anio'];
$mes  = (int)$calendario['mes'];
$meses = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio',
          7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];
$nombreMes = $meses[$mes] ?? '';

$urlMes = function ($y, $m) use ($idMedico) {
    $q = ['route' => 'bloqueo_agenda', 'mes' => sprintf('%04d-%02d', $y, $m)];
    if ($idMedico > 0) {
        $q['medico'] = $idMedico;
    }
    return 'index.php?' . http_build_query($q);
};
$mesAnterior = $mes === 1 ? [$anio - 1, 12] : [$anio, $mes - 1];
$mesSiguiente = $mes === 12 ? [$anio + 1, 1] : [$anio, $mes + 1];

$h = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES);
$jsonDatos = json_encode([
    'hoy'      => date('Y-m-d'),
    'horarios' => $horariosJs ?? [],
    'bloqueos' => $bloqueosJs ?? [],
    'feriados' => $feriadosJs ?? [],
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bloqueo de Agenda - Clínica Vida Salud</title>
    <link rel="stylesheet" href="css/admin.css?v=20261217-1">
    <style>
        :root {
            --primary: <?= $h($colores['primary'] ?? '#0D9488') ?>;
            --sidebar-bg: <?= $h($colores['sidebar_bg'] ?? '#0F172A') ?>;
            --neutral: <?= $h($colores['neutral'] ?? '#64748B') ?>;
            --bg-main: <?= $h($colores['bg_main'] ?? '#F8FAFC') ?>;
        }
        .sidebar { background-color: var(--sidebar-bg) !important; }
        .bloqueo-page .panel-azul { max-width: none; }
        .bloqueo-top-grid {
            display: grid;
            grid-template-columns: minmax(0, 1.35fr) minmax(260px, .65fr);
            gap: 20px;
            align-items: start;
        }
        .bloqueo-top-grid .panel-box { margin-bottom: 20px; }
        .cal-mes-nav { display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .cal-mes-nav a {
            text-decoration: none; font-size: 12px; font-weight: 700;
            padding: 5px 9px; border: 1px solid #CBD5E1; border-radius: 6px;
            color: #334155; background: #fff;
        }
        .cal-mes-nav a:hover { border-color: var(--primary); color: var(--primary); }
        .cal-dias-cabecera {
            display: grid; grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 6px; margin-bottom: 6px;
        }
        .cal-dias-cabecera span {
            text-align: center; font-size: 11px; font-weight: 800;
            color: #64748B; text-transform: uppercase; letter-spacing: .3px;
            padding-bottom: 4px;
        }
        .cal-mes-grid {
            display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px;
        }
        .cal-dia {
            min-height: 66px; padding: 6px 7px; background: #fff;
            border: 1px solid #E2E8F0; border-radius: 8px;
            display: flex; flex-direction: column; align-items: flex-start; gap: 2px;
            position: relative; overflow: hidden;
        }
        .cal-dia.cal-vacio { background: #F8FAFC; border-style: dashed; }
        .cal-dia-num { font-size: 14px; font-weight: 800; color: #1E293B; line-height: 1.1; }
        .cal-dia.finde .cal-dia-num { color: #94A3B8; }
        .cal-dia.hoy {
            border-color: var(--primary);
            background: #F0FDFA;
            box-shadow: inset 0 0 0 2px rgba(13, 148, 136, .25);
        }
        .cal-dia.hoy .cal-dia-num { color: var(--primary); }
        .cal-tag-hoy {
            font-size: 9px; font-weight: 800; text-transform: uppercase;
            color: #fff; background: var(--primary); border-radius: 10px;
            padding: 1px 6px; line-height: 1.35;
        }
        .cal-dia.feriado { background: #FEF2F2; border-color: #FCA5A5; }
        .cal-dia.feriado .cal-dia-num { color: #B91C1C; }
        .cal-dia-nota {
            font-size: 9px; line-height: 1.2; font-weight: 700;
            max-width: 100%; overflow: hidden; text-overflow: ellipsis;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
        }
        .cal-dia-nota.feriado { color: #B91C1C; }
        .cal-dia-nota.bloqueado { color: #92400E; }
        .cal-dia.bloqueado { background: #FFFBEB; border-color: #FCD34D; }
        .cal-dia.bloqueo-global {
            background: #FEF2F2;
            border-color: #FCA5A5;
        }
        .cal-dia.bloqueo-global .cal-dia-num { color: #B91C1C; }
        .cal-dia-nota.global { color: #B91C1C; }
        .bloqueo-leyenda {
            display: flex; flex-direction: column; gap: 8px;
            margin-bottom: 14px; padding-bottom: 12px; border-bottom: 1px solid #E2E8F0;
            font-size: 13px; color: #334155;
        }
        .bloqueo-leyenda-item { display: flex; align-items: center; gap: 8px; }
        .bloqueo-punto { width: 11px; height: 11px; border-radius: 50%; display: inline-block; flex: 0 0 auto; }
        .feriados-lista { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 9px; }
        .feriados-lista li { display: flex; gap: 8px; align-items: flex-start; font-size: 13px; color: #334155; line-height: 1.35; }
        .feriado-punto { width: 9px; height: 9px; border-radius: 50%; background: #DC2626; margin-top: 4px; flex: 0 0 auto; }
        .feriados-lista strong { color: #B91C1C; }
        .btn-bloqueo, .btn-bloqueo-general { padding: 7px 14px; font-size: 13px; }
        .bloqueo-medico-form { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .bloqueo-medico-form select { min-width: 240px; }

        /* Modal de bloqueo */
        dialog.bloqueo-dlg { max-width: 720px; width: calc(100% - 30px); max-height: 94vh; }
        .bloqueo-dlg .dlg-body { padding: 18px 20px; overflow-y: auto; max-height: 68vh; }
        .bloqueo-dlg .dlg-footer { flex-wrap: wrap; }
        .bloqueo-info {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 10px 14px; padding: 11px 13px; background: #F8FAFC;
            border: 1px solid #E2E8F0; border-radius: 8px; margin-bottom: 14px;
        }
        .bloqueo-info span { display: block; font-size: 11px; color: #64748B; text-transform: uppercase; letter-spacing: .3px; margin-bottom: 2px; }
        .bloqueo-info strong { font-size: 13px; color: #0F172A; }
        .bloqueo-todos-caja {
            border: 1px dashed #CBD5E1; border-radius: 8px; padding: 10px 12px;
            background: #F8FAFC; margin-bottom: 14px;
        }
        .bloqueo-todos-label { font-size: 14px; }
        .bloqueo-todos-caja .hint { margin: 5px 0 0 28px; }
        .bloqueo-cal-nav {
            display: flex; align-items: center; justify-content: space-between;
            gap: 10px; margin-bottom: 10px;
        }
        .bloqueo-cal-nav strong { font-size: 15px; color: #1E293B; text-transform: capitalize; }
        .bloqueo-dias-cabecera {
            display: grid; grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 5px; margin-bottom: 5px;
        }
        .bloqueo-dias-cabecera span {
            text-align: center; font-size: 10px; font-weight: 800;
            color: #64748B; text-transform: uppercase;
        }
        .bloqueo-cal-grid {
            display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 5px;
        }
        .bloqueo-dia-vacio { min-height: 56px; }
        .bloqueo-dia {
            min-height: 56px; border: 1px solid #E2E8F0; border-radius: 8px;
            background: #fff; padding: 4px 3px; display: flex; flex-direction: column;
            align-items: center; justify-content: center; gap: 2px;
            font-size: 13px; color: #1E293B; user-select: none;
        }
        label.bloqueo-dia { cursor: pointer; }
        label.bloqueo-dia:hover { border-color: var(--primary); background: #F0FDFA; }
        .bloqueo-dia input[type="checkbox"] { width: 15px; height: 15px; accent-color: var(--primary); cursor: pointer; }
        .bloqueo-dia input[type="checkbox"]:disabled { cursor: not-allowed; }
        .bloqueo-dia-num { font-weight: 800; line-height: 1.1; }
        .bloqueo-dia-nota { font-size: 8px; font-weight: 800; text-transform: uppercase; letter-spacing: .2px; line-height: 1.1; text-align: center; }
        .bloqueo-dia.hoy { border-color: var(--primary); box-shadow: inset 0 0 0 2px rgba(13, 148, 136, .22); }
        .bloqueo-dia.feriado { background: #FEF2F2; border-color: #FCA5A5; }
        .bloqueo-dia.feriado .bloqueo-dia-num,
        .bloqueo-dia.feriado .bloqueo-dia-nota { color: #B91C1C; }
        .bloqueo-dia.bloqueado { background: #FFFBEB; border-color: #FCD34D; }
        .bloqueo-dia.bloqueado .bloqueo-dia-num,
        .bloqueo-dia.bloqueado .bloqueo-dia-nota { color: #92400E; }
        .bloqueo-dia.fuera { background: #F8FAFC; color: #94A3B8; opacity: .65; }
        label.bloqueo-dia:has(input:checked) {
            border-color: var(--primary);
            background: #F0FDFA;
            box-shadow: inset 0 0 0 2px rgba(13, 148, 136, .22);
        }
        .bloqueo-error { color: #BE123C; font-size: 13px; min-height: 18px; margin: 10px 0 0; }
        .bloqueo-campo {
            display: flex; flex-direction: column; gap: 5px;
            font-size: 13px; font-weight: 700; color: #334155; margin-bottom: 14px;
        }
        .bloqueo-campo input[type="text"],
        .bloqueo-campo input[type="date"],
        .bloqueo-campo input[type="time"] {
            width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1;
            border-radius: 7px; font-size: 13px; color: #0F172A; background: #fff;
        }
        .bloqueo-campo input:focus {
            outline: none; border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(13, 148, 136, .14);
        }
        .bloqueo-general-medicos {
            padding: 12px 13px; background: #F8FAFC; border: 1px solid #E2E8F0;
            border-radius: 8px; margin-bottom: 14px;
        }
        .bloqueo-general-medicos .btn { padding: 7px 13px; font-size: 13px; }
        .bloqueo-general-medicos .btn:disabled {
            opacity: .55; cursor: not-allowed;
        }
        .bloqueo-general-lista {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 8px; margin-top: 11px; max-height: 190px; overflow-y: auto;
        }
        .bloqueo-general-lista[hidden] { display: none; }
        .bloqueo-medico-opcion {
            display: flex; align-items: center; gap: 8px;
            padding: 7px 9px; background: #fff; border: 1px solid #E2E8F0;
            border-radius: 7px; font-size: 13px; color: #334155; cursor: pointer;
        }
        .bloqueo-medico-opcion:hover { border-color: var(--primary); }
        .bloqueo-medico-opcion input { width: 15px; height: 15px; accent-color: var(--primary); }
        .bloqueo-general-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 0 14px;
        }
        .bloqueo-general-horas {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 0 14px;
        }

        @media (max-width: 900px) {
            .bloqueo-top-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 560px) {
            .cal-dia { min-height: 54px; padding: 5px; }
            .bloqueo-dia, .bloqueo-dia-vacio { min-height: 46px; }
            .bloqueo-medico-form select { min-width: 100%; width: 100%; }
        }
    </style>
</head>
<body>
<div class="admin-wrapper">
    <?php $activo = 'bloqueo_agenda'; require __DIR__ . '/../layouts/admin_sidebar.php'; ?>

    <main class="main-content">
        <header class="top-nav">
            <div class="top-title">Sistema de Gestión de Citas Médicas</div>
            <?php require __DIR__ . '/../layouts/user_menu.php'; ?>
        </header>

        <div class="content-body bloqueo-page">
            <h1 class="page-title">Bloqueo de Agenda</h1>

            <?php if (!empty($mensajeExito)): ?>
                <div class="alert-box alert-ok">✓ <?= $h($mensajeExito) ?></div>
            <?php endif; ?>
            <?php if (!empty($mensajeError)): ?>
                <div class="alert-box alert-err"><?= $h($mensajeError) ?></div>
            <?php endif; ?>

            <div class="bloqueo-top-grid">
                <div class="panel-box panel-azul">
                    <div class="panel-header">
                        <h4>Calendario de <?= $h($nombreMes . ' ' . $anio) ?></h4>
                        <div class="cal-mes-nav">
                            <button type="button" class="btn btn-main btn-bloqueo-general" id="btn-bloqueo-general">
                                Bloqueo +
                            </button>
                            <a href="<?= $h($urlMes($mesAnterior[0], $mesAnterior[1])) ?>">← Mes anterior</a>
                            <a href="<?= $h($urlMes((int)date('Y'), (int)date('n'))) ?>">Mes actual</a>
                            <a href="<?= $h($urlMes($mesSiguiente[0], $mesSiguiente[1])) ?>">Mes siguiente →</a>
                        </div>
                    </div>
                    <div class="panel-body">
                        <div class="cal-dias-cabecera">
                            <span>Lun</span><span>Mar</span><span>Mié</span><span>Jue</span>
                            <span>Vie</span><span>Sáb</span><span>Dom</span>
                        </div>
                        <div class="cal-mes-grid">
                            <?php foreach ($calendario['celdas'] as $celda): ?>
                                <?php if ($celda === null): ?>
                                    <div class="cal-dia cal-vacio" aria-hidden="true"></div>
                                <?php else: ?>
                                    <?php
                                        $clases = ['cal-dia'];
                                        if (!empty($celda['finde'])) $clases[] = 'finde';
                                        if (!empty($celda['hoy'])) $clases[] = 'hoy';
                                        if (!empty($celda['feriado'])) $clases[] = 'feriado';
                                        if (!empty($celda['bloqueado'])) $clases[] = 'bloqueado';
                                        if (!empty($celda['bloqueo_global'])) $clases[] = 'bloqueo-global';
                                        $titles = [$celda['fecha']];
                                        if (!empty($celda['hoy'])) $titles[] = 'Hoy';
                                        if (!empty($celda['feriado'])) $titles[] = 'Feriado: ' . $celda['feriado_nombre'];
                                        if (!empty($celda['bloqueado'])) $titles[] = 'Bloqueado: ' . $celda['bloqueo_motivo'];
                                    ?>
                                    <div class="<?= implode(' ', $clases) ?>"
                                         title="<?= $h(implode(' · ', $titles)) ?>">
                                        <span class="cal-dia-num"><?= (int)$celda['dia'] ?></span>
                                        <?php if (!empty($celda['hoy'])): ?>
                                            <span class="cal-tag-hoy">Hoy</span>
                                        <?php endif; ?>
                                        <?php if (!empty($celda['bloqueo_global'])): ?>
                                            <span class="cal-dia-nota global"><?= $h($celda['bloqueo_motivo']) ?></span>
                                        <?php elseif (!empty($celda['feriado'])): ?>
                                            <span class="cal-dia-nota feriado"><?= $h($celda['feriado_nombre']) ?></span>
                                        <?php elseif (!empty($celda['bloqueado'])): ?>
                                            <span class="cal-dia-nota bloqueado">Bloqueado</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <div class="panel-box panel-azul">
                    <div class="panel-header">
                        <h4>Feriados</h4>
                    </div>
                    <div class="panel-body">
                        <div class="bloqueo-leyenda">
                            <span class="bloqueo-leyenda-item">
                                <span class="bloqueo-punto" style="background: <?= $h($colores['primary'] ?? '#0D9488') ?>"></span>
                                Día de hoy
                            </span>
                            <span class="bloqueo-leyenda-item">
                                <span class="bloqueo-punto" style="background: #DC2626"></span>
                                Feriado o bloqueo de todos los médicos
                            </span>
                            <span class="bloqueo-leyenda-item">
                                <span class="bloqueo-punto" style="background: #F59E0B"></span>
                                Día con bloqueo
                            </span>
                        </div>

                        <?php if (empty($calendario['feriados'])): ?>
                            <p class="placeholder-text">No hay feriados en este mes.</p>
                        <?php else: ?>
                            <ul class="feriados-lista">
                                <?php foreach ($calendario['feriados'] as $fechaFeriado => $nombreFeriado): ?>
                                    <li>
                                        <span class="feriado-punto" aria-hidden="true"></span>
                                        <span>
                                            <strong><?= $h(date('d/m/Y', strtotime($fechaFeriado))) ?></strong><br>
                                            <?= $h($nombreFeriado) ?>
                                        </span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="panel-box panel-azul" id="agenda-medico">
                <div class="panel-header">
                    <h4>Agenda de Médico</h4>
                    <form method="GET" action="index.php" class="bloqueo-medico-form">
                        <input type="hidden" name="route" value="bloqueo_agenda">
                        <input type="hidden" name="mes" value="<?= $h(sprintf('%04d-%02d', $anio, $mes)) ?>">
                        <label for="select-medico">Médico:</label>
                        <select id="select-medico" name="medico" class="form-select" onchange="this.form.submit()">
                            <option value="">Seleccione un médico</option>
                            <?php foreach ($medicos as $m): ?>
                                <option value="<?= (int)$m['id_medico'] ?>"
                                    <?= (int)$m['id_medico'] === $idMedico ? 'selected' : '' ?>>
                                    Dr(a). <?= $h($m['nombres'] . ' ' . $m['apellidos']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <noscript><button type="submit" class="btn btn-main">Ver agenda</button></noscript>
                    </form>
                </div>
                <div class="panel-body">
                    <?php if ($idMedico <= 0): ?>
                        <p class="placeholder-text">Seleccione un médico para ver sus horarios disponibles.</p>
                    <?php elseif (empty($horarios)): ?>
                        <p class="placeholder-text">Este médico no tiene horarios disponibles (activos y vigentes).</p>
                    <?php else: ?>
                        <div class="tabla-wrap">
                            <table class="tabla">
                                <thead>
                                    <tr>
                                        <th>Horario</th>
                                        <th>Especialidad</th>
                                        <th>Rango de fechas disponible</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($horarios as $hFila): ?>
                                        <tr>
                                            <td><?= $h($hFila['etiqueta_horario']) ?></td>
                                            <td><?= $h($hFila['especialidad']) ?></td>
                                            <td><?= $h($hFila['rango_fechas']) ?></td>
                                            <td>
                                                <span class="badge-estado badge-activo"><?= $h($hFila['estado_visible']) ?></span>
                                            </td>
                                            <td>
                                                <button type="button"
                                                        class="btn btn-main btn-bloqueo"
                                                        data-id-horario="<?= (int)$hFila['id_horario'] ?>">
                                                    Bloqueo
                                                </button>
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

<dialog id="modal-bloqueo" class="modal-dlg bloqueo-dlg" aria-labelledby="bloqueo-titulo">
    <div class="dlg-header">
        <h3 id="bloqueo-titulo">Bloqueo de agenda</h3>
        <button type="button" class="dlg-close" id="btn-cerrar-bloqueo" aria-label="Cerrar">×</button>
    </div>
    <form method="POST" action="index.php?route=bloqueo_agenda_guardar" id="form-bloqueo" novalidate>
        <input type="hidden" name="id_horario" id="bloqueo-id-horario" value="">
        <input type="hidden" name="id_medico" id="bloqueo-id-medico" value="">
        <input type="hidden" name="volver_mes" value="<?= $h(sprintf('%04d-%02d', $anio, $mes)) ?>">
        <div id="bloqueo-fechas-ocultas"></div>

        <div class="dlg-body">
            <div id="bloqueo-info" class="bloqueo-info"></div>

            <div class="bloqueo-todos-caja">
                <label class="check-label bloqueo-todos-label">
                    <input type="checkbox" name="bloquear_todos" id="bloqueo-todos" value="1">
                    <span>Bloquear todos los días</span>
                </label>
                <p class="hint">Se guarda la hora de inicio y fin del horario. Si marca esta casilla se registra un solo bloqueo desde la primera hasta la última fecha disponible del horario dentro de su vigencia.</p>
            </div>

            <label class="bloqueo-campo" for="bloqueo-motivo">
                Motivo
                <input type="text" name="motivo" id="bloqueo-motivo" maxlength="200"
                       placeholder="Opcional: motivo del bloqueo">
            </label>

            <div class="bloqueo-cal-nav">
                <button type="button" class="btn-editar" id="bloqueo-mes-anterior" aria-label="Mes anterior">←</button>
                <strong id="bloqueo-mes-label"></strong>
                <button type="button" class="btn-editar" id="bloqueo-mes-siguiente" aria-label="Mes siguiente">→</button>
            </div>

            <div class="bloqueo-dias-cabecera">
                <span>Lun</span><span>Mar</span><span>Mié</span><span>Jue</span>
                <span>Vie</span><span>Sáb</span><span>Dom</span>
            </div>
            <div id="bloqueo-calendario" class="bloqueo-cal-grid"></div>
            <p class="bloqueo-error" id="bloqueo-error"></p>
        </div>

        <div class="dlg-footer">
            <button type="button" class="btn btn-sec" id="btn-cancelar-bloqueo">Cancelar</button>
            <button type="submit" class="btn btn-main">Guardar bloqueo</button>
        </div>
    </form>
</dialog>

<dialog id="modal-bloqueo-general" class="modal-dlg bloqueo-dlg" aria-labelledby="bloqueo-general-titulo">
    <div class="dlg-header">
        <h3 id="bloqueo-general-titulo">Nuevo bloqueo</h3>
        <button type="button" class="dlg-close" id="btn-cerrar-bloqueo-general" aria-label="Cerrar">×</button>
    </div>
    <form method="POST" action="index.php?route=bloqueo_agenda_general_guardar"
          id="form-bloqueo-general" novalidate>
        <input type="hidden" name="volver_mes" value="<?= $h(sprintf('%04d-%02d', $anio, $mes)) ?>">
        <input type="hidden" name="volver_medico" value="<?= $idMedico > 0 ? (int)$idMedico : '' ?>">

        <div class="dlg-body">
            <div class="bloqueo-todos-caja">
                <label class="check-label bloqueo-todos-label">
                    <input type="checkbox" name="bloquear_todos_medicos" id="general-todos-medicos" value="1">
                    <span>Todos los médicos</span>
                </label>
                <p class="hint">Si marca esta opción el bloqueo se aplicará a la agenda de todos los médicos.</p>
            </div>

            <div class="bloqueo-general-medicos">
                <button type="button" class="btn btn-sec" id="btn-escoger-medicos" aria-expanded="false">
                    Escoger médico
                </button>
                <div id="general-medicos-lista" class="bloqueo-general-lista" hidden>
                    <?php if (empty($medicos)): ?>
                        <p class="placeholder-text">No hay médicos activos.</p>
                    <?php else: ?>
                        <?php foreach ($medicos as $m): ?>
                            <label class="bloqueo-medico-opcion">
                                <input type="checkbox" name="medicos[]" value="<?= (int)$m['id_medico'] ?>">
                                <span>Dr(a). <?= $h($m['nombres'] . ' ' . $m['apellidos']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bloqueo-general-grid">
                <label class="bloqueo-campo" for="general-fecha-desde">
                    Fecha de bloqueo desde
                    <input type="date" name="fecha_desde" id="general-fecha-desde"
                           value="<?= $h(date('Y-m-d')) ?>" required>
                </label>
                <label class="bloqueo-campo" for="general-fecha-hasta">
                    Fecha de bloqueo hasta
                    <input type="date" name="fecha_hasta" id="general-fecha-hasta"
                           value="<?= $h(date('Y-m-d')) ?>" required>
                </label>
            </div>

            <div class="bloqueo-todos-caja">
                <label class="check-label bloqueo-todos-label">
                    <input type="checkbox" name="todo_dia" id="general-todo-dia" value="1">
                    <span>Todo el día</span>
                </label>
                <p class="hint">Si marca esta opción se muestra de 00:00 a 23:59 y el bloqueo se guarda para todo el día sin horas específicas.</p>
            </div>

            <div class="bloqueo-general-horas">
                <label class="bloqueo-campo" for="general-hora-inicio">
                    Hora inicio
                    <input type="time" name="hora_inicio" id="general-hora-inicio" value="00:00">
                </label>
                <label class="bloqueo-campo" for="general-hora-fin">
                    Hora fin
                    <input type="time" name="hora_fin" id="general-hora-fin" value="23:59">
                </label>
            </div>

            <label class="bloqueo-campo" for="general-motivo">
                Motivo
                <input type="text" name="motivo" id="general-motivo" maxlength="200"
                       placeholder="Ej. Feriado institucional, capacitación, mantenimiento..." required>
            </label>

            <p class="bloqueo-error" id="general-error"></p>
        </div>

        <div class="dlg-footer">
            <button type="button" class="btn btn-sec" id="btn-cancelar-bloqueo-general">Cancelar</button>
            <button type="submit" class="btn btn-main">Guardar bloqueo</button>
        </div>
    </form>
</dialog>

<script>
window.BLOQUEO_AGENDA = <?= $jsonDatos ?>;
(function () {
    var data       = window.BLOQUEO_AGENDA || {};
    var horarios   = data.horarios || [];
    var bloqueos   = data.bloqueos || [];
    var feriados   = data.feriados || {};
    var hoy        = data.hoy || '';

    var modal      = document.getElementById('modal-bloqueo');
    var form       = document.getElementById('form-bloqueo');
    var info       = document.getElementById('bloqueo-info');
    var calWrap    = document.getElementById('bloqueo-calendario');
    var mesLabel   = document.getElementById('bloqueo-mes-label');
    var errorBox   = document.getElementById('bloqueo-error');
    var todosCheck = document.getElementById('bloqueo-todos');
    var hiddenWrap = document.getElementById('bloqueo-fechas-ocultas');

    var generalModal    = document.getElementById('modal-bloqueo-general');
    var generalForm     = document.getElementById('form-bloqueo-general');
    var generalTodos    = document.getElementById('general-todos-medicos');
    var generalBtnEsc   = document.getElementById('btn-escoger-medicos');
    var generalLista    = document.getElementById('general-medicos-lista');
    var generalTodoDia  = document.getElementById('general-todo-dia');
    var generalHoraIni  = document.getElementById('general-hora-inicio');
    var generalHoraFin  = document.getElementById('general-hora-fin');
    var generalFechaIni = document.getElementById('general-fecha-desde');
    var generalFechaFin = document.getElementById('general-fecha-hasta');
    var generalMotivo   = document.getElementById('general-motivo');
    var generalError    = document.getElementById('general-error');

    var horarioActual = null;
    var vista = { y: 0, m: 0 };
    var seleccion = {};

    var MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
                 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function pad2(n) { return n < 10 ? '0' + n : '' + n; }
    function ymd(y, m, d) { return y + '-' + pad2(m + 1) + '-' + pad2(d); }
    function horaMin(h) {
        if (!h) { return null; }
        var p = String(h).split(':');
        if (p.length < 2) { return null; }
        return parseInt(p[0], 10) * 60 + parseInt(p[1], 10);
    }

    function bloqueoAplica(b, fecha) {
        if (!horarioActual) { return false; }
        if (b.desde && fecha < b.desde) { return false; }
        if (b.hasta && fecha > b.hasta) { return false; }
        if (b.id_medico !== null && b.id_medico !== undefined
            && Number(b.id_medico) !== Number(horarioActual.id_medico)) {
            return false;
        }
        if (b.todo_dia) { return true; }
        var hi = horaMin(horarioActual.hora_inicio);
        var hf = horaMin(horarioActual.hora_fin);
        var bi = horaMin(b.hora_inicio);
        var bf = horaMin(b.hora_fin);
        if (hi === null || hf === null || bi === null || bf === null) { return true; }
        return hi < bf && hf > bi;
    }

    function buscarBloqueo(fecha) {
        for (var i = 0; i < bloqueos.length; i++) {
            if (bloqueoAplica(bloqueos[i], fecha)) { return bloqueos[i]; }
        }
        return null;
    }

    function esSeleccionable(fecha, dow) {
        if (!horarioActual) { return false; }
        if (dow !== Number(horarioActual.dia_semana_num)) { return false; }
        if (fecha < hoy) { return false; }
        if (horarioActual.fecha_inicio && fecha < horarioActual.fecha_inicio) { return false; }
        if (horarioActual.fecha_fin && fecha > horarioActual.fecha_fin) { return false; }
        return true;
    }

    function syncHidden() {
        hiddenWrap.innerHTML = '';
        Object.keys(seleccion).sort().forEach(function (fecha) {
            var inp = document.createElement('input');
            inp.type  = 'hidden';
            inp.name  = 'fechas[]';
            inp.value = fecha;
            hiddenWrap.appendChild(inp);
        });
    }

    function renderCal() {
        if (!horarioActual) { return; }
        var y = vista.y;
        var m = vista.m;
        mesLabel.textContent = MESES[m].charAt(0).toUpperCase() + MESES[m].slice(1) + ' ' + y;

        var primero = new Date(y, m, 1);
        var dowFirst = primero.getDay() || 7;
        var blanks = dowFirst - 1;
        var total = new Date(y, m + 1, 0).getDate();
        var html = '';
        var i;

        for (i = 0; i < blanks; i++) {
            html += '<div class="bloqueo-dia-vacio"></div>';
        }
        for (var d = 1; d <= total; d++) {
            var fecha = ymd(y, m, d);
            var dow = new Date(y, m, d).getDay() || 7;
            var feriadoNombre = feriados[fecha] || null;
            var bloq = buscarBloqueo(fecha);
            var sel = esSeleccionable(fecha, dow);
            var clases = ['bloqueo-dia'];
            if (fecha === hoy) { clases.push('hoy'); }
            if (feriadoNombre) { clases.push('feriado'); }
            if (bloq) { clases.push('bloqueado'); }
            if (!sel && !bloq) { clases.push('fuera'); }

            var title = '';
            if (feriadoNombre) { title += 'Feriado: ' + feriadoNombre + '. '; }
            if (bloq) { title += 'Bloqueado: ' + (bloq.motivo || '') + '. '; }
            if (!sel && !bloq) { title += 'No disponible para este horario.'; }

            var inner = '<span class="bloqueo-dia-num">' + d + '</span>';
            if (feriadoNombre) { inner += '<span class="bloqueo-dia-nota">Feriado</span>'; }
            if (bloq) {
                inner += '<span class="bloqueo-dia-nota">Bloqueado</span>';
                html += '<div class="' + clases.join(' ') + '" title="' + esc(title) + '">' + inner + '</div>';
            } else if (sel) {
                var checked = (todosCheck.checked || seleccion[fecha]) ? ' checked' : '';
                var disabled = todosCheck.checked ? ' disabled' : '';
                html += '<label class="' + clases.join(' ') + '" title="' + esc(title) + '">' +
                    '<input type="checkbox" class="bloqueo-dia-check" value="' + fecha + '"' + checked + disabled + '>' +
                    inner + '</label>';
            } else {
                html += '<div class="' + clases.join(' ') + '" title="' + esc(title) + '">' + inner + '</div>';
            }
        }
        var usados = blanks + total;
        while (usados % 7 !== 0) {
            html += '<div class="bloqueo-dia-vacio"></div>';
            usados++;
        }
        calWrap.innerHTML = html;

        calWrap.querySelectorAll('.bloqueo-dia-check').forEach(function (chk) {
            chk.addEventListener('change', function () {
                if (chk.checked) {
                    seleccion[chk.value] = true;
                } else {
                    delete seleccion[chk.value];
                }
                errorBox.textContent = '';
                syncHidden();
            });
        });
    }

    function abrirModal(idHorario) {
        var h = null;
        for (var i = 0; i < horarios.length; i++) {
            if (Number(horarios[i].id_horario) === Number(idHorario)) {
                h = horarios[i];
                break;
            }
        }
        if (!h) { return; }

        horarioActual = h;
        form.elements['id_horario'].value = h.id_horario;
        form.elements['id_medico'].value = h.id_medico;
        form.elements['motivo'].value = '';
        todosCheck.checked = false;
        seleccion = {};
        syncHidden();
        errorBox.textContent = '';

        info.innerHTML =
            '<div><span>Horario</span><strong>' + esc(h.etiqueta) + '</strong></div>' +
            '<div><span>Especialidad</span><strong>' + esc(h.especialidad) + '</strong></div>' +
            '<div><span>Vigencia</span><strong>' + esc(h.rango_fechas) + '</strong></div>';

        var ref = (h.fecha_inicio && h.fecha_inicio > hoy) ? h.fecha_inicio : hoy;
        vista.y = parseInt(ref.slice(0, 4), 10);
        vista.m = parseInt(ref.slice(5, 7), 10) - 1;
        renderCal();

        if (typeof modal.showModal === 'function') {
            modal.showModal();
        } else {
            modal.setAttribute('open', 'open');
        }
    }

    function cerrarModal() {
        if (typeof modal.close === 'function') {
            modal.close();
        } else {
            modal.removeAttribute('open');
        }
    }

    document.querySelectorAll('.btn-bloqueo').forEach(function (btn) {
        btn.addEventListener('click', function () {
            abrirModal(btn.getAttribute('data-id-horario'));
        });
    });

    document.getElementById('btn-cerrar-bloqueo').addEventListener('click', cerrarModal);
    document.getElementById('btn-cancelar-bloqueo').addEventListener('click', cerrarModal);

    document.getElementById('bloqueo-mes-anterior').addEventListener('click', function () {
        vista.m--;
        if (vista.m < 0) { vista.m = 11; vista.y--; }
        renderCal();
    });
    document.getElementById('bloqueo-mes-siguiente').addEventListener('click', function () {
        vista.m++;
        if (vista.m > 11) { vista.m = 0; vista.y++; }
        renderCal();
    });

    todosCheck.addEventListener('change', function () {
        errorBox.textContent = '';
        renderCal();
    });

    form.addEventListener('submit', function (ev) {
        if (!horarioActual) {
            ev.preventDefault();
            return;
        }
        if (!todosCheck.checked && Object.keys(seleccion).length === 0) {
            ev.preventDefault();
            errorBox.textContent = 'Seleccione al menos un día para bloquear o marque «Bloquear todos los días».';
            return;
        }
    });

    /* ---------- Modal general «Bloqueo +» ---------- */

    function abrirGeneral() {
        generalForm.reset();
        generalBtnEsc.disabled = false;
        generalBtnEsc.textContent = 'Escoger médico';
        generalBtnEsc.setAttribute('aria-expanded', 'false');
        generalLista.hidden = true;
        generalLista.querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
            cb.checked = false;
            cb.disabled = false;
        });
        generalHoraIni.disabled = false;
        generalHoraFin.disabled = false;
        generalHoraIni.value = '00:00';
        generalHoraFin.value = '23:59';
        generalError.textContent = '';

        if (typeof generalModal.showModal === 'function') {
            generalModal.showModal();
        } else {
            generalModal.setAttribute('open', 'open');
        }
    }

    function cerrarGeneral() {
        if (typeof generalModal.close === 'function') {
            generalModal.close();
        } else {
            generalModal.removeAttribute('open');
        }
    }

    function actualizarTodosMedicos() {
        var todos = generalTodos.checked;
        generalBtnEsc.disabled = todos;
        generalLista.querySelectorAll('input[type="checkbox"]').forEach(function (cb) {
            cb.disabled = todos;
            if (todos) { cb.checked = false; }
        });
        if (todos) {
            generalLista.hidden = true;
            generalBtnEsc.textContent = 'Escoger médico';
            generalBtnEsc.setAttribute('aria-expanded', 'false');
        }
        generalError.textContent = '';
    }

    function actualizarTodoDia() {
        var todo = generalTodoDia.checked;
        generalHoraIni.disabled = todo;
        generalHoraFin.disabled = todo;
        if (todo) {
            generalHoraIni.value = '00:00';
            generalHoraFin.value = '23:59';
        }
        generalError.textContent = '';
    }

    document.getElementById('btn-bloqueo-general').addEventListener('click', abrirGeneral);
    document.getElementById('btn-cerrar-bloqueo-general').addEventListener('click', cerrarGeneral);
    document.getElementById('btn-cancelar-bloqueo-general').addEventListener('click', cerrarGeneral);

    generalTodos.addEventListener('change', actualizarTodosMedicos);
    generalTodoDia.addEventListener('change', actualizarTodoDia);

    generalBtnEsc.addEventListener('click', function () {
        if (generalBtnEsc.disabled) { return; }
        var mostrar = generalLista.hidden;
        generalLista.hidden = !mostrar;
        generalBtnEsc.setAttribute('aria-expanded', mostrar ? 'true' : 'false');
        generalBtnEsc.textContent = mostrar ? 'Ocultar médicos' : 'Escoger médico';
        generalError.textContent = '';
    });

    generalForm.addEventListener('submit', function (ev) {
        var errores = [];

        if (!generalTodos.checked
            && generalLista.querySelectorAll('input[type="checkbox"]:checked').length === 0) {
            errores.push('Seleccione al menos un médico o marque «Todos los médicos».');
        }
        if (!generalFechaIni.value || !generalFechaFin.value) {
            errores.push('Ingrese la fecha de bloqueo desde y hasta.');
        } else if (generalFechaIni.value > generalFechaFin.value) {
            errores.push('La fecha de bloqueo desde no puede ser posterior a la fecha hasta.');
        }
        if (!generalMotivo.value.trim()) {
            errores.push('Ingrese el motivo del bloqueo.');
        }
        if (!generalTodoDia.checked) {
            if (!generalHoraIni.value || !generalHoraFin.value) {
                errores.push('Ingrese la hora de inicio y fin.');
            } else if (generalHoraIni.value >= generalHoraFin.value) {
                errores.push('La hora de inicio debe ser anterior a la hora de fin.');
            }
        }

        if (errores.length > 0) {
            ev.preventDefault();
            generalError.textContent = errores.join(' ');
        }
    });
})();
</script>
</body>
</html>
