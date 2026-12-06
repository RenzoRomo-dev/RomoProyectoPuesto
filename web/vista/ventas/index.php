<?php
declare(strict_types=1);

use App\Controlador\DolarApiClient;
use App\Controlador\Session;
use App\Controlador\Validador;
use App\Modelo\Animal;

require __DIR__ . '/../layout/header.php';

$dolarActual = (float) ($mercado['dolar_oficial'] ?: 1500.0);
$dolarOnline = (bool) ($mercado['dolar_online'] ?? false);
$kgVaca      = (float) $mercado['precio_kg_vaca_ars'];
$kgCabra     = (float) $mercado['precio_kg_cabra_ars'];
$baseChivito = (float) $mercado['precio_base_chivito_ars'];
?>

<!-- Encabezado principal del módulo de ventas -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="mb-0">Módulo de Ventas y Cotizaciones</h4>
        <div class="text-muted small">
            Autocálculo por especie y peso, validación sanitaria estricta y conversión en tiempo real a USD vía API.
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?r=precios" class="btn btn-sm btn-outline-dark">
            Configurar Precios Base
        </a>
        <a href="index.php?r=ventas_historial" class="btn btn-sm btn-dark">
            Ver Historial Completo de Ventas
        </a>
    </div>
</div>

<!-- =================================================================
     PANEL DE COTIZACIONES DE LA TRANSACCIÓN (ARS Y USD VÍA API)
     ================================================================= -->
<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="card border-success shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="small text-muted fw-semibold">Total Transacción (ARS)</div>
                <div class="fs-4 fw-bold text-success" id="panelTotalArs">$0,00 ARS</div>
                <div class="small text-muted">
                    Animales seleccionados: <strong id="cantSeleccionados">0</strong>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="card border-dark shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="small text-muted fw-semibold">Total Transacción (USD)</div>
                <div class="fs-4 fw-bold text-primary" id="panelTotalUsd">USD 0,00</div>
                <div class="small text-muted">Conversión automática según dólar API</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="small text-muted fw-semibold">Dólar Actual (API)</span>
                    <button type="button" id="btnActualizarPrecios" class="btn btn-link btn-sm p-0 text-decoration-none">
                        Actualizar
                    </button>
                </div>
                <div class="fs-5 fw-bold text-primary" id="refDolarArs">
                    $<?= number_format($dolarActual, 2, ',', '.') ?> ARS
                </div>
                <div class="small text-muted" id="estadoActualizacionPrecios">
                    <span class="badge <?= $dolarOnline ? 'bg-success' : 'bg-warning text-dark' ?>">
                        <?= $dolarOnline ? 'API En línea' : 'Valor de respaldo' ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-sm-6 col-lg-3">
        <div class="card shadow-sm h-100">
            <div class="card-body py-2 px-3 small">
                <div class="text-muted fw-semibold mb-1">Tarifas Base Activas</div>
                <div>Bovino: <strong id="refKgVacaArs">$<?= number_format($kgVaca, 2, ',', '.') ?> / kg</strong></div>
                <div>Caprino: <strong id="refKgCabraArs">$<?= number_format($kgCabra, 2, ',', '.') ?> / kg</strong></div>
                <div>Chivito (&lt; 1 año): <strong id="refChivitoArs">$<?= number_format($baseChivito, 0, ',', '.') ?> fijo</strong></div>
            </div>
        </div>
    </div>
</div>

<!-- =================================================================
     FORMULARIO DE VENTA + TABLA LATERAL DE REFERENCIAS
     ================================================================= -->
<div class="row g-3 mb-4 align-items-stretch">
    <div class="col-12 col-xl-9">
        <div class="card shadow-sm h-100 border-success">
            <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">Registrar Nueva Venta (Individual o por Lote)</h6>
                <span class="small">Disponibles en stock: <?= count($animalesDisponibles) ?></span>
            </div>

            <div class="card-body">
                <?php if (empty($animalesDisponibles)): ?>
                    <div class="alert alert-secondary mb-0">
                        No hay animales en estado <strong>DISPONIBLE</strong> para vender en este momento.
                        Podés dar de alta animales desde <a href="index.php?r=animales">Animales</a>.
                    </div>
                <?php else: ?>
                    <!-- Alerta clara para frenar envío e indicar qué campo falta o es inválido -->
                    <div id="alertaValidacionVenta" class="alert alert-danger d-none" role="alert">
                        <strong>No se puede procesar la venta:</strong>
                        <ul id="listaErroresVenta" class="mb-0 mt-1 ps-3"></ul>
                    </div>

                    <form method="POST" action="index.php?r=ventas_crear" id="formVentaLote" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                        <input type="hidden" name="cotizacion_usd" id="inputCotizacionUsd" value="<?= Validador::h((string) $dolarActual) ?>">

                        <div class="row g-3 mb-3">
                            <div class="col-12 col-sm-6 col-md-3">
                                <label class="form-label fw-semibold small mb-1" for="inputFechaVenta">Fecha de Venta *</label>
                                <input type="date" name="fecha_venta" id="inputFechaVenta" class="form-control form-control-sm"
                                       required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>">
                            </div>

                            <div class="col-12 col-sm-6 col-md-4">
                                <label class="form-label fw-semibold small mb-1" for="inputComprador">Comprador *</label>
                                <input type="text" name="comprador" id="inputComprador" class="form-control form-control-sm"
                                       required minlength="3" maxlength="80"
                                       placeholder="Ej: Frigorífico Lavalle / Juan Pérez">
                            </div>

                            <div class="col-12 col-sm-6 col-md-2">
                                <label class="form-label fw-semibold small mb-1" for="inputCompradorDoc">DNI / CUIT</label>
                                <input type="text" name="comprador_doc" id="inputCompradorDoc" class="form-control form-control-sm"
                                       maxlength="13" placeholder="Opcional">
                            </div>

                            <div class="col-12 col-sm-6 col-md-3">
                                <label class="form-label small mb-1" for="inputObsVenta">Observaciones</label>
                                <input type="text" name="observaciones" id="inputObsVenta" class="form-control form-control-sm"
                                       maxlength="255" placeholder="Opcional">
                            </div>
                        </div>

                        <!-- Buscador rápido en vivo por caravana y toggle de habilitados -->
                        <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <span class="text-muted small">
                                    Regla de sanidad: sólo pueden venderse animales con <strong>vacunación al día</strong>.
                                </span>
                                <div class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="toggleSoloHabilitados">
                                    <label class="form-check-label small fw-semibold" for="toggleSoloHabilitados">
                                        Solo habilitados para vender
                                    </label>
                                </div>
                            </div>
                            <input type="text" id="filtroCaravanaLote" class="form-control form-control-sm text-uppercase"
                                   style="max-width: 240px;" placeholder="Filtrar caravana (ej: V-001)...">
                        </div>

                        <div class="table-responsive border rounded mb-3" style="max-height: 360px; overflow-y: auto;">
                            <table class="table table-sm table-hover align-middle mb-0" id="tablaAnimalesLote">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th style="width: 46px;" class="text-center">Vender</th>
                                        <th>Caravana</th>
                                        <th>Especie / Categoría</th>
                                        <th>Sanidad</th>
                                        <th style="width: 145px;">Peso Venta (kg)</th>
                                        <th style="width: 195px;">Precio Final (ARS) *</th>
                                        <th style="width: 120px;" class="text-end">Equiv. USD</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($animalesDisponibles as $a):
                                    $id           = (string) $a['id'];
                                    $caravana     = (string) $a['caravana'];
                                    $especie      = (string) $a['especie_nombre'];
                                    $vacVigente   = (bool) $a['tiene_vacuna_vigente'];
                                    $edadMeses    = Animal::calcularEdadMeses((string) $a['fecha_nacimiento']);
                                    $pesoActual   = $a['peso_kg'] !== null ? (float) $a['peso_kg'] : null;

                                    $cotAnimal    = DolarApiClient::cotizarAnimal($especie, $edadMeses, $pesoActual, $mercado);
                                    $esEquino     = (bool) $cotAnimal['es_equino'];
                                    $esChivito    = (bool) $cotAnimal['es_chivito'];
                                    $modoCalculo  = (string) $cotAnimal['modo_calculo'];
                                    $precioKgRef  = $cotAnimal['precio_kg'];
                                    $precioFijo   = $cotAnimal['piso_minimo_ars'];
                                    $precioSug    = $cotAnimal['precio_sugerido_ars'];
                                    $estaPre      = $vacVigente && isset($preseleccionados[$id]);
                                ?>
                                    <tr data-caravana="<?= Validador::h($caravana) ?>"
                                        data-vacunado="<?= $vacVigente ? '1' : '0' ?>"
                                        class="<?= !$vacVigente ? 'table-danger' : ($estaPre ? 'table-success' : '') ?>">
                                        <td class="text-center">
                                            <input type="checkbox"
                                                   class="form-check-input check-animal-lote"
                                                   name="animales[]"
                                                   value="<?= Validador::h($id) ?>"
                                                   data-id="<?= Validador::h($id) ?>"
                                                   data-caravana="<?= Validador::h($caravana) ?>"
                                                   data-especie="<?= Validador::h($especie) ?>"
                                                   data-modo="<?= Validador::h($modoCalculo) ?>"
                                                   data-precio-kg="<?= $precioKgRef !== null ? Validador::h((string) $precioKgRef) : '' ?>"
                                                   data-precio-fijo="<?= Validador::h((string) $precioFijo) ?>"
                                                   data-vacunado="<?= $vacVigente ? '1' : '0' ?>"
                                                   <?= !$vacVigente ? 'disabled title="Bloqueado por Sanidad: falta vacuna al día"' : ($estaPre ? 'checked' : '') ?>>
                                        </td>

                                        <td class="fw-bold font-monospace"><?= Validador::h($caravana) ?></td>

                                        <td>
                                            <div>
                                                <?= Validador::h($especie) ?> (<?= Validador::h((string) $a['sexo']) ?>)
                                                <?php if ($esChivito): ?>
                                                    <span class="badge bg-warning text-dark ms-1">Chivito (&lt; 1 año)</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="text-muted small">
                                                <?= Validador::h(Animal::formatearEdad((string) $a['fecha_nacimiento'])) ?>
                                                (<?= $edadMeses ?> m)
                                            </div>
                                        </td>

                                        <td>
                                            <?php if ($vacVigente): ?>
                                                <span class="badge bg-success">Vacunado al día</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">BLOQUEADO POR SANIDAD</span>
                                                <div class="small text-danger" style="font-size: 0.74rem;">
                                                    <a href="index.php?r=vacunaciones&animal_id=<?= urlencode($id) ?>" class="text-danger fw-semibold">
                                                        Regularizar vacuna →
                                                    </a>
                                                </div>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <?php if (!$esEquino): ?>
                                                <input type="number" step="0.01" min="0.5" max="2500"
                                                       name="pesos[<?= Validador::h($id) ?>]"
                                                       id="peso_<?= Validador::h($id) ?>"
                                                       data-id="<?= Validador::h($id) ?>"
                                                       class="form-control form-control-sm input-peso-lote"
                                                       value="<?= $pesoActual !== null ? Validador::h((string) $pesoActual) : '' ?>"
                                                       placeholder="Peso kg *"
                                                       <?= $estaPre ? '' : 'disabled' ?>>
                                            <?php else: ?>
                                                <!-- Equino: el campo peso se oculta completamente -->
                                                <span class="badge bg-light text-dark border">Por unidad (sin peso)</span>
                                            <?php endif; ?>
                                        </td>

                                        <td>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">$</span>
                                                <input type="number" step="0.01" min="1"
                                                       name="precios[<?= Validador::h($id) ?>]"
                                                       id="precio_<?= Validador::h($id) ?>"
                                                       data-id="<?= Validador::h($id) ?>"
                                                       class="form-control input-precio-lote <?= !$esEquino ? 'bg-light' : '' ?>"
                                                       value="<?= $precioSug !== null ? Validador::h(number_format((float) $precioSug, 2, '.', '')) : '' ?>"
                                                       placeholder="<?= $esEquino ? 'Ingresar precio manual *' : 'Autocalculado' ?>"
                                                       <?= !$esEquino ? 'readonly' : '' ?>
                                                       <?= $estaPre ? 'required' : 'disabled' ?>>
                                            </div>
                                            <div class="text-muted" style="font-size: 0.71rem;">
                                                <?php if ($esChivito): ?>
                                                    Tarifa fija Chivito ($<?= number_format($baseChivito, 0, ',', '.') ?>)
                                                <?php elseif ($esEquino): ?>
                                                    Precio manual obligatorio por unidad
                                                <?php else: ?>
                                                    Autocálculo: Peso × $<?= number_format((float) $precioKgRef, 0, ',', '.') ?>/kg
                                                <?php endif; ?>
                                            </div>
                                        </td>

                                        <td class="text-end small fw-semibold text-primary" id="usd_<?= Validador::h($id) ?>">
                                            USD 0,00
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2 border-top">
                            <div class="small">
                                Total en Pesos: <strong class="text-success" id="totalEstimadoArs">$0,00 ARS</strong> ·
                                Equivalente USD: <strong class="text-primary" id="totalEstimadoUsd">USD 0,00</strong>
                            </div>
                            <button type="submit" class="btn btn-success px-4">
                                Confirmar y Procesar Venta
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Columna lateral: Precios de Referencia y Reglas por Especie -->
    <div class="col-12 col-xl-3">
        <div class="card shadow-sm h-100">
            <div class="card-header">
                <h6 class="mb-0">Reglas de Cálculo y Referencia</h6>
            </div>
            <div class="card-body small">
                <div class="mb-3 pb-2 border-bottom">
                    <div class="fw-semibold">1. Bloqueo por Sanidad</div>
                    <div class="text-muted">No se permite vender ningún animal que no tenga sus vacunas al día.</div>
                </div>
                <div class="mb-3 pb-2 border-bottom">
                    <div class="fw-semibold">2. Bovinos y Caprinos Adultos</div>
                    <div class="text-muted">Autocálculo: <code>Peso × Precio Base/Kg</code></div>
                    <div class="mt-1">
                        Bovino: <strong>$<?= number_format($kgVaca, 2, ',', '.') ?>/kg</strong>
                        <span class="text-muted" id="refKgVacaUsd">(USD <?= number_format($kgVaca / $dolarActual, 2, ',', '.') ?>)</span><br>
                        Caprino: <strong>$<?= number_format($kgCabra, 2, ',', '.') ?>/kg</strong>
                        <span class="text-muted" id="refKgCabraUsd">(USD <?= number_format($kgCabra / $dolarActual, 2, ',', '.') ?>)</span>
                    </div>
                </div>
                <div class="mb-3 pb-2 border-bottom">
                    <div class="fw-semibold">3. Chivitos (&lt; 1 año)</div>
                    <div class="text-muted">Excepción caprina: precio fijo por unidad sin importar peso:</div>
                    <div class="mt-1">
                        <strong>$<?= number_format($baseChivito, 0, ',', '.') ?> ARS</strong>
                        <span class="text-muted" id="refChivitoUsd">(USD <?= number_format($baseChivito / $dolarActual, 2, ',', '.') ?>)</span>
                    </div>
                </div>
                <div>
                    <div class="fw-semibold">4. Equinos (Caballos)</div>
                    <div class="text-muted">Venta por unidad: se oculta el campo peso y el precio se ingresa manualmente.</div>
                </div>
            </div>
            <div class="card-footer bg-white">
                <a href="index.php?r=precios" class="btn btn-sm btn-outline-primary w-100">
                    Ajustar Precios Base
                </a>
            </div>
        </div>
    </div>
</div>

<!-- =================================================================
     COMPONENTE COLAPSABLE ÚNICAMENTE CON LA ÚLTIMA VENTA
     (El historial completo vive en la ruta independiente ?r=ventas_historial)
     ================================================================= -->
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex align-items-center gap-2">
            <button class="btn btn-sm btn-outline-dark" type="button"
                    data-bs-toggle="collapse" data-bs-target="#collapseUltimaVenta"
                    aria-expanded="false" aria-controls="collapseUltimaVenta">
                Mostrar / Ocultar Última Venta
            </button>
            <?php if ($ultimaVenta !== null): ?>
                <span class="small text-muted">
                    Última operación: <strong><?= Validador::h((string) $ultimaVenta['fecha_hora']) ?></strong> —
                    <?= Validador::h((string) $ultimaVenta['comprador']) ?>
                    <span class="badge <?= $ultimaVenta['estado_venta'] === 'ANULADA' ? 'bg-danger' : 'bg-success' ?> ms-1">
                        <?= Validador::h((string) $ultimaVenta['estado_venta']) ?>
                    </span>
                </span>
            <?php endif; ?>
        </div>
        <a href="index.php?r=ventas_historial" class="btn btn-sm btn-dark">
            Ir al Historial Completo →
        </a>
    </div>

    <div class="collapse" id="collapseUltimaVenta">
        <div class="card-body">
            <?php if ($ultimaVenta === null): ?>
                <div class="text-muted small">Todavía no se registraron ventas en el sistema.</div>
            <?php else:
                $esAnulada = ($ultimaVenta['estado_venta'] === 'ANULADA');
            ?>
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3 pb-2 border-bottom">
                    <div>
                        <div class="fw-bold fs-6">
                            Comprador: <?= Validador::h((string) $ultimaVenta['comprador']) ?>
                            <span class="badge <?= $esAnulada ? 'bg-danger' : 'bg-success' ?> ms-2">
                                <?= Validador::h((string) $ultimaVenta['estado_venta']) ?>
                            </span>
                        </div>
                        <div class="small text-muted">
                            Fecha: <?= Validador::h((string) $ultimaVenta['fecha_hora']) ?> ·
                            Registrada por: <?= Validador::h((string) $ultimaVenta['puestero_nombre']) ?> ·
                            Animales: <strong><?= (int) $ultimaVenta['cant_animales'] ?></strong>
                            <?php if (!empty($ultimaVenta['comprador_doc'])): ?>
                                · Doc: <?= Validador::h((string) $ultimaVenta['comprador_doc']) ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-3">
                        <div class="text-end">
                            <div class="fw-bold fs-5 text-success">
                                $<?= number_format((float) $ultimaVenta['total_ars'], 2, ',', '.') ?> ARS
                            </div>
                            <?php if ($ultimaVenta['total_usd'] !== null): ?>
                                <div class="small fw-semibold text-primary">
                                    USD <?= number_format((float) $ultimaVenta['total_usd'], 2, ',', '.') ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <?php if (!$esAnulada): ?>
                            <form method="POST" action="index.php?r=ventas_anular"
                                  onsubmit="return confirm('¿Confirmás ANULAR esta venta? El registro quedará en el historial como Anulada y los animales volverán a DISPONIBLE.');">
                                <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                                <input type="hidden" name="id" value="<?= Validador::h((string) $ultimaVenta['id']) ?>">
                                <input type="hidden" name="volver" value="ventas">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    Anular Venta
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Caravana</th>
                                <th>Especie</th>
                                <th>Edad Congelada</th>
                                <th>Peso Congelado</th>
                                <th class="text-end">Precio ARS</th>
                                <th class="text-end">Equiv. USD</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($ultimaVenta['items'] as $it): ?>
                                <tr>
                                    <td class="fw-bold font-monospace"><?= Validador::h((string) $it['caravana']) ?></td>
                                    <td><?= Validador::h((string) $it['especie_nombre']) ?> (<?= Validador::h((string) $it['sexo']) ?>)</td>
                                    <td><?= (int) $it['edad_meses_venta'] ?> meses</td>
                                    <td>
                                        <?= $it['peso_kg_venta'] !== null
                                            ? number_format((float) $it['peso_kg_venta'], 2, ',', '.') . ' kg'
                                            : '<em>Por unidad (Equino)</em>' ?>
                                    </td>
                                    <td class="text-end fw-semibold">$<?= number_format((float) $it['precio_unitario_ars'], 2, ',', '.') ?></td>
                                    <td class="text-end text-primary">
                                        <?= $it['precio_usd'] !== null ? 'USD ' . number_format((float) $it['precio_usd'], 2, ',', '.') : '—' ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function () {
    const form           = document.getElementById('formVentaLote');
    const checks         = document.querySelectorAll('.check-animal-lote');
    const cantEl         = document.getElementById('cantSeleccionados');
    const totalArs       = document.getElementById('totalEstimadoArs');
    const totalUsd       = document.getElementById('totalEstimadoUsd');
    const panelTotalArs  = document.getElementById('panelTotalArs');
    const panelTotalUsd  = document.getElementById('panelTotalUsd');
    const inputUsd       = document.getElementById('inputCotizacionUsd');
    const filtro         = document.getElementById('filtroCaravanaLote');
    const btnAct         = document.getElementById('btnActualizarPrecios');
    const alertaVal      = document.getElementById('alertaValidacionVenta');
    const listaErrores   = document.getElementById('listaErroresVenta');

    function fmtNum(n, dec) {
        return n.toLocaleString('es-AR', {minimumFractionDigits: dec, maximumFractionDigits: dec});
    }

    function obtenerDolar() {
        const v = inputUsd ? parseFloat(inputUsd.value) : 0;
        return (!isNaN(v) && v > 0) ? v : 1500;
    }

    function recalcularFila(ch) {
        const id          = ch.getAttribute('data-id');
        const modo        = ch.getAttribute('data-modo') || '';
        const precioKg    = parseFloat(ch.getAttribute('data-precio-kg') || '0');
        const precioFijo  = parseFloat(ch.getAttribute('data-precio-fijo') || '70000');
        const inputPeso   = document.getElementById('peso_' + id);
        const inputPrecio = document.getElementById('precio_' + id);

        if (!inputPrecio) return;

        if (modo === 'FIJO_UNIDAD') {
            inputPrecio.value = precioFijo.toFixed(2);
        } else if (modo === 'PESO_X_KG') {
            const peso = inputPeso ? parseFloat(inputPeso.value) : NaN;
            if (!isNaN(peso) && peso > 0 && !isNaN(precioKg) && precioKg > 0) {
                inputPrecio.value = (peso * precioKg).toFixed(2);
            } else {
                inputPrecio.value = '';
            }
        }
    }

    function recalcular() {
        let cant = 0;
        let sumaArs = 0;
        const dolar = obtenerDolar();

        checks.forEach(ch => {
            const id          = ch.getAttribute('data-id');
            const inputPrecio = document.getElementById('precio_' + id);
            const inputPeso   = document.getElementById('peso_' + id);
            const celdaUsd    = document.getElementById('usd_' + id);

            if (ch.checked && !ch.disabled) {
                cant++;
                if (inputPrecio) {
                    inputPrecio.disabled = false;
                    inputPrecio.required = true;
                }
                if (inputPeso) {
                    inputPeso.disabled = false;
                }

                recalcularFila(ch);

                const valArs = inputPrecio ? parseFloat(inputPrecio.value) : NaN;
                if (!isNaN(valArs) && valArs > 0) {
                    sumaArs += valArs;
                    const eqUsd = valArs / dolar;
                    if (celdaUsd) celdaUsd.textContent = 'USD ' + fmtNum(eqUsd, 2);
                } else if (celdaUsd) {
                    celdaUsd.textContent = 'USD 0,00';
                }
            } else {
                if (inputPrecio) {
                    inputPrecio.disabled = true;
                    inputPrecio.required = false;
                }
                if (inputPeso) {
                    inputPeso.disabled = true;
                }
                if (celdaUsd) celdaUsd.textContent = 'USD 0,00';
            }
        });

        const sumaUsd = sumaArs / dolar;
        if (cantEl)        cantEl.textContent        = String(cant);
        if (totalArs)      totalArs.textContent      = '$' + fmtNum(sumaArs, 2) + ' ARS';
        if (totalUsd)      totalUsd.textContent      = 'USD ' + fmtNum(sumaUsd, 2);
        if (panelTotalArs) panelTotalArs.textContent = '$' + fmtNum(sumaArs, 2) + ' ARS';
        if (panelTotalUsd) panelTotalUsd.textContent = 'USD ' + fmtNum(sumaUsd, 2);
    }

    document.querySelectorAll('.input-peso-lote').forEach(inpPeso => {
        inpPeso.addEventListener('input', recalcular);
    });
    document.querySelectorAll('.input-precio-lote').forEach(inpPrecio => {
        inpPrecio.addEventListener('input', recalcular);
    });
    checks.forEach(ch => ch.addEventListener('change', recalcular));
    recalcular();

    // Validación estricta de formulario antes de concretar la venta
    if (form) {
        form.addEventListener('submit', function (e) {
            const errores = [];
            const fechaInput     = document.getElementById('inputFechaVenta');
            const compradorInput = document.getElementById('inputComprador');
            const docInput       = document.getElementById('inputCompradorDoc');

            document.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));

            const hoyIso = '<?= date('Y-m-d') ?>';
            if (!fechaInput || fechaInput.value.trim() === '') {
                errores.push("Debe completar el campo obligatorio: 'Fecha de Venta'.");
                if (fechaInput) fechaInput.classList.add('is-invalid');
            } else if (fechaInput.value > hoyIso) {
                errores.push("El campo 'Fecha de Venta' no puede ser una fecha futura.");
                fechaInput.classList.add('is-invalid');
            }

            if (!compradorInput || compradorInput.value.trim().length < 3) {
                errores.push("Debe completar el campo obligatorio 'Comprador' (mínimo 3 letras).");
                if (compradorInput) compradorInput.classList.add('is-invalid');
            }

            if (docInput && docInput.value.trim() !== '') {
                const docVal = docInput.value.trim();
                if (!/^(\d{7,8}|\d{2}-?\d{8}-?\d)$/.test(docVal)) {
                    errores.push("El campo 'DNI / CUIT' debe tener 7 u 8 dígitos (DNI) o 11 dígitos (CUIT).");
                    docInput.classList.add('is-invalid');
                }
            }

            const marcados = Array.from(checks).filter(c => c.checked && !c.disabled);
            if (marcados.length === 0) {
                errores.push("Debe seleccionar al menos un animal vacunado en la columna 'Vender'.");
            }

            marcados.forEach(ch => {
                const id       = ch.getAttribute('data-id');
                const caravana = ch.getAttribute('data-caravana') || '';
                const modo     = ch.getAttribute('data-modo') || '';
                const vacunado = ch.getAttribute('data-vacunado') === '1';
                const inpPeso  = document.getElementById('peso_' + id);
                const inpPrec  = document.getElementById('precio_' + id);

                if (!vacunado) {
                    errores.push("Bloqueo por Sanidad: el animal caravana " + caravana + " no tiene su vacunación al día.");
                    return;
                }

                if (modo !== 'MANUAL_UNIDAD' && inpPeso) {
                    const w = parseFloat(inpPeso.value);
                    if (inpPeso.value.trim() === '' || isNaN(w) || w <= 0 || w > 2500) {
                        errores.push("Debe completar un valor válido (> 0 y hasta 2500 kg) en 'Peso Venta (kg)' para la caravana " + caravana + ".");
                        inpPeso.classList.add('is-invalid');
                    }
                }

                if (inpPrec) {
                    const p = parseFloat(inpPrec.value);
                    if (inpPrec.value.trim() === '' || isNaN(p) || p <= 0) {
                        const etiqueta = modo === 'MANUAL_UNIDAD'
                            ? "Debe ingresar manualmente el campo 'Precio Final (ARS)' para el Equino caravana " + caravana + "."
                            : "El campo 'Precio Final (ARS)' de la caravana " + caravana + " debe ser mayor a $0.";
                        errores.push(etiqueta);
                        inpPrec.classList.add('is-invalid');
                    }
                }
            });

            if (errores.length > 0) {
                e.preventDefault();
                if (listaErrores && alertaVal) {
                    listaErrores.innerHTML = '';
                    errores.forEach(msg => {
                        const li = document.createElement('li');
                        li.textContent = msg;
                        listaErrores.appendChild(li);
                    });
                    alertaVal.classList.remove('d-none');
                    alertaVal.scrollIntoView({behavior: 'smooth', block: 'center'});
                }
            } else if (alertaVal) {
                alertaVal.classList.add('d-none');
            }
        });
    }

    // Filtro combinado en vivo por caravana y toggle "Solo habilitados para vender"
    const toggleHabilitados = document.getElementById('toggleSoloHabilitados');
    function aplicarFiltrosTablaVenta() {
        const q = filtro ? filtro.value.trim().toUpperCase() : '';
        const soloHabilitados = toggleHabilitados ? toggleHabilitados.checked : false;
        document.querySelectorAll('#tablaAnimalesLote tbody tr').forEach(tr => {
            const car = (tr.getAttribute('data-caravana') || '').toUpperCase();
            const vac = tr.getAttribute('data-vacunado') === '1';
            const coincideCar = (q === '' || car.includes(q));
            const coincideHab = (!soloHabilitados || vac);
            tr.style.display = (coincideCar && coincideHab) ? '' : 'none';
        });
    }
    if (filtro) {
        filtro.addEventListener('input', aplicarFiltrosTablaVenta);
    }
    if (toggleHabilitados) {
        toggleHabilitados.addEventListener('change', aplicarFiltrosTablaVenta);
    }

    // Actualización en vivo de cotizaciones API y precios base
    if (btnAct) {
        btnAct.addEventListener('click', function () {
            const lblEst = document.getElementById('estadoActualizacionPrecios');
            if (lblEst) lblEst.textContent = 'Actualizando...';
            fetch('index.php?r=api_ping&refrescar=1')
                .then(r => r.json())
                .then(d => {
                    if (!d || !d.ok) return;
                    const usd = parseFloat(d.cotizacion_usd) || obtenerDolar();
                    const vac = parseFloat(d.precio_kg_vaca_ars) || 0;
                    const cab = parseFloat(d.precio_kg_cabra_ars) || 0;
                    const chi = parseFloat(d.precio_base_chivito_ars) || 70000;

                    if (inputUsd) inputUsd.value = usd;
                    document.getElementById('refDolarArs').textContent   = '$' + fmtNum(usd, 2) + ' ARS';
                    document.getElementById('refKgVacaArs').textContent  = '$' + fmtNum(vac, 2) + ' / kg';
                    document.getElementById('refKgCabraArs').textContent = '$' + fmtNum(cab, 2) + ' / kg';
                    document.getElementById('refChivitoArs').textContent = '$' + fmtNum(chi, 0) + ' fijo';
                    const uv = document.getElementById('refKgVacaUsd');
                    const uc = document.getElementById('refKgCabraUsd');
                    const uh = document.getElementById('refChivitoUsd');
                    if (uv) uv.textContent = '(USD ' + fmtNum(vac / usd, 2) + ')';
                    if (uc) uc.textContent = '(USD ' + fmtNum(cab / usd, 2) + ')';
                    if (uh) uh.textContent = '(USD ' + fmtNum(chi / usd, 2) + ')';
                    if (lblEst) lblEst.innerHTML = '<span class="badge bg-success">Actualizado recién</span>';
                    recalcular();
                })
                .catch(() => {
                    if (lblEst) lblEst.innerHTML = '<span class="badge bg-warning text-dark">Sin conexión API</span>';
                });
        });
    }
})();
</script>

<?php require __DIR__ . '/../layout/footer.php'; ?>
