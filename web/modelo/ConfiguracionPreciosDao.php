<?php
declare(strict_types=1);

namespace App\Modelo;

use PDO;
use Throwable;

/**
 * Persiste y consulta los precios base editables del puesto (bovino, caprino, chivito).
 */
final class ConfiguracionPreciosDao
{
    public const CLAVE_KG_BOVINO   = 'precio_kg_bovino_ars';
    public const CLAVE_KG_CAPRINO  = 'precio_kg_caprino_ars';
    public const CLAVE_FIJO_CHIVITO = 'precio_fijo_chivito_ars';

    public const DEFAULT_KG_BOVINO    = 3500.00;
    public const DEFAULT_KG_CAPRINO   = 4500.00;
    public const DEFAULT_FIJO_CHIVITO = 70000.00;

    private ?PDO   $db;
    private string $archivoFallback;

    public function __construct(?PDO $db = null)
    {
        $this->db              = $db;
        $this->archivoFallback = dirname(__DIR__) . '/.runtime/configuracion_precios.json';
    }

    /**
     * Obtiene la conexión PDO cuando está disponible.
     */
    private function conexion(): ?PDO
    {
        if ($this->db instanceof PDO) {
            return $this->db;
        }
        try {
            $this->db = Database::getConexion();
            return $this->db;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Devuelve los precios base vigentes configurados por el Administrador.
     * Prioriza la tabla "configuracion_precios" en Supabase y utiliza archivo
     * local o variables .env como respaldo seguro si aún no se migró la tabla.
     *
     * @return array{
     *   precio_kg_vaca_ars: float,
     *   precio_kg_cabra_ars: float,
     *   precio_base_chivito_ars: float,
     *   updated_at: ?string,
     *   fuente: string
     * }
     */
    public function obtenerPreciosBase(): array
    {
        $valores = $this->valoresPorDefecto();
        $fuente  = 'default';
        $updated = null;

        // 1) Intentar leer desde archivo local de respaldo si existe
        if (is_file($this->archivoFallback) && is_readable($this->archivoFallback)) {
            $json = json_decode((string) file_get_contents($this->archivoFallback), true);
            if (is_array($json)) {
                if (isset($json['precio_kg_vaca_ars']) && (float) $json['precio_kg_vaca_ars'] > 0) {
                    $valores['precio_kg_vaca_ars'] = round((float) $json['precio_kg_vaca_ars'], 2);
                }
                if (isset($json['precio_kg_cabra_ars']) && (float) $json['precio_kg_cabra_ars'] > 0) {
                    $valores['precio_kg_cabra_ars'] = round((float) $json['precio_kg_cabra_ars'], 2);
                }
                if (isset($json['precio_base_chivito_ars']) && (float) $json['precio_base_chivito_ars'] > 0) {
                    $valores['precio_base_chivito_ars'] = round((float) $json['precio_base_chivito_ars'], 2);
                }
                $updated = $json['updated_at'] ?? null;
                $fuente  = 'local';
            }
        }

        // 2) Intentar leer desde Supabase (configuracion_precios)
        $pdo = $this->conexion();
        if ($pdo instanceof PDO) {
            try {
                $sql = 'SELECT clave, valor_numerico, updated_at
                          FROM configuracion_precios
                         WHERE clave IN (:k1, :k2, :k3)';
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':k1' => self::CLAVE_KG_BOVINO,
                    ':k2' => self::CLAVE_KG_CAPRINO,
                    ':k3' => self::CLAVE_FIJO_CHIVITO,
                ]);
                $filas = $stmt->fetchAll();
                if (!empty($filas)) {
                    $fuente = 'supabase';
                    foreach ($filas as $fila) {
                        $val = round((float) $fila['valor_numerico'], 2);
                        if ($val <= 0) {
                            continue;
                        }
                        if ($fila['clave'] === self::CLAVE_KG_BOVINO) {
                            $valores['precio_kg_vaca_ars'] = $val;
                        } elseif ($fila['clave'] === self::CLAVE_KG_CAPRINO) {
                            $valores['precio_kg_cabra_ars'] = $val;
                        } elseif ($fila['clave'] === self::CLAVE_FIJO_CHIVITO) {
                            $valores['precio_base_chivito_ars'] = $val;
                        }
                        if (!empty($fila['updated_at']) && ($updated === null || $fila['updated_at'] > $updated)) {
                            $updated = (string) $fila['updated_at'];
                        }
                    }
                }
            } catch (Throwable) {
                // La tabla aún no existe en Supabase; mantiene respaldo local/.env
            }
        }

        return [
            'precio_kg_vaca_ars'      => $valores['precio_kg_vaca_ars'],
            'precio_kg_cabra_ars'     => $valores['precio_kg_cabra_ars'],
            'precio_base_chivito_ars' => $valores['precio_base_chivito_ars'],
            'updated_at'              => $updated,
            'fuente'                  => $fuente,
        ];
    }

    /**
     * Guarda los precios base en Supabase (configuracion_precios) y actualiza el respaldo local.
     */
    public function guardarPreciosBase(
        float  $precioKgBovino,
        float  $precioKgCaprino,
        float  $precioFijoChivito,
        string $adminId
    ): void {
        $ahora = date('c');
        $items = [
            [
                'clave' => self::CLAVE_KG_BOVINO,
                'valor' => round($precioKgBovino, 2),
                'desc'  => 'Precio base por Kg de carne Bovino (Vaca/Ternero)',
            ],
            [
                'clave' => self::CLAVE_KG_CAPRINO,
                'valor' => round($precioKgCaprino, 2),
                'desc'  => 'Precio base por Kg de carne Caprino adulto (>= 1 año)',
            ],
            [
                'clave' => self::CLAVE_FIJO_CHIVITO,
                'valor' => round($precioFijoChivito, 2),
                'desc'  => 'Precio fijo por unidad de Chivito (Caprino < 1 año)',
            ],
        ];

        $pdo = $this->conexion();
        if ($pdo instanceof PDO) {
            $pdo->beginTransaction();
            try {
                $sql = 'INSERT INTO configuracion_precios (clave, valor_numerico, descripcion, actualizado_por, updated_at)
                        VALUES (:clave, :valor, :desc, :admin_id, now())
                        ON CONFLICT (clave) DO UPDATE
                           SET valor_numerico  = EXCLUDED.valor_numerico,
                               descripcion     = EXCLUDED.descripcion,
                               actualizado_por = EXCLUDED.actualizado_por,
                               updated_at      = now()';
                $stmt = $pdo->prepare($sql);
                foreach ($items as $it) {
                    $stmt->execute([
                        ':clave'    => $it['clave'],
                        ':valor'    => $it['valor'],
                        ':desc'     => $it['desc'],
                        ':admin_id' => $adminId !== '' ? $adminId : null,
                    ]);
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
        }

        // Sincronizar respaldo local
        $dir = dirname($this->archivoFallback);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents(
            $this->archivoFallback,
            json_encode([
                'precio_kg_vaca_ars'      => round($precioKgBovino, 2),
                'precio_kg_cabra_ars'     => round($precioKgCaprino, 2),
                'precio_base_chivito_ars' => round($precioFijoChivito, 2),
                'updated_at'              => $ahora,
                'actualizado_por'         => $adminId,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }

    /**
     * Valores iniciales usando .env o defaults del dominio.
     *
     * @return array{precio_kg_vaca_ars:float, precio_kg_cabra_ars:float, precio_base_chivito_ars:float}
     */
    private function valoresPorDefecto(): array
    {
        $kgVacaEnv   = Env::get('PRECIO_KG_VACA_ARS', '');
        $kgCabraEnv  = Env::get('PRECIO_KG_CABRA_ARS', '');
        $baseChivEnv = Env::get('PRECIO_BASE_CHIVITO_ARS', '');

        return [
            'precio_kg_vaca_ars'      => ($kgVacaEnv !== '' && is_numeric($kgVacaEnv) && (float) $kgVacaEnv > 0)
                ? round((float) $kgVacaEnv, 2)
                : self::DEFAULT_KG_BOVINO,
            'precio_kg_cabra_ars'     => ($kgCabraEnv !== '' && is_numeric($kgCabraEnv) && (float) $kgCabraEnv > 0)
                ? round((float) $kgCabraEnv, 2)
                : self::DEFAULT_KG_CAPRINO,
            'precio_base_chivito_ars' => ($baseChivEnv !== '' && is_numeric($baseChivEnv) && (float) $baseChivEnv > 0)
                ? round((float) $baseChivEnv, 2)
                : self::DEFAULT_FIJO_CHIVITO,
        ];
    }
}
