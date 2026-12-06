<?php
declare(strict_types=1);

use App\Controlador\Session;
use App\Controlador\Validador;

// Incluye la cabecera común y muestra los accesos rápidos principales según el rol.
require __DIR__ . '/../layout/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="mb-0">Conteo General del Puesto (Supabase en vivo)</h4>
        <div class="text-muted small">Resumen de animales por especie y estado de vacunación</div>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php?r=animales" class="btn btn-sm btn-dark">Ir a Animales / Buscador</a>
        <?php if (in_array(Session::usuario()['rol'] ?? '', ['ADMIN', 'PUESTERO'], true)): ?>
            <a href="index.php?r=ventas" class="btn btn-sm btn-success">Registrar Venta por Lote</a>
        <?php endif; ?>
    </div>
</div>

<!-- Resumen global de vacunación (ej: de 200 animales, cuántos están vacunados y cuántos faltan) -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card border-dark shadow-sm h-100">
            <div class="card-body">
                <div class="text-muted small fw-semibold">Total Animales Disponibles</div>
                <div class="display-6 fw-bold"><?= $resumen['disponibles'] ?></div>
                <a href="index.php?r=animales&estado=DISPONIBLE" class="small text-decoration-none">Ver listado completo →</a>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-success shadow-sm h-100">
            <div class="card-body">
                <div class="text-success small fw-semibold">Animales Vacunados al Día</div>
                <div class="display-6 fw-bold text-success"><?= $resumen['vacunados'] ?></div>
                <a href="index.php?r=animales&estado=DISPONIBLE&vacunacion=VACUNADOS" class="small text-success text-decoration-none">
                    Ver cuáles están vacunados →
                </a>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card border-warning shadow-sm h-100">
            <div class="card-body">
                <div class="text-warning-emphasis small fw-semibold">Animales que Faltan Vacunar</div>
                <div class="display-6 fw-bold text-warning-emphasis"><?= $resumen['faltan_vacunar'] ?></div>
                <a href="index.php?r=animales&estado=DISPONIBLE&vacunacion=FALTAN" class="small text-warning-emphasis text-decoration-none">
                    Ver cuáles faltan vacunar →
                </a>
            </div>
        </div>
    </div>
</div>

<!-- Conteo por especie (Vaca, Cabra, Caballo) con enlace directo al filtro de cada categoría -->
<h5 class="mb-3">Desglose por Especie</h5>
<div class="row g-3">
    <?php foreach ($stock as $fila): ?>
        <div class="col-12 col-md-4">
            <div class="card shadow-sm h-100">
                <div class="card-body">
                    <h5 class="card-title"><?= Validador::h((string) $fila['especie']) ?></h5>
                    <p class="display-6 fw-bold text-success mb-1">
                        <?= (int) $fila['disponibles'] ?> <small class="fs-6 text-muted">disponibles</small>
                    </p>
                    <div class="small text-muted mb-2">
                        Vendidos: <?= (int) $fila['vendidos'] ?> ·
                        Muertos: <?= (int) $fila['muertos'] ?> ·
                        Total histórico: <?= (int) $fila['total'] ?>
                    </div>
                    <a href="index.php?r=animales&especie_id=<?= urlencode((string) $fila['especie_id']) ?>"
                       class="btn btn-sm btn-outline-dark">
                        Filtrar <?= Validador::h((string) $fila['especie']) ?>
                    </a>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
