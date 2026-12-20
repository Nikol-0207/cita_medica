<?php
// Espera: $paciente, $cita, $consulta, $receta, $colores
$paciente = $paciente ?? [];
$cita     = $cita ?? [];
$consulta = $consulta ?: null;
$receta   = $receta ?? null;
$colores  = $colores ?? [];

$h = fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES);
$texto = function ($valor) use ($h) {
    if ($valor === null || trim((string)$valor) === '') {
        return '—';
    }
    return nl2br($h($valor));
};
$numero = function ($valor) {
    if ($valor === null || $valor === '') {
        return '—';
    }
    return rtrim(rtrim(number_format((float)$valor, 2, '.', ''), '0'), '.');
};
$fechaCorta = function ($fecha) {
    $ts = !empty($fecha) ? strtotime((string)$fecha) : false;
    return $ts ? date('d/m/Y', $ts) : '—';
};
$fechaHora = function ($fecha) {
    $ts = !empty($fecha) ? strtotime((string)$fecha) : false;
    return $ts ? date('d/m/Y H:i', $ts) : '—';
};

$nombrePaciente = trim(($paciente['nombres'] ?? '') . ' ' . ($paciente['apellidos'] ?? ''));
$medicoNombre   = trim(trim((string)($cita['medico_nombres'] ?? '')) . ' ' . trim((string)($cita['medico_apellidos'] ?? '')));
$especialidad   = trim((string)($cita['especialidad'] ?? '')) ?: '—';
$horaInicio     = substr((string)($cita['hora_inicio'] ?? ''), 0, 5);
$horaFin        = substr((string)($cita['hora_fin'] ?? ''), 0, 5);
$horaCita       = $horaInicio !== '' && $horaFin !== ''
    ? $horaInicio . ' - ' . $horaFin
    : ($horaInicio !== '' ? $horaInicio : '—');

$edadTexto = '—';
if (!empty($paciente['fecha_nacimiento'])) {
    try {
        $nacimiento = new DateTime((string)$paciente['fecha_nacimiento']);
        $hoy        = new DateTime('today');
        if ($nacimiento <= $hoy) {
            $anios     = $nacimiento->diff($hoy)->y;
            $edadTexto = $anios . ($anios === 1 ? ' año' : ' años');
        }
    } catch (Throwable $e) {
        $edadTexto = '—';
    }
}

$recetaMedicamentos = $receta ? trim((string)($receta['medicamentos'] ?? '')) : '';
$recetaIndicaciones = $receta ? trim((string)($receta['indicaciones'] ?? '')) : '';
$tieneReceta        = $receta && ($recetaMedicamentos !== '' || $recetaIndicaciones !== '');

$medicamentos = [];
if ($recetaMedicamentos !== '') {
    foreach (preg_split('/\r\n|\r|\n/', $recetaMedicamentos) as $linea) {
        $linea = trim($linea);
        if ($linea === '') {
            continue;
        }
        $contenido = preg_replace('/^\d+\.\s*/u', '', $linea);
        $partes    = explode(' — ', $contenido);
        $nombreMed = trim((string)array_shift($partes));
        $medicamentos[] = [
            'nombre'  => $nombreMed !== '' ? $nombreMed : $linea,
            'detalle' => implode(' · ', array_map('trim', $partes)),
        ];
    }
}

$primary   = $colores['primary'] ?? '#0D9488';
$sidebarBg = $colores['sidebar_bg'] ?? '#0F172A';
$neutral   = $colores['neutral'] ?? '#64748B';
$bgMain    = $colores['bg_main'] ?? '#F8FAFC';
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
            --primary: <?= $h($primary) ?>;
            --sidebar-bg: <?= $h($sidebarBg) ?>;
            --neutral: <?= $h($neutral) ?>;
            --bg-main: <?= $h($bgMain) ?>;
        }
        .sidebar { background-color: var(--sidebar-bg) !important; }

        .consulta-head {
            display: flex; justify-content: space-between; align-items: flex-start;
            gap: 16px; flex-wrap: wrap; margin-bottom: 20px; padding-bottom: 15px;
            border-bottom: 1px solid #E2E8F0;
        }
        .consulta-head .page-title { margin: 0; padding: 0; border: 0; }
        .consulta-sub { margin: 6px 0 0; color: #64748B; font-size: 14px; }
        .consulta-acciones { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }

        .resumen-cita {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 10px 18px;
        }
        .resumen-cita div {
            background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 6px;
            padding: 9px 12px; font-size: 14px; color: #0F172A;
        }
        .resumen-cita span {
            display: block; color: #64748B; font-size: 12px; margin-bottom: 2px;
        }

        .clinico-valor {
            width: 100%; box-sizing: border-box; min-height: 40px;
            padding: 9px 12px; border: 1px solid #E2E8F0; border-radius: 4px;
            background: #F8FAFC; color: #334155; font-size: 14px;
            line-height: 1.5; word-break: break-word;
        }
        .clinico-valor.largo { min-height: 66px; }

        .receta-panel .panel-body { background: #fff; }
        .receta-doc { max-width: 820px; margin: 0 auto; }
        .receta-top {
            display: flex; justify-content: space-between; align-items: center;
            gap: 16px; padding-bottom: 14px; border-bottom: 2px solid var(--primary);
        }
        .receta-marca { display: flex; align-items: center; gap: 12px; }
        .receta-marca svg { flex: 0 0 auto; }
        .receta-marca strong { display: block; font-size: 20px; color: var(--primary); line-height: 1.15; }
        .receta-marca span { display: block; font-size: 12px; color: #64748B; }
        .receta-titulo { text-align: right; }
        .receta-titulo h2 { margin: 0; font-size: 24px; color: var(--primary); letter-spacing: 1px; }
        .receta-titulo span { font-size: 12px; color: #64748B; }
        .receta-paciente {
            display: grid; grid-template-columns: 2fr 1fr 1fr; gap: 12px;
            margin: 16px 0 18px; padding: 12px 14px; background: #F8FAFC;
            border: 1px solid #E2E8F0; border-radius: 8px;
        }
        .receta-paciente span, .receta-pie span {
            display: block; font-size: 11px; color: #64748B; text-transform: uppercase;
            letter-spacing: .4px; margin-bottom: 2px;
        }
        .receta-paciente strong { font-size: 14px; color: #0F172A; }
        .receta-seccion-titulo { font-size: 13px; font-weight: 700; color: #334155; margin: 0 0 8px; }
        .receta-meds { list-style: none; margin: 0 0 16px; padding: 0; }
        .receta-meds li {
            padding: 9px 0; border-bottom: 1px solid #F1F5F9; font-size: 14px;
            color: #0F172A;
        }
        .receta-meds li:last-child { border-bottom: 0; }
        .receta-meds .med-num { font-weight: 700; color: var(--primary); margin-right: 6px; }
        .receta-meds .med-detalle { display: block; margin-top: 3px; color: #475569; font-size: 13px; }
        .receta-indicaciones {
            padding: 12px 14px; background: #F8FAFC; border-left: 3px solid var(--primary);
            border-radius: 4px; font-size: 14px; line-height: 1.5; color: #334155;
            white-space: pre-wrap;
        }
        .receta-pie {
            display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap;
            margin-top: 22px; padding-top: 12px; border-top: 1px solid #E2E8F0;
        }
        .receta-pie strong { font-size: 14px; color: #0F172A; }

        @media (max-width: 620px) {
            .receta-paciente { grid-template-columns: 1fr 1fr; }
            .receta-paciente > div:first-child { grid-column: 1 / -1; }
        }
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
            <div class="consulta-head">
                <div>
                    <h1 class="page-title">Historial clínico</h1>
                    <p class="consulta-sub">
                        Cita <?= $h($cita['codigo'] ?? '') ?> ·
                        <?= $h($fechaCorta($cita['fecha'] ?? '')) ?> · <?= $h($horaCita) ?>
                    </p>
                </div>
                <div class="consulta-acciones">
                    <a href="index.php?route=historial_clinico&id_paciente=<?= (int)($paciente['id_paciente'] ?? 0) ?>"
                       class="btn btn-sec">← Volver al historial clínico</a>
                </div>
            </div>

            <div class="panel-box panel-azul" style="margin-bottom:22px">
                <div class="panel-header">
                    <h4>Datos del paciente y de la cita</h4>
                    <span class="hint">Vista de solo lectura</span>
                </div>
                <div class="panel-body">
                    <div class="resumen-cita">
                        <div><span>Paciente</span><?= $h($nombrePaciente !== '' ? $nombrePaciente : '—') ?></div>
                        <div><span>Edad</span><?= $h($edadTexto) ?></div>
                        <div><span>CI</span><?= $h($paciente['ci'] ?? '—') ?></div>
                        <div><span>Código</span><?= $h($paciente['codigo'] ?? ($cita['paciente_codigo'] ?? '—')) ?></div>
                        <div><span>Médico</span><?= $h($medicoNombre !== '' ? 'Dr(a). ' . $medicoNombre : '—') ?></div>
                        <div><span>Especialidad</span><?= $h($especialidad) ?></div>
                    </div>
                </div>
            </div>

            <div class="panel-box panel-azul" style="margin-bottom:22px">
                <div class="panel-header">
                    <h4>Datos de la consulta</h4>
                    <?php if ($consulta): ?>
                        <span class="hint">Registrada el <?= $h($fechaHora($consulta['fecha_registro'] ?? '')) ?></span>
                    <?php endif; ?>
                </div>
                <div class="panel-body">
                    <?php if (!$consulta): ?>
                        <p class="placeholder-text">Esta cita no tiene una consulta registrada.</p>
                    <?php else: ?>
                    <div class="form-grid">
                        <div class="campo col-12">
                            <label>Síntomas</label>
                            <div class="clinico-valor largo"><?= $texto($consulta['sintomas'] ?? null) ?></div>
                        </div>
                        <div class="campo col-6">
                            <label>Diagnóstico</label>
                            <div class="clinico-valor largo"><?= $texto($consulta['diagnostico'] ?? null) ?></div>
                        </div>
                        <div class="campo col-6">
                            <label>Tratamiento</label>
                            <div class="clinico-valor largo"><?= $texto($consulta['tratamiento'] ?? null) ?></div>
                        </div>
                        <div class="campo col-3">
                            <label>Peso (kg)</label>
                            <div class="clinico-valor"><?= $h($numero($consulta['peso_kg'] ?? null)) ?></div>
                        </div>
                        <div class="campo col-3">
                            <label>Talla (cm)</label>
                            <div class="clinico-valor"><?= $h($numero($consulta['talla_cm'] ?? null)) ?></div>
                        </div>
                        <div class="campo col-3">
                            <label>Temperatura (°C)</label>
                            <div class="clinico-valor"><?= $h($numero($consulta['temperatura'] ?? null)) ?></div>
                        </div>
                        <div class="campo col-3">
                            <label>Presión arterial</label>
                            <div class="clinico-valor"><?= $texto($consulta['presion_arterial'] ?? null) ?></div>
                        </div>
                        <div class="campo col-6">
                            <label>Indicaciones</label>
                            <div class="clinico-valor largo"><?= $texto($consulta['indicaciones'] ?? null) ?></div>
                        </div>
                        <div class="campo col-6">
                            <label>Observaciones</label>
                            <div class="clinico-valor largo"><?= $texto($consulta['observaciones'] ?? null) ?></div>
                        </div>
                        <div class="campo col-6">
                            <label>Próxima cita</label>
                            <div class="clinico-valor"><?= $h($fechaCorta($consulta['proxima_cita'] ?? null)) ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="panel-box panel-azul receta-panel">
                <div class="panel-header">
                    <h4>Receta médica</h4>
                </div>
                <div class="panel-body">
                    <?php if (!$consulta): ?>
                        <p class="placeholder-text">No hay receta porque la cita no tiene una consulta registrada.</p>
                    <?php elseif (!$tieneReceta): ?>
                        <p class="placeholder-text">Esta consulta no tiene una receta registrada.</p>
                    <?php else: ?>
                        <div class="receta-doc">
                            <div class="receta-top">
                                <div class="receta-marca">
                                    <svg viewBox="0 0 100 100" width="48" height="48" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                                        <path d="M 38 18 C 38 14, 42 12, 50 12 C 58 12, 62 14, 62 18 L 66 18 C 68 18, 70 20, 70 22 L 70 26 L 30 26 L 30 22 C 30 20, 32 18, 34 18 Z" fill="var(--primary)"/>
                                        <path d="M 30 22 L 18 22 C 15 22, 12 25, 12 28 L 12 88 C 12 91, 15 94, 18 94 L 72 94 C 75 94, 78 91, 78 88 L 78 72" fill="none" stroke="var(--primary)" stroke-width="4.5" stroke-linecap="round"/>
                                        <path d="M 70 22 L 82 22 C 85 22, 88 25, 88 28 L 88 42" fill="none" stroke="var(--primary)" stroke-width="4.5" stroke-linecap="round"/>
                                        <path d="M 68 44 C 58 35, 46 44, 46 54 C 46 68, 64 80, 68 84 C 72 80, 90 68, 90 54 C 90 44, 78 35, 68 44 Z" fill="#ffffff" stroke="#e11d48" stroke-width="4.5" stroke-linejoin="round"/>
                                        <path d="M 52 64 L 62 64 L 66 57 L 72 73 L 77 64 L 95 64" fill="none" stroke="var(--neutral)" stroke-width="3.5" stroke-linecap="round"/>
                                    </svg>
                                    <div>
                                        <strong>Clínica Vida Salud</strong>
                                        <span>Gestión de Citas Médicas</span>
                                    </div>
                                </div>
                                <div class="receta-titulo">
                                    <h2>Receta</h2>
                                    <span>Receta médica</span>
                                </div>
                            </div>

                            <div class="receta-paciente">
                                <div><span>Paciente</span><strong><?= $h($nombrePaciente !== '' ? $nombrePaciente : '—') ?></strong></div>
                                <div><span>Edad</span><strong><?= $h($edadTexto) ?></strong></div>
                                <div><span>Fecha</span><strong><?= $h($fechaCorta($receta['fecha_registro'] ?? ($cita['fecha'] ?? null))) ?></strong></div>
                            </div>

                            <p class="receta-seccion-titulo">Medicamentos</p>
                            <?php if ($medicamentos): ?>
                                <ul class="receta-meds">
                                    <?php foreach ($medicamentos as $i => $m): ?>
                                        <li>
                                            <span class="med-num"><?= $i + 1 ?>.</span>
                                            <strong><?= $h($m['nombre']) ?></strong>
                                            <?php if ($m['detalle'] !== ''): ?>
                                                <span class="med-detalle"><?= $h($m['detalle']) ?></span>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p class="placeholder-text" style="margin-top:0">Sin medicamentos indicados.</p>
                            <?php endif; ?>

                            <?php if ($recetaIndicaciones !== ''): ?>
                                <p class="receta-seccion-titulo">Indicaciones generales</p>
                                <div class="receta-indicaciones"><?= $h($recetaIndicaciones) ?></div>
                            <?php endif; ?>

                            <div class="receta-pie">
                                <div>
                                    <span>Médico</span>
                                    <strong><?= $h($medicoNombre !== '' ? 'Dr(a). ' . $medicoNombre : '—') ?></strong>
                                </div>
                                <div>
                                    <span>Especialidad</span>
                                    <strong><?= $h($especialidad) ?></strong>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</div>
</body>
</html>
