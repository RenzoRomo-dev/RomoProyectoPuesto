<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Controlador\Session;
use App\Controlador\Uuid;
use App\Controlador\Validador;
use App\Modelo\AnimalDao;
use App\Modelo\VacunacionDao;
use App\Modelo\Animal;
use App\Modelo\Usuario;
use App\Modelo\Vacunacion;
use PDOException;

/**
 * Control sanitario y registro de vacunas (escritura exclusiva del VETERINARIO).
 */
final class VacunacionController
{
    private VacunacionDao $vacunacionDao;
    private AnimalDao     $animalDao;

    /**
     * Inicializa los DAOs de vacunaciones y animales para listar historial sanitario y registrar dosis.
     */
    public function __construct(?VacunacionDao $vacunacionDao = null, ?AnimalDao $animalDao = null)
    {
        $this->vacunacionDao = $vacunacionDao ?? new VacunacionDao();
        $this->animalDao     = $animalDao ?? new AnimalDao();
    }

    /**
     * Vista de Sanidad / Vacunas:
     *  - Muestra alertas automáticas de vacunas recurrentes (1 mes antes y 1 semana antes).
     *  - Muestra el conteo (Vacunados al día vs. Faltan vacunar).
     *  - Si el usuario logueado es VETERINARIO, muestra el formulario con
     *    múltiples checkboxes adaptados por especie y permite editar/eliminar
     *    únicamente los registros propios.
     */
    public function index(): void
    {
        Session::exigirLogin();

        $caravanaFiltro = trim((string) ($_GET['q'] ?? ''));
        $vista          = strtoupper(trim((string) ($_GET['vista'] ?? 'FALTAN')));
        if (!in_array($vista, ['FALTAN', 'VACUNADOS', 'HISTORIAL', 'ALERTAS'], true)) {
            $vista = 'FALTAN';
        }

        $resumen               = $this->animalDao->obtenerResumenSanitario();
        $faltanVacunar         = $this->animalDao->buscarConFiltros($caravanaFiltro, '', 'DISPONIBLE', 'FALTAN');
        $animalesVacunados     = $this->animalDao->buscarConFiltros($caravanaFiltro, '', 'DISPONIBLE', 'VACUNADOS');
        $historial             = $this->vacunacionDao->listarHistorial($caravanaFiltro);
        $alertas               = $this->vacunacionDao->listarAlertas($caravanaFiltro);
        $animalesDisponibles   = $this->animalDao->buscarConFiltros('', '', 'DISPONIBLE', 'TODOS');
        $animalPreseleccionado = trim((string) ($_GET['animal_id'] ?? ''));
        $vacunasPorEspecie     = Vacunacion::VACUNAS_POR_ESPECIE;

        $usuarioActual           = Session::usuario();
        $rolActual               = $usuarioActual['rol'] ?? '';
        $idVeterinarioActual     = (string) ($usuarioActual['id'] ?? '');
        $nombreVeterinarioActual = (string) ($usuarioActual['nombre'] ?? '');
        $esVeterinario           = ($rolActual === Usuario::ROL_VETERINARIO);

        $vacunaEditar = null;
        $editarId     = trim((string) ($_GET['editar'] ?? ''));
        if ($esVeterinario && $editarId !== '' && Uuid::esValido($editarId)) {
            $registro = $this->vacunacionDao->buscarPorId($editarId);
            if ($registro === null) {
                Session::setFlash('warning', 'El registro de vacunación solicitado no existe o fue eliminado.');
            } elseif ($registro['veterinario_id'] !== $idVeterinarioActual) {
                Session::setFlash('danger', 'Seguridad RLS: Sólo podés editar los registros médicos que vos mismo creaste.');
            } else {
                $vacunaEditar = $registro;
            }
        }

        $titulo = 'Sanidad y Control de Vacunaciones';
        require __DIR__ . '/../vista/vacunaciones/index.php';
    }

    /**
     * Registra una o múltiples vacunaciones (EXCLUSIVO para el rol VETERINARIO).
     * Soporta selección por múltiples checkboxes según especie y cálculo automático
     * de próxima dosis para vacunas recurrentes.
     */
    public function crear(): void
    {
        Session::exigirRol([Usuario::ROL_VETERINARIO]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=vacunaciones');
            exit;
        }

        $animalId              = trim((string) ($_POST['animal_id'] ?? ''));
        $animalesLotePost      = $_POST['animales_lote'] ?? [];
        $fechaAplicacion       = trim((string) ($_POST['fecha_aplicacion'] ?? date('Y-m-d')));
        $proximaDosisManual    = trim((string) ($_POST['proxima_dosis'] ?? ''));
        $estadoSaludResultante = strtoupper(trim((string) ($_POST['estado_salud_resultante'] ?? Animal::SALUD_SANO)));
        $observaciones         = trim((string) ($_POST['observaciones'] ?? ''));
        $esRecurrente          = isset($_POST['recurrencia_control'])
            ? isset($_POST['es_recurrente'])
            : true;
        $mesesCustomRaw        = trim((string) ($_POST['meses_recurrencia'] ?? ''));
        $mesesCustom           = ($mesesCustomRaw !== '' && ctype_digit($mesesCustomRaw) && (int) $mesesCustomRaw > 0)
            ? (int) $mesesCustomRaw
            : null;

        // Recolecta uno o múltiples animales (individual o aplicación por lote)
        $animalIdsObjetivo = [];
        if (is_array($animalesLotePost)) {
            foreach ($animalesLotePost as $aidLote) {
                $aidStr = trim((string) $aidLote);
                if ($aidStr !== '' && !in_array($aidStr, $animalIdsObjetivo, true)) {
                    $animalIdsObjetivo[] = $aidStr;
                }
            }
        }
        if ($animalId !== '' && !in_array($animalId, $animalIdsObjetivo, true)) {
            $animalIdsObjetivo[] = $animalId;
        }

        // Recolecta vacunas marcadas por checkboxes y/o vacuna adicional escrita
        $vacunasRaw = [];
        if (isset($_POST['vacunas']) && is_array($_POST['vacunas'])) {
            foreach ($_POST['vacunas'] as $vItem) {
                $vStr = trim((string) $vItem);
                if ($vStr !== '') {
                    $vacunasRaw[] = $vStr;
                }
            }
        }
        $vacunaIndividual = trim((string) ($_POST['vacuna'] ?? ''));
        $vacunaOtra       = trim((string) ($_POST['vacuna_otra'] ?? ''));
        if ($vacunaIndividual !== '') {
            $vacunasRaw[] = $vacunaIndividual;
        }
        if ($vacunaOtra !== '') {
            $vacunasRaw[] = $vacunaOtra;
        }

        $vacunasSeleccionadas = [];
        foreach ($vacunasRaw as $vNombre) {
            $clave = function_exists('mb_strtolower')
                ? mb_strtolower($vNombre, 'UTF-8')
                : strtolower($vNombre);
            if (!isset($vacunasSeleccionadas[$clave])) {
                $vacunasSeleccionadas[$clave] = $vNombre;
            }
        }
        $vacunasSeleccionadas = array_values($vacunasSeleccionadas);

        $errores           = [];
        $animalesObjetivo  = [];
        if (empty($animalIdsObjetivo)) {
            $errores[] = 'Seleccioná al menos un animal por su caravana (individual o en lote).';
        } else {
            foreach ($animalIdsObjetivo as $aid) {
                $an = Uuid::esValido($aid) ? $this->animalDao->buscarPorId($aid) : null;
                if ($an === null) {
                    $errores[] = 'Uno de los animales seleccionados no existe.';
                    break;
                }
                if ($an['estado'] === Animal::ESTADO_MUERTO) {
                    $errores[] = "No se puede vacunar el animal {$an['caravana']} porque está dado de baja por muerte.";
                } else {
                    $animalesObjetivo[] = $an;
                }
            }
        }

        if (empty($vacunasSeleccionadas)) {
            $errores[] = 'Marcá al menos una vacuna aplicada en la lista de checkboxes (o ingresá otra vacuna).';
        } else {
            foreach ($vacunasSeleccionadas as $vacNombre) {
                if (!Validador::vacuna($vacNombre)) {
                    $errores[] = "El nombre de la vacuna '{$vacNombre}' debe tener entre 2 y 80 caracteres válidos.";
                }
            }
        }

        if (!Validador::fechaIso($fechaAplicacion) || $fechaAplicacion > date('Y-m-d')) {
            $errores[] = 'La fecha de aplicación debe ser válida y no puede ser futura.';
        }
        if ($proximaDosisManual !== '') {
            if (!Validador::fechaIso($proximaDosisManual) || $proximaDosisManual <= $fechaAplicacion) {
                $errores[] = 'La fecha de próxima dosis debe ser posterior a la fecha de aplicación.';
            }
        }
        if (!in_array($estadoSaludResultante, Vacunacion::ESTADOS_SALUD_RESULTANTES, true)) {
            $errores[] = 'Seleccioná un estado de salud resultante válido.';
        }

        if (!empty($errores)) {
            Session::setFlash('danger', implode(' ', $errores));
            header('Location: index.php?r=vacunaciones&animal_id=' . urlencode($animalId));
            exit;
        }

        $veterinarioId = (string) Session::usuario()['id'];
        $registros     = [];
        $resumenVac    = [];
        $caravanas     = [];

        foreach ($animalesObjetivo as $animal) {
            $caravanas[]   = (string) $animal['caravana'];
            $especieNombre = (string) $animal['especie_nombre'];

            foreach ($vacunasSeleccionadas as $vacNombre) {
                if ($proximaDosisManual !== '') {
                    $proxima = $proximaDosisManual;
                    $esRec   = true;
                } elseif ($esRecurrente) {
                    $proxima = Vacunacion::calcularProximaFecha($fechaAplicacion, $vacNombre, $especieNombre, $mesesCustom);
                    $esRec   = true;
                } else {
                    $proxima = null;
                    $esRec   = false;
                }

                $registros[] = new Vacunacion(
                    Uuid::v4(),
                    (string) $animal['id'],
                    $veterinarioId,
                    $vacNombre,
                    $fechaAplicacion,
                    $proxima,
                    $estadoSaludResultante,
                    $observaciones,
                    null,
                    null,
                    null,
                    $esRec
                );

                if (!isset($resumenVac[$vacNombre])) {
                    $resumenVac[$vacNombre] = $proxima !== null
                        ? "{$vacNombre} (próx: " . date('d/m/Y', strtotime($proxima)) . ")"
                        : "{$vacNombre} (dosis única)";
                }
            }
        }

        try {
            $this->vacunacionDao->crearLoteVacunas($registros);
            $cantAnim = count($animalesObjetivo);
            $cantRegs = count($registros);
            $descCar  = $cantAnim === 1
                ? "caravana {$caravanas[0]}"
                : "{$cantAnim} animales (" . implode(', ', array_slice($caravanas, 0, 5)) . ($cantAnim > 5 ? '...' : '') . ")";
            Session::setFlash(
                'success',
                "Se registraron {$cantRegs} dosis en {$descCar}: " . implode(', ', array_values($resumenVac)) .
                ". Estado de salud actualizado a {$estadoSaludResultante}."
            );
        } catch (PDOException $e) {
            Session::setFlash('danger', 'No se pudo registrar la vacunación: ' . $e->getMessage());
        }

        $qRedirect = count($caravanas) === 1 ? '&q=' . urlencode($caravanas[0]) : '';
        header('Location: index.php?r=vacunaciones&vista=HISTORIAL' . $qRedirect);
        exit;
    }

    /**
     * Edita un registro de vacunación propio del veterinario en sesión.
     */
    public function actualizar(): void
    {
        Session::exigirRol([Usuario::ROL_VETERINARIO]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
            exit;
        }

        $id                    = trim((string) ($_POST['id'] ?? ''));
        $vacuna                = trim((string) ($_POST['vacuna'] ?? ''));
        $fechaAplicacion       = trim((string) ($_POST['fecha_aplicacion'] ?? ''));
        $proximaDosis          = trim((string) ($_POST['proxima_dosis'] ?? ''));
        $estadoSaludResultante = strtoupper(trim((string) ($_POST['estado_salud_resultante'] ?? Animal::SALUD_SANO)));
        $observaciones         = trim((string) ($_POST['observaciones'] ?? ''));
        $esRecurrente          = isset($_POST['es_recurrente']);
        $veterinarioId         = (string) Session::usuario()['id'];

        if (!Uuid::esValido($id)) {
            Session::setFlash('danger', 'Identificador de vacunación inválido.');
            header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
            exit;
        }

        $actual = $this->vacunacionDao->buscarPorId($id);
        if ($actual === null) {
            Session::setFlash('danger', 'El registro de vacunación no existe o ya fue eliminado.');
            header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
            exit;
        }

        if ($actual['veterinario_id'] !== $veterinarioId) {
            Session::setFlash('danger', 'Seguridad RLS: No podés modificar registros médicos creados por otro profesional.');
            header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
            exit;
        }

        $errores = [];
        if (!Validador::vacuna($vacuna)) {
            $errores[] = 'El nombre de la vacuna debe tener entre 2 y 80 caracteres.';
        }
        if (!Validador::fechaIso($fechaAplicacion) || $fechaAplicacion > date('Y-m-d')) {
            $errores[] = 'La fecha de aplicación debe ser válida y no puede ser futura.';
        }
        if ($esRecurrente && $proximaDosis === '') {
            $proximaDosis = Vacunacion::calcularProximaFecha($fechaAplicacion, $vacuna, (string) $actual['especie_nombre']);
        }
        if ($proximaDosis !== '') {
            if (!Validador::fechaIso($proximaDosis) || $proximaDosis <= $fechaAplicacion) {
                $errores[] = 'La próxima dosis debe ser posterior a la fecha de aplicación.';
            }
        }
        if (!in_array($estadoSaludResultante, Vacunacion::ESTADOS_SALUD_RESULTANTES, true)) {
            $errores[] = 'Seleccioná un estado de salud resultante válido.';
        }

        if (!empty($errores)) {
            Session::setFlash('danger', implode(' ', $errores));
            header('Location: index.php?r=vacunaciones&vista=HISTORIAL&editar=' . urlencode($id));
            exit;
        }

        try {
            $ok = $this->vacunacionDao->actualizarPropia(
                $id,
                $veterinarioId,
                $vacuna,
                $fechaAplicacion,
                $proximaDosis !== '' ? $proximaDosis : null,
                $estadoSaludResultante,
                $observaciones,
                $esRecurrente
            );
            if ($ok) {
                Session::setFlash('success', "Registro de vacuna '{$vacuna}' actualizado correctamente.");
            } else {
                Session::setFlash('danger', 'Seguridad RLS: No se permitió editar el registro.');
            }
        } catch (PDOException $e) {
            Session::setFlash('danger', 'Error al actualizar la vacunación: ' . $e->getMessage());
        }

        header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
        exit;
    }

    /**
     * Elimina lógicamente (soft delete) un registro de vacunación propio del veterinario en sesión.
     */
    public function eliminar(): void
    {
        Session::exigirRol([Usuario::ROL_VETERINARIO]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
            exit;
        }

        $id            = trim((string) ($_POST['id'] ?? ''));
        $veterinarioId = (string) Session::usuario()['id'];

        if (!Uuid::esValido($id)) {
            Session::setFlash('danger', 'Identificador de vacunación inválido.');
            header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
            exit;
        }

        $actual = $this->vacunacionDao->buscarPorId($id);
        if ($actual === null) {
            Session::setFlash('warning', 'El registro ya fue eliminado o no existe.');
            header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
            exit;
        }

        if ($actual['veterinario_id'] !== $veterinarioId) {
            Session::setFlash('danger', 'Seguridad RLS: No podés eliminar registros médicos creados por otro profesional.');
            header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
            exit;
        }

        try {
            $ok = $this->vacunacionDao->eliminarLogicoPropia($id, $veterinarioId);
            if ($ok) {
                Session::setFlash('info', "Registro de vacunación '{$actual['vacuna']}' eliminado lógicamente (soft delete).");
            } else {
                Session::setFlash('danger', 'Seguridad RLS: No se pudo eliminar el registro.');
            }
        } catch (PDOException $e) {
            Session::setFlash('danger', 'Error al eliminar la vacunación: ' . $e->getMessage());
        }

        header('Location: index.php?r=vacunaciones&vista=HISTORIAL');
        exit;
    }
}
