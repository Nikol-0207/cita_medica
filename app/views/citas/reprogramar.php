<?php
// Espera: $cita, $reprogramable, $horarios, $horario, $idHorario, $fecha,
//         $fichas, $errorDisp, $colores, $mensajeExito, $mensajeError.
$cita          = $cita ?? [];
$reprogramable = $reprogramable ?? false;
$horarios      = $horarios ?? [];
$horario       = $horario ?? null;
$fichas        = $fichas ?? [];
$errorDisp     = $errorDisp ?? null;
$diaBloqueado  = $diaBloqueado ?? false;
$idCita        = (int)($cita['id_cita'] ?? 0);
$horarioSel    = (int)($horario['id_horario'] ?? 0);
$fecha         = $fecha ?? '';

$libres    = count(array_filter($fichas, fn($f) => !$f['ocupada']));
$ocupadas  = count($fichas) - $libres;
$paciente  = trim(($cita['paciente_nombres'] ?? '') . ' ' . ($cita['paciente_apellidos'] ?? ''));
$medico    = trim(($cita['medico_nombres'] ?? '') . ' ' . ($cita['medico_apellidos'] ?? ''));
$fechaCita = !empty($cita['fecha']) ? date('d/m/Y', strtotime($cita['fecha'])) : '—';
$horaCita  = substr((string)($cita['hora_inicio'] ?? ''), 0, 5)
    . ' - ' . substr((string)($cita['hora_fin'] ?? ''), 0, 5);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reprogramar cita - Clínica Vida Salud</title>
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
        .badge-confirmada  { background: #CCFBF1; color: #115E59; }

        .fichas-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 14px; }
        .ficha {
            border: 1px solid #E2E8F0; border-radius: 8px; background: #fff;
            padding: 12px 14px; display: flex; flex-direction: column; gap: 8px;
        }
        .ficha-hora { font-size: 17px; font-weight: 800; color: #0F172A; }
        .ficha-meta { font-size: 12px; color: #64748B; }
        .ficha-libre { border-color: #99F6E4; background: #F0FDFA; }
        .ficha-ocupada { background: #F8FAFC; border-color: #E2E8F0; opacity: .85; }
        .ficha .btn { width: 100%; padding: 8px; font-size: 13px; }
        .resumen-fichas { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; font-size: 14px; margin-bottom: 14px; }
        .dato { background: #fff; border: 1px solid #E2E8F0; border-radius: 6px; padding: 7px 12px; }
        .dato strong { color: var(--primary); }
        .resumen-cita {
            display: grid; grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px 20px; font-size: 14px;
        }
        .resumen-cita div { padding: 9px 12px; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 6px; }
        .resumen-cita span { display: block; color: #64748B; font-size: 12px; margin-bottom: 2px; }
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
            <h1 class="page-title">Reprogramar cita</h1>

            <?php if (!empty($mensajeExito)): ?>
                <div class="alert-box alert-ok">✓ <?= htmlspecialchars($mensajeExito) ?></div>
            <?php endif; ?>
            <?php if (!empty($mensajeError)): ?>
                <div class="alert-box alert-err"><?= htmlspecialchars($mensajeError) ?></div>
            <?php endif; ?>
            <?php if (!empty($errorDisp)): ?>
                <div class="alert-box alert-err"><?= htmlspecialchars($errorDisp) ?></div>
            <?php endif; ?>

            <div class="panel-box panel-azul">
                <div class="panel-header">
                    <h4>Cita <?= htmlspecialchars($cita['codigo'] ?? '') ?></h4>
                </div>
                <div class="panel-body">
                    <div class="resumen-cita">
                        <div><span>Paciente</span><?= htmlspecialchars($paciente) ?> · CI <?= htmlspecialchars($cita['paciente_ci'] ?? '') ?></div>
                        <div><span>Médico</span>Dr(a). <?= htmlspecialchars($medico) ?></div>
                        <div><span>Especialidad</span><?= htmlspecialchars($cita['especialidad'] ?? '—') ?></div>
                        <div><span>Fecha y hora actual</span><?= htmlspecialchars($fechaCita) ?> · <?= htmlspecialchars($horaCita) ?></div>
                        <div>
                            <span>Estado</span>
                            <span class="badge-estado badge-<?= strtolower(strtr($cita['estado'] ?? '', ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u'])) ?>">
                                <?= htmlspecialchars($cita['estado'] ?? '') ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <?php if (!$reprogramable): ?>
                <div class="panel-box panel-azul" style="margin-top:22px">
                    <div class="panel-body">
                        <p class="placeholder-text">
                            Solo se pueden reprogramar citas Pendientes o Confirmadas que aún no han comenzado.
                        </p>
                        <div class="form-acciones">
                            <a href="index.php?route=citas" class="btn btn-sec">Volver al listado</a>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <form action="index.php" method="GET" class="panel-box panel-azul" style="margin-top:22px">
                    <input type="hidden" name="route" value="citas_reprogramar">
                    <input type="hidden" name="id_cita" value="<?= $idCita ?>">
                    <div class="panel-header">
                        <h4>1. Elija el nuevo horario y la fecha</h4>
                    </div>
                    <div class="panel-body">
                        <?php if (empty($horarios)): ?>
                            <p class="placeholder-text">
                                Este médico no tiene horarios activos vigentes para su especialidad.
                            </p>
                        <?php else: ?>
                            <div class="form-grid">
                                <div class="campo col-6">
                                    <label for="horario">Horario (día, horas y fichas) *</label>
                                    <select id="horario" name="horario" required
                                            onchange="if (this.form.fecha) { this.form.fecha.value = ''; } this.form.submit()">
                                        <option value="">Seleccionar horario</option>
                                        <?php foreach ($horarios as $h): ?>
                                            <option value="<?= (int)$h['id_horario'] ?>"
                                                <?= $horarioSel === (int)$h['id_horario'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars(mb_strtoupper($h['dia_semana'])) ?>
                                                <?= substr($h['hora_inicio'], 0, 5) ?>-<?= substr($h['hora_fin'], 0, 5) ?>
                                                · <?= (int)$h['cantidad_fichas'] ?> fichas
                                                · <?= !empty($h['fecha_fin']) ? 'hasta ' . date('d/m/Y', strtotime($h['fecha_fin'])) : 'sin vencimiento' ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="campo col-6">
                                    <label for="fecha">Nueva fecha de la cita<?= $horario ? ' *' : '' ?></label>
                                    <input type="date" id="fecha" name="fecha"
                                           min="<?= date('Y-m-d') ?>"
                                           <?= !empty($horario['fecha_fin']) ? 'max="' . htmlspecialchars($horario['fecha_fin']) . '"' : '' ?>
                                           value="<?= htmlspecialchars($fecha) ?>"
                                           <?= $horario ? 'required onchange="this.form.submit()"' : 'disabled' ?>>
                                    <?php if ($horario): ?>
                                        <p class="hint">
                                            Debe ser un/a <?= htmlspecialchars($horario['dia_semana']) ?> (día del horario)
                                            <?php if (!empty($horario['fecha_fin'])): ?>
                                                y hasta el <?= date('d/m/Y', strtotime($horario['fecha_fin'])) ?>.
                                            <?php else: ?>
                                                (este horario no tiene fecha límite).
                                            <?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="form-acciones">
                                <a href="index.php?route=citas" class="btn btn-sec">Cancelar</a>
                                <?php if ($horario): ?>
                                    <button type="submit" class="btn btn-main">Ver fichas disponibles</button>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </form>

                <?php if ($horario && $fecha !== ''): ?>
                    <div class="panel-box panel-azul" style="margin-top:22px">
                        <div class="panel-header">
                            <h4>2. Elija la nueva ficha (<?= count($fichas) ?> en total)</h4>
                        </div>
                        <div class="panel-body">
                            <div class="resumen-fichas">
                                <span class="dato"><strong><?= (int)$horario['duracion_cita'] ?></strong> min por cita</span>
                                <span class="dato"><strong><?= $libres ?></strong> libres</span>
                                <span class="dato"><strong><?= $ocupadas ?></strong> ocupadas</span>
                                <span class="dato">
                                    <?= htmlspecialchars(date('d/m/Y', strtotime($fecha))) ?> (<?= htmlspecialchars($horario['dia_semana']) ?>)
                                </span>
                            </div>

                            <?php if (empty($fichas)): ?>
                                <p class="placeholder-text">
                                    <?= $diaBloqueado
                                        ? 'El médico no atiende en esa fecha (día bloqueado). Elija otra fecha.'
                                        : ($fecha === date('Y-m-d')
                                            ? 'Ya no quedan fichas por empezar hoy. Elija otra fecha.'
                                            : 'Ese horario no tiene fichas calculadas para esa fecha.') ?>
                                </p>
                            <?php else: ?>
                                <div class="fichas-grid">
                                    <?php foreach ($fichas as $f): ?>
                                        <div class="ficha <?= $f['ocupada'] ? 'ficha-ocupada' : 'ficha-libre' ?>">
                                            <div class="ficha-hora"><?= htmlspecialchars($f['inicio']) ?> - <?= htmlspecialchars($f['fin']) ?></div>
                                            <?php if ($f['ocupada']): ?>
                                                <span class="badge-estado badge-<?= str_replace(' ', '-', strtr(mb_strtolower($f['estado']), ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n'])) ?>">
                                                    <?= htmlspecialchars($f['estado']) ?>
                                                </span>
                                                <div class="ficha-meta">Ficha no disponible</div>
                                            <?php else: ?>
                                                <div class="ficha-meta">Disponible</div>
                                                <form action="index.php?route=citas_reprogramar_guardar" method="POST"
                                                      onsubmit="return confirm('¿Reprogramar la cita para el <?= date('d/m/Y', strtotime($fecha)) ?> de <?= $f['inicio'] ?> a <?= $f['fin'] ?>?');">
                                                    <input type="hidden" name="id_cita" value="<?= $idCita ?>">
                                                    <input type="hidden" name="horario" value="<?= (int)$horario['id_horario'] ?>">
                                                    <input type="hidden" name="fecha" value="<?= htmlspecialchars($fecha) ?>">
                                                    <input type="hidden" name="hora_inicio" value="<?= htmlspecialchars($f['inicio']) ?>">
                                                    <input type="hidden" name="hora_fin" value="<?= htmlspecialchars($f['fin']) ?>">
                                                    <button type="submit" class="btn btn-main">Reprogramar aquí</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="form-acciones">
                                <a href="index.php?route=citas" class="btn btn-sec">Volver al listado</a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>
</div>
</body>
</html>
