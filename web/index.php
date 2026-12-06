<?php
declare(strict_types=1);

/**
 * Punto de entrada principal (Front Controller MVC).
 * Carga clases, configuración .env, sesión y delega la ruta a Router.
 */
spl_autoload_register(function (string $clase): void {
    $mapa = [
        'App\\Modelo\\'      => __DIR__ . '/modelo/',
        'App\\Controlador\\' => __DIR__ . '/controlador/',
    ];

    foreach ($mapa as $prefijo => $directorioBase) {
        if (str_starts_with($clase, $prefijo)) {
            $relativa = substr($clase, strlen($prefijo));
            $archivo  = $directorioBase . str_replace('\\', '/', $relativa) . '.php';
            if (is_file($archivo)) {
                require_once $archivo;
            }
            return;
        }
    }
});

use App\Controlador\Router;
use App\Controlador\Session;
use App\Controlador\Validador;
use App\Modelo\Env;

Env::cargar(__DIR__ . '/.env');
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/Argentina/Mendoza'));
Session::iniciar();

$ruta = isset($_GET['r']) ? (string) $_GET['r'] : 'dashboard';

try {
    $router = new Router();
    $router->ejecutar($ruta);
} catch (Throwable $e) {
    http_response_code(500);
    $titulo = 'Error de Configuración / Conexión';
    require __DIR__ . '/vista/layout/header.php';
    echo '<div class="alert alert-danger"><strong>Error:</strong> '
        . Validador::h($e->getMessage()) . '</div>';
    require __DIR__ . '/vista/layout/footer.php';
}
