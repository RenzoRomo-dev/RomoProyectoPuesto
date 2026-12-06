<?php
declare(strict_types=1);

use App\Controlador\Session;

// Carga el layout base y presenta la tarjeta centrada de inicio de sesión con protección CSRF.
require __DIR__ . '/../layout/header.php';
?>
<div class="row justify-content-center mt-4">
    <div class="col-12 col-sm-10 col-md-6 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header bg-dark text-white">
                <h5 class="mb-0">Acceso al Sistema del Puesto</h5>
            </div>
            <div class="card-body p-4">
                <!-- Formulario POST de autenticación contra el controlador web de sesiones -->
                <form method="POST" action="index.php?r=login_post" novalidate>
                    <input type="hidden" name="csrf_token" value="<?= Session::csrfToken() ?>">

                    <div class="mb-3">
                        <label for="email" class="form-label">Correo electrónico</label>
                        <input type="email" class="form-control" id="email" name="email"
                               required autocomplete="username" placeholder="usuario@puesto.com">
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label">Contraseña</label>
                        <input type="password" class="form-control" id="password" name="password"
                               required autocomplete="current-password">
                    </div>

                    <button type="submit" class="btn btn-dark w-100">Ingresar</button>
                </form>

                <hr class="my-3">
                <div class="text-center small">
                    ¿Sos nuevo en el Puesto?
                    <a href="index.php?r=registro" class="fw-semibold text-decoration-none">
                        Registrate y solicitá aprobación al Administrador
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
<?php require __DIR__ . '/../layout/footer.php'; ?>
