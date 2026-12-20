<?php
// Espera: $cita, $old, $errores, $colores, $hoy, $fechaReceta
$cita    = $cita ?? [];
$old     = is_array($old ?? null) ? $old : [];
$errores = is_array($errores ?? null) ? $errores : [];
$colores = is_array($colores ?? null) ? $colores : [];

$h = fn($valor) => htmlspecialchars((string)$valor, ENT_QUOTES);
$val = function ($k, $default = '') use ($old) {
    if (array_key_exists($k, $old) && $old[$k] !== null) {
        return (string)$old[$k];
    }
    return (string)$default;
};

$paciente       = $cita['paciente'] ?? [];
$pacienteNombre = trim((string)($cita['paciente_nombre'] ?? ''));
if ($pacienteNombre === '') {
    $pacienteNombre = trim(($paciente['nombres'] ?? '') . ' ' . ($paciente['apellidos'] ?? ''));
}
$edad         = $cita['paciente_edad'] ?? null;
$edadTexto    = $edad !== null ? ((int)$edad) . ((int)$edad === 1 ? ' año' : ' años') : '—';
$medicoNombre = trim(trim((string)($cita['medico_nombres'] ?? '')) . ' ' . trim((string)($cita['medico_apellidos'] ?? '')));
$especialidad = trim((string)($cita['especialidad'] ?? '')) ?: '—';
$fechaCita    = !empty($cita['fecha']) ? date('d/m/Y', strtotime($cita['fecha'])) : '—';
$horaCita     = substr((string)($cita['hora_inicio'] ?? ''), 0, 5);
$horaFin      = substr((string)($cita['hora_fin'] ?? ''), 0, 5);
if ($horaCita !== '' && $horaFin !== '') {
    $horaCita .= ' - ' . $horaFin;
}
$recetaMedicamentos = $val('receta_medicamentos');
$recetaIndicaciones  = $val('receta_indicaciones');
$recetaActual        = $recetaMedicamentos !== '' || $recetaIndicaciones !== '';
$primary      = $colores['primary'] ?? '#0D9488';
$sidebarBg    = $colores['sidebar_bg'] ?? '#0F172A';
$neutral      = $colores['neutral'] ?? '#64748B';
$bgMain       = $colores['bg_main'] ?? '#F8FAFC';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar consulta - Clínica Vida Salud</title>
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
        .consulta-head .page-title {
            margin: 0; padding: 0; border: 0;
        }
        .consulta-sub { margin: 6px 0 0; color: #64748B; font-size: 14px; }
        .consulta-acciones { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .btn-receta { font-size: 15px; font-weight: 700; padding: 10px 18px; }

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
        .requerido { color: #DC2626; }

        .errores-lista { margin: 0; padding-left: 20px; }
        .errores-lista li { margin: 2px 0; }

        .receta-adjunta {
            display: flex; flex-direction: column; justify-content: flex-end;
        }
        .receta-adjunta-caja {
            min-height: 42px; display: flex; align-items: center; gap: 10px;
            border: 1px dashed #CBD5E1; border-radius: 6px; padding: 8px 12px;
            background: #F8FAFC; font-size: 13px; color: #475569;
        }
        .receta-adjunta-caja.con-receta {
            border-style: solid; border-color: #99F6E4; background: #F0FDFA; color: #115E59;
        }
        .receta-adjunta-caja button {
            margin-left: auto; background: none; border: 0; color: var(--primary);
            font-weight: 700; cursor: pointer; font-size: 13px; padding: 0;
        }

        /* Modal de receta */
        dialog.receta-dlg {
            max-width: 800px; width: calc(100% - 30px); max-height: 92vh;
            overflow: hidden; display: none; flex-direction: column;
        }
        dialog.receta-dlg[open] { display: flex; }
        .receta-cuerpo { overflow-y: auto; padding: 22px 24px; }
        .receta-dlg .dlg-footer { flex-wrap: wrap; }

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
        .receta-meds-head {
            display: grid; grid-template-columns: 1.5fr 1.2fr 1.1fr .9fr 34px;
            gap: 8px; font-size: 11px; font-weight: 700; color: #64748B;
            text-transform: uppercase; letter-spacing: .3px; margin-bottom: 6px;
        }
        .receta-med-fila {
            display: grid; grid-template-columns: 1.5fr 1.2fr 1.1fr .9fr 34px;
            gap: 8px; margin-bottom: 8px; align-items: center;
        }
        .receta-med-fila input, .receta-campos textarea {
            width: 100%; padding: 8px 10px; border: 1px solid #CBD5E1;
            border-radius: 6px; font-size: 13px; font-family: inherit; outline: none;
            background: #fff; color: #0F172A;
        }
        .receta-med-fila input:focus, .receta-campos textarea:focus {
            border-color: var(--primary); box-shadow: 0 0 0 3px rgba(13, 148, 136, .12);
        }
        .receta-campos textarea { resize: vertical; }
        .btn-quitar-med {
            width: 34px; height: 34px; border: 1px solid #FECDD3; border-radius: 6px;
            background: #FFF1F2; color: #BE123C; font-size: 18px; line-height: 1;
            cursor: pointer; padding: 0;
        }
        .btn-quitar-med:hover { background: #FFE4E6; }
        .btn-agregar-med {
            margin: 4px 0 16px; padding: 7px 13px; font-size: 13px;
            background: #fff; border: 1px solid #CBD5E1; border-radius: 6px;
            color: #334155; cursor: pointer;
        }
        .btn-agregar-med:hover { border-color: var(--primary); color: var(--primary); }
        .receta-error { color: #BE123C; font-size: 13px; margin: 8px 0 0; min-height: 18px; }

        .receta-pie {
            display: flex; justify-content: space-between; gap: 16px; flex-wrap: wrap;
            margin-top: 22px; padding-top: 12px; border-top: 1px solid #E2E8F0;
        }
        .receta-pie strong { font-size: 14px; color: #0F172A; }

        @media (max-width: 620px) {
            .receta-paciente { grid-template-columns: 1fr 1fr; }
            .receta-paciente > div:first-child { grid-column: 1 / -1; }
            .receta-meds-head { display: none; }
            .receta-med-fila {
                grid-template-columns: 1fr 1fr; padding: 10px; border: 1px solid #E2E8F0;
                border-radius: 8px; background: #F8FAFC;
            }
            .receta-med-fila input:first-child { grid-column: 1 / -1; }
            .receta-med-fila .btn-quitar-med { grid-column: 1 / -1; width: 100%; }
        }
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
            <div class="consulta-head">
                <div>
                    <h1 class="page-title">Registrar consulta</h1>
                    <p class="consulta-sub">
                        Cita <?= $h($cita['codigo'] ?? '') ?> ·
                        <?= $h($fechaCita) ?> · <?= $h($horaCita !== '' ? $horaCita : '—') ?>
                    </p>
                </div>
                <div class="consulta-acciones">
                    <button type="button" class="btn btn-main btn-receta" id="btn-abrir-receta">Receta +</button>
                    <a href="index.php?route=citas" class="btn btn-sec">← Volver a mi agenda</a>
                </div>
            </div>

            <?php if (!empty($errores)): ?>
                <div class="alert-box alert-err">
                    <ul class="errores-lista">
                        <?php foreach ($errores as $error): ?>
                            <li><?= $h($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="panel-box panel-azul" style="margin-bottom:22px">
                <div class="panel-header">
                    <h4>Datos del paciente y de la cita</h4>
                </div>
                <div class="panel-body">
                    <div class="resumen-cita">
                        <div><span>Paciente</span><?= $h($pacienteNombre !== '' ? $pacienteNombre : '—') ?></div>
                        <div><span>Edad</span><?= $h($edadTexto) ?></div>
                        <div><span>CI</span><?= $h($paciente['ci'] ?? '—') ?></div>
                        <div><span>Código</span><?= $h($paciente['codigo'] ?? $cita['paciente_codigo'] ?? '—') ?></div>
                        <div><span>Médico</span><?= $h($medicoNombre !== '' ? 'Dr(a). ' . $medicoNombre : '—') ?></div>
                        <div><span>Especialidad</span><?= $h($especialidad) ?></div>
                    </div>
                </div>
            </div>

            <form action="index.php?route=consulta_guardar" method="POST" id="form-consulta">
                <input type="hidden" name="id_cita" value="<?= (int)($cita['id_cita'] ?? 0) ?>">

                <div class="panel-box panel-azul">
                    <div class="panel-header">
                        <h4>Datos de la consulta</h4>
                        <span class="hint">Los campos con <span class="requerido">*</span> son obligatorios; los demás pueden quedar vacíos.</span>
                    </div>
                    <div class="panel-body">
                        <div class="form-grid">
                            <div class="campo col-12">
                                <label for="sintomas">Síntomas <span class="requerido">*</span></label>
                                <textarea id="sintomas" name="sintomas" rows="3" required
                                          placeholder="Síntomas referidos por el paciente"><?= $h($val('sintomas')) ?></textarea>
                            </div>

                            <div class="campo col-6">
                                <label for="diagnostico">Diagnóstico <span class="requerido">*</span></label>
                                <textarea id="diagnostico" name="diagnostico" rows="3" required
                                          placeholder="Diagnóstico médico"><?= $h($val('diagnostico')) ?></textarea>
                            </div>

                            <div class="campo col-6">
                                <label for="tratamiento">Tratamiento <span class="requerido">*</span></label>
                                <textarea id="tratamiento" name="tratamiento" rows="3" required
                                          placeholder="Tratamiento indicado"><?= $h($val('tratamiento')) ?></textarea>
                            </div>

                            <div class="campo col-3">
                                <label for="peso_kg">Peso (kg)</label>
                                <input type="number" id="peso_kg" name="peso_kg" min="0" max="500" step="0.01"
                                       value="<?= $h($val('peso_kg')) ?>" placeholder="Opcional">
                            </div>

                            <div class="campo col-3">
                                <label for="talla_cm">Talla (cm)</label>
                                <input type="number" id="talla_cm" name="talla_cm" min="0" max="300" step="0.01"
                                       value="<?= $h($val('talla_cm')) ?>" placeholder="Opcional">
                            </div>

                            <div class="campo col-3">
                                <label for="temperatura">Temperatura (°C)</label>
                                <input type="number" id="temperatura" name="temperatura" min="30" max="45" step="0.1"
                                       value="<?= $h($val('temperatura')) ?>" placeholder="Opcional">
                            </div>

                            <div class="campo col-3">
                                <label for="presion_arterial">Presión arterial</label>
                                <input type="text" id="presion_arterial" name="presion_arterial" maxlength="20"
                                       value="<?= $h($val('presion_arterial')) ?>" placeholder="Ej. 120/80">
                            </div>

                            <div class="campo col-6">
                                <label for="indicaciones">Indicaciones</label>
                                <textarea id="indicaciones" name="indicaciones" rows="3"
                                          placeholder="Indicaciones para el paciente"><?= $h($val('indicaciones')) ?></textarea>
                            </div>

                            <div class="campo col-6">
                                <label for="observaciones">Observaciones</label>
                                <textarea id="observaciones" name="observaciones" rows="3"
                                          placeholder="Observaciones adicionales"><?= $h($val('observaciones')) ?></textarea>
                            </div>

                            <div class="campo col-6">
                                <label for="proxima_cita">Próxima cita</label>
                                <input type="date" id="proxima_cita" name="proxima_cita"
                                       min="<?= $h($hoy ?? date('Y-m-d')) ?>"
                                       value="<?= $h($val('proxima_cita')) ?>">
                            </div>

                            <div class="campo col-6 receta-adjunta">
                                <label>Receta</label>
                                <div class="receta-adjunta-caja<?= $recetaActual ? ' con-receta' : '' ?>" id="receta-estado-caja">
                                    <span id="receta-estado"><?= $recetaActual ? 'Receta adjunta a la consulta.' : 'Sin receta adjunta.' ?></span>
                                    <button type="button" id="btn-ver-receta">Ver / editar</button>
                                </div>
                                <textarea name="receta_medicamentos" id="receta-medicamentos-input" style="display:none"><?= $h($recetaMedicamentos) ?></textarea>
                                <textarea name="receta_indicaciones" id="receta-indicaciones-input" style="display:none"><?= $h($recetaIndicaciones) ?></textarea>
                            </div>
                        </div>

                        <div class="form-acciones">
                            <button type="submit" class="btn btn-main">Guardar consulta</button>
                            <a href="index.php?route=citas" class="btn btn-sec">Cancelar</a>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </main>
</div>

<!-- Modal de Receta -->
<dialog id="modal-receta" class="modal-dlg receta-dlg" aria-labelledby="receta-titulo">
    <div class="receta-cuerpo">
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
                <h2 id="receta-titulo">Receta</h2>
                <span>Receta médica</span>
            </div>
        </div>

        <div class="receta-paciente">
            <div><span>Paciente</span><strong><?= $h($pacienteNombre !== '' ? $pacienteNombre : '—') ?></strong></div>
            <div><span>Edad</span><strong><?= $h($edadTexto) ?></strong></div>
            <div><span>Fecha</span><strong><?= $h($fechaReceta ?? date('d/m/Y')) ?></strong></div>
        </div>

        <div class="receta-campos">
            <p class="receta-seccion-titulo">Medicamentos</p>
            <div class="receta-meds-head">
                <span>Medicamento</span>
                <span>Dosis / Presentación</span>
                <span>Frecuencia</span>
                <span>Duración</span>
                <span></span>
            </div>
            <div id="receta-meds"></div>
            <button type="button" class="btn-agregar-med" id="btn-agregar-med">+ Agregar medicamento</button>

            <div class="campo">
                <label for="receta-indicaciones">Indicaciones generales</label>
                <textarea id="receta-indicaciones" rows="3"
                          placeholder="Indicaciones adicionales para el paciente"></textarea>
            </div>
            <p class="receta-error" id="receta-error"></p>
        </div>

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

    <div class="dlg-footer">
        <button type="button" class="btn btn-sec" id="btn-cerrar-receta">Cerrar</button>
        <button type="button" class="btn btn-sec" id="btn-guardar-receta">Guardar receta</button>
        <button type="button" class="btn btn-main" id="btn-imprimir-receta">Imprimir</button>
    </div>
</dialog>

<script>
(function () {
    var modal        = document.getElementById('modal-receta');
    var medsWrap     = document.getElementById('receta-meds');
    var indicaciones = document.getElementById('receta-indicaciones');
    var medsInput    = document.getElementById('receta-medicamentos-input');
    var indInput     = document.getElementById('receta-indicaciones-input');
    var estadoTexto  = document.getElementById('receta-estado');
    var estadoCaja   = document.getElementById('receta-estado-caja');
    var errorBox     = document.getElementById('receta-error');
    var paciente     = <?= json_encode($pacienteNombre !== '' ? $pacienteNombre : '—', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    var edad         = <?= json_encode($edadTexto, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    var fecha        = <?= json_encode($fechaReceta ?? date('d/m/Y'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    var medico       = <?= json_encode($medicoNombre !== '' ? 'Dr(a). ' . $medicoNombre : '—', JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
    var especialidad = <?= json_encode($especialidad, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;

    function crearFilaMed() {
        var fila = document.createElement('div');
        fila.className = 'receta-med-fila';
        fila.innerHTML =
            '<input type="text" class="med-nombre" placeholder="Nombre del medicamento" aria-label="Medicamento">' +
            '<input type="text" class="med-dosis" placeholder="Ej. 500 mg" aria-label="Dosis o presentación">' +
            '<input type="text" class="med-frecuencia" placeholder="Ej. cada 8 horas" aria-label="Frecuencia">' +
            '<input type="text" class="med-duracion" placeholder="Ej. 5 días" aria-label="Duración">' +
            '<button type="button" class="btn-quitar-med" title="Quitar medicamento" aria-label="Quitar medicamento">×</button>';
        fila.querySelector('.btn-quitar-med').addEventListener('click', function () {
            if (medsWrap.querySelectorAll('.receta-med-fila').length > 1) {
                fila.remove();
            } else {
                fila.querySelectorAll('input').forEach(function (inp) { inp.value = ''; });
            }
            errorBox.textContent = '';
        });
        return fila;
    }

    function leerFilas() {
        var filas = [];
        medsWrap.querySelectorAll('.receta-med-fila').forEach(function (fila) {
            filas.push({
                nombre:     fila.querySelector('.med-nombre').value.trim(),
                dosis:      fila.querySelector('.med-dosis').value.trim(),
                frecuencia: fila.querySelector('.med-frecuencia').value.trim(),
                duracion:   fila.querySelector('.med-duracion').value.trim()
            });
        });
        return filas;
    }

    function lineasMedicamentos() {
        var lineas = [];
        leerFilas().forEach(function (m) {
            if (!m.nombre && !m.dosis && !m.frecuencia && !m.duracion) {
                return;
            }
            var partes = [];
            if (m.nombre) partes.push(m.nombre);
            if (m.dosis) partes.push(m.dosis);
            if (m.frecuencia) partes.push(m.frecuencia);
            if (m.duracion) partes.push(m.duracion);
            if (partes.length) {
                lineas.push((lineas.length + 1) + '. ' + partes.join(' — '));
            }
        });
        return lineas;
    }

    function actualizarEstadoReceta() {
        var tiene = medsInput.value.trim() !== '' || indInput.value.trim() !== '';
        estadoTexto.textContent = tiene ? 'Receta adjunta a la consulta.' : 'Sin receta adjunta.';
        estadoCaja.classList.toggle('con-receta', tiene);
    }

    function abrirModal() {
        errorBox.textContent = '';
        if (!medsWrap.querySelector('.receta-med-fila')) {
            medsWrap.appendChild(crearFilaMed());
        }
        if (typeof modal.showModal === 'function') {
            modal.showModal();
        } else {
            modal.setAttribute('open', 'open');
        }
        var primero = medsWrap.querySelector('.med-nombre');
        if (primero) { primero.focus(); }
    }

    document.getElementById('btn-abrir-receta').addEventListener('click', abrirModal);
    document.getElementById('btn-ver-receta').addEventListener('click', abrirModal);

    document.getElementById('btn-agregar-med').addEventListener('click', function () {
        var fila = crearFilaMed();
        medsWrap.appendChild(fila);
        fila.querySelector('.med-nombre').focus();
    });

    document.getElementById('btn-cerrar-receta').addEventListener('click', function () {
        if (typeof modal.close === 'function') { modal.close(); } else { modal.removeAttribute('open'); }
    });

    document.getElementById('btn-guardar-receta').addEventListener('click', function () {
        var lineas = lineasMedicamentos();
        var ind = indicaciones.value.trim();
        if (!lineas.length && !ind) {
            errorBox.textContent = 'Ingrese al menos un medicamento o una indicación para guardar la receta.';
            return;
        }
        medsInput.value = lineas.join('\n');
        indInput.value  = ind;
        actualizarEstadoReceta();
        if (typeof modal.close === 'function') { modal.close(); } else { modal.removeAttribute('open'); }
    });

    document.getElementById('btn-imprimir-receta').addEventListener('click', function () {
        var filas = leerFilas().filter(function (m) {
            return m.nombre || m.dosis || m.frecuencia || m.duracion;
        });
        var ind = indicaciones.value.trim();
        if (!filas.length && !ind) {
            errorBox.textContent = 'Ingrese los datos de la receta antes de imprimir.';
            return;
        }
        errorBox.textContent = '';

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c];
            });
        }

        var logo = document.querySelector('.receta-marca svg').outerHTML;
        var cssVar = getComputedStyle(document.documentElement);
        var primary = cssVar.getPropertyValue('--primary').trim() || '#0D9488';
        var neutral = cssVar.getPropertyValue('--neutral').trim() || '#64748B';

        var filasHtml = filas.map(function (m, i) {
            var detalle = [];
            if (m.dosis) detalle.push(esc(m.dosis));
            if (m.frecuencia) detalle.push(esc(m.frecuencia));
            if (m.duracion) detalle.push(esc(m.duracion));
            return '<div class="med-item">' +
                '<div class="med-num">' + (i + 1) + '.</div>' +
                '<div><strong>' + esc(m.nombre || 'Medicamento') + '</strong>' +
                (detalle.length ? '<div class="med-detalle">' + detalle.join(' · ') + '</div>' : '') +
                '</div></div>';
        }).join('');

        var indHtml = ind ? '<div class="indicaciones"><span>Indicaciones</span><p>' + esc(ind) + '</p></div>' : '';

        var html = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8">' +
            '<title>Receta - ' + esc(paciente) + '</title><style>' +
            ':root{--primary:' + primary + ';--neutral:' + neutral + ';}' +
            '*{box-sizing:border-box;}' +
            'body{font-family:"Segoe UI",Arial,sans-serif;color:#0F172A;margin:0;padding:36px 44px;}' +
            '.top{display:flex;justify-content:space-between;align-items:center;gap:20px;padding-bottom:16px;border-bottom:2px solid var(--primary);}' +
            '.marca{display:flex;align-items:center;gap:12px;}' +
            '.marca strong{display:block;font-size:21px;color:var(--primary);line-height:1.15;}' +
            '.marca span{display:block;font-size:12px;color:#64748B;}' +
            '.titulo{text-align:right;}' +
            '.titulo h1{margin:0;font-size:26px;color:var(--primary);letter-spacing:1px;}' +
            '.titulo span{font-size:12px;color:#64748B;}' +
            '.datos{display:grid;grid-template-columns:2fr 1fr 1fr;gap:14px;margin:20px 0 24px;padding:14px 18px;background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;}' +
            '.datos span,.pie span,.indicaciones span{display:block;font-size:11px;color:#64748B;text-transform:uppercase;letter-spacing:.4px;margin-bottom:3px;}' +
            '.datos strong{font-size:15px;}' +
            '.meds-titulo{font-size:13px;font-weight:700;color:#334155;text-transform:uppercase;letter-spacing:.4px;margin:0 0 12px;}' +
            '.med-item{display:flex;gap:10px;align-items:flex-start;padding:10px 0;border-bottom:1px solid #F1F5F9;font-size:14px;}' +
            '.med-num{font-weight:700;color:var(--primary);min-width:22px;}' +
            '.med-detalle{margin-top:3px;color:#475569;font-size:13px;}' +
            '.indicaciones{margin-top:20px;padding:12px 16px;background:#F8FAFC;border-left:3px solid var(--primary);border-radius:4px;}' +
            '.indicaciones p{margin:0;font-size:14px;line-height:1.5;white-space:pre-wrap;}' +
            '.pie{display:flex;justify-content:space-between;gap:24px;margin-top:56px;padding-top:14px;border-top:1px solid #E2E8F0;}' +
            '.pie strong{font-size:14px;}' +
            '@media print{body{padding:20px 26px;}}' +
            '</style></head><body>' +
            '<div class="top"><div class="marca">' + logo +
            '<div><strong>Clínica Vida Salud</strong><span>Gestión de Citas Médicas</span></div></div>' +
            '<div class="titulo"><h1>Receta</h1><span>Receta médica</span></div></div>' +
            '<div class="datos"><div><span>Paciente</span><strong>' + esc(paciente) + '</strong></div>' +
            '<div><span>Edad</span><strong>' + esc(edad) + '</strong></div>' +
            '<div><span>Fecha</span><strong>' + esc(fecha) + '</strong></div></div>' +
            '<p class="meds-titulo">Medicamentos</p>' +
            (filasHtml || '<p style="color:#64748B;font-size:13px;margin:0 0 10px">Sin medicamentos indicados.</p>') +
            indHtml +
            '<div class="pie"><div><span>Médico</span><strong>' + esc(medico) + '</strong></div>' +
            '<div><span>Especialidad</span><strong>' + esc(especialidad) + '</strong></div></div>' +
            '</body></html>';

        var w = window.open('', '_blank', 'width=860,height=920');
        if (!w) {
            errorBox.textContent = 'El navegador bloqueó la ventana de impresión. Permita las ventanas emergentes para imprimir.';
            return;
        }
        w.document.open();
        w.document.write(html);
        w.document.close();
        w.focus();
        setTimeout(function () { w.print(); }, 350);
    });

    indicaciones.value = indInput.value || '';
    actualizarEstadoReceta();
})();
</script>
</body>
</html>
