<?php
require_once __DIR__ . '/../services/MedicoService.php';
require_once __DIR__ . '/../services/ConfiguracionService.php';
require_once __DIR__ . '/../services/BitacoraAccionesService.php';
require_once __DIR__ . '/../helpers/Permisos.php';

class MedicoController {
    private $model;

    public function __construct() {
        $this->model = new MedicoService();
    }

    public function listar() {
        Permisos::exigir('medicos.ver');

        $filtro = (isset($_GET['especialidad']) && ctype_digit($_GET['especialidad']))
            ? (int)$_GET['especialidad']
            : null;

        $colores        = (new ConfiguracionService())->getColoresPersonalizados();
        $especialidades = $this->model->especialidadesActivas();
        require_once __DIR__ . '/../helpers/Paginador.php';
        $pag            = Paginador::cortar($this->model->listar($filtro));
        $medicos        = $pag['items'];
        $mensajeExito   = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError   = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        require_once __DIR__ . '/../views/medicos/listar.php';
    }

    // ----------------------------------------------------------------
    // VER INFORMACIÓN DEL MÉDICO (solo administrador)
    // ----------------------------------------------------------------
    public function ver() {
        Permisos::exigir('medicos.gestionar');

        $id     = ctype_digit($_GET['id_medico'] ?? '') ? (int)$_GET['id_medico'] : 0;
        $medico = $id > 0 ? $this->model->obtenerDetalle($id) : null;

        if (!$medico) {
            $_SESSION['mensaje_error'] = "El médico solicitado no existe.";
            header("Location: index.php?route=medicos");
            exit;
        }

        $especialidades = $this->model->especialidadesParaEditar($id);
        $asignadas      = array_map('intval', array_column($this->model->especialidadesDe($id), 'id_especialidad'));
        $old            = $_SESSION['old'] ?? null;
        unset($_SESSION['old']);

        $mensajeExito = $_SESSION['mensaje_exito'] ?? null;
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        unset($_SESSION['mensaje_exito'], $_SESSION['mensaje_error']);

        $colores = (new ConfiguracionService())->getColoresPersonalizados();
        $activo  = 'medicos';

        require_once __DIR__ . '/../views/medicos/detalle.php';
    }

    // ----------------------------------------------------------------
    // GUARDAR CAMBIOS DE LA FICHA DEL MÉDICO
    // ----------------------------------------------------------------
    public function actualizar() {
        Permisos::exigir('medicos.gestionar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=medicos");
            exit;
        }

        $id     = ctype_digit($_POST['id_medico'] ?? '') ? (int)$_POST['id_medico'] : 0;
        $medico = $id > 0 ? $this->model->obtenerDetalle($id) : null;
        if (!$medico) {
            $_SESSION['mensaje_error'] = "El médico solicitado no existe.";
            header("Location: index.php?route=medicos");
            exit;
        }

        $d = [
            'nombres'              => trim($_POST['nombres'] ?? ''),
            'apellidos'            => trim($_POST['apellidos'] ?? ''),
            'registro_profesional' => trim($_POST['registro_profesional'] ?? ''),
            'telefono'             => trim($_POST['telefono'] ?? ''),
            'correo'               => trim($_POST['correo'] ?? ''),
        ];

        $seleccion = isset($_POST['especialidades']) && is_array($_POST['especialidades'])
            ? array_values(array_unique(array_map('intval', $_POST['especialidades'])))
            : [];
        $d['especialidades'] = $seleccion;

        $errores = [];

        foreach (['nombres' => 'Nombres', 'apellidos' => 'Apellidos',
                  'registro_profesional' => 'Registro profesional'] as $campo => $etiqueta) {
            if ($d[$campo] === '') {
                $errores[] = "El campo $etiqueta es obligatorio.";
            }
        }
        if (!preg_match('/^\+?[0-9]{7,15}$/', $d['telefono'])) {
            $errores[] = "El teléfono no es válido (solo números, 7 a 15 dígitos).";
        }
        if (!filter_var($d['correo'], FILTER_VALIDATE_EMAIL)) {
            $errores[] = "El correo electrónico no es válido.";
        }
        if (!$seleccion) {
            $errores[] = "Selecciona al menos una especialidad.";
        } else {
            $validas = array_map('intval', array_column(
                $this->model->especialidadesParaEditar($id),
                'id_especialidad'
            ));
            if (array_diff($seleccion, $validas)) {
                $errores[] = "Alguna especialidad seleccionada no es válida.";
            }
        }
        if (!$errores && $this->model->existeRegistroDeOtro($d['registro_profesional'], $id)) {
            $errores[] = "Ya existe otro médico con ese registro profesional.";
        }
        if (!$errores && $d['correo'] !== '' && $this->model->existeCorreoDeOtro($d['correo'], $id)) {
            $errores[] = "Ya existe otra persona con ese correo electrónico.";
        }

        if ($errores) {
            $_SESSION['mensaje_error'] = implode(' ', $errores);
            $_SESSION['old'] = $d;
            header("Location: index.php?route=medico_ver&id_medico=" . $id);
            exit;
        }

        try {
            $this->model->actualizar($id, $d, $seleccion);
            $_SESSION['mensaje_exito'] = "La información del médico se actualizó correctamente.";
            header("Location: index.php?route=medico_ver&id_medico=" . $id);
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo actualizar al médico: " . $e->getMessage();
            $_SESSION['old'] = $d;
            header("Location: index.php?route=medico_ver&id_medico=" . $id);
        }
        exit;
    }

    /**
     * Activar / desactivar un médico (solo admin: permiso medicos.gestionar).
     * Desactivarlo oculta sus horarios de la reserva y del calendario;
     * sus citas existentes se conservan.
     */
    public function cambiarEstado() {
        Permisos::exigir('medicos.gestionar');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=medicos");
            exit;
        }

        $id         = ctype_digit($_POST['id_medico'] ?? '') ? (int)$_POST['id_medico'] : 0;
        $estado     = $id > 0 ? $this->model->cambiarEstado($id) : null;
        $especialidad = ctype_digit($_POST['especialidad'] ?? '') ? (int)$_POST['especialidad'] : 0;
        $volver     = 'index.php?route=medicos' . ($especialidad > 0 ? '&especialidad=' . $especialidad : '');

        if ($estado === null) {
            $_SESSION['mensaje_error'] = "Ese médico no existe.";
        } elseif ($estado === 'Inactivo') {
            $_SESSION['mensaje_exito'] = "Médico desactivado: sus horarios ya no se ofrecen al programar citas "
                . "ni aparecen en el calendario. Sus citas existentes se conservan.";
        } else {
            $_SESSION['mensaje_exito'] = "Médico activado: sus horarios vuelven a estar disponibles.";
        }

        header("Location: " . $volver);
        exit;
    }

    public function crear() {
        Permisos::exigir('medicos.gestionar');

        $colores      = (new ConfiguracionService())->getColoresPersonalizados();
        $mensajeError = $_SESSION['mensaje_error'] ?? null;
        $old          = $_SESSION['old'] ?? [];

        // Si llega un id_medico, se reutiliza este mismo formulario para
        // crear únicamente la cuenta de usuario de un médico ya registrado.
        $idMedicoCuenta = ctype_digit($_GET['id_medico'] ?? '') ? (int)$_GET['id_medico'] : 0;
        $modoCuenta     = false;
        $especialidades = $this->model->especialidadesActivas();

        if ($idMedicoCuenta > 0) {
            $this->exigirCreadorCuenta();

            $medico = $this->model->obtenerDetalle($idMedicoCuenta);
            if (!$medico) {
                $_SESSION['mensaje_error'] = "El médico solicitado no existe.";
                header("Location: index.php?route=medicos");
                exit;
            }
            if (!empty($medico['id_cuenta_usuario']) || !empty($medico['usuario'])) {
                $_SESSION['mensaje_error'] = "Ese médico ya tiene una cuenta de usuario vinculada.";
                header("Location: index.php?route=medico_ver&id_medico=" . $idMedicoCuenta);
                exit;
            }

            $modoCuenta     = true;
            $especialidades = $this->model->especialidadesParaEditar($idMedicoCuenta);
            $asignadas      = array_map('intval', array_column($this->model->especialidadesDe($idMedicoCuenta), 'id_especialidad'));

            $old = [
                'nombres'              => $medico['nombres'] ?? '',
                'apellidos'            => $medico['apellidos'] ?? '',
                'ci'                   => $medico['ci'] ?? '',
                'registro_profesional' => $medico['registro_profesional'] ?? '',
                'telefono'             => $medico['telefono'] ?? '',
                'correo'               => $medico['correo'] ?? '',
                'usuario_nombre'       => '',
                'especialidades'       => $asignadas,
            ];

            // Si viene de un intento con error, conserva lo escrito en la cuenta.
            if (is_array($_SESSION['old'] ?? null)) {
                $prev = $_SESSION['old'];
                $old['usuario_nombre'] = (string)($prev['usuario_nombre'] ?? '');
                $old['correo'] = array_key_exists('correo', $prev)
                    ? (string)$prev['correo']
                    : (string)($medico['correo'] ?? '');
            }
        }

        unset($_SESSION['mensaje_error'], $_SESSION['old']);

        require_once __DIR__ . '/../views/medicos/crear.php';
    }

    public function guardar() {
        Permisos::exigir('medicos.gestionar');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=medicos_crear");
            exit;
        }

        // Mismo formulario reutilizado para crear la cuenta de un médico ya
        // registrado: solo se validan y guardan los datos de la cuenta.
        $idMedicoExistente = ctype_digit($_POST['id_medico_existente'] ?? '')
            ? (int)$_POST['id_medico_existente'] : 0;
        if ($idMedicoExistente > 0) {
            $this->guardarCuentaMedico($idMedicoExistente);
            return;
        }

        $d = [
            'nombres'              => trim($_POST['nombres'] ?? ''),
            'apellidos'            => trim($_POST['apellidos'] ?? ''),
            'ci'                   => trim($_POST['ci'] ?? ''),
            'registro_profesional' => trim($_POST['registro_profesional'] ?? ''),
            'telefono'             => trim($_POST['telefono'] ?? ''),
            'usuario_nombre'       => trim($_POST['usuario_nombre'] ?? ''),
            'correo'               => trim($_POST['correo'] ?? ''),
        ];
        $pass  = $_POST['password'] ?? '';
        $pass2 = $_POST['password_confirmar'] ?? '';

        // Especialidades: solo ids numéricos, sin repetidos
        $seleccion = isset($_POST['especialidades']) && is_array($_POST['especialidades'])
            ? array_values(array_unique(array_map('intval', $_POST['especialidades'])))
            : [];
        $d['especialidades'] = $seleccion;

        $errores = [];

        foreach (['nombres' => 'Nombres', 'apellidos' => 'Apellidos', 'registro_profesional' => 'Registro profesional'] as $campo => $etiqueta) {
            if ($d[$campo] === '') {
                $errores[] = "El campo $etiqueta es obligatorio.";
            }
        }

        // El CI es obligatorio y único en persona.
        if ($d['ci'] === '') {
            $errores[] = "El campo CI es obligatorio.";
        } elseif (!preg_match('/^[0-9A-Za-z-]{5,20}$/', $d['ci'])) {
            $errores[] = "El CI no es válido.";
        }

        if (!preg_match('/^\+?[0-9]{7,15}$/', $d['telefono'])) {
            $errores[] = "El teléfono no es válido (solo números, 7 a 15 dígitos).";
        }
        if (strlen($d['usuario_nombre']) < 3) {
            $errores[] = "El nombre de usuario debe tener al menos 3 caracteres.";
        }
        if (!filter_var($d['correo'], FILTER_VALIDATE_EMAIL)) {
            $errores[] = "El correo electrónico no es válido.";
        }
        if (strlen($pass) < 8) {
            $errores[] = "La contraseña debe tener al menos 8 caracteres.";
        } elseif ($pass !== $pass2) {
            $errores[] = "La verificación de la contraseña no coincide.";
        }

        // Especialidades: al menos una y todas válidas
        if (!$seleccion) {
            $errores[] = "Selecciona al menos una especialidad.";
        } else {
            $validas = array_map('intval', array_column($this->model->especialidadesActivas(), 'id_especialidad'));
            if (array_diff($seleccion, $validas)) {
                $errores[] = "Alguna especialidad seleccionada no es válida.";
            }
        }

        if (!$errores) {
            if ($d['registro_profesional'] !== '' && $this->model->existeRegistro($d['registro_profesional'])) {
                $errores[] = "Ya existe un médico con ese registro profesional.";
            }
            if ($this->model->existeCi($d['ci'])) {
                $errores[] = "Ya existe una persona con ese CI.";
            }
            if ($this->model->existeNombreCuenta($d['usuario_nombre'])) {
                $errores[] = "Ese nombre de usuario ya está en uso.";
            }
            if ($this->model->existeCorreoCuenta($d['correo'])) {
                $errores[] = "Ya existe una cuenta con ese correo.";
            }
        }

        if ($errores) {
            $_SESSION['mensaje_error'] = implode(' ', $errores);
            $_SESSION['old'] = $d;
            header("Location: index.php?route=medicos_crear");
            exit;
        }

        try {
            $idMedico = $this->model->crear($d, password_hash($pass, PASSWORD_DEFAULT));

            try {
                $detalle  = $this->model->obtenerDetalle($idMedico) ?: [];
                $nombresEsp = array_map(
                    fn($e) => (string)$e['nombre'],
                    $this->model->especialidadesDe($idMedico)
                );

                (new BitacoraAccionesService())->registrarRegistro(
                    'Personal',
                    'medico',
                    $idMedico,
                    [
                        'tipo'                 => 'Médico',
                        'id_medico'            => $idMedico,
                        'id_persona'           => $detalle['id_persona'] ?? null,
                        'id_cuenta_usuario'    => $detalle['id_cuenta_usuario'] ?? null,
                        'codigo'               => $detalle['codigo'] ?? null,
                        'nombres'              => $detalle['nombres'] ?? $d['nombres'],
                        'apellidos'            => $detalle['apellidos'] ?? $d['apellidos'],
                        'ci'                   => $detalle['ci'] ?? $d['ci'],
                        'usuario'              => $detalle['usuario'] ?? $d['usuario_nombre'],
                        'correo'               => $detalle['correo'] ?? $d['correo'],
                        'telefono'             => $detalle['telefono'] ?? $d['telefono'],
                        'registro_profesional' => $detalle['registro_profesional'] ?? $d['registro_profesional'],
                        'especialidades'       => $nombresEsp,
                    ],
                    (int)($_SESSION['user_id'] ?? 0)
                );
            } catch (Throwable $eBitacora) {
                error_log('Bitácora de acciones (médico): ' . $eBitacora->getMessage());
            }

            $_SESSION['mensaje_exito'] = "Médico registrado correctamente.";
            header("Location: index.php?route=medicos");
        } catch (Throwable $e) {
            error_log($e->getMessage());
            // TEMPORAL mientras desarrollas: muestra el error real
            $_SESSION['mensaje_error'] = "No se pudo registrar al médico: " . $e->getMessage();
            $_SESSION['old'] = $d;
            header("Location: index.php?route=medicos_crear");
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
     * Crea solo la cuenta de usuario para un médico ya registrado (sin
     * cuenta). Se reutiliza el formulario de registro de médico.
     */
    private function guardarCuentaMedico($idMedico) {
        $this->exigirCreadorCuenta();

        $medico = $this->model->obtenerDetalle($idMedico);
        if (!$medico) {
            $_SESSION['mensaje_error'] = "El médico solicitado no existe.";
            header("Location: index.php?route=medicos");
            exit;
        }

        $volver = "index.php?route=medico_ver&id_medico=" . (int)$idMedico;
        if (!empty($medico['id_cuenta_usuario']) || !empty($medico['usuario'])) {
            $_SESSION['mensaje_error'] = "Ese médico ya tiene una cuenta de usuario vinculada.";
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
        } elseif ($this->model->existeCorreoCuenta($correo, (int)$medico['id_persona'])) {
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
            header("Location: index.php?route=medicos_crear&id_medico=" . (int)$idMedico);
            exit;
        }

        try {
            $idCuenta = $this->model->crearCuentaParaMedico(
                (int)$idMedico,
                $usuario,
                $correo,
                password_hash($pass, PASSWORD_DEFAULT)
            );

            try {
                $detalle = $this->model->obtenerDetalle((int)$idMedico) ?: [];
                $nombresEsp = array_map(
                    fn($e) => (string)$e['nombre'],
                    $this->model->especialidadesDe((int)$idMedico)
                );

                (new BitacoraAccionesService())->registrarRegistro(
                    'Personal',
                    'cuenta_usuario',
                    $idCuenta,
                    [
                        'tipo'                 => 'Médico',
                        'id_medico'            => (int)$idMedico,
                        'id_cuenta_usuario'    => $idCuenta,
                        'id_persona'           => $detalle['id_persona'] ?? null,
                        'codigo'               => $detalle['codigo'] ?? null,
                        'nombres'              => $detalle['nombres'] ?? $medico['nombres'],
                        'apellidos'            => $detalle['apellidos'] ?? $medico['apellidos'],
                        'ci'                   => $detalle['ci'] ?? $medico['ci'],
                        'usuario'              => $usuario,
                        'correo'               => $correo,
                        'telefono'             => $detalle['telefono'] ?? $medico['telefono'],
                        'registro_profesional' => $detalle['registro_profesional']
                            ?? $medico['registro_profesional'],
                        'especialidades'       => $nombresEsp,
                    ],
                    (int)($_SESSION['user_id'] ?? 0)
                );
            } catch (Throwable $eBitacora) {
                error_log('Bitácora de acciones (cuenta médico): ' . $eBitacora->getMessage());
            }

            $_SESSION['mensaje_exito'] = "Cuenta de usuario creada y vinculada correctamente.";
        } catch (Throwable $e) {
            error_log($e->getMessage());
            $_SESSION['mensaje_error'] = "No se pudo crear la cuenta: " . $e->getMessage();
            $_SESSION['old'] = ['usuario_nombre' => $usuario, 'correo' => $correo];
            header("Location: index.php?route=medicos_crear&id_medico=" . (int)$idMedico);
            exit;
        }

        header("Location: " . $volver);
        exit;
    }
}