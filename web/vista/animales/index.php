<?php
declare(strict_types=1);

use App\Controlador\Session;
use App\Controlador\Validador;
use App\Modelo\Animal;

require __DIR__ . '/../layout/header.php';
?>

<!-- =================================================================
     1. TARJETAS DE CONTEO TOTAL Y ESTADO DE VACUNACIÓN
     ================================================================= -->


<div class="row g-4">
    <!-- =============================================================
         2. COLUMNA IZQUIERDA: ALTA / EDICIÓN DE ANIMAL (Puestero / Admin)
         ============================================================= -->
    <?php if ($puedeEditar): ?>
    <div class="col-12 col-lg-4">
        <div class="card shadow-sm <?= $animalEditar ? 'border-primary' : '' ?>">
            <div class="card-header <?= $animalEditar ? 'bg-primary' : 'bg-dark' ?> text-white d-flex justify-content-between align-items-center">
                <h6 class="mb-0">
                    <?= $animalEditar
                        ? 'Editar Animal: ' . Validador::h((string) $animalEditar['caravana'])
                        : 'Registrar Nuevo Animal (Nacimiento / Alta)' ?>
                </h6>
                <?php if ($animalEditar): ?>
                    <a href="index.php?r=animales" class="btn btn-sm btn-light py-0">Cancelar</a>
                <?php endif; ?>
            </div>

            <div class="card-body">
                <form method="POST" action="index.php?r=<?= $animalEditar ? 'animales_actualizar' : 'animales_crear' ?>" id="formAnimal">
                    <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                    <?php if ($animalEditar): ?>
                        <input type="hidden" name="id" value="<?= Validador::h((string) $animalEditar['id']) ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Caravana (Números y Letras)</label>
                        <input type="text" name="caravana" class="form-control text-uppercase"
                               required minlength="2" maxlength="20"
                               placeholder="Ej: V-001, CAB-104, EQ-12"
                               value="<?= Validador::h((string) ($animalEditar['caravana'] ?? '')) ?>">
                        <div class="form-text">Identificador único del animal en el Puesto.</div>
                    </div>

                    <div class="row">
                        <div class="col-7 mb-3">
                            <label class="form-label fw-semibold">Especie</label>
                            <select name="especie_id" id="selectEspecie" class="form-select" required>
                                <?php foreach ($especies as $esp):
                                    $reqPeso = $esp['requiere_peso'] ? '1' : '0';
                                    $sel = ($animalEditar && $animalEditar['especie_id'] === $esp['id']) ? 'selected' : '';
                                ?>
                                    <option value="<?= Validador::h((string) $esp['id']) ?>"
                                            data-requiere-peso="<?= $reqPeso ?>" <?= $sel ?>>
                                        <?= Validador::h((string) $esp['nombre']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-5 mb-3">
                            <label class="form-label fw-semibold">Sexo</label>
                            <select name="sexo" class="form-select" required>
                                <option value="H" <?= (($animalEditar['sexo'] ?? 'H') === 'H') ? 'selected' : '' ?>>Hembra (H)</option>
                                <option value="M" <?= (($animalEditar['sexo'] ?? '') === 'M') ? 'selected' : '' ?>>Macho (M)</option>
                            </select>
                        </div>
                    </div>

                    <div class="row">
                        <div class="col-6 mb-3" id="colFechaNacimiento">
                            <label class="form-label fw-semibold">Fecha de Nacimiento</label>
                            <input type="date" name="fecha_nacimiento" class="form-control"
                                    required max="<?= date('Y-m-d') ?>"
                                    value="<?= Validador::h((string) ($animalEditar['fecha_nacimiento'] ?? date('Y-m-d'))) ?>">
                        </div>

                        <div class="col-6 mb-3" id="grupoPeso">
                            <label class="form-label fw-semibold" id="labelPeso">Peso en kg</label>
                            <input type="number" step="0.01" min="0.5" max="2500"
                                   name="peso_kg" id="inputPeso" class="form-control"
                                   placeholder="Ej: 280.50"
                                   value="<?= Validador::h((string) ($animalEditar['peso_kg'] ?? '')) ?>">
                            <div class="invalid-feedback" id="errorPeso">El peso en kg es obligatorio.</div>
                        </div>
                    </div>

                    <?php if ($animalEditar): ?>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Estado del Animal</label>
                            <select name="estado" class="form-select">
                                <option value="DISPONIBLE" <?= $animalEditar['estado'] === 'DISPONIBLE' ? 'selected' : '' ?>>
                                    DISPONIBLE
                                </option>
                                <option value="MUERTO" <?= $animalEditar['estado'] === 'MUERTO' ? 'selected' : '' ?>>
                                    MUERTO (Baja por muerte)
                                </option>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label">Observaciones</label>
                        <input type="text" name="observaciones" class="form-control" maxlength="255"
                               placeholder="Opcional (ej: pelaje, lote de origen, etc.)"
                               value="<?= Validador::h((string) ($animalEditar['observaciones'] ?? '')) ?>">
                    </div>

                    <button type="submit" class="btn <?= $animalEditar ? 'btn-primary' : 'btn-dark' ?> w-100">
                        <?= $animalEditar ? 'Guardar Cambios (Peso / Datos)' : 'Añadir Animal al Puesto' ?>
                    </button>
                </form>

                <?php if ($animalEditar && !empty($vacunasDeAnimal)): ?>
                    <hr>
                    <h6 class="small fw-bold text-muted mb-2">Historial de Vacunas de <?= Validador::h((string) $animalEditar['caravana']) ?></h6>
                    <ul class="list-group list-group-flush small">
                        <?php foreach ($vacunasDeAnimal as $vc): ?>
                            <li class="list-group-item px-0">
                                <strong><?= Validador::h((string) $vc['vacuna']) ?></strong>
                                (<?= Validador::h((string) $vc['fecha_aplicacion']) ?>)
                                · Dr/a. <?= Validador::h((string) $vc['veterinario_nombre']) ?>
                                <?php if ($vc['proxima_dosis']): ?>
                                    <div class="text-muted">Próxima dosis: <?= Validador::h((string) $vc['proxima_dosis']) ?></div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- =============================================================
         3. COLUMNA DERECHA: BUSCADOR POR CARAVANA + SELECCIÓN MÚLTIPLE
            PARA VENDER DIRECTO DESDE AQUÍ
         ============================================================= -->
    <div class="col-12 <?= $puedeEditar ? 'col-lg-8' : 'col-lg-12' ?>">
        <!-- Barra de búsqueda por caravana y filtros combinados -->
        <div class="card shadow-sm mb-3">
            <div class="card-body py-3">
                <form method="GET" action="index.php" class="row g-2 align-items-end">
                    <input type="hidden" name="r" value="animales">

                    <div class="col-12 col-sm-4">
                        <label class="form-label small fw-semibold mb-1">Buscar por Caravana</label>
                        <input type="text" name="q" class="form-control form-control-sm text-uppercase"
                               placeholder="Ej: 12VCE2, V-001..."
                               value="<?= Validador::h($q) ?>">
                    </div>

                    <div class="col-6 col-sm-3">
                        <label class="form-label small fw-semibold mb-1">Especie</label>
                        <select name="especie_id" class="form-select form-select-sm">
                            <option value="">Todas las especies</option>
                            <?php foreach ($especies as $esp): ?>
                                <option value="<?= Validador::h((string) $esp['id']) ?>"
                                    <?= $especieId === $esp['id'] ? 'selected' : '' ?>>
                                    <?= Validador::h((string) $esp['nombre']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-6 col-sm-2">
                        <label class="form-label small fw-semibold mb-1">Estado</label>
                        <select name="estado" class="form-select form-select-sm">
                            <option value="DISPONIBLE" <?= $estado === 'DISPONIBLE' ? 'selected' : '' ?>>Disponibles</option>
                            <option value="VENDIDO"    <?= $estado === 'VENDIDO' ? 'selected' : '' ?>>Vendidos</option>
                            <option value="MUERTO"     <?= $estado === 'MUERTO' ? 'selected' : '' ?>>Muertos</option>
                            <option value="TODOS"      <?= $estado === 'TODOS' ? 'selected' : '' ?>>Todos</option>
                        </select>
                    </div>

                    <div class="col-8 col-sm-2">
                        <label class="form-label small fw-semibold mb-1">Vacunación</label>
                        <select name="vacunacion" class="form-select form-select-sm">
                            <option value="TODOS"     <?= $vacunacion === 'TODOS' ? 'selected' : '' ?>>Todos</option>
                            <option value="VACUNADOS" <?= $vacunacion === 'VACUNADOS' ? 'selected' : '' ?>>Vacunados al día</option>
                            <option value="FALTAN"    <?= $vacunacion === 'FALTAN' ? 'selected' : '' ?>>Faltan vacunar</option>
                        </select>
                    </div>

                    <div class="col-4 col-sm-1 d-grid">
                        <button type="submit" class="btn btn-sm btn-dark">Buscar</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Formulario GET que envía los animales tildados directo a ?r=ventas -->
        <form method="GET" action="index.php" id="formSeleccionVenta">
            <input type="hidden" name="r" value="ventas">
        </form>

        <!-- Tabla de resultados -->
        <div class="card shadow-sm">
            <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <h6 class="mb-0">
                    Listado de Animales (<?= count($animales) ?> resultado<?= count($animales) === 1 ? '' : 's' ?>)
                </h6>

                <div class="d-flex gap-2 align-items-center">
                    <?php if ($puedeEditar): ?>
                        <button type="submit" form="formSeleccionVenta" id="btnVenderSeleccionados"
                                class="btn btn-sm btn-success" disabled>
                            Vender seleccionados (<span id="contadorCheckVenta">0</span>)
                        </button>
                        <a href="index.php?r=ventas_historial" class="btn btn-sm btn-outline-success">
                            Historial Completo de Ventas
                        </a>
                    <?php endif; ?>

                    <?php if ($q !== '' || $especieId !== '' || $vacunacion !== 'TODOS' || $estado !== 'DISPONIBLE'): ?>
                        <a href="index.php?r=animales" class="btn btn-sm btn-outline-secondary">Limpiar filtros</a>
                    <?php endif; ?>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <?php if ($puedeEditar): ?>
                                <th style="width: 36px;" class="text-center" title="Seleccionar todos los disponibles para vender">
                                    <input type="checkbox" class="form-check-input" id="checkTodosAnimales">
                                </th>
                            <?php endif; ?>
                            <th>Caravana</th>
                            <th>Especie / Sexo</th>
                            <th>Edad / Peso</th>
                            <th>Vacunación / Salud</th>
                            <th>Estado</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($animales)): ?>
                        <tr>
                            <td colspan="<?= $puedeEditar ? 7 : 6 ?>" class="text-center text-muted py-4">
                                No se encontraron animales con esos filtros.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($animales as $a):
                            $edadTxt = Animal::formatearEdad(
                                (string) $a['fecha_nacimiento'],
                                $a['fecha_baja'] ? (string) $a['fecha_baja'] : null
                            );
                            $vacVigente = (bool) $a['tiene_vacuna_vigente'];
                            $badgeSalud = match ($a['estado_salud']) {
                                'SANO'           => 'bg-success',
                                'EN_OBSERVACION' => 'bg-warning text-dark',
                                'ENFERMO'        => 'bg-danger',
                                default          => 'bg-secondary',
                            };
                            $badgeEstado = match ($a['estado']) {
                                'DISPONIBLE' => 'bg-success',
                                'VENDIDO'    => 'bg-info text-dark',
                                'MUERTO'     => 'bg-dark',
                                default      => 'bg-secondary',
                            };
                        ?>
                            <tr>
                                <?php if ($puedeEditar): ?>
                                    <td class="text-center">
                                        <?php if ($a['estado'] === 'DISPONIBLE' && $vacVigente): ?>
                                            <input type="checkbox" class="form-check-input check-vender-animal"
                                                   form="formSeleccionVenta"
                                                   name="pre[]"
                                                   value="<?= Validador::h((string) $a['id']) ?>">
                                        <?php elseif ($a['estado'] === 'DISPONIBLE'): ?>
                                            <input type="checkbox" class="form-check-input" disabled
                                                   title="Bloqueado por Sanidad: falta esquema de vacunación al día">
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>

                                <td>
                                    <span class="fw-bold font-monospace fs-6"><?= Validador::h((string) $a['caravana']) ?></span>
                                    <?php if (!empty($a['observaciones'])): ?>
                                        <div class="text-muted small"><?= Validador::h((string) $a['observaciones']) ?></div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <div>
                                        <?= Validador::h((string) $a['especie_nombre']) ?> (<?= Validador::h((string) $a['sexo']) ?>)
                                        <?php
                                        $edadMesesAnimal = Animal::calcularEdadMeses(
                                            (string) $a['fecha_nacimiento'],
                                            $a['fecha_baja'] ? (string) $a['fecha_baja'] : null
                                        );
                                        if (\App\Controlador\DolarApiClient::esChivito((string) $a['especie_nombre'], $edadMesesAnimal)):
                                        ?>
                                            <span class="badge bg-warning text-dark ms-1" title="Menor de 1 año: categoría Chivito ($70.000 ARS fijo)">CHIVITO</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-muted small">Nac: <?= Validador::h((string) $a['fecha_nacimiento']) ?></div>
                                </td>

                                <td>
                                    <div class="fw-semibold"><?= Validador::h($edadTxt) ?></div>
                                    <div class="small text-muted">
                                        <?= $a['peso_kg'] !== null
                                            ? number_format((float) $a['peso_kg'], 2, ',', '.') . ' kg'
                                            : '<em>Sin peso (Equino)</em>' ?>
                                    </div>
                                </td>

                                <td>
                                    <?php if ($vacVigente): ?>
                                        <span class="badge bg-success">Vacunado al día</span>
                                        <div class="small text-muted mt-1">
                                            <?= Validador::h((string) $a['ultima_vacuna_nombre']) ?>
                                            (<?= Validador::h((string) $a['ultima_vacuna_fecha']) ?>)
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark">Falta vacunar</span>
                                        <?php if (!empty($a['ultima_vacuna_nombre'])): ?>
                                            <div class="small text-danger mt-1">
                                                Venció: <?= Validador::h((string) $a['ultima_vacuna_proxima']) ?>
                                            </div>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <div class="mt-1">
                                        <span class="badge <?= $badgeSalud ?> small">Salud: <?= Validador::h((string) $a['estado_salud']) ?></span>
                                    </div>
                                </td>

                                <td>
                                    <span class="badge <?= $badgeEstado ?>"><?= Validador::h((string) $a['estado']) ?></span>
                                    <?php if (!empty($a['fecha_baja'])): ?>
                                        <div class="small text-muted"><?= Validador::h((string) $a['fecha_baja']) ?></div>
                                    <?php endif; ?>
                                </td>

                                <td class="text-end">
                                    <?php if ($puedeEditar && $a['estado'] !== 'VENDIDO'): ?>
                                        <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                            <?php if ($a['estado'] === 'DISPONIBLE'): ?>
                                                <?php if ($vacVigente): ?>
                                                    <a href="index.php?r=ventas&animal_id=<?= urlencode((string) $a['id']) ?>"
                                                       class="btn btn-sm btn-success"
                                                       title="Vender este animal (o armar un lote)">
                                                        Vender
                                                    </a>
                                                <?php else: ?>
                                                    <span class="btn btn-sm btn-outline-danger disabled"
                                                          title="Bloqueado por Sanidad: necesita vacunación al día">
                                                        Sin vacuna
                                                    </span>
                                                <?php endif; ?>
                                            <?php endif; ?>

                                            <a href="index.php?r=animales&editar=<?= urlencode((string) $a['id']) ?>&q=<?= urlencode($q) ?>"
                                               class="btn btn-sm btn-outline-primary"
                                               title="Actualizar peso o datos antes de vender">
                                                Editar / Peso
                                            </a>

                                            <?php if ($a['estado'] === 'DISPONIBLE'): ?>
                                                <form method="POST" action="index.php?r=animales_muerte" class="d-inline"
                                                      onsubmit="return confirm('¿Registrar la baja por MUERTE de la caravana <?= Validador::h((string) $a['caravana']) ?>?');">
                                                    <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                                                    <input type="hidden" name="id" value="<?= Validador::h((string) $a['id']) ?>">
                                                    <button type="submit" class="btn btn-sm btn-outline-dark" title="Dar de baja por muerte">
                                                        Muerte
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ($esVeterinario && $a['estado'] === 'DISPONIBLE'): ?>
                                        <a href="index.php?r=vacunaciones&animal_id=<?= urlencode((string) $a['id']) ?>"
                                           class="btn btn-sm btn-success">
                                            Vacunar
                                        </a>
                                    <?php elseif ($a['estado'] === 'VENDIDO' && !empty($a['fecha_baja'])): ?>
                                        <a href="index.php?r=ventas_historial&q=<?= urlencode((string) $a['caravana']) ?>"
                                           class="btn btn-sm btn-outline-info">
                                            Ver venta (<?= Validador::h(date('d-m-Y', strtotime((string) $a['fecha_baja']))) ?>)
                                        </a>
                                    <?php else: ?>
                                        <span class="text-muted small">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    // 1) Mostrar/ocultar campo de peso según especie y validar al enviar
    const form       = document.getElementById('formAnimal');
    const select     = document.getElementById('selectEspecie');
    const input      = document.getElementById('inputPeso');
    const grupoPeso  = document.getElementById('grupoPeso');
    const colFecha   = document.getElementById('colFechaNacimiento');
    const errorPeso  = document.getElementById('errorPeso');

    if (select && input && grupoPeso) {
        // Muestra u oculta el campo de peso según si la especie seleccionada lo exige (Bovino/Caprino sí, Equino no).
        function actualizarReglaPeso() {
            const opt = select.options[select.selectedIndex];
            const requiere = opt && opt.getAttribute('data-requiere-peso') === '1';
            input.classList.remove('is-invalid');
            if (requiere) {
                grupoPeso.classList.remove('d-none');
                if (colFecha) colFecha.className = 'col-6 mb-3';
                input.disabled = false;
            } else {
                grupoPeso.classList.add('d-none');
                if (colFecha) colFecha.className = 'col-12 mb-3';
                input.value = '';
                input.disabled = true;
            }
        }
        // Valida del lado del cliente que no falte el peso antes de enviar el formulario al servidor.
        select.addEventListener('change', actualizarReglaPeso);
        input.addEventListener('input', function () {
            input.classList.remove('is-invalid');
        });
        if (form) {
            form.addEventListener('submit', function (e) {
                const opt = select.options[select.selectedIndex];
                const requiere = opt && opt.getAttribute('data-requiere-peso') === '1';
                if (requiere && input.value.trim() === '') {
                    e.preventDefault();
                    const nombreEsp = opt ? opt.text.trim() : 'esta especie';
                    if (errorPeso) {
                        errorPeso.textContent = 'El peso en kg es obligatorio para ' + nombreEsp + '.';
                    }
                    input.classList.add('is-invalid');
                    input.focus();
                }
            });
        }
        actualizarReglaPeso();
    }

    // 2) Selección múltiple de animales para llevarlos a Vender en Lote
    const checks = document.querySelectorAll('.check-vender-animal');
    const checkTodos = document.getElementById('checkTodosAnimales');
    const btnVender = document.getElementById('btnVenderSeleccionados');
    const spanCont = document.getElementById('contadorCheckVenta');

    // Recalcula la cantidad de animales tildados y habilita o deshabilita el botón de venta por lote.
    function actualizarBotonVenta() {
        let cant = 0;
        checks.forEach(c => { if (c.checked) cant++; });
        if (spanCont) spanCont.textContent = String(cant);
        if (btnVender) btnVender.disabled = (cant === 0);
    }

    checks.forEach(c => c.addEventListener('change', actualizarBotonVenta));
    if (checkTodos) {
        checkTodos.addEventListener('change', function () {
            checks.forEach(c => { c.checked = checkTodos.checked; });
            actualizarBotonVenta();
        });
    }
})();
</script>

<?php require __DIR__ . '/../layout/footer.php'; ?>
