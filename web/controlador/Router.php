<?php
declare(strict_types=1);

namespace App\Controlador;

/**
 * Enrutador MVC de la aplicación web.
 * Recibe la ruta (?r=...) y llama al controlador correspondiente.
 */
final class Router
{
    public function ejecutar(string $ruta): void
    {
        switch ($ruta) {
            // Autenticación y registro
            case 'login':
                (new AuthController())->mostrarLogin();
                break;
            case 'login_post':
                (new AuthController())->procesarLogin();
                break;
            case 'registro':
            case 'setup':
                (new AuthController())->mostrarRegistro();
                break;
            case 'registro_post':
            case 'setup_post':
                (new AuthController())->procesarRegistro();
                break;
            case 'logout':
                (new AuthController())->logout();
                break;

            // Administración de usuarios (solo ADMIN)
            case 'usuarios':
                (new AuthController())->listarUsuarios();
                break;
            case 'usuarios_estado':
                (new AuthController())->cambiarEstadoUsuario();
                break;
            case 'usuarios_eliminar':
                (new AuthController())->eliminarUsuario();
                break;

            // Animales
            case 'animales':
                (new AnimalController())->index();
                break;
            case 'animales_crear':
                (new AnimalController())->crear();
                break;
            case 'animales_actualizar':
                (new AnimalController())->actualizar();
                break;
            case 'animales_muerte':
                (new AnimalController())->darBajaPorMuerte();
                break;
            case 'animales_eliminar':
                (new AnimalController())->eliminar();
                break;

            // Vacunaciones / Sanidad
            case 'vacunaciones':
                (new VacunacionController())->index();
                break;
            case 'vacunaciones_crear':
                (new VacunacionController())->crear();
                break;
            case 'vacunaciones_actualizar':
                (new VacunacionController())->actualizar();
                break;
            case 'vacunaciones_eliminar':
                (new VacunacionController())->eliminar();
                break;

            // Ventas e historial
            case 'ventas':
                (new VentaController())->index();
                break;
            case 'ventas_crear':
                (new VentaController())->crear();
                break;
            case 'ventas_historial':
                (new VentaController())->historial();
                break;
            case 'ventas_anular':
                (new VentaController())->anular();
                break;

            // Precios base y cotizaciones de mercado
            case 'precios':
                (new PrecioController())->index();
                break;
            case 'precios_guardar':
                (new PrecioController())->guardar();
                break;

            // API REST JSON para la app de escritorio Java
            case 'api_ping':
                (new ApiSyncController())->ping();
                break;
            case 'api_login':
                (new ApiSyncController())->login();
                break;
            case 'api_sync_push':
                (new ApiSyncController())->push();
                break;
            case 'api_sync_pull':
                (new ApiSyncController())->pull();
                break;

            // Panel principal
            case 'dashboard':
            default:
                (new DashboardController())->index();
                break;
        }
    }
}
