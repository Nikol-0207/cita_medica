<?php
// Agenda semanal de un médico (solo sus horarios y sus citas de la semana).
// Espera: $agendaSemanal, $colores y opcionalmente $agendaRuta, $agendaQuery.
if (empty($agendaSemanal) || empty($agendaSemanal['lunes'])) {
    return;
}

$agendaRuta  = $agendaRuta ?? 'citas';
$agendaQuery = $agendaQuery ?? [];
$colorHorario   = $colores['primary'] ?? '#0D9488';
$colorReservado = '#D97706';
$lunes          = $agendaSemanal['lunes'];
$domingo        = $agendaSemanal['domingo'] ?? date('Y-m-d', strtotime($lunes . ' +6 days'));
$urlAgenda      = function ($fechaSemana) use ($agendaRuta, $agendaQuery) {
    $q = ['route' => $agendaRuta, 'semana' => $fechaSemana];
    foreach ($agendaQuery as $k => $v) {
        if ($v !== '' && $v !== null) {
            $q[$k] = $v;
        }
    }
    return 'index.php?' . http_build_query($q);
};
$semanaAnterior  = date('Y-m-d', strtotime($lunes . ' -7 days'));
$semanaSiguiente = date('Y-m-d', strtotime($lunes . ' +7 days'));
?>
<style>
    /* ---- Agenda semanal del médico ---- */
    .cal-resumen { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-bottom: 12px; }
    .cal-dato {
        background: #fff; border: 1px solid #E2E8F0; border-radius: 6px;
        padding: 6px 12px; font-size: 13px; color: #475569;
    }
    .cal-dato strong { color: var(--primary); font-size: 15px; }
    .cal-semana-nav { display: inline-flex; align-items: center; gap: 6px; margin-left: auto; }
    .cal-semana-nav a {
        text-decoration: none; font-size: 12px; font-weight: 700;
        padding: 5px 10px; border: 1px solid #CBD5E1; border-radius: 6px;
        color: #334155; background: #fff;
    }
    .cal-semana-nav a:hover { border-color: var(--primary); color: var(--primary); }
    .cal-leyenda { display: flex; flex-wrap: wrap; gap: 8px 18px; margin-bottom: 14px; font-size: 13px; color: #334155; }
    .cal-leyenda-item { display: inline-flex; align-items: center; gap: 6px; }
    .cal-punto { width: 11px; height: 11px; border-radius: 50%; display: inline-block; }
    .cal-wrap { border: 1px solid #E2E8F0; border-radius: 8px; overflow: auto; max-height: 560px; }
    .cal-grid { min-width: 900px; }
    .cal-grid thead th {
        position: sticky; top: 0; z-index: 2;
        background: #F1F5F9; border-bottom: 2px solid #E2E8F0;
        text-align: center; font-size: 12px; color: #334155; padding: 9px 8px;
    }
    .cal-grid tbody td { border: 1px solid #EEF2F7; padding: 4px; vertical-align: top; }
    .cal-hora {
        width: 108px; min-width: 108px; text-align: center;
        font-size: 12px; font-weight: 700; color: #475569; background: #F8FAFC;
    }
    .cal-celda { min-width: 110px; }
    .cal-vacia { background: repeating-linear-gradient(135deg, #FBFCFD, #FBFCFD 6px, #F4F6F8 6px, #F4F6F8 12px); }
    .cal-bloque {
        border-left: 3px solid; border-radius: 4px;
        padding: 5px 7px; margin-bottom: 4px; font-size: 12px; line-height: 1.35;
    }
    .cal-bloque:last-child { margin-bottom: 0; }
    .cal-bloque-nombre { font-weight: 700; color: #0F172A; font-size: 12px; }
    .cal-bloque-esp { color: #475569; font-size: 11px; }
    .cal-bloque-hora { color: #64748B; font-size: 11px; }
</style>

<div class="panel-box panel-azul">
    <div class="panel-header">
        <h4>Mi agenda semanal</h4>
        <span class="cal-semana-nav">
            <a href="<?= htmlspecialchars($urlAgenda($semanaAnterior), ENT_QUOTES) ?>">← Semana anterior</a>
            <a href="<?= htmlspecialchars($urlAgenda(date('Y-m-d')), ENT_QUOTES) ?>">Esta semana</a>
            <a href="<?= htmlspecialchars($urlAgenda($semanaSiguiente), ENT_QUOTES) ?>">Semana siguiente →</a>
        </span>
    </div>
    <div class="panel-body">
        <?php if (empty($agendaSemanal['filas'])): ?>
            <p class="placeholder-text">
                No tienes horarios de atención activos ni citas para la semana del
                <?= date('d/m/Y', strtotime($lunes)) ?> al <?= date('d/m/Y', strtotime($domingo)) ?>.
            </p>
        <?php else: ?>
            <div class="cal-resumen">
                <span class="cal-dato"><strong><?= count($agendaSemanal['horarios'] ?? []) ?></strong> horarios</span>
                <span class="cal-dato"><strong><?= count($agendaSemanal['citas'] ?? []) ?></strong> citas en la semana</span>
                <span class="cal-dato">
                    Semana del <strong><?= date('d/m/Y', strtotime($lunes)) ?></strong>
                    al <?= date('d/m/Y', strtotime($domingo)) ?>
                </span>
            </div>

            <div class="cal-leyenda">
                <span class="cal-leyenda-item">
                    <span class="cal-punto" style="background: <?= htmlspecialchars($colorHorario) ?>"></span>
                    Horario de atención
                </span>
                <span class="cal-leyenda-item">
                    <span class="cal-punto" style="background: <?= $colorReservado ?>"></span>
                    Hora reservada
                </span>
            </div>

            <div class="tabla-wrap cal-wrap">
                <table class="tabla cal-grid">
                    <thead>
                        <tr>
                            <th class="cal-hora">Hora</th>
                            <?php foreach ($agendaSemanal['dias'] as $dia): ?>
                                <th><?= htmlspecialchars(mb_strtoupper($dia)) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($agendaSemanal['filas'] as $i => $fila): ?>
                            <tr>
                                <td class="cal-hora"><?= htmlspecialchars($fila['etiqueta']) ?></td>
                                <?php foreach ($agendaSemanal['dias'] as $d => $dia): ?>
                                    <?php
                                        $bloques  = $agendaSemanal['celdas'][$d][$i] ?? [];
                                        $reservas = $agendaSemanal['reservadas'][$d][$i] ?? [];
                                    ?>
                                    <td class="cal-celda<?= (empty($bloques) && empty($reservas)) ? ' cal-vacia' : '' ?>">
                                        <?php foreach ($bloques as $b): ?>
                                            <div class="cal-bloque"
                                                 style="border-left-color: <?= htmlspecialchars($colorHorario) ?>; background: <?= htmlspecialchars($colorHorario) ?>1A;">
                                                <div class="cal-bloque-nombre">Disponible</div>
                                                <div class="cal-bloque-esp"><?= htmlspecialchars(mb_strtoupper($b['especialidad'])) ?></div>
                                                <div class="cal-bloque-hora">
                                                    <?= htmlspecialchars($b['inicio']) ?> - <?= htmlspecialchars($b['fin']) ?>
                                                    · <?= (int)$b['duracion'] ?> min
                                                    · <?= (int)$b['fichas'] ?> fichas
                                                </div>
                                            </div>
                                        <?php endforeach; ?>

                                        <?php foreach ($reservas as $r): ?>
                                            <div class="cal-bloque"
                                                 style="border-left-color: <?= $colorReservado ?>; background: <?= $colorReservado ?>1A;">
                                                <div class="cal-bloque-nombre"><?= htmlspecialchars($r['paciente']) ?></div>
                                                <div class="cal-bloque-esp">
                                                    <?= htmlspecialchars($r['codigo']) ?>
                                                    · <?= htmlspecialchars($r['estado']) ?>
                                                </div>
                                                <div class="cal-bloque-hora">
                                                    <?= date('d/m', strtotime($r['fecha'])) ?>
                                                    · <?= htmlspecialchars(substr($r['hora_inicio'], 0, 5)) ?> - <?= htmlspecialchars(substr($r['hora_fin'], 0, 5)) ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
