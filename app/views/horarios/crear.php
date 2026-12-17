<?php
// Espera: $especialidades, $opciones (médico + especialidad), $dias, $colores,
//         $mensajeError, $old
$old            = $old ?? [];
$opciones       = $opciones ?? [];
$especialidades = $especialidades ?? [];
$v = fn($k) => htmlspecialchars($old[$k] ?? '');

$oldEsp = (string)($old['especialidad'] ?? '');
$oldDoc = (string)($old['doctor'] ?? '');

// Doctores que pertenecen a la especialidad seleccionada (para el render inicial).
$doctoresIniciales = [];
if ($oldEsp !== '') {
    foreach ($opciones as $op) {
        if ((string)(int)$op['id_especialidad'] === $oldEsp) {
            $doctoresIniciales[] = $op;
        }
    }
}

// Datos para filtrar los doctores en el navegador al cambiar la especialidad.
$opcionesData = [];
foreach ($opciones as $op) {
    $opcionesData[] = [
        'id_medico'       => (int)$op['id_medico'],
        'id_especialidad' => (int)$op['id_especialidad'],
        'nombre'          => 'Dr(a). ' . $op['nombres'] . ' ' . $op['apellidos'],
    ];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrar horario - Clínica Vida Salud</title>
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

    <?php $activo = 'horarios_crear'; require __DIR__ . '/../layouts/admin_sidebar.php'; ?>

    <main class="main-content">
        <header class="top-nav">
            <div class="top-title">Sistema de Gestión de Citas Médicas</div>
            <?php require __DIR__ . '/../layouts/user_menu.php'; ?>
        </header>

        <div class="content-body">
            <h1 class="page-title">Registro de un nuevo horario</h1>

            <?php if (!empty($mensajeError)): ?>
                <div class="alert-box alert-err"><?= htmlspecialchars($mensajeError) ?></div>
            <?php endif; ?>

            <form action="index.php?route=horarios_guardar" method="POST">
                <div class="panel-box panel-azul">
                    <div class="panel-header"><h4>Llene los datos</h4></div>
                    <div class="panel-body">
                        <div class="form-grid">

                            <div class="campo col-6">
                                <label for="especialidad">Especialidad *</label>
                                <?php if (empty($especialidades)): ?>
                                    <p class="placeholder-text">No hay especialidades activas.</p>
                                <?php else: ?>
                                    <select id="especialidad" name="especialidad" required>
                                        <option value="">Seleccionar especialidad</option>
                                        <?php foreach ($especialidades as $e): ?>
                                            <option value="<?= (int)$e['id_especialidad'] ?>"
                                                <?= $oldEsp === (string)(int)$e['id_especialidad'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars(mb_strtoupper($e['nombre'])) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>

                            <div class="campo col-6">
                                <label for="doctor">Doctor *</label>
                                <?php if (empty($opciones)): ?>
                                    <p class="placeholder-text">No hay doctores con especialidades activas.</p>
                                <?php else: ?>
                                    <select id="doctor" name="doctor" required
                                            <?= ($oldEsp === '' || empty($doctoresIniciales)) ? 'disabled' : '' ?>>
                                        <option value="">
                                            <?= $oldEsp === ''
                                                ? 'Seleccione primero la especialidad'
                                                : (empty($doctoresIniciales) ? 'No hay doctores para esta especialidad' : 'Seleccionar doctor') ?>
                                        </option>
                                        <?php foreach ($doctoresIniciales as $op): ?>
                                            <option value="<?= (int)$op['id_medico'] ?>"
                                                <?= $oldDoc === (string)(int)$op['id_medico'] ? 'selected' : '' ?>>
                                                Dr(a). <?= htmlspecialchars($op['nombres'] . ' ' . $op['apellidos']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php endif; ?>
                            </div>

                            <div class="campo col-6">
                                <label for="dia">Día *</label>
                                <select id="dia" name="dia" required>
                                    <option value="">Seleccionar día</option>
                                    <?php foreach ($dias as $d): ?>
                                        <option value="<?= htmlspecialchars($d) ?>" <?= ($old['dia'] ?? '') === $d ? 'selected' : '' ?>>
                                            <?= htmlspecialchars(mb_strtoupper($d)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="campo col-4">
                                <label for="hora_inicio">Hora Inicio *</label>
                                <input type="time" id="hora_inicio" name="hora_inicio" required
                                       value="<?= $v('hora_inicio') ?>">
                            </div>

                            <div class="campo col-4">
                                <label for="hora_fin">Hora Final *</label>
                                <input type="time" id="hora_fin" name="hora_fin" required
                                       value="<?= $v('hora_fin') ?>">
                            </div>

                            <div class="campo col-4">
                                <label for="duracion">Duración de la cita (min) *</label>
                                <input type="number" id="duracion" name="duracion" required
                                       min="5" max="240" step="5"
                                       value="<?= htmlspecialchars($old['duracion'] ?? '30') ?>">
                                <p class="hint">Entre 5 y 240 minutos. Las fichas se calculan automáticamente.</p>
                            </div>

                            <div class="campo col-6">
                                <label for="fecha_fin">Disponible hasta</label>
                                <input type="date" id="fecha_fin" name="fecha_fin"
                                       min="<?= date('Y-m-d') ?>"
                                       value="<?= htmlspecialchars($old['fecha_fin'] ?? date('Y-m-d', strtotime('+30 days'))) ?>">
                                <p class="hint">Opcional: si lo deja vacío, el horario queda <strong>sin vencimiento</strong>.
                                    Si pone una fecha, hasta ella se podrán programar citas y cada semana
                                    dentro del rango tendrá sus propias fichas.</p>
                            </div>

                        </div>

                        <div class="form-acciones">
                            <a href="index.php?route=horarios" class="btn btn-sec">Cancelar</a>
                            <button type="submit" class="btn btn-main">Registrar nuevo</button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </main>
</div>
<script type="application/json" id="medicos-especialidad-data"><?= json_encode(
    $opcionesData,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
) ?: '[]' ?></script>
<script>
(function () {
    const dataEl = document.getElementById('medicos-especialidad-data');
    const espSel = document.getElementById('especialidad');
    const docSel = document.getElementById('doctor');
    if (!dataEl || !espSel || !docSel) {
        return;
    }

    let medicos = [];
    try {
        medicos = JSON.parse(dataEl.textContent || '[]');
    } catch (e) {
        medicos = [];
    }

    function poblarDoctores(preservarSeleccion) {
        const esp = espSel.value;
        const anterior = preservarSeleccion ? docSel.value : '';
        docSel.innerHTML = '';

        const placeholder = document.createElement('option');
        placeholder.value = '';
        if (esp === '') {
            placeholder.textContent = 'Seleccione primero la especialidad';
            docSel.appendChild(placeholder);
            docSel.disabled = true;
            return;
        }

        const vistos = new Set();
        const doctores = medicos.filter(function (m) {
            if (String(m.id_especialidad) !== String(esp)) {
                return false;
            }
            if (vistos.has(String(m.id_medico))) {
                return false;
            }
            vistos.add(String(m.id_medico));
            return true;
        });

        if (doctores.length === 0) {
            placeholder.textContent = 'No hay doctores para esta especialidad';
            docSel.appendChild(placeholder);
            docSel.disabled = true;
            return;
        }

        placeholder.textContent = 'Seleccionar doctor';
        docSel.appendChild(placeholder);
        doctores.forEach(function (m) {
            const op = document.createElement('option');
            op.value = m.id_medico;
            op.textContent = m.nombre;
            if (String(m.id_medico) === String(anterior)) {
                op.selected = true;
            }
            docSel.appendChild(op);
        });
        docSel.disabled = false;
    }

    espSel.addEventListener('change', function () {
        poblarDoctores(false);
    });
    poblarDoctores(true);
})();
</script>
</body>
</html>
