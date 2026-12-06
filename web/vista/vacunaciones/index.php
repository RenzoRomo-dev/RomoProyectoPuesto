<?php
declare(strict_types=1);

use App\Controlador\Session;
use App\Controlador\Validador;
use App\Modelo\Animal;
use App\Modelo\Vacunacion;

require __DIR__ . '/../layout/header.php';

$alertasVencidas  = array_values(array_filter($alertas, static fn(array $al): bool => $al['nivel_alerta'] === 'VENCIDA'));
$alertasSemana    = array_values(array_filter($alertas, static fn(array $al): bool => $al['nivel_alerta'] === 'ALERTA_1_SEMANA'));
$alertasMes       = array_values(array_filter($alertas, static fn(array $al): bool => $al['nivel_alerta'] === 'ALERTA_1_MES'));
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="mb-0">Control Sanitario, Vacunación y Alertas</h4>
        <div class="text-muted small">
            <?php if ($esVeterinario): ?>
                Rol <strong>VETERINARIO</strong> (<?= Validador::h($nombreVeterinarioActual) ?>): registrá vacunas por especie, consultá todo el historial y editá o eliminá únicamente tus propios registros.
            <?php else: ?>
                Modo <strong>Lectura para el Puestero / Admin</strong>: consultá el historial médico por caravana, vacunas al día y alertas de vencimiento.
            <?php endif; ?>
        </div>
    </div>

    <!-- Pestañas rápidas -->
    <div class="btn-group flex-wrap">
        <a href="index.php?r=vacunaciones&vista=FALTAN&q=<?= urlencode($caravanaFiltro) ?>"
           class="btn btn-sm <?= $vista === 'FALTAN' ? 'btn-warning' : 'btn-outline-dark' ?>">
            Faltan Vacunar (<?= $resumen['faltan_vacunar'] ?>)
        </a>
        <a href="index.php?r=vacunaciones&vista=VACUNADOS&q=<?= urlencode($caravanaFiltro) ?>"
           class="btn btn-sm <?= $vista === 'VACUNADOS' ? 'btn-success' : 'btn-outline-dark' ?>">
            Vacunados al día (<?= $resumen['vacunados'] ?>)
        </a>
        <a href="index.php?r=vacunaciones&vista=ALERTAS&q=<?= urlencode($caravanaFiltro) ?>"
           class="btn btn-sm <?= $vista === 'ALERTAS' ? 'btn-danger' : 'btn-outline-dark' ?>">
            Alertas (<?= count($alertas) ?>)
        </a>
        <a href="index.php?r=vacunaciones&vista=HISTORIAL&q=<?= urlencode($caravanaFiltro) ?>"
           class="btn btn-sm <?= $vista === 'HISTORIAL' ? 'btn-dark' : 'btn-outline-dark' ?>">
            Historial de Dosis (<?= count($historial) ?>)
        </a>
    </div>
</div>

<!-- =================================================================
     PANEL DE ALERTAS AUTOMÁTICAS DE VACUNAS RECURRENTES
     (1 mes antes y 1 semana antes de la fecha límite, o vencidas)
     ================================================================= -->
<?php if (!empty($alertas)): ?>
<div class="card border-warning shadow-sm mb-4">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <span>
            Alertas Automáticas de Vacunas Recurrentes (<?= count($alertas) ?> aviso<?= count($alertas) === 1 ? '' : 's' ?>)
        </span>
        <div class="d-flex flex-wrap gap-2 small">
            <?php if (!empty($alertasVencidas)): ?>
                <span class="badge bg-danger">Vencidas: <?= count($alertasVencidas) ?></span>
            <?php endif; ?>
            <?php if (!empty($alertasSemana)): ?>
                <span class="badge bg-warning text-dark">1 semana antes (≤ 7 días): <?= count($alertasSemana) ?></span>
            <?php endif; ?>
            <?php if (!empty($alertasMes)): ?>
                <span class="badge bg-info text-dark">1 mes antes (8–30 días): <?= count($alertasMes) ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body py-2">
        <div class="row g-2">
            <?php foreach (array_slice($alertas, 0, 6) as $al):
                $dias = (int) $al['dias_restantes'];
                $claseAlerta = match ($al['nivel_alerta']) {
                    'VENCIDA'         => 'alert-danger',
                    'ALERTA_1_SEMANA' => 'alert-warning',
                    default           => 'alert-info',
                };
                $etiquetaTiempo = match (true) {
                    $dias < 0  => 'Venció hace ' . abs($dias) . ' día(s)',
                    $dias === 0 => 'Vence HOY',
                    $dias <= 7 => 'Alerta 1 semana antes · Faltan ' . $dias . ' día(s)',
                    default    => 'Alerta 1 mes antes · Faltan ' . $dias . ' día(s)',
                };
            ?>
                <div class="col-12 col-md-6 col-xl-4">
                    <div class="alert <?= $claseAlerta ?> py-2 px-3 mb-0 d-flex justify-content-between align-items-center gap-2 small">
                        <div>
                            <strong class="font-monospace"><?= Validador::h((string) $al['caravana']) ?></strong>
                            (<?= Validador::h((string) $al['especie_nombre']) ?>) —
                            <span class="fw-semibold"><?= Validador::h((string) $al['vacuna']) ?></span>
                            <div class="text-muted" style="font-size: 0.78rem;">
                                <?= Validador::h($etiquetaTiempo) ?> · Límite: <?= Validador::h(date('d/m/Y', strtotime((string) $al['proxima_dosis']))) ?>
                            </div>
                        </div>
                        <?php if ($esVeterinario): ?>
                            <a href="index.php?r=vacunaciones&animal_id=<?= urlencode((string) $al['animal_id']) ?>"
                               class="btn btn-sm btn-outline-dark py-0 px-2">Aplicar</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if (count($alertas) > 6): ?>
            <div class="text-end mt-2">
                <a href="index.php?r=vacunaciones&vista=ALERTAS" class="small fw-semibold text-decoration-none">
                    Ver las <?= count($alertas) ?> alertas completas →
                </a>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<div class="row g-4">
    <!-- =============================================================
         COLUMNA SUPERIOR/IZQUIERDA: FORMULARIO EXCLUSIVO DEL VETERINARIO
         ============================================================= -->
    <?php if ($esVeterinario): ?>
    <div class="col-12 col-xl-5">
        <?php if ($vacunaEditar !== null): ?>
            <!-- Formulario de edición (sólo para registros propios del veterinario) -->
            <div class="card border-primary shadow-sm">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Editar Vacunación Propia — <?= Validador::h((string) $vacunaEditar['caravana']) ?></h6>
                    <a href="index.php?r=vacunaciones&vista=HISTORIAL" class="btn btn-sm btn-light py-0">Cancelar</a>
                </div>
                <div class="card-body">
                    <form method="POST" action="index.php?r=vacunaciones_actualizar">
                        <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                        <input type="hidden" name="id" value="<?= Validador::h((string) $vacunaEditar['id']) ?>">

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Animal (Caravana / Especie)</label>
                            <input type="text" class="form-control" readonly
                                   value="<?= Validador::h((string) $vacunaEditar['caravana']) ?> — <?= Validador::h((string) $vacunaEditar['especie_nombre']) ?>">
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Vacuna Aplicada *</label>
                            <input type="text" name="vacuna" class="form-control" required minlength="2" maxlength="80"
                                   value="<?= Validador::h((string) $vacunaEditar['vacuna']) ?>">
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label fw-semibold">Fecha Aplicación *</label>
                                <input type="date" name="fecha_aplicacion" class="form-control" required
                                       max="<?= date('Y-m-d') ?>"
                                       value="<?= Validador::h((string) $vacunaEditar['fecha_aplicacion']) ?>">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold">Próxima Dosis</label>
                                <input type="date" name="proxima_dosis" class="form-control"
                                       value="<?= Validador::h((string) ($vacunaEditar['proxima_dosis'] ?? '')) ?>">
                            </div>
                        </div>

                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="es_recurrente" value="1" id="editEsRecurrente"
                                   <?= (!isset($vacunaEditar['es_recurrente']) || $vacunaEditar['es_recurrente'] || !empty($vacunaEditar['proxima_dosis'])) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="editEsRecurrente">
                                Vacuna recurrente (calcula próxima fecha y alertas si queda vacía)
                            </label>
                        </div>

                        <div class="mb-3">
                            <label class="form-label fw-semibold">Estado de Salud Resultante *</label>
                            <select name="estado_salud_resultante" class="form-select" required>
                                <?php foreach (Vacunacion::ESTADOS_SALUD_RESULTANTES as $st): ?>
                                    <option value="<?= $st ?>" <?= $vacunaEditar['estado_salud_resultante'] === $st ? 'selected' : '' ?>>
                                        <?= Validador::h($st) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Observaciones clínicas</label>
                            <input type="text" name="observaciones" class="form-control" maxlength="255"
                                   value="<?= Validador::h((string) ($vacunaEditar['observaciones'] ?? '')) ?>">
                        </div>

                        <button type="submit" class="btn btn-primary w-100">Guardar Cambios del Registro</button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <!-- Formulario principal con ficha de múltiples checkboxes fiel a la referencia -->
            <div class="card border-success shadow-sm">
                <div class="card-header bg-success text-white">
                    <h6 class="mb-0">Registrar Vacunación / Control Sanitario</h6>
                </div>
                <div class="card-body">
                    <form method="POST" action="index.php?r=vacunaciones_crear" id="formVacunacion">
                        <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                        <input type="hidden" name="recurrencia_control" value="1">

                        <div class="row g-2 mb-2">
                            <div class="col-12 col-sm-7">
                                <label class="form-label fw-semibold small mb-1">Animal (Caravana)</label>
                                <select name="animal_id" id="selectAnimalVacuna" class="form-select form-select-sm">
                                    <option value="">Seleccionar animal disponible...</option>
                                    <?php foreach ($animalesDisponibles as $ad): ?>
                                        <option value="<?= Validador::h((string) $ad['id']) ?>"
                                                data-caravana="<?= Validador::h((string) $ad['caravana']) ?>"
                                                data-especie="<?= Validador::h((string) $ad['especie_nombre']) ?>"
                                                <?= $animalPreseleccionado === $ad['id'] ? 'selected' : '' ?>>
                                            <?= Validador::h((string) $ad['caravana']) ?> —
                                            <?= Validador::h((string) $ad['especie_nombre']) ?>
                                            (<?= $ad['tiene_vacuna_vigente'] ? 'Al día' : 'FALTA VACUNAR' ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-12 col-sm-5">
                                <label class="form-label fw-semibold small mb-1">Fecha Aplicación *</label>
                                <input type="date" name="fecha_aplicacion" id="inputFechaAplicacion"
                                       class="form-control form-control-sm"
                                       required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
                            </div>
                        </div>

                        <!-- Botón y panel colapsable para aplicar lote de vacunas a varios animales -->
                        <div class="mb-3">
                            <button type="button" id="btnModoLoteVacunas"
                                    class="btn btn-sm btn-outline-success w-100"
                                    data-bs-toggle="collapse" data-bs-target="#panelLoteAnimalesVacuna"
                                    aria-expanded="false" aria-controls="panelLoteAnimalesVacuna">
                                Aplicar lote de vacunas a varios animales
                            </button>

                            <div class="collapse mt-2" id="panelLoteAnimalesVacuna">
                                <div class="p-2 border rounded bg-light">
                                    <div class="row g-2 align-items-center mb-2">
                                        <div class="col-12 col-sm-5">
                                            <label class="form-label small fw-semibold mb-1" for="selectEspecieLote">Especie del Lote</label>
                                            <select id="selectEspecieLote" class="form-select form-select-sm">
                                                <?php foreach (array_keys($vacunasPorEspecie) as $espKey): ?>
                                                    <option value="<?= Validador::h($espKey) ?>"><?= Validador::h($espKey) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-12 col-sm-7 d-flex flex-wrap gap-1 align-items-end pt-sm-3">
                                            <button type="button" id="btnMarcarTodosLote" class="btn btn-sm btn-outline-dark">
                                                Todos de esta especie
                                            </button>
                                            <button type="button" id="btnMarcarFaltantesLote" class="btn btn-sm btn-outline-warning text-dark">
                                                Solo faltantes
                                            </button>
                                            <button type="button" id="btnLimpiarLote" class="btn btn-sm btn-outline-secondary">
                                                Limpiar
                                            </button>
                                        </div>
                                    </div>

                                    <div class="border rounded bg-white p-2" style="max-height: 150px; overflow-y: auto;" id="listaAnimalesLoteVac">
                                        <?php foreach ($animalesDisponibles as $ad): ?>
                                            <div class="form-check small item-animal-lote-vac"
                                                 data-especie="<?= Validador::h((string) $ad['especie_nombre']) ?>"
                                                 data-vacunado="<?= $ad['tiene_vacuna_vigente'] ? '1' : '0' ?>">
                                                <input class="form-check-input check-animal-vac-lote" type="checkbox"
                                                       name="animales_lote[]"
                                                       value="<?= Validador::h((string) $ad['id']) ?>"
                                                       id="chkAnimLote_<?= Validador::h((string) $ad['id']) ?>"
                                                       data-especie="<?= Validador::h((string) $ad['especie_nombre']) ?>"
                                                       data-caravana="<?= Validador::h((string) $ad['caravana']) ?>"
                                                       data-vacunado="<?= $ad['tiene_vacuna_vigente'] ? '1' : '0' ?>">
                                                <label class="form-check-label d-flex justify-content-between"
                                                       for="chkAnimLote_<?= Validador::h((string) $ad['id']) ?>">
                                                    <span>
                                                        <strong class="font-monospace"><?= Validador::h((string) $ad['caravana']) ?></strong>
                                                        · <?= Validador::h((string) $ad['especie_nombre']) ?>
                                                    </span>
                                                    <span class="badge <?= $ad['tiene_vacuna_vigente'] ? 'bg-success' : 'bg-warning text-dark' ?>">
                                                        <?= $ad['tiene_vacuna_vigente'] ? 'Al día' : 'Falta vacunar' ?>
                                                    </span>
                                                </label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="small text-muted mt-1" id="resumenLoteVacSeleccion">
                                        Marcá dos o más animales de la especie seleccionada para aplicar las vacunas en lote.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- FICHA VISUAL DE MÚLTIPLES CHECKBOXES SEGÚN REFERENCIA DEL USUARIO -->
                        <div class="vacuna-ficha-box mb-3">
                            <div class="vacuna-ficha-header">
                                <span id="fichaEspecie" class="text-lowercase fw-semibold">animal</span>:
                                (<span id="fichaCaravana" class="font-monospace fw-bold">seleccioná una caravana</span>)
                                &nbsp;&nbsp;
                                fecha:<span id="fichaFecha" class="fw-semibold"><?= date('d/m/Y') ?></span>
                                &nbsp;&nbsp;
                                veterinario que las aplicó:(<span class="fw-semibold"><?= Validador::h($nombreVeterinarioActual) ?></span>)
                            </div>

                            <div id="contenedorCheckboxesVacunas" class="d-flex flex-wrap gap-3 align-items-center">
                                <div class="text-muted small fst-italic">
                                    Seleccioná un animal arriba para desplegar las vacunas disponibles según su especie.
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold mb-1">Otra vacuna adicional (opcional)</label>
                            <input type="text" name="vacuna_otra" id="inputVacunaOtra" class="form-control form-control-sm"
                                   maxlength="80" placeholder="Solo si aplicaste una vacuna fuera de la lista...">
                        </div>

                        <!-- Recurrencia y cálculo automático de próxima fecha / alertas -->
                        <div class="p-2 border rounded bg-light mb-3">
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="es_recurrente" value="1"
                                       id="checkVacunaRecurrente" checked>
                                <label class="form-check-label small fw-semibold" for="checkVacunaRecurrente">
                                    Vacuna recurrente (calcular próxima fecha y generar alertas 1 mes y 1 semana antes)
                                </label>
                            </div>

                            <div class="row g-2">
                                <div class="col-6">
                                    <label class="form-label small mb-1">Próxima Dosis (auto o manual)</label>
                                    <input type="date" name="proxima_dosis" id="inputProximaDosis"
                                           class="form-control form-control-sm"
                                           min="<?= date('Y-m-d', strtotime('+1 day')) ?>">
                                </div>
                                <div class="col-6">
                                    <label class="form-label small mb-1">Frecuencia (meses)</label>
                                    <select name="meses_recurrencia" id="selectMesesRecurrencia" class="form-select form-select-sm">
                                        <option value="">Automática según vacuna</option>
                                        <option value="6">Cada 6 meses (Semestral)</option>
                                        <option value="12">Cada 12 meses (Anual)</option>
                                        <option value="3">Cada 3 meses (Trimestral)</option>
                                    </select>
                                </div>
                            </div>
                            <div class="small text-muted mt-2" id="resumenAlertasPreview">
                                Seleccioná vacunas para previsualizar la próxima aplicación y las fechas de alerta.
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-12 col-sm-5">
                                <label class="form-label fw-semibold small mb-1">Estado de Salud Resultante *</label>
                                <select name="estado_salud_resultante" class="form-select form-select-sm" required>
                                    <option value="SANO">SANO</option>
                                    <option value="EN_OBSERVACION">EN OBSERVACIÓN</option>
                                    <option value="ENFERMO">ENFERMO</option>
                                </select>
                            </div>
                            <div class="col-12 col-sm-7">
                                <label class="form-label small mb-1">Observaciones clínicas</label>
                                <input type="text" name="observaciones" class="form-control form-control-sm" maxlength="255"
                                       placeholder="Lote de vacuna, dosis ml, notas...">
                            </div>
                        </div>

                        <button type="submit" class="btn btn-success w-100">
                            Guardar Vacunas Aplicadas y Actualizar Salud
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- =============================================================
         COLUMNA DERECHA: BUSCADOR POR CARAVANA + LISTADO SEGÚN PESTAÑA
         ============================================================= -->
    <div class="col-12 <?= $esVeterinario ? 'col-xl-7' : 'col-12' ?>">
        <!-- Buscador por caravana -->
        <div class="card shadow-sm mb-3">
            <div class="card-body py-2">
                <form method="GET" action="index.php" class="row g-2 align-items-center">
                    <input type="hidden" name="r" value="vacunaciones">
                    <input type="hidden" name="vista" value="<?= Validador::h($vista) ?>">
                    <div class="col-8 col-sm-9">
                        <input type="text" name="q" class="form-control form-control-sm text-uppercase"
                               placeholder="Consultar historial o alertas por caravana (ej: V-001, CAB-10)..."
                               value="<?= Validador::h($caravanaFiltro) ?>">
                    </div>
                    <div class="col-4 col-sm-3 d-flex gap-1">
                        <button type="submit" class="btn btn-sm btn-dark w-100">Buscar</button>
                        <?php if ($caravanaFiltro !== ''): ?>
                            <a href="index.php?r=vacunaciones&vista=<?= urlencode($vista) ?>" class="btn btn-sm btn-outline-secondary">X</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($vista === 'ALERTAS'): ?>
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Alertas de Próxima Aplicación y Vencimientos (<?= count($alertas) ?>)</h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Urgencia</th>
                                <th>Caravana / Especie</th>
                                <th>Vacuna</th>
                                <th>Fecha Límite</th>
                                <?php if ($esVeterinario): ?>
                                    <th class="text-end">Acción</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($alertas)): ?>
                            <tr>
                                <td colspan="<?= $esVeterinario ? 5 : 4 ?>" class="text-center text-muted py-4">
                                    No hay alertas de vacunación próximas en los siguientes 30 días.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($alertas as $al):
                                $dias = (int) $al['dias_restantes'];
                                $badgeNivel = match ($al['nivel_alerta']) {
                                    'VENCIDA'         => 'bg-danger',
                                    'ALERTA_1_SEMANA' => 'bg-warning text-dark',
                                    default           => 'bg-info text-dark',
                                };
                                $textoNivel = match ($al['nivel_alerta']) {
                                    'VENCIDA'         => 'VENCIDA (' . abs($dias) . 'd)',
                                    'ALERTA_1_SEMANA' => '1 SEMANA (' . $dias . 'd)',
                                    default           => '1 MES (' . $dias . 'd)',
                                };
                            ?>
                                <tr>
                                    <td><span class="badge <?= $badgeNivel ?>"><?= Validador::h($textoNivel) ?></span></td>
                                    <td>
                                        <span class="fw-bold font-monospace"><?= Validador::h((string) $al['caravana']) ?></span>
                                        <span class="text-muted small">(<?= Validador::h((string) $al['especie_nombre']) ?>)</span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= Validador::h((string) $al['vacuna']) ?></div>
                                        <div class="small text-muted">Aplicada: <?= Validador::h((string) $al['fecha_aplicacion']) ?></div>
                                    </td>
                                    <td class="fw-semibold"><?= Validador::h(date('d/m/Y', strtotime((string) $al['proxima_dosis']))) ?></td>
                                    <?php if ($esVeterinario): ?>
                                        <td class="text-end">
                                            <a href="index.php?r=vacunaciones&animal_id=<?= urlencode((string) $al['animal_id']) ?>"
                                               class="btn btn-sm btn-outline-success">Renovar</a>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        <?php elseif ($vista === 'HISTORIAL'): ?>
            <!-- Tabla de historial completo de vacunaciones (consulta total + edición/borrado sólo para registros propios) -->
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">Historial Médico de Vacunas Aplicadas (<?= count($historial) ?>)</h6>
                    <span class="small text-muted">Solo el autor puede editar/eliminar sus registros</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Fecha</th>
                                <th>Caravana / Especie</th>
                                <th>Vacuna</th>
                                <th>Próxima Dosis</th>
                                <th>Salud</th>
                                <th>Veterinario</th>
                                <?php if ($esVeterinario): ?>
                                    <th class="text-end">Mis Registros</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($historial)): ?>
                            <tr>
                                <td colspan="<?= $esVeterinario ? 7 : 6 ?>" class="text-center text-muted py-4">No hay vacunaciones registradas.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($historial as $h):
                                $esPropio = ($esVeterinario && $h['veterinario_id'] === $idVeterinarioActual);
                            ?>
                                <tr>
                                    <td class="small"><?= Validador::h(date('d/m/Y', strtotime((string) $h['fecha_aplicacion']))) ?></td>
                                    <td>
                                        <span class="fw-bold font-monospace"><?= Validador::h((string) $h['caravana']) ?></span>
                                        <span class="text-muted small">(<?= Validador::h((string) $h['especie_nombre']) ?>)</span>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= Validador::h((string) $h['vacuna']) ?></div>
                                        <?php if (!empty($h['observaciones'])): ?>
                                            <div class="small text-muted"><?= Validador::h((string) $h['observaciones']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($h['proxima_dosis']): ?>
                                            <span class="badge <?= $h['dosis_vigente'] ? 'bg-light text-dark border' : 'bg-danger' ?>">
                                                <?= Validador::h(date('d/m/Y', strtotime((string) $h['proxima_dosis']))) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small">Dosis única</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-secondary"><?= Validador::h((string) $h['estado_salud_resultante']) ?></span></td>
                                    <td class="small">
                                        <?= Validador::h((string) $h['veterinario_nombre']) ?>
                                        <?php if ($esPropio): ?>
                                            <span class="badge bg-success ms-1">Tuyo</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($esVeterinario): ?>
                                        <td class="text-end">
                                            <?php if ($esPropio): ?>
                                                <div class="d-inline-flex gap-1">
                                                    <a href="index.php?r=vacunaciones&vista=HISTORIAL&editar=<?= urlencode((string) $h['id']) ?>&q=<?= urlencode($caravanaFiltro) ?>"
                                                       class="btn btn-sm btn-outline-primary py-0 px-2">Editar</a>
                                                    <form method="POST" action="index.php?r=vacunaciones_eliminar" class="d-inline"
                                                          onsubmit="return confirm('¿Eliminar este registro médico tuyo (borrado lógico)?');">
                                                        <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                                                        <input type="hidden" name="id" value="<?= Validador::h((string) $h['id']) ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2">Eliminar</button>
                                                    </form>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small fst-italic">Otro profesional (Solo lectura)</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php else:
            $listaMostrar = ($vista === 'VACUNADOS') ? $animalesVacunados : $faltanVacunar;
        ?>
            <!-- Tabla de animales que Faltan Vacunar o que están Vacunados al día -->
            <div class="card shadow-sm">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0">
                        <?= $vista === 'VACUNADOS'
                            ? 'Animales Disponibles Vacunados al Día (' . count($listaMostrar) . ')'
                            : 'Animales Disponibles que FALTAN Vacunar (' . count($listaMostrar) . ')' ?>
                    </h6>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Caravana</th>
                                <th>Especie / Edad</th>
                                <th>Estado de Salud</th>
                                <th>Última Vacuna / Próxima Dosis</th>
                                <?php if ($esVeterinario): ?>
                                    <th class="text-end">Acción</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($listaMostrar)): ?>
                            <tr>
                                <td colspan="<?= $esVeterinario ? 5 : 4 ?>" class="text-center text-muted py-4">
                                    <?= $vista === 'VACUNADOS'
                                        ? 'Todavía no hay animales con vacuna vigente.'
                                        : '¡Excelente! Todos los animales disponibles están vacunados al día.' ?>
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($listaMostrar as $a): ?>
                                <tr>
                                    <td class="fw-bold font-monospace"><?= Validador::h((string) $a['caravana']) ?></td>
                                    <td>
                                        <?= Validador::h((string) $a['especie_nombre']) ?> ·
                                        <span class="text-muted small">
                                            <?= Validador::h(Animal::formatearEdad((string) $a['fecha_nacimiento'])) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary"><?= Validador::h((string) $a['estado_salud']) ?></span>
                                    </td>
                                    <td class="small">
                                        <?php if (!empty($a['ultima_vacuna_nombre'])): ?>
                                            <strong><?= Validador::h((string) $a['ultima_vacuna_nombre']) ?></strong>
                                            el <?= Validador::h((string) $a['ultima_vacuna_fecha']) ?>
                                            <?php if (!empty($a['ultima_vacuna_proxima'])): ?>
                                                · Próx: <span class="fw-semibold"><?= Validador::h((string) $a['ultima_vacuna_proxima']) ?></span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="text-danger fw-semibold">Nunca recibió vacuna</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if ($esVeterinario): ?>
                                        <td class="text-end">
                                            <a href="index.php?r=vacunaciones&vista=<?= urlencode($vista) ?>&animal_id=<?= urlencode((string) $a['id']) ?>"
                                               class="btn btn-sm btn-outline-success">
                                                Seleccionar
                                            </a>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($esVeterinario && $vacunaEditar === null): ?>
<script>
(function () {
    const catalogoPorEspecie = <?= json_encode($vacunasPorEspecie, JSON_UNESCAPED_UNICODE) ?>;
    const selAnimal      = document.getElementById('selectAnimalVacuna');
    const inpFecha       = document.getElementById('inputFechaAplicacion');
    const inpProx        = document.getElementById('inputProximaDosis');
    const selMeses       = document.getElementById('selectMesesRecurrencia');
    const chkRecurrente  = document.getElementById('checkVacunaRecurrente');
    const fichaEspecie   = document.getElementById('fichaEspecie');
    const fichaCaravana  = document.getElementById('fichaCaravana');
    const fichaFecha     = document.getElementById('fichaFecha');
    const contenedorChk  = document.getElementById('contenedorCheckboxesVacunas');
    const previewAlertas = document.getElementById('resumenAlertasPreview');
    const form           = document.getElementById('formVacunacion');

    if (!selAnimal || !contenedorChk) return;

    function formatearFechaArg(iso) {
        if (!iso || iso.length < 10) return '--/--/----';
        const p = iso.split('-');
        return p[2] + '/' + p[1] + '/' + p[0];
    }

    function sumarMeses(iso, meses) {
        const d = new Date(iso + 'T12:00:00');
        d.setMonth(d.getMonth() + meses);
        return d.toISOString().slice(0, 10);
    }

    function sumarDias(iso, dias) {
        const d = new Date(iso + 'T12:00:00');
        d.setDate(d.getDate() + dias);
        return d.toISOString().slice(0, 10);
    }

    function etiquetaEspecieVisual(nombreEspecie) {
        const low = (nombreEspecie || '').toLowerCase();
        if (low.includes('caprino') || low.includes('cabra')) return 'cabra';
        if (low.includes('bovino') || low.includes('vaca')) return 'vaca';
        if (low.includes('equino') || low.includes('caballo')) return 'equino';
        return nombreEspecie || 'animal';
    }

    function actualizarPreviewAlertas() {
        const fechaBase = inpFecha.value;
        if (!fechaBase) return;
        fichaFecha.textContent = formatearFechaArg(fechaBase);

        if (!chkRecurrente.checked) {
            previewAlertas.textContent = 'Dosis única: no se programarán alertas de vencimiento.';
            return;
        }

        if (inpProx.value) {
            const alMes = sumarMeses(inpProx.value, -1);
            const alSem = sumarDias(inpProx.value, -7);
            previewAlertas.innerHTML = 'Próxima aplicación: <strong>' + formatearFechaArg(inpProx.value) +
                '</strong> · Alertas automáticas: <strong>' + formatearFechaArg(alMes) +
                '</strong> (1 mes antes) y <strong>' + formatearFechaArg(alSem) + '</strong> (1 semana antes).';
            return;
        }

        const marcadas = Array.from(contenedorChk.querySelectorAll('.vacuna-check-input:checked'));
        const mesesOverride = parseInt(selMeses.value || '0', 10);
        if (marcadas.length === 0) {
            previewAlertas.textContent = 'Marcá al menos una vacuna para calcular automáticamente su próxima fecha y alertas.';
            return;
        }

        const detalles = marcadas.map(chk => {
            const meses = mesesOverride > 0 ? mesesOverride : parseInt(chk.getAttribute('data-meses') || '12', 10);
            const prox = sumarMeses(fechaBase, meses);
            const alMes = sumarMeses(prox, -1);
            const alSem = sumarDias(prox, -7);
            return chk.value + ': próx <strong>' + formatearFechaArg(prox) + '</strong> (alertas ' +
                formatearFechaArg(alMes) + ' y ' + formatearFechaArg(alSem) + ')';
        });
        previewAlertas.innerHTML = detalles.join('<br>');
    }

    function renderizarCheckboxes() {
        const marcadosLote = Array.from(document.querySelectorAll('.check-animal-vac-lote:checked'));
        let caravana = '';
        let especie  = '';

        if (marcadosLote.length > 0) {
            especie  = marcadosLote[0].getAttribute('data-especie') || '';
            const listaCar = marcadosLote.slice(0, 3).map(c => c.getAttribute('data-caravana'));
            caravana = 'Lote de ' + marcadosLote.length + ' animales: ' + listaCar.join(', ') + (marcadosLote.length > 3 ? '...' : '');
        } else {
            const opt = selAnimal.options[selAnimal.selectedIndex];
            caravana = opt ? (opt.getAttribute('data-caravana') || '') : '';
            especie  = opt ? (opt.getAttribute('data-especie') || '') : '';
            if (!especie && panelLote && panelLote.classList.contains('show') && selEspecieLote) {
                especie = selEspecieLote.value || '';
            }
        }

        fichaEspecie.textContent  = etiquetaEspecieVisual(especie);
        fichaCaravana.textContent = caravana || 'seleccioná una caravana';

        contenedorChk.innerHTML = '';
        if (!especie || !catalogoPorEspecie[especie]) {
            contenedorChk.innerHTML = '<div class="text-muted small fst-italic">Seleccioná un animal (o lote por especie) para desplegar las vacunas disponibles según su especie.</div>';
            actualizarPreviewAlertas();
            return;
        }

        const lista = catalogoPorEspecie[especie];
        lista.forEach((item, idx) => {
            const idChk = 'chkVac_' + idx;
            const lbl = document.createElement('label');
            lbl.className = 'vacuna-check-card';
            lbl.setAttribute('for', idChk);

            const inp = document.createElement('input');
            inp.type = 'checkbox';
            inp.className = 'vacuna-check-input';
            inp.name = 'vacunas[]';
            inp.id = idChk;
            inp.value = item.nombre;
            inp.setAttribute('data-meses', String(item.meses_recurrencia));
            inp.addEventListener('change', actualizarPreviewAlertas);

            const cuadro = document.createElement('span');
            cuadro.className = 'vacuna-check-cuadro';
            cuadro.innerHTML = '<svg viewBox="0 0 24 24"><polyline points="4 13 9 18 20 6"></polyline></svg>';

            const txtWrap = document.createElement('span');
            txtWrap.className = 'lh-sm';
            const titulo = document.createElement('span');
            titulo.className = 'd-block fw-semibold';
            titulo.textContent = item.nombre;
            const sub = document.createElement('span');
            sub.className = 'd-block text-muted';
            sub.style.fontSize = '0.73rem';
            sub.textContent = 'Cada ' + item.meses_recurrencia + ' meses' + (item.obligatoria ? ' · Obligatoria' : '');

            txtWrap.appendChild(titulo);
            txtWrap.appendChild(sub);

            lbl.appendChild(inp);
            lbl.appendChild(cuadro);
            lbl.appendChild(txtWrap);
            contenedorChk.appendChild(lbl);
        });

        actualizarPreviewAlertas();
    }

    const panelLote      = document.getElementById('panelLoteAnimalesVacuna');
    const selEspecieLote = document.getElementById('selectEspecieLote');
    const checksLote     = document.querySelectorAll('.check-animal-vac-lote');
    const resumenLoteEl  = document.getElementById('resumenLoteVacSeleccion');

    function filtrarAnimalesLotePorEspecie(limpiarAlCambiar) {
        if (!selEspecieLote) return;
        const esp = selEspecieLote.value;
        document.querySelectorAll('.item-animal-lote-vac').forEach(div => {
            const espItem = div.getAttribute('data-especie') || '';
            const visible = (espItem === esp);
            div.style.display = visible ? '' : 'none';
            if (limpiarAlCambiar && !visible) {
                const chk = div.querySelector('.check-animal-vac-lote');
                if (chk) chk.checked = false;
            }
        });
        actualizarResumenLote();
        renderizarCheckboxes();
    }

    function actualizarResumenLote() {
        if (!resumenLoteEl) return;
        const cant = document.querySelectorAll('.check-animal-vac-lote:checked').length;
        resumenLoteEl.textContent = cant > 0
            ? cant + ' animal(es) seleccionado(s) para vacunación en lote.'
            : 'Marcá dos o más animales de la especie seleccionada para aplicar las vacunas en lote.';
    }

    if (selEspecieLote) {
        selEspecieLote.addEventListener('change', () => filtrarAnimalesLotePorEspecie(true));
        filtrarAnimalesLotePorEspecie(false);
    }
    checksLote.forEach(c => c.addEventListener('change', () => {
        actualizarResumenLote();
        renderizarCheckboxes();
    }));

    const btnTodosLote = document.getElementById('btnMarcarTodosLote');
    const btnFaltLote  = document.getElementById('btnMarcarFaltantesLote');
    const btnLimpLote  = document.getElementById('btnLimpiarLote');
    if (btnTodosLote) {
        btnTodosLote.addEventListener('click', () => {
            const esp = selEspecieLote ? selEspecieLote.value : '';
            checksLote.forEach(c => { c.checked = (c.getAttribute('data-especie') === esp); });
            actualizarResumenLote();
            renderizarCheckboxes();
        });
    }
    if (btnFaltLote) {
        btnFaltLote.addEventListener('click', () => {
            const esp = selEspecieLote ? selEspecieLote.value : '';
            checksLote.forEach(c => {
                c.checked = (c.getAttribute('data-especie') === esp && c.getAttribute('data-vacunado') === '0');
            });
            actualizarResumenLote();
            renderizarCheckboxes();
        });
    }
    if (btnLimpLote) {
        btnLimpLote.addEventListener('click', () => {
            checksLote.forEach(c => { c.checked = false; });
            actualizarResumenLote();
            renderizarCheckboxes();
        });
    }
    if (panelLote) {
        panelLote.addEventListener('shown.bs.collapse', renderizarCheckboxes);
        panelLote.addEventListener('hidden.bs.collapse', renderizarCheckboxes);
    }

    selAnimal.addEventListener('change', renderizarCheckboxes);
    inpFecha.addEventListener('change', actualizarPreviewAlertas);
    inpProx.addEventListener('change', actualizarPreviewAlertas);
    selMeses.addEventListener('change', actualizarPreviewAlertas);
    chkRecurrente.addEventListener('change', function () {
        inpProx.disabled = !chkRecurrente.checked;
        selMeses.disabled = !chkRecurrente.checked;
        if (!chkRecurrente.checked) {
            inpProx.value = '';
        }
        actualizarPreviewAlertas();
    });

    if (form) {
        form.addEventListener('submit', function (e) {
            const hayAnimalInd  = selAnimal.value !== '';
            const hayAnimalLote = document.querySelectorAll('.check-animal-vac-lote:checked').length > 0;
            const hayCheck      = contenedorChk.querySelectorAll('.vacuna-check-input:checked').length > 0;
            const otra          = (document.getElementById('inputVacunaOtra')?.value || '').trim() !== '';
            if (!hayAnimalInd && !hayAnimalLote) {
                e.preventDefault();
                alert('Seleccioná un animal (caravana) o marcá al menos uno en el lote de vacunación.');
                selAnimal.focus();
                return;
            }
            if (!hayCheck && !otra) {
                e.preventDefault();
                alert('Marcá al menos una vacuna en los checkboxes (o escribí otra vacuna adicional).');
            }
        });
    }

    renderizarCheckboxes();
})();
</script>
<?php endif; ?>

<?php require __DIR__ . '/../layout/footer.php'; ?>
