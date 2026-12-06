<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Modelo\ConfiguracionPreciosDao;
use App\Modelo\Env;

/**
 * Cliente para consultar cotizaciones gratuitas de dólar (DolarAPI) y
 * precios internacionales de carne en USD (USDA AMS Datamart), más los
 * precios base editables del Puesto.
 */
final class DolarApiClient
{
    // Valores de respaldo en USD por kg vivo si no hay conexión a internet
    private const USD_POR_KG_VACA              = 2.20;
    private const USD_POR_KG_CABRA_ADULTA      = 2.85;
    private const USD_POR_CHIVITO_UNIDAD       = 50.00;
    private const PRECIO_BASE_CHIVITO_ARS      = 70000.0;

    // Conversión de reportes USDA (USD cada 100 libras) a kg vivo aproximado
    private const KG_POR_100_LB                = 45.3592;
    private const RINDE_BOVINO_VIVO            = 0.55;
    private const RINDE_CAPRINO_VIVO           = 0.45;
    private const PESO_REF_CHIVITO_KG          = 10.0;

    private const CACHE_TTL_SEGUNDOS           = 900;  // 15 minutos
    private const CACHE_RETRY_OFFLINE_SEGUNDOS = 120;  // 2 minutos entre reintentos offline

    private function __construct() {}

    private static function rutaCache(): string
    {
        return dirname(__DIR__) . '/.runtime/dolar_cache.json';
    }

    public static function limpiarCache(): void
    {
        $ruta = self::rutaCache();
        if (is_file($ruta)) {
            @unlink($ruta);
        }
    }

    /**
     * Consulta una URL que devuelve JSON usando un timeout corto.
     */
    private static function consultarJsonExterno(string $url): ?array
    {
        $ctx = stream_context_create([
            'http' => [
                'method'  => 'GET',
                'timeout' => 3.0,
                'header'  => "Accept: application/json\r\nUser-Agent: ProyectoPuesto/1.0\r\n",
            ],
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            return null;
        }

        $json = json_decode($raw, true);
        return is_array($json) ? $json : null;
    }

    /**
     * Convierte un precio USDA (USD por 100 lb de res) a USD por kg vivo estimado.
     */
    private static function convertirCwtResAKgVivo(float $usdPorCwt, float $factorRinde): float
    {
        $usdPorKgRes = $usdPorCwt / self::KG_POR_100_LB;
        return round($usdPorKgRes * $factorRinde, 2);
    }

    /**
     * Lee el caché local (.runtime/dolar_cache.json) y actualiza desde DolarAPI y USDA AMS.
     */
    private static function obtenerCotizacionesConCache(bool $forzarRefresco = false): array
    {
        $ruta  = self::rutaCache();
        $cache = [];
        if (is_file($ruta) && is_readable($ruta)) {
            $leido = json_decode((string) file_get_contents($ruta), true);
            if (is_array($leido)) {
                $cache = $leido;
            }
        }

        $ahora        = time();
        $updatedTs    = isset($cache['updated_ts']) ? (int) $cache['updated_ts'] : 0;
        $lastFailTs   = isset($cache['last_fail_ts']) ? (int) $cache['last_fail_ts'] : 0;
        $cacheOnline  = isset($cache['api_online']) ? (bool) $cache['api_online'] : false;
        $oficialPrev  = (isset($cache['oficial_venta']) && is_numeric($cache['oficial_venta']))
            ? (float) $cache['oficial_venta']
            : null;
        $compraPrev   = (isset($cache['oficial_compra']) && is_numeric($cache['oficial_compra']))
            ? round((float) $cache['oficial_compra'], 2)
            : null;
        $mayPrev      = (isset($cache['mayorista_venta']) && is_numeric($cache['mayorista_venta']))
            ? round((float) $cache['mayorista_venta'], 2)
            : null;
        $fechaApiPrev = isset($cache['fecha_api']) ? (string) $cache['fecha_api'] : null;

        $vacaUsdPrev  = (isset($cache['carne_vaca_usd']) && is_numeric($cache['carne_vaca_usd']))
            ? (float) $cache['carne_vaca_usd']
            : null;
        $cabraUsdPrev = (isset($cache['carne_cabra_usd']) && is_numeric($cache['carne_cabra_usd']))
            ? (float) $cache['carne_cabra_usd']
            : null;
        $carneOnlineP = isset($cache['carne_api_online']) ? (bool) $cache['carne_api_online'] : false;
        $carneFuenteP = isset($cache['carne_fuente']) ? (string) $cache['carne_fuente'] : 'Referencia local USD';
        $carneFechaP  = isset($cache['carne_fecha']) ? (string) $cache['carne_fecha'] : null;

        if (!$forzarRefresco) {
            if ($cacheOnline && $oficialPrev !== null && $oficialPrev > 0 && ($ahora - $updatedTs) < self::CACHE_TTL_SEGUNDOS) {
                return [
                    'api_online'       => true,
                    'oficial_venta'    => round($oficialPrev, 4),
                    'oficial_compra'   => $compraPrev,
                    'mayorista_venta'  => $mayPrev,
                    'fecha_api'        => $fechaApiPrev,
                    'carne_api_online' => $carneOnlineP,
                    'carne_fuente'     => $carneFuenteP,
                    'carne_fecha'      => $carneFechaP,
                    'carne_vaca_usd'   => $vacaUsdPrev,
                    'carne_cabra_usd'  => $cabraUsdPrev,
                    'updated_ts'       => $updatedTs,
                    'last_fail_ts'     => $lastFailTs,
                ];
            }

            if ($lastFailTs > 0 && ($ahora - $lastFailTs) < self::CACHE_RETRY_OFFLINE_SEGUNDOS) {
                return [
                    'api_online'       => false,
                    'oficial_venta'    => $oficialPrev !== null ? round($oficialPrev, 4) : null,
                    'oficial_compra'   => $compraPrev,
                    'mayorista_venta'  => $mayPrev,
                    'fecha_api'        => $fechaApiPrev,
                    'carne_api_online' => false,
                    'carne_fuente'     => $carneFuenteP,
                    'carne_fecha'      => $carneFechaP,
                    'carne_vaca_usd'   => $vacaUsdPrev,
                    'carne_cabra_usd'  => $cabraUsdPrev,
                    'updated_ts'       => $updatedTs,
                    'last_fail_ts'     => $lastFailTs,
                ];
            }
        }

        // 1) DolarAPI (Oficial y Mayorista)
        $urlOficial    = Env::get('DOLAR_API_URL', 'https://dolarapi.com/v1/dolares/oficial');
        $urlMayorista  = Env::get('DOLAR_MAYORISTA_API_URL', 'https://dolarapi.com/v1/dolares/mayorista');
        $jsonOficial   = self::consultarJsonExterno($urlOficial);
        $jsonMayorista = self::consultarJsonExterno($urlMayorista);

        $okOficial = $jsonOficial !== null
            && isset($jsonOficial['venta'])
            && is_numeric($jsonOficial['venta'])
            && (float) $jsonOficial['venta'] > 0;

        // 2) USDA AMS Datamart (API pública sin clave: reporte 2453 bovino y 2649 ovino/caprino)
        $urlUsdaVaca  = Env::get('USDA_BEEF_API_URL', 'https://mpr.datamart.ams.usda.gov/services/v1.1/reports/2453/Current%20Cutout%20Values?lastReports=1');
        $urlUsdaCabra = Env::get('USDA_LAMB_API_URL', 'https://mpr.datamart.ams.usda.gov/services/v1.1/reports/2649/NET%20CARCASS%20VALUE?lastReports=1');
        $jsonVaca     = self::consultarJsonExterno($urlUsdaVaca);
        $jsonCabra    = self::consultarJsonExterno($urlUsdaCabra);

        $vacaUsdVivo  = null;
        $cabraUsdVivo = null;
        $carneFecha   = $carneFechaP;

        if ($jsonVaca !== null && !empty($jsonVaca['results'][0])) {
            $filaVaca = $jsonVaca['results'][0];
            $rawVaca  = $filaVaca['select_600_900_current'] ?? ($filaVaca['choice_600_900_current'] ?? null);
            if ($rawVaca !== null && is_numeric($rawVaca) && (float) $rawVaca > 0) {
                $vacaUsdVivo = self::convertirCwtResAKgVivo((float) $rawVaca, self::RINDE_BOVINO_VIVO);
                if (!empty($filaVaca['report_date'])) {
                    $carneFecha = (string) $filaVaca['report_date'];
                }
            }
        }

        if ($jsonCabra !== null && !empty($jsonCabra['results'][0])) {
            $filaCabra = $jsonCabra['results'][0];
            $rawCabra  = $filaCabra['net_carcass_price'] ?? null;
            if ($rawCabra !== null && is_numeric($rawCabra) && (float) $rawCabra > 0) {
                $cabraUsdVivo = self::convertirCwtResAKgVivo((float) $rawCabra, self::RINDE_CAPRINO_VIVO);
                if ($carneFecha === null && !empty($filaCabra['report_date'])) {
                    $carneFecha = (string) $filaCabra['report_date'];
                }
            }
        }

        $okCarne = ($vacaUsdVivo !== null || $cabraUsdVivo !== null);

        if ($okOficial) {
            $datos = [
                'api_online'       => true,
                'oficial_venta'    => round((float) $jsonOficial['venta'], 4),
                'oficial_compra'   => (isset($jsonOficial['compra']) && is_numeric($jsonOficial['compra'])) ? round((float) $jsonOficial['compra'], 2) : null,
                'mayorista_venta'  => ($jsonMayorista !== null && isset($jsonMayorista['venta']) && is_numeric($jsonMayorista['venta'])) ? round((float) $jsonMayorista['venta'], 2) : null,
                'fecha_api'        => isset($jsonOficial['fechaActualizacion']) ? (string) $jsonOficial['fechaActualizacion'] : null,
                'carne_api_online' => $okCarne,
                'carne_fuente'     => $okCarne ? 'USDA AMS (EE.UU.)' : 'Referencia local USD',
                'carne_fecha'      => $carneFecha,
                'carne_vaca_usd'   => $vacaUsdVivo !== null ? $vacaUsdVivo : ($vacaUsdPrev !== null ? $vacaUsdPrev : self::USD_POR_KG_VACA),
                'carne_cabra_usd'  => $cabraUsdVivo !== null ? $cabraUsdVivo : ($cabraUsdPrev !== null ? $cabraUsdPrev : self::USD_POR_KG_CABRA_ADULTA),
                'updated_ts'       => $ahora,
                'last_fail_ts'     => 0,
            ];
        } else {
            $datos = [
                'api_online'       => false,
                'oficial_venta'    => $oficialPrev !== null ? round($oficialPrev, 4) : null,
                'oficial_compra'   => $compraPrev,
                'mayorista_venta'  => $mayPrev,
                'fecha_api'        => $fechaApiPrev,
                'carne_api_online' => $okCarne,
                'carne_fuente'     => $okCarne ? 'USDA AMS (EE.UU.)' : $carneFuenteP,
                'carne_fecha'      => $carneFecha,
                'carne_vaca_usd'   => $vacaUsdVivo !== null ? $vacaUsdVivo : ($vacaUsdPrev !== null ? $vacaUsdPrev : self::USD_POR_KG_VACA),
                'carne_cabra_usd'  => $cabraUsdVivo !== null ? $cabraUsdVivo : ($cabraUsdPrev !== null ? $cabraUsdPrev : self::USD_POR_KG_CABRA_ADULTA),
                'updated_ts'       => $updatedTs,
                'last_fail_ts'     => $ahora,
            ];
        }

        $dir = dirname($ruta);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($ruta, json_encode($datos, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);

        return $datos;
    }

    public static function obtenerCotizacionOficial(bool $forzarRefresco = false): ?float
    {
        $datos = self::obtenerCotizacionesConCache($forzarRefresco);
        $valor = $datos['oficial_venta'];
        return ($valor !== null && $valor > 0) ? round((float) $valor, 4) : null;
    }

    /**
     * Devuelve los precios base vigentes configurados por el Admin junto con el dólar actual.
     */
    public static function obtenerCotizacionesMercado(?float $dolarOverride = null): array
    {
        $cache    = $dolarOverride === null ? self::obtenerCotizacionesConCache() : null;
        $dolarApi = $dolarOverride !== null ? $dolarOverride : ($cache['oficial_venta'] ?? null);
        $online   = $dolarOverride !== null ? ($dolarOverride > 0) : (bool) ($cache['api_online'] ?? false);
        $dolar    = ($dolarApi !== null && $dolarApi > 0) ? (float) $dolarApi : 1500.0;

        $configDao = new ConfiguracionPreciosDao();
        $base      = $configDao->obtenerPreciosBase();

        return [
            'dolar_oficial'           => round($dolar, 2),
            'dolar_online'            => $online,
            'precio_kg_vaca_ars'      => round((float) $base['precio_kg_vaca_ars'], 2),
            'precio_kg_cabra_ars'     => round((float) $base['precio_kg_cabra_ars'], 2),
            'precio_base_chivito_ars' => round((float) $base['precio_base_chivito_ars'], 2),
            'precios_updated_at'      => $base['updated_at'],
            'precios_fuente'          => $base['fuente'],
        ];
    }

    /**
     * Devuelve los valores de referencia internacional en USD y ARS (DolarAPI + USDA AMS).
     */
    public static function obtenerReferenciaMercadoExterna(?float $dolarOficialOverride = null, bool $forzarRefresco = false): array
    {
        $datos          = self::obtenerCotizacionesConCache($forzarRefresco);
        $online         = (bool) $datos['api_online'];
        $oficialVenta   = $dolarOficialOverride !== null ? $dolarOficialOverride : ($datos['oficial_venta'] ?? 1500.0);
        $oficialCompra  = $datos['oficial_compra'];
        $mayoristaVenta = $datos['mayorista_venta'];
        $fechaApi       = $datos['fecha_api'];

        $dolarBase = ($oficialVenta !== null && $oficialVenta > 0) ? (float) $oficialVenta : 1500.0;

        $vacaUsd  = (isset($datos['carne_vaca_usd']) && is_numeric($datos['carne_vaca_usd']) && (float) $datos['carne_vaca_usd'] > 0)
            ? round((float) $datos['carne_vaca_usd'], 2)
            : self::USD_POR_KG_VACA;
        $cabraUsd = (isset($datos['carne_cabra_usd']) && is_numeric($datos['carne_cabra_usd']) && (float) $datos['carne_cabra_usd'] > 0)
            ? round((float) $datos['carne_cabra_usd'], 2)
            : self::USD_POR_KG_CABRA_ADULTA;
        $chivitoUsd = !empty($datos['carne_api_online'])
            ? round($cabraUsd * self::PESO_REF_CHIVITO_KG, 2)
            : self::USD_POR_CHIVITO_UNIDAD;

        return [
            'api_online'            => $online,
            'carne_api_online'      => !empty($datos['carne_api_online']),
            'carne_fuente'          => (string) ($datos['carne_fuente'] ?? 'Referencia local USD'),
            'carne_fecha'           => $datos['carne_fecha'] ?? null,
            'dolar_oficial_venta'   => round($dolarBase, 2),
            'dolar_oficial_compra'  => $oficialCompra,
            'dolar_mayorista_venta' => $mayoristaVenta,
            'fecha_api'             => $fechaApi,
            'mercado_kg_vaca_usd'   => $vacaUsd,
            'mercado_kg_vaca_ars'   => round($dolarBase * $vacaUsd, 2),
            'mercado_kg_cabra_usd'  => $cabraUsd,
            'mercado_kg_cabra_ars'  => round($dolarBase * $cabraUsd, 2),
            'mercado_chivito_usd'   => $chivitoUsd,
            'mercado_chivito_ars'   => round($dolarBase * $chivitoUsd, 2),
        ];
    }

    public static function esChivito(string $nombreEspecie, int $edadMeses): bool
    {
        $esp = strtolower(trim($nombreEspecie));
        return (str_contains($esp, 'cabra') || str_contains($esp, 'caprino'))
            && $edadMeses >= 0
            && $edadMeses < 12;
    }

    public static function esEquino(string $nombreEspecie): bool
    {
        $esp = strtolower(trim($nombreEspecie));
        return str_contains($esp, 'equino') || str_contains($esp, 'caballo');
    }

    /**
     * Calcula el precio sugerido en ARS según especie, edad y peso usando los precios base.
     */
    public static function cotizarAnimal(
        string $nombreEspecie,
        int    $edadMeses,
        ?float $pesoKg,
        ?array $mercado = null
    ): array {
        $m   = $mercado !== null ? $mercado : self::obtenerCotizacionesMercado();
        $esp = strtolower(trim($nombreEspecie));

        if (self::esChivito($nombreEspecie, $edadMeses)) {
            $precioFijo = isset($m['precio_base_chivito_ars']) ? (float) $m['precio_base_chivito_ars'] : self::PRECIO_BASE_CHIVITO_ARS;
            return [
                'categoria'           => 'Chivito (< 1 año · Precio fijo)',
                'es_chivito'          => true,
                'es_equino'           => false,
                'modo_calculo'        => 'FIJO_UNIDAD',
                'precio_kg'           => null,
                'piso_minimo_ars'     => $precioFijo,
                'precio_sugerido_ars' => round($precioFijo, 2),
            ];
        }

        if (str_contains($esp, 'cabra') || str_contains($esp, 'caprino')) {
            $precioKg = (float) $m['precio_kg_cabra_ars'];
            return [
                'categoria'           => 'Caprino adulto',
                'es_chivito'          => false,
                'es_equino'           => false,
                'modo_calculo'        => 'PESO_X_KG',
                'precio_kg'           => $precioKg,
                'piso_minimo_ars'     => 0.0,
                'precio_sugerido_ars' => ($pesoKg !== null && $pesoKg > 0) ? round($pesoKg * $precioKg, 2) : null,
            ];
        }

        if (str_contains($esp, 'vaca') || str_contains($esp, 'bovino')) {
            $precioKg = (float) $m['precio_kg_vaca_ars'];
            return [
                'categoria'           => 'Bovino',
                'es_chivito'          => false,
                'es_equino'           => false,
                'modo_calculo'        => 'PESO_X_KG',
                'precio_kg'           => $precioKg,
                'piso_minimo_ars'     => 0.0,
                'precio_sugerido_ars' => ($pesoKg !== null && $pesoKg > 0) ? round($pesoKg * $precioKg, 2) : null,
            ];
        }

        return [
            'categoria'           => 'Equino (Por unidad · Manual)',
            'es_chivito'          => false,
            'es_equino'           => true,
            'modo_calculo'        => 'MANUAL_UNIDAD',
            'precio_kg'           => null,
            'piso_minimo_ars'     => 0.0,
            'precio_sugerido_ars' => null,
        ];
    }
}
