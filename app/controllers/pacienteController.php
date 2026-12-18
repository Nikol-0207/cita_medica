<?php
require_once __DIR__ . '/../services/PacienteService.php';
require_once __DIR__ . '/../services/MedicoService.php';
require_once __DIR__ . '/../services/CitaService.php';
require_once __DIR__ . '/../services/ConfiguracionService.php';
require_once __DIR__ . '/../helpers/Permisos.php';

class PacienteController {
    private $model;

    public function __construct() {
        $this->model = new PacienteService();
    }

    public function listar() {
        Permisos::exigir('pacientes.ver');

        // --- Búsqueda por nombre, apellido, CI o código (escribe y filtra) ---
        $busqueda = trim($_GET['busqueda'] ?? '');
        if (mb_strlen($busqueda) > 60) {
            $busqueda = mb_substr($busqueda, 0, 60);
        }

        // El médico solo ve las citas de sus pacientes (una fila por cita,
        // con especialidad, hora, estado y acciones de su agenda).
        $esMedico = Permisos::esMedico();
        if ($esMedico) {
            $idMedico = (new MedicoService())->idDeCuenta($_SESSION['user_id']);
            $todos    = $idMedico > 0
                ? (new CitaService())->listar(['medico' => $idMedico, 'busqueda' => $busqueda])
                : [];
        } else {
            $todos = $this->model->listar();

            if ($busqueda !== '') {
                $busca = mb_strtolower($busqueda);
                $todos = array_values(array_filter($todos, function ($p) use ($busca) {
                    foreach (['nombres', 'apellidos', 'ci', 'codigo'] as $campo) {
                        $valor = trim((string)($p[$campo] ?? ''));
                        if ($valor !== '' && mb_stripos($valor, $busca) !== false) {
                            return true;
                        }
                    }
                    return false;
                }));
            }
        }

        require_once __DIR__ . '/../helpers/Paginador.php';
        $pag       = Paginador::cortar($todos);
        $pacientes = $pag['items'];
        $hayFiltros = ($busqueda !== '');

        $colores      = (new ConfiguracionService())->getColoresPersonalizados();
        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/pacientes/listar.php';
    }

    // ----------------------------------------------------------------
    // HISTORIAL MÉDICO DEL PACIENTE
    // ----------------------------------------------------------------
    public function ver() {
        Permisos::exigir('pacientes.ver');

        if (Permisos::esPaciente()) {
            $_SESSION['mensaje_error'] = "No tiene permiso para consultar la ficha de otro paciente.";
            header("Location: index.php?route=citas");
            exit;
        }

        $id = ctype_digit($_GET['id_paciente'] ?? '') ? (int)$_GET['id_paciente'] : 0;
        $paciente = $id > 0 ? $this->model->obtenerDetalle($id) : null;

        if (!$paciente) {
            $_SESSION['mensaje_error'] = "El paciente solicitado no existe.";
            header("Location: index.php?route=pacientes");
            exit;
        }

        // El médico solo puede abrir fichas de pacientes que tengan citas con él.
        $esMedico = Permisos::esMedico();
        if ($esMedico) {
            $idMedico = (new MedicoService())->idDeCuenta($_SESSION['user_id']);
            if (!$this->model->tieneCitaConMedico($id, $idMedico)) {
                $_SESSION['mensaje_error'] = "Ese paciente no pertenece a su lista de pacientes.";
                header("Location: index.php?route=pacientes");
                exit;
            }
        }

        $contactos   = $this->model->contactosEmergencia($id);
        $antecedentes = $this->model->parsearAntecedentes($paciente['antecedentes'] ?? null);
        $puedeEditar = Permisos::esAdministrador()
            || (Permisos::esRecepcionista() && Permisos::tiene('pacientes.editar'));
        $old         = $_SESSION['old'] ?? null;
        unset($_SESSION['old']);

        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        $colores = (new ConfiguracionService())->getColoresPersonalizados();
        $activo  = 'pacientes';

        require_once __DIR__ . '/../views/pacientes/detalle.php';
    }

    // ----------------------------------------------------------------
    // GUARDAR CAMBIOS DE LA FICHA DEL PACIENTE
    // ----------------------------------------------------------------
    public function actualizar() {
        Permisos::exigirSesion();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=pacientes");
            exit;
        }

        $esAdmin         = Permisos::esAdministrador();
        $esMedico        = Permisos::esMedico();
        $esRecepcionista = Permisos::esRecepcionista();

        if (!$esAdmin && !$esMedico && !$esRecepcionista) {
            $_SESSION['mensaje_error'] = "No tiene permiso para actualizar la ficha del paciente.";
            header("Location: index.php?route=pacientes");
            exit;
        }
        if ($esRecepcionista && !$esAdmin && !Permisos::tiene('pacientes.editar')) {
            $_SESSION['mensaje_error'] = "Solo puede consultar el historial clínico.";
            header("Location: index.php?route=pacientes");
            exit;
        }

        $id = ctype_digit($_POST['id_paciente'] ?? '') ? (int)$_POST['id_paciente'] : 0;
        $paciente = $id > 0 ? $this->model->obtenerDetalle($id) : null;
        if (!$paciente) {
            $_SESSION['mensaje_error'] = "El paciente solicitado no existe.";
            header("Location: index.php?route=pacientes");
            exit;
        }

        // El médico solo puede agregar información médica de sus pacientes;
        // nunca edita datos personales, contactos ni elimina lo ya registrado.
        if ($esMedico && !$esAdmin) {
            $idMedico = (new MedicoService())->idDeCuenta($_SESSION['user_id']);
            if (!$this->model->tieneCitaConMedico($id, $idMedico)) {
                $_SESSION['mensaje_error'] = "Ese paciente no pertenece a su lista de pacientes.";
                header("Location: index.php?route=pacientes");
                exit;
            }
            $this->actualizarHistorialMedico($id, $paciente);
            return;
        }

        $d = [
            'nombres'          => trim($_POST['nombres'] ?? ''),
            'apellidos'        => trim($_POST['apellidos'] ?? ''),
            'ci'               => trim($_POST['ci'] ?? ''),
            'fecha_nacimiento' => trim($_POST['fecha_nacimiento'] ?? ''),
            'sexo'             => trim($_POST['sexo'] ?? ''),
            'telefono'         => trim($_POST['telefono'] ?? ''),
            'correo'           => trim($_POST['correo'] ?? ''),
            'direccion'        => trim($_POST['direccion'] ?? ''),
            'nro_seguro'       => trim($_POST['nro_seguro'] ?? ''),
            'observaciones'    => trim($_POST['observaciones'] ?? ''),
        ];

        $errores   = [];
        $contactos = [];
        $antecedentes           = [];
        $antecedentesFormulario = [];

        // La información médica solo la edita el administrador; el
        // recepcionista únicamente puede consultar el historial clínico.
        if ($esAdmin) {
            $d['tipo_sangre']           = trim($_POST['tipo_sangre'] ?? '');
            $d['alergias']              = trim($_POST['alergias'] ?? '');
            $d['enfermedades_cronicas'] = trim($_POST['enfermedades_cronicas'] ?? '');
            $d['medicamentos']          = trim($_POST['medicamentos'] ?? '');

            // Antecedentes patológicos: descripción + tiempo de evolución.
            $descripcionesA = $_POST['antecedente_descripcion'] ?? [];
            $tiemposA       = $_POST['antecedente_tiempo'] ?? [];
            if (is_array($descripcionesA) && is_array($tiemposA)) {
                $total = max(count($descripcionesA), count($tiemposA));
                for ($i = 0; $i < $total; $i++) {
                    $descripcion = trim((string)($descripcionesA[$i] ?? ''));
                    $tiempo      = trim((string)($tiemposA[$i] ?? ''));
                    if ($descripcion === '' && $tiempo === '') {
                        continue;
                    }
                    $antecedentesFormulario[] = [
                        'descripcion' => $descripcion,
                        'tiempo'      => $tiempo,
                    ];
                    if ($descripcion === '') {
                        $errores[] = "Indica la descripción de cada antecedente patológico.";
                        continue;
                    }
                    $antecedentes[] = [
                        'descripcion' => $descripcion,
                        'tiempo'      => $tiempo,
                    ];
                }
            }
            $d['antecedentes'] = $antecedentes
                ? json_encode($antecedentes, JSON_UNESCAPED_UNICODE)
                : '';
        }

        // Contactos de emergencia: llegan como tres arrays paralelos.
        $nombresC     = $_POST['contacto_nombre'] ?? [];
        $parentescosC = $_POST['contacto_parentesco'] ?? [];
        $telefonosC   = $_POST['contacto_telefono'] ?? [];
        if (is_array($nombresC) && is_array($parentescosC) && is_array($telefonosC)) {
            $total = max(count($nombresC), count($parentescosC), count($telefonosC));
            for ($i = 0; $i < $total; $i++) {
                $c = [
                    'nombre'     => trim((string)($nombresC[$i] ?? '')),
                    'parentesco' => trim((string)($parentescosC[$i] ?? '')),
                    'telefono'   => trim((string)($telefonosC[$i] ?? '')),
                ];
                if ($c['nombre'] === '' && $c['parentesco'] === '' && $c['telefono'] === '') {
                    continue;
                }
                if ($c['nombre'] === '') {
                    $errores[] = "Indica el nombre del contacto de emergencia.";
                }
                if ($c['telefono'] === '') {
                    $errores[] = "Indica el teléfono del contacto de emergencia.";
                } elseif (!preg_match('/^\+?[0-9]{7,15}$/', $c['telefono'])) {
                    $errores[] = "El teléfono de un contacto de emergencia no es válido.";
                }
                $contactos[] = $c;
            }
        }

        $obligatorios = [
            'nombres'          => 'Nombres',
            'apellidos'        => 'Apellidos',
            'ci'               => 'CI',
            'fecha_nacimiento' => 'Fecha de nacimiento',
            'sexo'             => 'Género',
            'telefono'         => 'Celular',
            'direccion'        => 'Dirección',
        ];
        foreach ($obligatorios as $campo => $etiqueta) {
            if ($d[$campo] === '') {
                $errores[] = "El campo $etiqueta es obligatorio.";
            }
        }

        if ($d['ci'] !== '') {
            if (!preg_match('/^[0-9A-Za-z-]{5,20}$/', $d['ci'])) {
                $errores[] = "El CI no es válido.";
            } elseif ($this->model->existeCiDeOtroPaciente($d['ci'], $id)) {
                $errores[] = "Ya existe otro paciente con ese CI.";
            }
        }
        if ($d['telefono'] !== '' && !preg_match('/^\+?[0-9]{7,15}$/', $d['telefono'])) {
            $errores[] = "El celular no es válido (solo números, 7 a 15 dígitos).";
        }
        if ($d['correo'] !== '' && !filter_var($d['correo'], FILTER_VALIDATE_EMAIL)) {
            $errores[] = "El correo electrónico no es válido.";
        }
        if ($d['correo'] !== '' && $this->model->existeCorreoDeOtroPaciente($d['correo'], $id)) {
            $errores[] = "Ya existe otro paciente con ese correo electrónico.";
        }
        if ($d['fecha_nacimiento'] !== '') {
            $fecha = DateTime::createFromFormat('Y-m-d', $d['fecha_nacimiento']);
            if (!$fecha || $fecha->format('Y-m-d') !== $d['fecha_nacimiento']) {
                $errores[] = "La fecha de nacimiento no es válida.";
            } elseif ($fecha > new DateTime()) {
                $errores[] = "La fecha de nacimiento no puede ser futura.";
            }
        }
        if ($d['sexo'] !== '' && !in_array($d['sexo'], ['M', 'F'], true)) {
            $errores[] = "Selecciona un género válido.";
        }
        if ($esAdmin && !in_array($d['tipo_sangre'], ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
            $errores[] = "Selecciona un grupo sanguíneo válido.";
        }

        $oldGuardado = $d;
        if (!$esAdmin) {
            $antecedentesFormulario = $this->model->parsearAntecedentes($paciente['antecedentes'] ?? null);
        }

        if ($errores) {
            $_SESSION['mensaje_error'] = implode(' ', $errores);
            $_SESSION['old'] = $oldGuardado;
            $_SESSION['old']['contactos'] = $contactos;
            $_SESSION['old']['antecedentes_lista'] = $antecedentesFormulario;
            header("Location: index.php?route=paciente_ver&id_paciente=" . $id);
            exit;
        }

        try {
            $this->model->actualizarDetalle($id, $d, $contactos);
            $_SESSION['mensaje_exito'] = "La información del paciente se actualizó correctamente.";
            header("Location: index.php?route=paciente_ver&id_paciente=" . $id);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo actualizar al paciente: " . $e->getMessage();
            $_SESSION['old'] = $oldGuardado;
            $_SESSION['old']['contactos'] = $contactos;
            $_SESSION['old']['antecedentes_lista'] = $antecedentesFormulario;
            header("Location: index.php?route=paciente_ver&id_paciente=" . $id);
        }
        exit;
    }

    /**
     * El médico agrega información médica: los campos de texto se suman a lo
     * existente y los antecedentes se añaden al final. Nunca se borra nada.
     */
    private function actualizarHistorialMedico($id, array $paciente) {
        $errores = [];

        $sangreActual = trim((string)($paciente['tipo_sangre'] ?? ''));
        $sangrePost   = trim((string)($_POST['tipo_sangre'] ?? ''));
        $d = [
            'tipo_sangre'           => $sangreActual !== '' ? $sangreActual : null,
            'alergias'              => trim((string)($paciente['alergias'] ?? '')),
            'enfermedades_cronicas' => trim((string)($paciente['enfermedades_cronicas'] ?? '')),
            'medicamentos'          => trim((string)($paciente['medicamentos'] ?? '')),
            'antecedentes'          => $paciente['antecedentes'] ?? '',
        ];

        if ($sangreActual === '' && $sangrePost !== '') {
            if (!in_array($sangrePost, ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
                $errores[] = "Selecciona un grupo sanguíneo válido.";
            } else {
                $d['tipo_sangre'] = $sangrePost;
            }
        }

        $agregar = function ($actual, $nuevo) {
            $actual = trim((string)$actual);
            $nuevo  = trim((string)$nuevo);
            if ($nuevo === '') {
                return $actual;
            }
            return $actual === '' ? $nuevo : $actual . "\n" . $nuevo;
        };
        $d['alergias']              = $agregar($paciente['alergias'] ?? '', $_POST['alergias'] ?? '');
        $d['enfermedades_cronicas'] = $agregar($paciente['enfermedades_cronicas'] ?? '', $_POST['enfermedades_cronicas'] ?? '');
        $d['medicamentos']          = $agregar($paciente['medicamentos'] ?? '', $_POST['medicamentos'] ?? '');

        $nuevos = [];
        $antecedentesFormulario = [];
        $descripcionesA = $_POST['antecedente_descripcion'] ?? [];
        $tiemposA       = $_POST['antecedente_tiempo'] ?? [];
        if (is_array($descripcionesA) && is_array($tiemposA)) {
            $total = max(count($descripcionesA), count($tiemposA));
            for ($i = 0; $i < $total; $i++) {
                $descripcion = trim((string)($descripcionesA[$i] ?? ''));
                $tiempo      = trim((string)($tiemposA[$i] ?? ''));
                if ($descripcion === '' && $tiempo === '') {
                    continue;
                }
                $antecedentesFormulario[] = [
                    'descripcion' => $descripcion,
                    'tiempo'      => $tiempo,
                ];
                if ($descripcion === '') {
                    $errores[] = "Indica la descripción de cada antecedente patológico.";
                    continue;
                }
                $nuevos[] = [
                    'descripcion' => $descripcion,
                    'tiempo'      => $tiempo,
                ];
            }
        }
        if ($nuevos) {
            $actuales = $this->model->parsearAntecedentes($paciente['antecedentes'] ?? null);
            $d['antecedentes'] = json_encode(
                array_merge($actuales, $nuevos),
                JSON_UNESCAPED_UNICODE
            );
        }

        if ($errores) {
            $_SESSION['mensaje_error'] = implode(' ', $errores);
            $_SESSION['old'] = $this->datosMedicosParaFormulario($d, $antecedentesFormulario);
            header("Location: index.php?route=paciente_ver&id_paciente=" . $id);
            exit;
        }

        try {
            $this->model->actualizarInformacionMedica($id, $d);
            $_SESSION['mensaje_exito'] = "La información médica se actualizó correctamente.";
            header("Location: index.php?route=paciente_ver&id_paciente=" . $id);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo actualizar la información médica: " . $e->getMessage();
            $_SESSION['old'] = $this->datosMedicosParaFormulario($d, $antecedentesFormulario);
            header("Location: index.php?route=paciente_ver&id_paciente=" . $id);
        }
        exit;
    }

    /** Conserva en sesión solo lo que el médico intentó agregar al formulario. */
    private function datosMedicosParaFormulario(array $d, array $antecedentesNuevos) {
        return [
            'tipo_sangre'           => $d['tipo_sangre'] ?? '',
            'alergias'              => trim((string)($_POST['alergias'] ?? '')),
            'enfermedades_cronicas' => trim((string)($_POST['enfermedades_cronicas'] ?? '')),
            'medicamentos'          => trim((string)($_POST['medicamentos'] ?? '')),
            'antecedentes_nuevos'   => $antecedentesNuevos,
        ];
    }

    public function crear() {
        Permisos::exigir('pacientes.crear');

        $colores      = (new ConfiguracionService())->getColoresPersonalizados();
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        $old          = $_SESSION['old'] ?? [];

        // Si llega un id_paciente, se reutiliza este mismo formulario para
        // crear únicamente la cuenta de usuario de un paciente ya registrado.
        $idPacienteCuenta = ctype_digit($_GET['id_paciente'] ?? '') ? (int)$_GET['id_paciente'] : 0;
        $modoCuenta       = false;

        if ($idPacienteCuenta > 0) {
            $this->exigirCreadorCuenta();

            $paciente = $this->model->obtenerDetalle($idPacienteCuenta);
            if (!$paciente) {
                $_SESSION['mensaje_error'] = "El paciente solicitado no existe.";
                header("Location: index.php?route=pacientes");
                exit;
            }
            if (!empty($paciente['id_cuenta_usuario']) || !empty($paciente['usuario'])) {
                $_SESSION['mensaje_error'] = "Ese paciente ya tiene una cuenta de usuario vinculada.";
                header("Location: index.php?route=paciente_ver&id_paciente=" . $idPacienteCuenta);
                exit;
            }

            $modoCuenta = true;
            $contactos  = $this->model->contactosEmergencia($idPacienteCuenta);
            $contacto   = $contactos[0] ?? ['nombre' => '', 'parentesco' => '', 'telefono' => ''];

            $old = [
                'nombres'            => $paciente['nombres'] ?? '',
                'apellidos'          => $paciente['apellidos'] ?? '',
                'ci'                 => $paciente['ci'] ?? '',
                'nro_seguro'         => $paciente['nro_seguro'] ?? '',
                'fecha_nacimiento'   => !empty($paciente['fecha_nacimiento'])
                    ? substr((string)$paciente['fecha_nacimiento'], 0, 10) : '',
                'sexo'               => $paciente['sexo'] ?? '',
                'telefono'           => $paciente['telefono'] ?? '',
                'correo'             => $paciente['correo'] ?? '',
                'direccion'          => $paciente['direccion'] ?? '',
                'tipo_sangre'        => $paciente['tipo_sangre'] ?? '',
                'alergias'           => $paciente['alergias'] ?? '',
                'observaciones'      => $paciente['observaciones'] ?? '',
                'contacto_nombre'    => $contacto['nombre'] ?? '',
                'contacto_parentesco'=> $contacto['parentesco'] ?? '',
                'contacto_telefono'  => $contacto['telefono'] ?? '',
                'crear_cuenta'       => '1',
                'usuario_nombre'     => '',
            ];

            // Si viene de un intento con error, conserva lo escrito en la cuenta.
            if (is_array($_SESSION['old'] ?? null)) {
                $prev = $_SESSION['old'];
                $old['usuario_nombre'] = (string)($prev['usuario_nombre'] ?? '');
                $old['correo'] = array_key_exists('correo', $prev)
                    ? (string)$prev['correo']
                    : (string)($paciente['correo'] ?? '');
            }
        }

        unset($_SESSION['mensaje_error'], $_SESSION['old']);

        require_once __DIR__ . '/../views/pacientes/crear.php';
    }
     
     public function guardar() {
    Permisos::exigir('pacientes.crear');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header("Location: index.php?route=pacientes_crear");
        exit;
    }

    // Mismo formulario reutilizado para crear la cuenta de un paciente ya
    // registrado: solo se validan y guardan los datos de la cuenta.
    $idPacienteExistente = ctype_digit($_POST['id_paciente_existente'] ?? '')
        ? (int)$_POST['id_paciente_existente'] : 0;
    if ($idPacienteExistente > 0) {
        $this->guardarCuentaPaciente($idPacienteExistente);
        return;
    }

    $campos = ['nombres', 'apellidos', 'ci', 'nro_seguro', 'fecha_nacimiento', 'sexo', 'telefono',
               'correo', 'direccion', 'tipo_sangre', 'alergias', 'contacto_nombre',
               'contacto_parentesco', 'contacto_telefono', 'observaciones',
               'usuario_nombre'];                                     // NUEVO
    $d = [];
    foreach ($campos as $c) {
        $d[$c] = trim($_POST[$c] ?? '');
    }
    $crearCuenta      = isset($_POST['crear_cuenta']);                // NUEVO
    $d['crear_cuenta'] = $crearCuenta ? '1' : '';                     // NUEVO
    $pass  = $_POST['password'] ?? '';                                // NUEVO
    $pass2 = $_POST['password_confirmar'] ?? '';                      // NUEVO

    $errores = [];

    // 1. Obligatorios (coinciden con los NOT NULL de la tabla paciente)
    $obligatorios = [
        'nombres'          => 'Nombres',
        'apellidos'        => 'Apellidos',
        'ci'               => 'CI',
        'fecha_nacimiento' => 'Fecha de nacimiento',
        'sexo'             => 'Género',
        'telefono'         => 'Celular',
        'direccion'        => 'Dirección',
    ];
    foreach ($obligatorios as $campo => $etiqueta) {
        if ($d[$campo] === '') {
            $errores[] = "El campo $etiqueta es obligatorio.";
        }
    }

    // 2. Formato (solo si escribió algo)
    if ($d['ci'] !== '') {
        if (!preg_match('/^[0-9A-Za-z-]{5,20}$/', $d['ci'])) {
            $errores[] = "El CI no es válido.";
        } elseif ($this->model->existeCi($d['ci'])) {
            $errores[] = "Ya existe un paciente con ese CI.";
        }
    }

    if ($d['telefono'] !== '' && !preg_match('/^\+?[0-9]{7,15}$/', $d['telefono'])) {
        $errores[] = "El celular no es válido (solo números, 7 a 15 dígitos).";
    }

    if ($d['fecha_nacimiento'] !== '') {
        $fecha = DateTime::createFromFormat('Y-m-d', $d['fecha_nacimiento']);
        if (!$fecha || $fecha->format('Y-m-d') !== $d['fecha_nacimiento']) {
            $errores[] = "La fecha de nacimiento no es válida.";
        } elseif ($fecha > new DateTime()) {
            $errores[] = "La fecha de nacimiento no puede ser futura.";
        }
    }

    if ($d['sexo'] !== '' && !in_array($d['sexo'], ['M', 'F'], true)) {
        $errores[] = "Selecciona un género válido.";
    }

    if ($d['tipo_sangre'] !== '' && !in_array($d['tipo_sangre'], ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'], true)) {
        $errores[] = "Selecciona un grupo sanguíneo válido.";
    }

    if ($d['correo'] !== '' && !filter_var($d['correo'], FILTER_VALIDATE_EMAIL)) {
        $errores[] = "El correo electrónico no es válido.";
    }
    // El correo es único en persona (índice sobre LOWER(correo)).
    if ($d['correo'] !== '' && $this->model->existeCorreo($d['correo'])) {
        $errores[] = "Ya existe una persona con ese correo electrónico.";
    }

    // 3. Contacto de emergencia: opcional, pero si lo llena debe estar completo
    $hayContacto = $d['contacto_nombre'] !== '' || $d['contacto_parentesco'] !== '' || $d['contacto_telefono'] !== '';
    if ($hayContacto) {
        if ($d['contacto_nombre'] === '') {
            $errores[] = "Indica el nombre del contacto de emergencia.";
        }
        if ($d['contacto_telefono'] === '') {
            $errores[] = "Indica el teléfono del contacto de emergencia.";
        } elseif (!preg_match('/^\+?[0-9]{7,15}$/', $d['contacto_telefono'])) {
            $errores[] = "El teléfono del contacto de emergencia no es válido.";
        }
    }

    // 4. NUEVO: cuenta de usuario (solo si marcó el check)
    $hash = null;
    if ($crearCuenta) {
        if ($d['correo'] === '') {
            $errores[] = "Para crear la cuenta, el correo es obligatorio.";
        } elseif (filter_var($d['correo'], FILTER_VALIDATE_EMAIL) && $this->model->existeCorreoCuenta($d['correo'])) {
            $errores[] = "Ya existe una cuenta con ese correo.";
        }

        if (strlen($d['usuario_nombre']) < 3) {
            $errores[] = "El nombre de usuario debe tener al menos 3 caracteres.";
        } elseif ($this->model->existeNombreCuenta($d['usuario_nombre'])) {
            $errores[] = "Ese nombre de usuario ya está en uso.";
        }

        if (strlen($pass) < 8) {
            $errores[] = "La contraseña debe tener al menos 8 caracteres.";
        } elseif ($pass !== $pass2) {
            $errores[] = "La verificación de la contraseña no coincide.";
        } else {
            $hash = password_hash($pass, PASSWORD_DEFAULT);
        }
    }

    if ($errores) {
        $_SESSION['mensaje_error'] = implode(' ', $errores);
        $_SESSION['old'] = $d;
        header("Location: index.php?route=pacientes_crear");
        exit;
    }

    try {
        $this->model->crear($d, $hash);                               // NUEVO: segundo parámetro
        $_SESSION['mensaje_exito'] = $crearCuenta
            ? "Paciente registrado con cuenta de usuario."
            : "Paciente registrado correctamente.";
        header("Location: index.php?route=pacientes");
    } catch (Throwable $e) {
        error_log($e->getMessage());
        // TEMPORAL mientras desarrollas: muestra el error real
        $_SESSION['mensaje_error'] = "No se pudo registrar al paciente: " . $e->getMessage();
        $_SESSION['old'] = $d;
        header("Location: index.php?route=pacientes_crear");
    }
    exit;
    }

    /** Solo administrador y recepcionista pueden crear cuentas de usuario. */
    private function exigirCreadorCuenta() {
        if (!Permisos::puedeCrearCuenta()) {
            $_SESSION['mensaje_error'] = "Solo el administrador o el recepcionista pueden crear cuentas de usuario.";
            $destino = Permisos::inicio();
            if ($destino === ($_GET['route'] ?? '')) {
                $destino = 'perfil';
            }
            header("Location: index.php?route=" . $destino);
            exit;
        }
    }

    /**
     * Crea solo la cuenta de usuario para un paciente ya registrado (sin
     * cuenta). Se reutiliza el formulario de registro de paciente.
     */
    private function guardarCuentaPaciente($idPaciente) {
        $this->exigirCreadorCuenta();

        $paciente = $this->model->obtenerDetalle($idPaciente);
        if (!$paciente) {
            $_SESSION['mensaje_error'] = "El paciente solicitado no existe.";
            header("Location: index.php?route=pacientes");
            exit;
        }

        $volver = "index.php?route=paciente_ver&id_paciente=" . (int)$idPaciente;
        if (!empty($paciente['id_cuenta_usuario']) || !empty($paciente['usuario'])) {
            $_SESSION['mensaje_error'] = "Ese paciente ya tiene una cuenta de usuario vinculada.";
            header("Location: " . $volver);
            exit;
        }

        $usuario = trim($_POST['usuario_nombre'] ?? '');
        $correo  = trim($_POST['correo'] ?? '');
        $pass    = $_POST['password'] ?? '';
        $pass2   = $_POST['password_confirmar'] ?? '';
        $errores = [];

        if (strlen($usuario) < 3) {
            $errores[] = "El nombre de usuario debe tener al menos 3 caracteres.";
        } elseif ($this->model->existeNombreCuenta($usuario)) {
            $errores[] = "Ese nombre de usuario ya está en uso.";
        }

        if ($correo === '') {
            $errores[] = "Para crear la cuenta, el correo es obligatorio.";
        } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $errores[] = "El correo electrónico no es válido.";
        } elseif ($this->model->existeCorreoCuenta($correo, (int)$paciente['id_persona'])) {
            $errores[] = "Ya existe otra persona con ese correo electrónico.";
        }

        if (strlen($pass) < 8) {
            $errores[] = "La contraseña debe tener al menos 8 caracteres.";
        } elseif ($pass !== $pass2) {
            $errores[] = "La verificación de la contraseña no coincide.";
        }

        if ($errores) {
            $_SESSION['mensaje_error'] = implode(' ', $errores);
            $_SESSION['old'] = ['usuario_nombre' => $usuario, 'correo' => $correo];
            header("Location: index.php?route=pacientes_crear&id_paciente=" . (int)$idPaciente);
            exit;
        }

        try {
            $this->model->crearCuentaParaPaciente(
                (int)$idPaciente,
                $usuario,
                $correo,
                password_hash($pass, PASSWORD_DEFAULT)
            );
            $_SESSION['mensaje_exito'] = "Cuenta de usuario creada y vinculada correctamente.";
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo crear la cuenta: " . $e->getMessage();
            $_SESSION['old'] = ['usuario_nombre' => $usuario, 'correo' => $correo];
            header("Location: index.php?route=pacientes_crear&id_paciente=" . (int)$idPaciente);
            exit;
        }

        header("Location: " . $volver);
        exit;
    }
    
}