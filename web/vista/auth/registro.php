<?php
declare(strict_types=1);

use App\Controlador\Session;

// Carga el layout base y adapta el encabezado e instrucciones según si es el primer Administrador o un solicitante común.
require __DIR__ . '/../layout/header.php';
?>
<div class="row justify-content-center mt-3">
    <div class="col-12 col-md-8 col-lg-6">
        <div class="card shadow-sm <?= $esPrimerUsuario ? 'border-primary' : '' ?>">
            <div class="card-header <?= $esPrimerUsuario ? 'bg-primary' : 'bg-dark' ?> text-white">
                <h5 class="mb-0">
                    <?= $esPrimerUsuario
                        ? 'Configuración Inicial — Primer Usuario (Administrador)'
                        : 'Solicitud de Registro en el Sistema del Puesto' ?>
                </h5>
            </div>
            <div class="card-body p-4">
                <?php if ($esPrimerUsuario): ?>
                    <div class="alert alert-info small">
                        <strong>Sistema sin usuarios registrados:</strong> Por ser la primera persona en
                        registrarse, recibirás automáticamente el rol de <strong>ADMINISTRADOR</strong> y
                        quedarás <strong>ACTIVO</strong> de inmediato.
                    </div>
                <?php else: ?>
                    <div class="alert alert-warning small">
                        <strong>Privacidad y Verificación:</strong> Elegí tu propia contraseña privada
                        (el Administrador nunca la verá, se guarda encriptada con Bcrypt + Salt).
                        Tu cuenta quedará en estado <strong>PENDIENTE</strong> hasta que el Administrador
                        verifique tu solicitud y habilite tu acceso.
                    </div>
                <?php endif; ?>

                <!-- Formulario de auto-registro con selector de área (oculto para el primer usuario) y doble campo de contraseña -->
                <form method="POST" action="index.php?r=registro_post">
                    <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">

                    <div class="mb-3">
                        <label for="nombre" class="form-label">Nombre y Apellido</label>
                        <input type="text" class="form-control" id="nombre" name="nombre"
                               required minlength="3" maxlength="80" placeholder="Ej: Juan Pérez">
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label">Correo electrónico</label>
                        <input type="email" class="form-control" id="email" name="email"
                               required maxlength="120" placeholder="juan@puesto.com">
                    </div>

                    <?php if (!$esPrimerUsuario): ?>
                        <div class="mb-3">
                            <label for="rol_solicitado" class="form-label">Área / Rol solicitado en el Puesto</label>
                            <select class="form-select" id="rol_solicitado" name="rol_solicitado" required>
                                <option value="PUESTERO">PUESTERO (Gestión de Animales y Ventas por Lote)</option>
                                <option value="VETERINARIO">VETERINARIO (Controles Sanitarios y Vacunaciones)</option>
                            </select>
                            <div class="form-text">
                                Si te equivocás de área al registrarte, el Administrador puede corregirla al aprobarte.
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="password" class="form-label">Tu contraseña privada</label>
                            <input type="password" class="form-control" id="password" name="password"
                                   required minlength="8" placeholder="Mín. 8 chars (letras y números)">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="password2" class="form-label">Repetir contraseña</label>
                            <input type="password" class="form-control" id="password2" name="password2"
                                   required minlength="8">
                        </div>
                    </div>

                    <button type="submit" class="btn <?= $esPrimerUsuario ? 'btn-primary' : 'btn-dark' ?> w-100">
                        <?= $esPrimerUsuario
                            ? 'Registrarme como Primer Administrador'
                            : 'Enviar Solicitud de Registro' ?>
                    </button>
                </form>

                <?php if (!$esPrimerUsuario): ?>
                    <hr class="my-3">
                    <div class="text-center small">
                        ¿Ya tenés cuenta aprobada?
                        <a href="index.php?r=login" class="fw-semibold text-decoration-none">Iniciar sesión</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
