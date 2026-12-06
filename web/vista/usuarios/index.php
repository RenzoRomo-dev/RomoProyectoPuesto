<?php
declare(strict_types=1);

use App\Controlador\Session;
use App\Controlador\Validador;
use App\Modelo\Usuario;

// Incluye la cabecera y obtiene el UUID del administrador en sesión para impedir que modifique o elimine su propia cuenta.
require __DIR__ . '/../layout/header.php';
$idAdminActual = Session::usuario()['id'] ?? '';
?>

<!-- Encabezado con contador de solicitudes pendientes de aprobación -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h4 class="mb-0">Verificación y Permisos de Usuarios</h4>
        <div class="text-muted small">
            Cada usuario se registra desde <code>?r=registro</code> con su propia contraseña privada (encriptada con Bcrypt).
            Desde aquí aprobás sus solicitudes, corregís su área/rol o eliminás cuentas.
        </div>
    </div>
    <?php if ($pendientes > 0): ?>
        <span class="badge bg-warning text-dark fs-6">
            <?= $pendientes ?> solicitud(es) pendiente(s) de aprobación
        </span>
    <?php else: ?>
        <span class="badge bg-success">Sin solicitudes pendientes</span>
    <?php endif; ?>
</div>

<!-- Tabla de usuarios registrados con formularios en línea para aprobar cuentas, cambiar roles o aplicar baja lógica -->
<div class="card shadow-sm">
    <div class="card-header bg-dark text-white d-flex justify-content-between align-items-center">
        <h6 class="mb-0">Usuarios y Solicitudes de Registro (<?= count($usuarios) ?>)</h6>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Usuario / Correo</th>
                    <th>Estado actual</th>
                    <th>Verificado por</th>
                    <th>Área / Rol asignado y Estado</th>
                    <th class="text-end">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($usuarios as $u):
                $esMiCuenta  = ($u['id'] === $idAdminActual);
                $esPendiente = ($u['estado'] === 'PENDIENTE');
                $badgeEstado = match ($u['estado']) {
                    'ACTIVO'    => 'bg-success',
                    'PENDIENTE' => 'bg-warning text-dark',
                    default     => 'bg-secondary',
                };
            ?>
                <tr class="<?= $esPendiente ? 'table-warning' : '' ?>">
                    <td>
                        <div class="fw-semibold">
                            <?= Validador::h((string) $u['nombre']) ?>
                            <?php if ($esMiCuenta): ?>
                                <span class="badge bg-primary ms-1">Vos</span>
                            <?php endif; ?>
                        </div>
                        <div class="text-muted small"><?= Validador::h((string) $u['email']) ?></div>
                    </td>

                    <td>
                        <span class="badge <?= $badgeEstado ?>">
                            <?= Validador::h((string) $u['estado']) ?>
                        </span>
                    </td>

                    <td class="small text-muted">
                        <?php if ($u['verificado_por_nombre']): ?>
                            Aprobado por <?= Validador::h((string) $u['verificado_por_nombre']) ?>
                        <?php elseif ($u['rol'] === 'ADMIN' && $u['estado'] === 'ACTIVO'): ?>
                            <span class="badge bg-info text-dark">1° Usuario (Admin inicial)</span>
                        <?php else: ?>
                            <span class="text-warning-emphasis fw-semibold">Esperando aprobación</span>
                        <?php endif; ?>
                    </td>

                    <td>
                        <!-- Formulario para Aprobar / Cambiar Rol (si se registró mal de área) / Suspender -->
                        <form method="POST" action="index.php?r=usuarios_estado" class="d-flex flex-wrap gap-2 align-items-center">
                            <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                            <input type="hidden" name="id" value="<?= Validador::h((string) $u['id']) ?>">

                            <select name="rol" class="form-select form-select-sm" style="width: auto;"
                                    <?= $esMiCuenta ? 'disabled' : '' ?>>
                                <?php foreach (Usuario::ROLES_VALIDOS as $r): ?>
                                    <option value="<?= $r ?>" <?= $u['rol'] === $r ? 'selected' : '' ?>>
                                        <?= $r ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                            <select name="estado" class="form-select form-select-sm" style="width: auto;"
                                    <?= $esMiCuenta ? 'disabled' : '' ?>>
                                <option value="PENDIENTE" <?= $u['estado'] === 'PENDIENTE' ? 'selected' : '' ?>>
                                    PENDIENTE (Sin acceso)
                                </option>
                                <option value="ACTIVO" <?= ($u['estado'] === 'ACTIVO' || $esPendiente) ? 'selected' : '' ?>>
                                    ACTIVO (Habilitado)
                                </option>
                                <option value="INACTIVO" <?= $u['estado'] === 'INACTIVO' ? 'selected' : '' ?>>
                                    INACTIVO (Suspendido)
                                </option>
                            </select>

                            <?php if (!$esMiCuenta): ?>
                                <button type="submit"
                                        class="btn btn-sm <?= $esPendiente ? 'btn-success' : 'btn-outline-primary' ?>">
                                    <?= $esPendiente ? 'Aprobar / Guardar' : 'Actualizar Permisos' ?>
                                </button>
                            <?php endif; ?>
                        </form>
                    </td>

                    <td class="text-end">
                        <?php if (!$esMiCuenta): ?>
                            <form method="POST" action="index.php?r=usuarios_eliminar" class="d-inline"
                                  onsubmit="return confirm('¿Seguro que querés eliminar/rechazar a este usuario?');">
                                <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">
                                <input type="hidden" name="id" value="<?= Validador::h((string) $u['id']) ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <?= $esPendiente ? 'Rechazar' : 'Eliminar' ?>
                                </button>
                            </form>
                        <?php else: ?>
                            <span class="text-muted small">Cuenta en uso</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../layout/footer.php'; ?>
