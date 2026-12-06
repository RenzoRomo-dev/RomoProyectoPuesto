<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Modelo\ConfiguracionPreciosDao;
use App\Modelo\Usuario;
use Throwable;

/**
 * Controlador del panel de precios base editables y comparativa contra la API externa.
 */
final class PrecioController
{
    private ConfiguracionPreciosDao $preciosDao;

    public function __construct(?ConfiguracionPreciosDao $preciosDao = null)
    {
        $this->preciosDao = $preciosDao ?? new ConfiguracionPreciosDao();
    }

    /**
     * Muestra el Panel de Configuración de Precios Base y comparativa de mercado.
     */
    public function index(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO]);

        $forzarRefresco    = isset($_GET['refrescar']) && $_GET['refrescar'] === '1';
        $preciosBase       = $this->preciosDao->obtenerPreciosBase();
        $referenciaMercado = DolarApiClient::obtenerReferenciaMercadoExterna(null, $forzarRefresco);
        $esAdmin           = ((Session::usuario()['rol'] ?? '') === Usuario::ROL_ADMIN);

        $titulo = 'Configuración de Precios Base y Cotizaciones';
        require __DIR__ . '/../vista/precios/index.php';
    }

    /**
     * Guarda los Precios Base configurados por el Administrador.
     */
    public function guardar(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=precios');
            exit;
        }

        $bovinoRaw  = str_replace(',', '.', trim((string) ($_POST['precio_kg_bovino_ars'] ?? '')));
        $caprinoRaw = str_replace(',', '.', trim((string) ($_POST['precio_kg_caprino_ars'] ?? '')));
        $chivitoRaw = str_replace(',', '.', trim((string) ($_POST['precio_fijo_chivito_ars'] ?? '')));

        $errores = [];
        if ($bovinoRaw === '' || !is_numeric($bovinoRaw) || (float) $bovinoRaw <= 0) {
            $errores[] = "El campo 'Precio Base Kg Bovino (ARS)' debe ser un número mayor a $0.";
        }
        if ($caprinoRaw === '' || !is_numeric($caprinoRaw) || (float) $caprinoRaw <= 0) {
            $errores[] = "El campo 'Precio Base Kg Caprino (ARS)' debe ser un número mayor a $0.";
        }
        if ($chivitoRaw === '' || !is_numeric($chivitoRaw) || (float) $chivitoRaw <= 0) {
            $errores[] = "El campo 'Precio Fijo Chivito < 1 año (ARS)' debe ser un número mayor a $0.";
        }

        if (!empty($errores)) {
            Session::setFlash('danger', implode(' ', $errores));
            header('Location: index.php?r=precios');
            exit;
        }

        try {
            $this->preciosDao->guardarPreciosBase(
                (float) $bovinoRaw,
                (float) $caprinoRaw,
                (float) $chivitoRaw,
                (string) Session::usuario()['id']
            );
            Session::setFlash(
                'success',
                'Precios base actualizados correctamente. El módulo de ventas ya utiliza estos valores para los autocálculos.'
            );
        } catch (Throwable $e) {
            Session::setFlash('danger', 'No se pudieron guardar los precios base: ' . $e->getMessage());
        }

        header('Location: index.php?r=precios');
        exit;
    }
}
