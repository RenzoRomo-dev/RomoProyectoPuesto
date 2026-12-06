<?php
declare(strict_types=1);

use App\Controlador\Session;
use App\Controlador\Validador;

require __DIR__ . '/../layout/header.php';

$dolarOficial = (float) ($referenciaMercado['dolar_oficial_venta'] ?: 1500.0);
$propioVaca   = (float) $preciosBase['precio_kg_vaca_ars'];
$propioCabra  = (float) $preciosBase['precio_kg_cabra_ars'];
$propioChiv   = (float) $preciosBase['precio_base_chivito_ars'];

$mercadoVaca  = (float) $referenciaMercado['mercado_kg_vaca_ars'];
$mercadoCabra = (float) $referenciaMercado['mercado_kg_cabra_ars'];
$mercadoChiv  = (float) $referenciaMercado['mercado_chivito_ars'];
$carneOnline  = !empty($referenciaMercado['carne_api_online']);
$carneFuente  = (string) ($referenciaMercado['carne_fuente'] ?? 'Referencia local USD');
$carneFecha   = $referenciaMercado['carne_fecha'] ?? null;

$comparativas = [
    [
        'concepto'    => 'Bovino (Precio por Kg)',
        'regla'       => 'Peso (kg) × Precio Kg configurado',
        'propio_ars'  => $propioVaca,
        'mercado_ars' => $mercadoVaca,
        'unidad'      => '/ kg',
    ],
    [
        'concepto'    => 'Caprino adulto (≥ 1 año · por Kg)',
        'regla'       => 'Peso (kg) × Precio Kg configurado',
        'propio_ars'  => $propioCabra,
        'mercado_ars' => $mercadoCabra,
        'unidad'      => '/ kg',
    ],
    [
        'concepto'    => 'Chivito (< 1 año · Precio fijo unidad)',
        'regla'       => 'Tarifa fija por unidad sin importar peso',
        'propio_ars'  => $propioChiv,
        'mercado_ars' => $mercadoChiv,
        'unidad'      => '/ unidad',
    ],
];
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="mb-0">Panel de Configuración de Precios Base</h4>
        <div class="text-muted small">
            Configurá los precios base de carne por Kg que el sistema utiliza automáticamente en el módulo de Ventas y comparalos con el mercado actual.
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php?r=precios&refrescar=1" class="btn btn-sm btn-outline-dark">Refrescar Cotizaciones API</a>
        <a href="index.php?r=ventas" class="btn btn-sm btn-success">Ir a Ventas</a>
    </div>
</div>

<!-- Tarjetas resumen de API externa de Dólar -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card border-dark shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted fw-semibold">Dólar Oficial (API Externa)</div>
                <div class="fs-4 fw-bold text-primary">
                    $<?= number_format($dolarOficial, 2, ',', '.') ?> ARS
                </div>
                <div class="small text-muted">
                    <?php if ($referenciaMercado['dolar_oficial_compra'] !== null): ?>
                        Compra: $<?= number_format((float) $referenciaMercado['dolar_oficial_compra'], 2, ',', '.') ?> ·
                    <?php endif; ?>
                    <span class="badge <?= $referenciaMercado['api_online'] ? 'bg-success' : 'bg-warning text-dark' ?>">
                        <?= $referenciaMercado['api_online'] ? 'API En línea' : 'Respaldo Offline' ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-success shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted fw-semibold">Dólar Mayorista (API Externa)</div>
                <div class="fs-4 fw-bold text-success">
                    <?= $referenciaMercado['dolar_mayorista_venta'] !== null
                        ? '$' . number_format((float) $referenciaMercado['dolar_mayorista_venta'], 2, ',', '.') . ' ARS'
                        : 'No disponible' ?>
                </div>
                <div class="small text-muted">Referencia comercial para hacienda en pie</div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-warning shadow-sm h-100">
            <div class="card-body">
                <div class="small text-muted fw-semibold">Origen de Precios Base Activos</div>
                <div class="fs-5 fw-bold">
                    <?= $preciosBase['fuente'] === 'supabase' ? 'Base de Datos Supabase' : ($preciosBase['fuente'] === 'local' ? 'Configuración Local' : 'Valores Iniciales') ?>
                </div>
                <div class="small text-muted">
                    <?= !empty($preciosBase['updated_at'])
                        ? 'Último cambio: ' . Validador::h(date('d/m/Y H:i', strtotime((string) $preciosBase['updated_at'])))
                        : 'Usando valores predeterminados' ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Columna izquierda: Formulario de Configuración de Precios Base -->
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm border-success h-100">
            <div class="card-header bg-success text-white">
                <h6 class="mb-0">Configurar Precios Base del Puesto</h6>
            </div>
            <div class="card-body">
                <?php if (!$esAdmin): ?>
                    <div class="alert alert-info small">
                        Solo el usuario con rol <strong>ADMIN</strong> puede modificar los precios base. Estás visualizando la configuración en modo lectura.
                    </div>
                <?php endif; ?>

                <form method="POST" action="index.php?r=precios_guardar" id="formPreciosBase">
                    <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Precio Base Carne Bovino (ARS por Kg) *</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" step="0.01" min="1" name="precio_kg_bovino_ars"
                                   class="form-control" required
                                   value="<?= Validador::h(number_format($propioVaca, 2, '.', '')) ?>"
                                   <?= $esAdmin ? '' : 'disabled' ?>>
                            <span class="input-group-text">/ kg</span>
                        </div>
                        <div class="form-text">
                            Equivalente actual: <strong>USD <?= number_format($propioVaca / $dolarOficial, 2, ',', '.') ?> / kg</strong>. Se multiplica por el peso en Ventas de Bovinos.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Precio Base Carne Caprino Adulto (ARS por Kg) *</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" step="0.01" min="1" name="precio_kg_caprino_ars"
                                   class="form-control" required
                                   value="<?= Validador::h(number_format($propioCabra, 2, '.', '')) ?>"
                                   <?= $esAdmin ? '' : 'disabled' ?>>
                            <span class="input-group-text">/ kg</span>
                        </div>
                        <div class="form-text">
                            Equivalente actual: <strong>USD <?= number_format($propioCabra / $dolarOficial, 2, ',', '.') ?> / kg</strong>. Aplica a caprinos de 1 año o más.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Precio Fijo Chivito (&lt; 1 año · por Unidad) *</label>
                        <div class="input-group">
                            <span class="input-group-text">$</span>
                            <input type="number" step="0.01" min="1" name="precio_fijo_chivito_ars"
                                   class="form-control" required
                                   value="<?= Validador::h(number_format($propioChiv, 2, '.', '')) ?>"
                                   <?= $esAdmin ? '' : 'disabled' ?>>
                            <span class="input-group-text">ARS</span>
                        </div>
                        <div class="form-text">
                            Equivalente actual: <strong>USD <?= number_format($propioChiv / $dolarOficial, 2, ',', '.') ?></strong>. Precio fijo sin importar el peso (por defecto $70.000 ARS).
                        </div>
                    </div>

                    <div class="alert alert-light border small mb-3">
                        <strong>Equinos (Caballos):</strong> Se venden por unidad sin campo peso y con precio manual ingresado al momento de la venta.
                    </div>

                    <?php if ($esAdmin): ?>
                        <button type="submit" class="btn btn-success w-100">
                            Guardar Precios Base
                        </button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- Columna derecha: Comparativa entre Precio Propio Configurado y Mercado Actual (API) -->
    <div class="col-12 col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center flex-wrap gap-2">
                <h6 class="mb-0">Comparativa: Precio Configurado vs. Guía Internacional (API)</h6>
                <span class="small">
                    <span class="badge <?= $carneOnline ? 'bg-success' : 'bg-warning text-dark' ?> me-1">
                        <?= Validador::h($carneFuente) ?><?= $carneFecha ? ' · ' . Validador::h($carneFecha) : '' ?>
                    </span>
                    Dólar: $<?= number_format($dolarOficial, 2, ',', '.') ?>
                </span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Categoría / Regla</th>
                            <th class="text-end">Precio Propio</th>
                            <th class="text-end">Mercado (API)</th>
                            <th class="text-end">Diferencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($comparativas as $cmp):
                            $difArs = $cmp['propio_ars'] - $cmp['mercado_ars'];
                            $difPct = $cmp['mercado_ars'] > 0 ? ($difArs / $cmp['mercado_ars']) * 100 : 0.0;
                            $badgeDif = $difArs >= 0 ? 'bg-success' : 'bg-warning text-dark';
                            $signo = $difArs >= 0 ? '+' : '';
                        ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= Validador::h($cmp['concepto']) ?></div>
                                    <div class="small text-muted"><?= Validador::h($cmp['regla']) ?></div>
                                </td>
                                <td class="text-end">
                                    <div class="fw-bold text-success">
                                        $<?= number_format($cmp['propio_ars'], 2, ',', '.') ?> <?= Validador::h($cmp['unidad']) ?>
                                    </div>
                                    <div class="small text-muted">
                                        USD <?= number_format($cmp['propio_ars'] / $dolarOficial, 2, ',', '.') ?>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <div class="fw-bold text-primary">
                                        $<?= number_format($cmp['mercado_ars'], 2, ',', '.') ?> <?= Validador::h($cmp['unidad']) ?>
                                    </div>
                                    <div class="small text-muted">
                                        USD <?= number_format($cmp['mercado_ars'] / $dolarOficial, 2, ',', '.') ?>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <span class="badge <?= $badgeDif ?>">
                                        <?= $signo ?>$<?= number_format($difArs, 2, ',', '.') ?>
                                        (<?= $signo . number_format($difPct, 1, ',', '.') ?>%)
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white small text-muted">
                Guía internacional gratuita en USD obtenida desde <code>mpr.datamart.ams.usda.gov</code> (USDA AMS: Bovino reporte 2453 y Rumiantes menores ovino/caprino reporte 2649, convertido a peso vivo estimado) y pasada a pesos con <code>dolarapi.com</code>. Es solo orientativa: tus <strong>Precios Base</strong> editados a la izquierda mandan en las ventas.
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
