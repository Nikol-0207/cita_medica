<?php
// Espera: $paciente, $contactos, $puedeEditar, $old, $mensajeExito, $mensajeError, $colores
$editable = !empty($puedeEditar);
$esMedico = Permisos::esMedico();

if (is_array($old) && array_key_exists('contactos', $old)) {
    $contactos = $old['contactos'];
}
$contactos = is_array($contactos) ? $contactos : [];

$v = function ($k, $default = '') use ($old) {
    $valor = is_array($old) ? ($old[$k] ?? $default) : $default;
    return htmlspecialchars((string)$valor, ENT_QUOTES);
};
$fechaLegible = function ($fecha) {
    $ts = !empty($fecha) ? strtotime($fecha) : false;
    return $ts ? date('d/m/Y', $ts) : '—';
};
$fechaNac = !empty($paciente['fecha_nacimiento']) ? substr((string)$paciente['fecha_nacimiento'], 0, 10) : '';
$sangre   = is_array($old) ? ($old['tipo_sangre'] ?? '') : ($paciente['tipo_sangre'] ?? '');
$ro       = $editable ? '' : 'readonly';
$dis      = $editable ? '' : 'disabled';

$antecedentes = $antecedentes ?? [];
if (is_array($old) && array_key_exists('antecedentes_lista', $old)) {
    $antecedentes = $old['antecedentes_lista'];
}
$antecedentes = is_array($antecedentes) ? array_values(array_map(function ($a) {
    if (is_array($a)) {
        return [
            'descripcion' => (string)($a['descripcion'] ?? ''),
            'tiempo'      => (string)($a['tiempo'] ?? ''),
        ];
    }
    return ['descripcion' => (string)$a, 'tiempo' => ''];
}, $antecedentes)) : [];

if ($editable && !$contactos) {
    $contactos = [['nombre' => '', 'parentesco' => '', 'telefono' => '']];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Historial médico - Clínica Vida Salud</title>
    <link rel="stylesheet" href="css/admin.css?v=20261217-1">
    <style>
        :root {
            --primary: <?= htmlspecialchars($colores['primary'] ?? '#0D9488') ?>;
            --sidebar-bg: <?= htmlspecialchars($colores['sidebar_bg'] ?? '#0F172A') ?>;
            --neutral: <?= htmlspecialchars($colores['neutral'] ?? '#64748B') ?>;
            --bg-main: <?= htmlspecialchars($colores['bg_main'] ?? '#F8FAFC') ?>;
        }
        .sidebar { background-color: var(--sidebar-bg) !important; }
        .campo input[readonly], .campo textarea[readonly] { background: #F8FAFC; color: #475569; }
        .contacto-fila {
            display: grid; grid-template-columns: 2fr 1fr 1.3fr auto; gap: 10px;
            align-items: end; margin-bottom: 10px;
        }
        .contacto-fila .campo { margin: 0; }
        .contacto-fila .btn { padding: 9px 12px; white-space: nowrap; }
        @media (max-width: 760px) {
            .contacto-fila { grid-template-columns: 1fr; }
        }
        .aviso-lectura {
            background: #F1F5F9; border-left: 4px solid var(--primary);
            padding: 12px 14px; border-radius: 4px; color: #475569;
            font-size: 13px; margin-bottom: 18px;
        }
        .antecedentes-card {
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            background: #fff;
            padding: 16px 20px 12px;
        }
        .antecedentes-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid #EEF2F7;
        }
        .antecedentes-titulo {
            display: block;
            font-size: 15px;
            font-weight: 700;
            color: #1E293B;
        }
        .antecedentes-sub {
            margin: 4px 0 0;
            font-size: 12px;
            color: #94A3B8;
        }
        .antecedentes-count {
            min-width: 28px;
            height: 28px;
            padding: 0 8px;
            border-radius: 14px;
            background: #E6F4F1;
            color: var(--primary);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 700;
        }
        .antecedentes-lista { margin-top: 2px; }
        .antecedente-fila {
            display: grid;
            grid-template-columns: 38px minmax(0, 1fr) 190px auto;
            gap: 10px;
            align-items: center;
            padding: 9px 0;
            border-bottom: 1px solid #F1F5F9;
        }
        .antecedente-fila:last-child { border-bottom: 0; }
        .antecedente-num {
            color: #94A3B8;
            font-size: 13px;
            font-variant-numeric: tabular-nums;
        }
        .antecedente-desc, .antecedente-tiempo {
            width: 100%;
            border: 1px solid #D1D5DB;
            border-radius: 6px;
            padding: 8px 10px;
            font-size: 13px;
        }
        .antecedente-tiempo { text-align: right; }
        .antecedente-texto {
            font-size: 14px;
            color: #334155;
            word-break: break-word;
        }
        .antecedente-tiempo-texto {
            text-align: right;
            font-size: 13px;
            color: #64748B;
            white-space: nowrap;
        }
        .antecedentes-vacio {
            color: #94A3B8;
            font-size: 13px;
            padding: 12px 0 0;
            margin: 0;
        }
        .antecedentes-acciones {
            margin-top: 8px;
            padding-top: 10px;
            border-top: 1px solid #EEF2F7;
            text-align: right;
        }
        .btn-antecedente {
            background: none;
            border: 0;
            color: var(--primary);
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            padding: 4px 0;
        }
        .btn-antecedente:hover { text-decoration: underline; }
        .quitar-antecedente { padding: 7px 10px; font-size: 12px; white-space: nowrap; }
        @media (max-width: 760px) {
            .antecedente-fila { grid-template-columns: 28px minmax(0, 1fr); }
            .antecedente-fila .antecedente-tiempo,
            .antecedente-fila .antecedente-tiempo-texto,
            .antecedente-fila .quitar-antecedente { grid-column: 2; }
            .antecedente-tiempo, .antecedente-tiempo-texto { text-align: left; }
        }
    </style>
</head>
<body>
<div class="admin-wrapper">

    <?php require __DIR__ . '/../layouts/admin_sidebar.php'; ?>

    <main class="main-content">
        <header class="top-nav">
            <div class="top-title">Sistema de Gestión de Citas Médicas</div>
            <?php require __DIR__ . '/../layouts/user_menu.php'; ?>
        </header>

        <div class="content-body">
            <h1 class="page-title">Historial médico</h1>

            <?php if (!empty($mensajeExito)): ?>
                <div class="alert-box alert-ok">✓ <?= htmlspecialchars($mensajeExito) ?></div>
            <?php endif; ?>
            <?php if (!empty($mensajeError)): ?>
                <div class="alert-box alert-err"><?= htmlspecialchars($mensajeError) ?></div>
            <?php endif; ?>

            <?php if (!$editable): ?>
                <div class="aviso-lectura">
                    <?= $esMedico
                        ? 'Vista de solo lectura: puede consultar los datos personales, el contacto de emergencia y la información médica del paciente.'
                        : 'Vista de solo lectura.' ?>
                </div>
            <?php endif; ?>

            <?php if ($editable): ?>
            <form action="index.php?route=paciente_actualizar" method="POST">
                <input type="hidden" name="id_paciente" value="<?= (int)$paciente['id_paciente'] ?>">
            <?php endif; ?>

                <div class="panel-box panel-azul">
                    <div class="panel-header">
                        <h4>Datos personales</h4>
                        <a href="index.php?route=pacientes" class="link-volver">← Volver al listado</a>
                    </div>
                    <div class="panel-body">
                        <div class="form-grid">
                            <div class="campo col-3">
                                <label>Código</label>
                                <input type="text" readonly value="<?= htmlspecialchars($paciente['codigo']) ?>">
                            </div>
                            <div class="campo col-3">
                                <label>Estado</label>
                                <input type="text" readonly value="<?= htmlspecialchars($paciente['estado']) ?>">
                            </div>
                            <div class="campo col-3">
                                <label>Fecha de registro</label>
                                <input type="text" readonly value="<?= $fechaLegible($paciente['fecha_registro']) ?>">
                            </div>
                            <div class="campo col-3">
                                <label>Cuenta de usuario</label>
                                <input type="text" readonly
                                       value="<?= !empty($paciente['usuario']) ? htmlspecialchars($paciente['usuario']) : 'Sin cuenta vinculada' ?>">
                                <?php if (empty($paciente['usuario']) && Permisos::puedeCrearCuenta()): ?>
                                    <a href="index.php?route=pacientes_crear&id_paciente=<?= (int)$paciente['id_paciente'] ?>"
                                       class="btn btn-main"
                                       style="margin-top:8px;display:inline-block;padding:7px 12px;font-size:13px">
                                        + Crear cuenta
                                    </a>
                                <?php endif; ?>
                            </div>

                            <div class="campo col-6">
                                <label for="nombres">Nombres *</label>
                                <input type="text" id="nombres" name="nombres" required <?= $ro ?>
                                       value="<?= $v('nombres', $paciente['nombres']) ?>">
                            </div>
                            <div class="campo col-6">
                                <label for="apellidos">Apellidos *</label>
                                <input type="text" id="apellidos" name="apellidos" required <?= $ro ?>
                                       value="<?= $v('apellidos', $paciente['apellidos']) ?>">
                            </div>

                            <div class="campo col-3">
                                <label for="ci">CI *</label>
                                <input type="text" id="ci" name="ci" required <?= $ro ?>
                                       value="<?= $v('ci', $paciente['ci']) ?>">
                            </div>
                            <div class="campo col-3">
                                <label for="fecha_nacimiento">Fecha de nacimiento *</label>
                                <input type="date" id="fecha_nacimiento" name="fecha_nacimiento" required
                                       max="<?= date('Y-m-d') ?>" <?= $ro ?>
                                       value="<?= $v('fecha_nacimiento', $fechaNac) ?>">
                            </div>
                            <div class="campo col-3">
                                <label for="sexo">Género</label>
                                <select id="sexo" name="sexo" <?= $dis ?>>
                                    <option value="M" <?= ($v('sexo', $paciente['sexo']) === 'M') ? 'selected' : '' ?>>MASCULINO</option>
                                    <option value="F" <?= ($v('sexo', $paciente['sexo']) === 'F') ? 'selected' : '' ?>>FEMENINO</option>
                                </select>
                            </div>
                            <div class="campo col-3">
                                <label for="nro_seguro">Nro de seguro</label>
                                <input type="text" id="nro_seguro" name="nro_seguro" <?= $ro ?>
                                       value="<?= $v('nro_seguro', $paciente['nro_seguro'] ?? '') ?>">
                            </div>

                            <div class="campo col-4">
                                <label for="telefono">Celular *</label>
                                <input type="text" id="telefono" name="telefono" required <?= $ro ?>
                                       value="<?= $v('telefono', $paciente['telefono']) ?>">
                            </div>
                            <div class="campo col-4">
                                <label for="correo">Correo</label>
                                <input type="email" id="correo" name="correo" <?= $ro ?>
                                       value="<?= $v('correo', $paciente['correo'] ?? '') ?>">
                            </div>
                            <div class="campo col-4">
                                <label for="direccion">Dirección *</label>
                                <input type="text" id="direccion" name="direccion" required <?= $ro ?>
                                       value="<?= $v('direccion', $paciente['direccion']) ?>">
                            </div>

                            <div class="campo col-12">
                                <label for="observaciones">Observaciones</label>
                                <textarea id="observaciones" name="observaciones" rows="3" <?= $ro ?>><?= $v('observaciones', $paciente['observaciones'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="panel-box panel-azul">
                    <div class="panel-header"><h4>Información médica</h4></div>
                    <div class="panel-body">
                        <div class="form-grid">
                            <div class="campo col-4">
                                <label for="tipo_sangre">Grupo sanguíneo *</label>
                                <select id="tipo_sangre" name="tipo_sangre" required <?= $dis ?>>
                                    <option value="" <?= $sangre === '' ? 'selected' : '' ?> disabled>—</option>
                                    <?php foreach (['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'] as $g): ?>
                                        <option value="<?= $g ?>" <?= $sangre === $g ? 'selected' : '' ?>><?= $g ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="campo col-8">
                                <label for="alergias">Alergias</label>
                                <input type="text" id="alergias" name="alergias" placeholder="Ninguna" <?= $ro ?>
                                       value="<?= $v('alergias', $paciente['alergias'] ?? '') ?>">
                            </div>
                            <div class="campo col-6">
                                <label for="enfermedades_cronicas">Enfermedades crónicas</label>
                                <textarea id="enfermedades_cronicas" name="enfermedades_cronicas" rows="2"
                                          placeholder="Ninguna" <?= $ro ?>><?= $v('enfermedades_cronicas', $paciente['enfermedades_cronicas'] ?? '') ?></textarea>
                            </div>
                            <div class="campo col-6">
                                <label for="medicamentos">Medicamentos</label>
                                <textarea id="medicamentos" name="medicamentos" rows="2"
                                          placeholder="Ninguno" <?= $ro ?>><?= $v('medicamentos', $paciente['medicamentos'] ?? '') ?></textarea>
                            </div>
                            <div class="campo col-12">
                                <div class="antecedentes-card">
                                    <div class="antecedentes-head">
                                        <div>
                                            <span class="antecedentes-titulo">Antecedentes patológicos</span>
                                            <p class="antecedentes-sub">Enfermedades previas y tratamientos médico-quirúrgicos</p>
                                        </div>
                                        <span class="antecedentes-count" id="antecedentes-count"><?= count($antecedentes) ?></span>
                                    </div>

                                    <div class="antecedentes-lista" id="lista-antecedentes">
                                        <?php foreach ($antecedentes as $i => $a): ?>
                                            <div class="antecedente-fila">
                                                <span class="antecedente-num"><?= str_pad((string)($i + 1), 2, '0', STR_PAD_LEFT) ?></span>
                                                <?php if ($editable): ?>
                                                    <input type="text" class="antecedente-desc" name="antecedente_descripcion[]"
                                                           placeholder="Ej. Diabetes Mellitus"
                                                           value="<?= htmlspecialchars($a['descripcion'], ENT_QUOTES) ?>">
                                                    <input type="text" class="antecedente-tiempo" name="antecedente_tiempo[]"
                                                           placeholder="Ej. Hace 3 años"
                                                           value="<?= htmlspecialchars($a['tiempo'], ENT_QUOTES) ?>">
                                                    <button type="button" class="btn btn-danger quitar-antecedente">Quitar</button>
                                                <?php else: ?>
                                                    <span class="antecedente-texto"><?= htmlspecialchars($a['descripcion']) ?></span>
                                                    <span class="antecedente-tiempo-texto"><?= htmlspecialchars($a['tiempo']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>

                                    <p class="antecedentes-vacio" id="antecedentes-vacio" <?= $antecedentes ? 'hidden' : '' ?>>
                                        Sin antecedentes registrados.
                                    </p>

                                    <?php if ($editable): ?>
                                        <div class="antecedentes-acciones">
                                            <button type="button" class="btn-antecedente" id="agregar-antecedente">Agregar antecedente</button>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="campo col-12">
                                <label>Última actualización de la información médica</label>
                                <input type="text" readonly
                                       value="<?= $fechaLegible($paciente['fecha_actualizacion_medica'] ?? null) ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="panel-box panel-azul">
                    <div class="panel-header">
                        <h4>Contactos de emergencia</h4>
                        <?php if ($editable): ?>
                            <button type="button" class="btn btn-sec" id="agregar-contacto">+ Agregar contacto</button>
                        <?php endif; ?>
                    </div>
                    <div class="panel-body">
                        <?php if (!$contactos): ?>
                            <p class="placeholder-text">No hay contactos de emergencia registrados.</p>
                        <?php endif; ?>

                        <div id="lista-contactos">
                            <?php foreach ($contactos as $c): ?>
                                <div class="contacto-fila">
                                    <div class="campo">
                                        <label>Nombre *</label>
                                        <input type="text" name="contacto_nombre[]" <?= $ro ?>
                                               value="<?= htmlspecialchars($c['nombre'] ?? '') ?>">
                                    </div>
                                    <div class="campo">
                                        <label>Parentesco</label>
                                        <input type="text" name="contacto_parentesco[]" <?= $ro ?>
                                               value="<?= htmlspecialchars($c['parentesco'] ?? '') ?>">
                                    </div>
                                    <div class="campo">
                                        <label>Teléfono *</label>
                                        <input type="text" name="contacto_telefono[]" <?= $ro ?>
                                               value="<?= htmlspecialchars($c['telefono'] ?? '') ?>">
                                    </div>
                                    <?php if ($editable): ?>
                                        <button type="button" class="btn btn-danger quitar-contacto">Quitar</button>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <?php if ($editable): ?>
                    <div class="form-acciones">
                        <a href="index.php?route=pacientes" class="btn btn-sec">Cancelar</a>
                        <button type="submit" class="btn btn-main">Guardar cambios</button>
                    </div>
                </form>
                <?php endif; ?>
        </div>
    </main>
</div>

<?php if ($editable): ?>
<script>
(function () {
    var lista = document.getElementById('lista-contactos');
    var agregar = document.getElementById('agregar-contacto');
    if (!lista || !agregar) { return; }

    function crearFila() {
        var fila = document.createElement('div');
        fila.className = 'contacto-fila';
        fila.innerHTML =
            '<div class="campo"><label>Nombre *</label>' +
            '<input type="text" name="contacto_nombre[]"></div>' +
            '<div class="campo"><label>Parentesco</label>' +
            '<input type="text" name="contacto_parentesco[]"></div>' +
            '<div class="campo"><label>Teléfono *</label>' +
            '<input type="text" name="contacto_telefono[]"></div>' +
            '<button type="button" class="btn btn-danger quitar-contacto">Quitar</button>';
        return fila;
    }

    agregar.addEventListener('click', function () {
        lista.appendChild(crearFila());
    });

    lista.addEventListener('click', function (e) {
        var boton = e.target.closest('.quitar-contacto');
        if (!boton) { return; }
        var fila = boton.closest('.contacto-fila');
        if (fila) { fila.remove(); }
    });
})();

(function () {
    var lista    = document.getElementById('lista-antecedentes');
    var agregar  = document.getElementById('agregar-antecedente');
    var vacio    = document.getElementById('antecedentes-vacio');
    var contador = document.getElementById('antecedentes-count');
    if (!lista || !agregar) { return; }

    function actualizar() {
        var filas = lista.querySelectorAll('.antecedente-fila');
        Array.prototype.forEach.call(filas, function (fila, i) {
            var num = fila.querySelector('.antecedente-num');
            if (num) {
                num.textContent = ('0' + (i + 1)).slice(-2);
            }
        });
        if (contador) { contador.textContent = filas.length; }
        if (vacio) { vacio.hidden = filas.length > 0; }
    }

    function crearFila() {
        var fila = document.createElement('div');
        fila.className = 'antecedente-fila';

        var num = document.createElement('span');
        num.className = 'antecedente-num';
        fila.appendChild(num);

        var desc = document.createElement('input');
        desc.type = 'text';
        desc.className = 'antecedente-desc';
        desc.name = 'antecedente_descripcion[]';
        desc.placeholder = 'Ej. Diabetes Mellitus';
        fila.appendChild(desc);

        var tiempo = document.createElement('input');
        tiempo.type = 'text';
        tiempo.className = 'antecedente-tiempo';
        tiempo.name = 'antecedente_tiempo[]';
        tiempo.placeholder = 'Ej. Hace 3 años';
        fila.appendChild(tiempo);

        var quitar = document.createElement('button');
        quitar.type = 'button';
        quitar.className = 'btn btn-danger quitar-antecedente';
        quitar.textContent = 'Quitar';
        fila.appendChild(quitar);

        return fila;
    }

    agregar.addEventListener('click', function () {
        lista.appendChild(crearFila());
        actualizar();
        var campos = lista.querySelectorAll('.antecedente-desc');
        if (campos.length) { campos[campos.length - 1].focus(); }
    });

    lista.addEventListener('click', function (e) {
        var boton = e.target.closest('.quitar-antecedente');
        if (!boton) { return; }
        var fila = boton.closest('.antecedente-fila');
        if (fila) {
            fila.remove();
            actualizar();
        }
    });

    actualizar();
})();
</script>
<?php endif; ?>
</body>
</html>
