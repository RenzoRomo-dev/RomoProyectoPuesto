<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Modelo\Database;
use App\Controlador\Session;
use App\Modelo\AnimalDao;

/**
 * Controlador del panel principal: consulta stock por especie y resumen sanitario.
 */
final class DashboardController
{
    private AnimalDao $animalDao;

    /**
     * Prepara el controlador principal inyectando AnimalDao conectado a Supabase.
     */
    public function __construct(?AnimalDao $animalDao = null)
    {
        $this->animalDao = $animalDao ?? new AnimalDao(Database::getConexion());
    }

    /**
     * Verifica que exista sesión activa, consulta el stock por especie y el resumen sanitario,
     * y renderiza la vista principal del tablero.
     */
    public function index(): void
    {
        Session::exigirLogin();

        $stock   = $this->animalDao->listarStockPorEspecie();
        $resumen = $this->animalDao->obtenerResumenSanitario();
        $titulo  = 'Panel Principal';

        require __DIR__ . '/../vista/dashboard/index.php';
    }
}
