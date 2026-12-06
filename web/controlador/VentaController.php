<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Controlador\DolarApiClient;
use App\Controlador\Session;
use App\Controlador\Uuid;
use App\Controlador\Validador;
use App\Modelo\Animal;
use App\Modelo\AnimalDao;
use App\Modelo\Usuario;
use App\Modelo\VentaDao;
use Throwable;

/**
 * Controlador de ventas por lote, validaciones por especie/sanidad e historial.
 */
final class VentaController
{
    private VentaDao  $ventaDao;
    private AnimalDao $animalDao;

    /**
     * Inicializa los DAOs de ventas y animales para operar lotes, historial y precios de referencia.
     */
    public function __construct(?VentaDao $ventaDao = null, ?AnimalDao $animalDao = null)
    {
        $this->ventaDao  = $ventaDao ?? new VentaDao();
        $this->animalDao = $animalDao ?? new AnimalDao();
    }

    /**
     * Muestra la pantalla principal de ventas con cotización vigente en ARS/USD,
     * tabla de selección de animales y un componente colapsable con únicamente la última venta.
     */
    public function index(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO]);

        $preseleccionados = [];
        if (isset($_GET['pre']) && is_array($_GET['pre'])) {
            foreach ($_GET['pre'] as $idPre) {
                $idPre = (string) $idPre;
                if (Uuid::esValido($idPre)) {
                    $preseleccionados[$idPre] = true;
                }
            }
        } elseif (isset($_GET['animal_id']) && Uuid::esValido((string) $_GET['animal_id'])) {
            $preseleccionados[(string) $_GET['animal_id']] = true;
        }

        $animalesDisponibles = $this->animalDao->buscarConFiltros('', '', 'DISPONIBLE', 'TODOS');
        $cotizacionActual    = DolarApiClient::obtenerCotizacionOficial();
        $mercado             = DolarApiClient::obtenerCotizacionesMercado($cotizacionActual);
        $ultimaVenta         = $this->ventaDao->obtenerUltimaVenta();

        $titulo = 'Ventas de Animales y Cotizaciones';
        require __DIR__ . '/../vista/ventas/index.php';
    }

    /**
     * Procesa el formulario POST de una Venta validando campos obligatorios,
     * bloqueo por sanidad y autocálculo / reglas por especie.
     */
    public function crear(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=ventas');
            exit;
        }

        $fechaVenta    = trim((string) ($_POST['fecha_venta'] ?? ''));
        $comprador     = trim((string) ($_POST['comprador'] ?? ''));
        $compradorDoc  = trim((string) ($_POST['comprador_doc'] ?? ''));
        $observaciones = trim((string) ($_POST['observaciones'] ?? ''));
        $cotizacionRaw = trim((string) ($_POST['cotizacion_usd'] ?? ''));

        $seleccionados = $_POST['animales'] ?? [];
        $precios       = $_POST['precios'] ?? [];
        $pesos         = $_POST['pesos'] ?? [];

        $errores = [];
        if ($fechaVenta === '') {
            $errores[] = "Debe completar el campo obligatorio: 'Fecha de Venta'.";
        } elseif (!Validador::fechaIso($fechaVenta) || $fechaVenta > date('Y-m-d')) {
            $errores[] = "El campo 'Fecha de Venta' debe ser válido (AAAA-MM-DD) y no puede ser una fecha futura.";
        }

        if ($comprador === '') {
            $errores[] = "Debe completar el campo obligatorio: 'Comprador'.";
        } elseif (!Validador::nombre($comprador)) {
            $errores[] = "El campo 'Comprador' debe tener entre 3 y 80 letras o caracteres válidos.";
        }

        if ($compradorDoc !== '' && !Validador::documentoComprador($compradorDoc)) {
            $errores[] = "El campo 'DNI / CUIT' tiene un formato inválido (ingresá 7-8 dígitos o CUIT de 11 dígitos).";
        }

        if (!is_array($seleccionados) || empty($seleccionados)) {
            $errores[] = "Debe seleccionar al menos un animal en la columna 'Vender' para concretar la venta.";
        }

        $cotizacionUsd = null;
        if ($cotizacionRaw !== '' && is_numeric(str_replace(',', '.', $cotizacionRaw))) {
            $val = (float) str_replace(',', '.', $cotizacionRaw);
            if ($val > 0) {
                $cotizacionUsd = round($val, 4);
            }
        }
        if ($cotizacionUsd === null) {
            $cotizacionUsd = DolarApiClient::obtenerCotizacionOficial();
        }
        $mercado = DolarApiClient::obtenerCotizacionesMercado($cotizacionUsd);

        // Indexar animales disponibles con su estado sanitario para validar en una sola consulta
        $disponibles = $this->animalDao->buscarConFiltros('', '', 'DISPONIBLE', 'TODOS');
        $mapaAnimales = [];
        foreach ($disponibles as $row) {
            $mapaAnimales[(string) $row['id']] = $row;
        }

        $items = [];
        if (is_array($seleccionados)) {
            foreach ($seleccionados as $animalId) {
                $animalId = (string) $animalId;
                if (!Uuid::esValido($animalId) || !isset($mapaAnimales[$animalId])) {
                    $errores[] = 'Uno de los animales seleccionados ya no se encuentra disponible.';
                    continue;
                }

                $animal   = $mapaAnimales[$animalId];
                $caravana = (string) $animal['caravana'];
                $especie  = (string) $animal['especie_nombre'];

                // Regla estricta: Bloqueo por Sanidad
                if (!(bool) $animal['tiene_vacuna_vigente']) {
                    $errores[] = "Bloqueo por Sanidad: No se puede vender el animal caravana {$caravana} ({$especie}) porque no tiene su esquema de vacunación al día.";
                    continue;
                }

                $fechaEval = Validador::fechaIso($fechaVenta) ? $fechaVenta : date('Y-m-d');
                $edadMeses = Animal::calcularEdadMeses((string) $animal['fecha_nacimiento'], $fechaEval);
                $esEquino  = DolarApiClient::esEquino($especie);
                $esChivito = DolarApiClient::esChivito($especie, $edadMeses);

                $precioRaw = str_replace(',', '.', trim((string) ($precios[$animalId] ?? '')));
                $pesoRaw   = str_replace(',', '.', trim((string) ($pesos[$animalId] ?? '')));

                if ($esEquino) {
                    // Equinos: ocultan peso y requieren ingreso manual del precio por unidad
                    $pesoNum = null;
                    if ($precioRaw === '') {
                        $errores[] = "Debe completar manualmente el campo 'Precio Individual (ARS)' para el Equino con caravana {$caravana}.";
                        continue;
                    }
                    if (!is_numeric($precioRaw) || (float) $precioRaw <= 0) {
                        $errores[] = "El campo 'Precio Individual (ARS)' del Equino caravana {$caravana} debe ser un monto mayor a $0.";
                        continue;
                    }
                    $precioFinal = round((float) $precioRaw, 2);
                } else {
                    // Bovinos y Caprinos: requieren peso válido en kg
                    if ($pesoRaw === '') {
                        $errores[] = "Debe completar el campo 'Peso Venta (kg)' para el {$especie} con caravana {$caravana}.";
                        continue;
                    }
                    if (!is_numeric($pesoRaw) || (float) $pesoRaw <= 0 || (float) $pesoRaw > 2500) {
                        $errores[] = "El campo 'Peso Venta (kg)' de la caravana {$caravana} debe ser un número mayor a 0 y hasta 2500 kg.";
                        continue;
                    }
                    $pesoNum = round((float) $pesoRaw, 2);

                    if ($esChivito) {
                        // Excepción Caprinos: chivitos (< 1 año) tienen precio fijo de $70.000 ARS por unidad sin importar peso
                        $precioFinal = round((float) $mercado['precio_base_chivito_ars'], 2);
                    } else {
                        // Bovinos y Caprinos adultos: autocálculo estricto Peso × Precio configurado por Kg
                        $cot = DolarApiClient::cotizarAnimal($especie, $edadMeses, $pesoNum, $mercado);
                        $precioFinal = (float) ($cot['precio_sugerido_ars'] ?? 0);
                        if ($precioFinal <= 0) {
                            $errores[] = "No se pudo autocalcular el precio para {$especie} caravana {$caravana}. Verificá los precios base configurados.";
                            continue;
                        }
                    }
                }

                $items[] = [
                    'animal_id'           => $animalId,
                    'precio_unitario_ars' => round($precioFinal, 2),
                    'peso_kg_venta'       => $pesoNum,
                ];
            }
        }

        if (!empty($errores)) {
            Session::setFlash('danger', implode(' ', $errores));
            header('Location: index.php?r=ventas');
            exit;
        }

        try {
            $this->ventaDao->registrarVentaPorLote(
                Session::usuario()['id'],
                $fechaVenta,
                $comprador,
                $compradorDoc !== '' ? $compradorDoc : null,
                $cotizacionUsd,
                $observaciones !== '' ? $observaciones : null,
                $items
            );

            $cant         = count($items);
            $fechaMostrar = date('d-m-Y', strtotime($fechaVenta));
            Session::setFlash(
                'success',
                "¡Venta registrada el día {$fechaMostrar} ({$cant} animal/es)! " .
                "Podés revisar el detalle en la sección colapsable 'Última Venta' o en el Historial Completo."
            );
            header('Location: index.php?r=ventas');
            exit;
        } catch (Throwable $e) {
            Session::setFlash('danger', 'No se pudo registrar la venta (se deshizo la transacción): ' . $e->getMessage());
            header('Location: index.php?r=ventas');
            exit;
        }
    }

    /**
     * Ruta independiente (?r=ventas_historial) dedicada exclusivamente
     * a consultar el historial histórico completo de ventas y sus estados (COMPLETADA / ANULADA).
     */
    public function historial(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO]);

        $q      = trim((string) ($_GET['q'] ?? ''));
        $estado = strtoupper(trim((string) ($_GET['estado'] ?? 'TODOS')));
        $fecha  = trim((string) ($_GET['fecha'] ?? ''));

        if (!in_array($estado, ['TODOS', 'COMPLETADA', 'ANULADA'], true)) {
            $estado = 'TODOS';
        }
        if ($fecha !== '' && !Validador::fechaIso($fecha)) {
            $fecha = '';
        }

        $ventas = $this->ventaDao->listarHistorialCompleto($q, $estado, $fecha);

        $totalCompletadas = 0;
        $totalAnuladas    = 0;
        $montoTotalArs    = 0.0;
        $montoTotalUsd    = 0.0;
        foreach ($ventas as $v) {
            if ($v['estado_venta'] === 'ANULADA') {
                $totalAnuladas++;
            } else {
                $totalCompletadas++;
                $montoTotalArs += (float) $v['total_ars'];
                $montoTotalUsd += (float) ($v['total_usd'] ?? 0);
            }
        }

        $titulo = 'Historial Completo de Ventas';
        require __DIR__ . '/../vista/ventas/historial.php';
    }

    /**
     * Anula una venta (Soft Delete): cambia su estado a ANULADA y revierte
     * el estado de los animales vendidos a DISPONIBLE.
     */
    public function anular(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO]);

        $volver = trim((string) ($_POST['volver'] ?? 'ventas_historial'));
        if (!in_array($volver, ['ventas', 'ventas_historial'], true)) {
            $volver = 'ventas_historial';
        }

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=' . $volver);
            exit;
        }

        $ventaId = trim((string) ($_POST['id'] ?? ''));
        if (!Uuid::esValido($ventaId)) {
            Session::setFlash('danger', 'Identificador de venta inválido.');
            header('Location: index.php?r=' . $volver);
            exit;
        }

        try {
            $res = $this->ventaDao->anularVenta($ventaId);
            Session::setFlash(
                'warning',
                "Venta al comprador '{$res['comprador']}' marcada como ANULADA (Soft Delete). " .
                "El historial permanece guardado y {$res['animales_revertidos']} animal(es) volvieron al estado DISPONIBLE."
            );
        } catch (Throwable $e) {
            Session::setFlash('danger', 'No se pudo anular la venta: ' . $e->getMessage());
        }

        header('Location: index.php?r=' . $volver);
        exit;
    }
}
