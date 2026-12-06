<?php
declare(strict_types=1);

use App\Controlador\DolarApiClient;
use App\Controlador\Session;
use App\Controlador\Validador;

require __DIR__ . '/../layout/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="mb-0">Historial Completo de Ventas</h4>
        <div class="text-muted small">
            Registro histórico completo de operaciones y sus estados (<strong>Completada</strong> / <strong>Anulada</strong>). Las anulaciones conservan el historial sin eliminar registros.
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php?r=ventas" class="btn btn-sm btn-success">
            ← Volver a Registrar Venta
        </a>
    </div>
</div>

<!-- Tarjetas resumen -->
<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="card border-success shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="small text-muted fw-semibold">Ventas Completadas</div>
                <div class="fs-4 fw-bold text-success"><?= $totalCompletadas ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-dark shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="small text-muted fw-semibold">Ventas Anuladas</div>
                <div class="fs-4 fw-bold text-danger"><?= $totalAnuladas ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-success shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="small text-muted fw-semibold">Total Vigente (ARS)</div>
                <div class="fs-5 fw-bold text-success">$<?= number_format($montoTotalArs, 2, ',', '.') ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-dark shadow-sm h-100">
            <div class="card-body py-2 px-3">
                <div class="small text-muted fw-semibold">Total Vigente (USD)</div>
                <div class="fs-5 fw-bold text-primary">USD <?= number_format($montoTotalUsd, 2, ',', '.') ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Filtros de búsqueda -->
<div class="card shadow-sm mb-3">
    <div class="card-body py-3">
        <form method="GET" action="index.php" class="row g-2 align-items-end">
            <input type="hidden" name="r" value="ventas_historial">

            <div class="col-12 col-sm-5 col-md-4">
                <label class="form-label small fw-semibold mb-1">Buscar por Caravana o Comprador</label>
                <input type="text" name="q" class="form-control form-control-sm"
                       placeholder="Ej: V-001, Frigorífico..."
                       value="<?= Validador::h($q) ?>">
            </div>

            <div class="col-6 col-sm-3 col-md-3">
                <label class="form-label small fw-semibold mb-1">Estado de Venta</label>
                <select name="estado" class="form-select form-select-sm">
                    <option value="TODOS"      <?= $estado === 'TODOS' ? 'selected' : '' ?>>Todas (Completadas y Anuladas)</option>
                    <option value="COMPLETADA" <?= $estado === 'COMPLETADA' ? 'selected' : '' ?>>Solo Completadas</option>
                    <option value="ANULADA"    <?= $estado === 'ANULADA' ? 'selected' : '' ?>>Solo Anuladas</option>
                </select>
            </div>

            <div class="col-6 col-sm-2 col-md-3">
                <label class="form-label small fw-semibold mb-1">Fecha Exacta</label>
                <input type="date" name="fecha" class="form-control form-control-sm"
                       value="<?= Validador::h($fecha) ?>">
            </div>

            <div class="col-12 col-sm-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-dark w-100">Filtrar</button>
                <?php if ($q !== '' || $estado !== 'TODOS' || $fecha !== ''): ?>
                    <a href="index.php?r=ventas_historial" class="btn btn-sm btn-outline-secondary">X</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<!-- Tabla histórica completa -->
<div class="card shadow-sm">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
        <h6 class="mb-0">Listado Histórico de Ventas (<?= count($ventas) ?>)</h6>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Fecha / Puestero</th>
                    <th>Comprador</th>
                    <th>Estado</th>
                    <th>Animales Incluidos (Datos Congelados)</th>
                    <th class="text-end">Total ARS / USD</th>
                    <th class="text-end">Acción</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($ventas)): ?>
                <tr>
                    <td colspan="6" class="text-center text-muted py-4">
                        No se encontraron ventas con los filtros aplicados.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($ventas as $v):
                    $esAnulada = ($v['estado_venta'] === 'ANULADA');
                ?>
                    <tr class="<?= $esAnulada ? 'table-secondary opacity-75' : '' ?>">
                        <td class="small">
                            <div class="fw-bold"><?= Validador::h((string) $v['fecha_hora']) ?></div>
                            <div class="text-muted">Por: <?= Validador::h((string) $v['puestero_nombre']) ?></div>
                        </td>

                        <td class="small">
                            <div class="fw-semibold"><?= Validador::h((string) $v['comprador']) ?></div>
                            <?php if (!empty($v['comprador_doc'])): ?>
                                <div class="text-muted">Doc: <?= Validador::h((string) $v['comprador_doc']) ?></div>
                            <?php endif; ?>
                            <?php if (!empty($v['observaciones'])): ?>
                                <div class="text-muted fst-italic"><?= Validador::h((string) $v['observaciones']) ?></div>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?php if ($esAnulada): ?>
                                <span class="badge bg-danger">ANULADA</span>
                                <?php if (!empty($v['deleted_at'])): ?>
                                    <div class="text-muted" style="font-size: 0.72rem;">
                                        <?= Validador::h(date('d/m/Y H:i', strtotime((string) $v['deleted_at']))) ?>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="badge bg-success">COMPLETADA</span>
                            <?php endif; ?>
                        </td>

                        <td>
                            <div class="d-flex flex-column gap-1 small">
                                <?php foreach ($v['items'] as $it):
                                    $eraChiv = DolarApiClient::esChivito((string) $it['especie_nombre'], (int) $it['edad_meses_venta']);
                                ?>
                                    <div class="border rounded px-2 py-1 bg-white">
                                        <span class="fw-bold font-monospace"><?= Validador::h((string) $it['caravana']) ?></span>
                                        · <?= Validador::h((string) $it['especie_nombre']) ?> (<?= Validador::h((string) $it['sexo']) ?>)
                                        <?php if ($eraChiv): ?>
                                            <span class="badge bg-warning text-dark">Chivito</span>
                                        <?php endif; ?>
                                        · <?= (int) $it['edad_meses_venta'] ?> m
                                        · <?= $it['peso_kg_venta'] !== null
                                            ? number_format((float) $it['peso_kg_venta'], 2, ',', '.') . ' kg'
                                            : 'Por unidad' ?>
                                        · <strong class="text-success">$<?= number_format((float) $it['precio_unitario_ars'], 2, ',', '.') ?></strong>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </td>

                        <td class="text-end">
                            <div class="fw-bold <?= $esAnulada ? 'text-decoration-line-through text-muted' : 'text-success' ?>">
                                $<?= number_format((float) $v['total_ars'], 2, ',', '.') ?>
                            </div>
                            <?php if ($v['total_usd'] !== null): ?>
                                <div class="small fw-semibold <?= $esAnulada ? 'text-decoration-line-through text-muted' : 'text-primary' ?>">
                                    USD <?= number_format((float) $v['total_usd'], 2, ',', '.') ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($v['cotizacion_usd'] !== null): ?>
                                <div class="text-muted" style="font-size: 0.72rem;">
                                    TC: $<?= number_format((float) $v['cotizacion_usd'], 2, ',', '.') ?>
                                </div>
                            <?php endif; ?>
                        </td>

                        <td class="text-end">
                            <?php if (!$esAnulada): ?>
                                <form method="POST" action="index.php?r=ventas_anular"
                                      onsubmit="return confirm('¿Seguro que querés ANULAR esta venta? Se conservará en el historial como Anulada y los animales volverán a DISPONIBLE.');">
                                    <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                                    <input type="hidden" name="id" value="<?= Validador::h((string) $v['id']) ?>">
                                    <input type="hidden" name="volver" value="ventas_historial">
                                    <button type="submit" class="btn btn-sm btn-outline-danger">
                                        Anular Venta
                                    </button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted small fst-italic">Sin acciones</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
