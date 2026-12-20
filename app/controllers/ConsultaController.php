<?php
require_once __DIR__ . '/../helpers/Permisos.php';
require_once __DIR__ . '/../helpers/ErroresBD.php';
require_once __DIR__ . '/../services/ConsultaService.php';
require_once __DIR__ . '/../services/MedicoService.php';
require_once __DIR__ . '/../services/ConfiguracionService.php';

/**
 * Atención médica: el botón «Atender» de una cita Confirmada lleva al médico
 * a este formulario. Al guardar se registra la consulta y la cita queda
 * marcada como Atendida.
 */
class ConsultaController {
    private $model;

    public function __construct() {
        $this->model = new ConsultaService();
    }

    /** Formulario de registro de consulta para una cita Confirmada del médico. */
    public function crear() {
        Permisos::exigir('citas.ver');
        if (!Permisos::esMedico()) {
            $_SESSION['mensaje_error'] = "Solo el médico puede registrar la consulta de una cita.";
            header("Location: index.php?route=citas");
            exit;
        }

        $idCita   = ctype_digit($_GET['id_cita'] ?? '') ? (int)$_GET['id_cita'] : 0;
        $idMedico = (int)(new MedicoService())->idDeCuenta($_SESSION['user_id']);
        $cita     = $idCita > 0 && $idMedico > 0
            ? $this->model->obtenerCitaParaConsulta($idCita, $idMedico)
            : null;

        if (!$cita) {
            $_SESSION['mensaje_error'] = "La cita no existe o no pertenece a su agenda.";
            header("Location: index.php?route=citas");
            exit;
        }
        if (($cita['estado'] ?? '') !== 'Confirmada') {
            $_SESSION['mensaje_error'] = "Solo se puede registrar la consulta de una cita Confirmada.";
            header("Location: index.php?route=citas");
            exit;
        }
        if ($this->model->existeConsulta($idCita)) {
            $_SESSION['mensaje_error'] = "Esta cita ya tiene una consulta registrada.";
            header("Location: index.php?route=citas");
            exit;
        }

        $old     = $_SESSION['old'] ?? null;
        $errores = $_SESSION['errores'] ?? [];
        unset($_SESSION['old'], $_SESSION['errores']);

        $colores        = (new ConfiguracionService())->getColoresPersonalizados();
        $hoy            = date('Y-m-d');
        $fechaReceta    = date('d/m/Y');

        require_once __DIR__ . '/../views/consultas/crear.php';
    }

    /** Valida y guarda la consulta; marca la cita como Atendida. */
    public function guardar() {
        Permisos::exigir('citas.ver');
        if (!Permisos::esMedico()) {
            $_SESSION['mensaje_error'] = "Solo el médico puede registrar la consulta de una cita.";
            header("Location: index.php?route=citas");
            exit;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: index.php?route=citas");
            exit;
        }

        $idCita   = ctype_digit($_POST['id_cita'] ?? '') ? (int)$_POST['id_cita'] : 0;
        $idMedico = (int)(new MedicoService())->idDeCuenta($_SESSION['user_id']);

        $d = [
            'id_cita'          => $idCita,
            'sintomas'         => trim((string)($_POST['sintomas'] ?? '')),
            'peso_kg'          => trim((string)($_POST['peso_kg'] ?? '')),
            'talla_cm'         => trim((string)($_POST['talla_cm'] ?? '')),
            'presion_arterial' => trim((string)($_POST['presion_arterial'] ?? '')),
            'temperatura'      => trim((string)($_POST['temperatura'] ?? '')),
            'diagnostico'      => trim((string)($_POST['diagnostico'] ?? '')),
            'tratamiento'      => trim((string)($_POST['tratamiento'] ?? '')),
            'indicaciones'     => trim((string)($_POST['indicaciones'] ?? '')),
            'observaciones'    => trim((string)($_POST['observaciones'] ?? '')),
            'proxima_cita'     => trim((string)($_POST['proxima_cita'] ?? '')),
            'receta_medicamentos' => trim((string)($_POST['receta_medicamentos'] ?? '')),
            'receta_indicaciones' => trim((string)($_POST['receta_indicaciones'] ?? '')),
        ];

        $errores = [];

        // Obligatorios: síntomas, diagnóstico y tratamiento.
        if ($d['sintomas'] === '') {
            $errores[] = "Los síntomas son obligatorios.";
        }
        if ($d['diagnostico'] === '') {
            $errores[] = "El diagnóstico es obligatorio.";
        }
        if ($d['tratamiento'] === '') {
            $errores[] = "El tratamiento es obligatorio.";
        }

        // Opcionales: si se escriben, deben ser válidos. Vacío se guarda NULL.
        $numeroOpcional = function ($valor, $campo, $min, $max) use (&$errores) {
            if ($valor === '') {
                return null;
            }
            $normalizado = str_replace(',', '.', $valor);
            if (!is_numeric($normalizado)) {
                $errores[] = "El campo $campo debe ser numérico.";
                return null;
            }
            $n = (float)$normalizado;
            if ($n < $min || $n > $max) {
                $errores[] = "El campo $campo debe estar entre $min y $max.";
                return null;
            }
            return $n;
        };

        $d['peso_kg']     = $numeroOpcional($d['peso_kg'], 'peso (kg)', 0, 500);
        $d['talla_cm']    = $numeroOpcional($d['talla_cm'], 'talla (cm)', 0, 300);
        $d['temperatura'] = $numeroOpcional($d['temperatura'], 'temperatura (°C)', 30, 45);

        $d['presion_arterial'] = $d['presion_arterial'] !== '' ? $d['presion_arterial'] : null;
        if ($d['presion_arterial'] !== null && mb_strlen($d['presion_arterial']) > 20) {
            $errores[] = "La presión arterial es demasiado larga (máximo 20 caracteres).";
        }

        $d['indicaciones']          = $d['indicaciones'] !== '' ? $d['indicaciones'] : null;
        $d['observaciones']         = $d['observaciones'] !== '' ? $d['observaciones'] : null;
        $d['receta_medicamentos']   = $d['receta_medicamentos'] !== '' ? $d['receta_medicamentos'] : null;
        $d['receta_indicaciones']   = $d['receta_indicaciones'] !== '' ? $d['receta_indicaciones'] : null;
        if (($d['receta_medicamentos'] !== null && mb_strlen($d['receta_medicamentos']) > 4000)
            || ($d['receta_indicaciones'] !== null && mb_strlen($d['receta_indicaciones']) > 2000)) {
            $errores[] = "La receta es demasiado larga (máximo 6000 caracteres).";
        }

        $d['proxima_cita'] = $d['proxima_cita'] !== '' ? $d['proxima_cita'] : null;
        if ($d['proxima_cita'] !== null) {
            $fechaValida = DateTime::createFromFormat('Y-m-d', $d['proxima_cita']);
            if (!$fechaValida || $fechaValida->format('Y-m-d') !== $d['proxima_cita']) {
                $errores[] = "La próxima cita no tiene una fecha válida.";
            } elseif ($d['proxima_cita'] < date('Y-m-d')) {
                $errores[] = "La próxima cita no puede ser anterior a hoy.";
            }
        }

        if ($errores) {
            // Para rellenar el formulario se conservan los textos originales.
            $_SESSION['old'] = [
                'id_cita'          => $idCita,
                'sintomas'         => trim((string)($_POST['sintomas'] ?? '')),
                'peso_kg'          => trim((string)($_POST['peso_kg'] ?? '')),
                'talla_cm'         => trim((string)($_POST['talla_cm'] ?? '')),
                'presion_arterial' => trim((string)($_POST['presion_arterial'] ?? '')),
                'temperatura'      => trim((string)($_POST['temperatura'] ?? '')),
                'diagnostico'      => trim((string)($_POST['diagnostico'] ?? '')),
                'tratamiento'      => trim((string)($_POST['tratamiento'] ?? '')),
                'indicaciones'     => trim((string)($_POST['indicaciones'] ?? '')),
                'observaciones'    => trim((string)($_POST['observaciones'] ?? '')),
                'proxima_cita'        => trim((string)($_POST['proxima_cita'] ?? '')),
                'receta_medicamentos' => trim((string)($_POST['receta_medicamentos'] ?? '')),
                'receta_indicaciones' => trim((string)($_POST['receta_indicaciones'] ?? '')),
            ];
            $_SESSION['errores'] = $errores;
            header("Location: index.php?route=consulta_crear&id_cita=" . $idCita);
            exit;
        }

        try {
            $this->model->registrar($idCita, $idMedico, $d);
            $_SESSION['mensaje_exito'] = "Consulta registrada. La cita quedó marcada como Atendida.";
            header("Location: index.php?route=citas");
            exit;
        } catch (Throwable $e) {
            error_log('Registrar consulta: ' . $e->getMessage());
            $_SESSION['old'] = [
                'id_cita'          => $idCita,
                'sintomas'         => trim((string)($_POST['sintomas'] ?? '')),
                'peso_kg'          => trim((string)($_POST['peso_kg'] ?? '')),
                'talla_cm'         => trim((string)($_POST['talla_cm'] ?? '')),
                'presion_arterial' => trim((string)($_POST['presion_arterial'] ?? '')),
                'temperatura'      => trim((string)($_POST['temperatura'] ?? '')),
                'diagnostico'      => trim((string)($_POST['diagnostico'] ?? '')),
                'tratamiento'      => trim((string)($_POST['tratamiento'] ?? '')),
                'indicaciones'     => trim((string)($_POST['indicaciones'] ?? '')),
                'observaciones'    => trim((string)($_POST['observaciones'] ?? '')),
                'proxima_cita'        => trim((string)($_POST['proxima_cita'] ?? '')),
                'receta_medicamentos' => trim((string)($_POST['receta_medicamentos'] ?? '')),
                'receta_indicaciones' => trim((string)($_POST['receta_indicaciones'] ?? '')),
            ];
            $_SESSION['errores'] = ["No se pudo registrar la consulta: " . ErroresBD::mensaje($e)];
            header("Location: index.php?route=consulta_crear&id_cita=" . $idCita);
            exit;
        }
    }
}
