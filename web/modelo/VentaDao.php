<?php
declare(strict_types=1);

namespace App\Modelo;

use App\Controlador\Uuid;
use App\Modelo\Database;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Acceso a datos de ventas por lote, transacciones atómicas, historial y anulaciones.
 */
final class VentaDao
{
    private PDO   $db;
    private ?bool $tieneColEstado = null;

    /**
     * Inicializa el DAO de ventas compartiendo la misma conexión PDO para soportar transacciones atómicas.
     */
    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConexion();
    }

    /**
     * Detecta si la columna ventas.estado ya existe en PostgreSQL.
     */
    private function soportaEstadoVenta(): bool
    {
        if ($this->tieneColEstado !== null) {
            return $this->tieneColEstado;
        }
        try {
            $stmt = $this->db->query(
                "SELECT 1 FROM information_schema.columns
                  WHERE table_schema = 'public'
                    AND table_name = 'ventas'
                    AND column_name = 'estado'
                  LIMIT 1"
            );
            $this->tieneColEstado = (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            $this->tieneColEstado = false;
        }
        return $this->tieneColEstado;
    }

    /**
     * Resumen agrupado por DÍA (ej: 13-10-2026, 18-11-2026).
     * Utiliza una subconsulta anidada en FROM que agrupa primero por
     * día + especie para armar el texto de tipos (ej: "2 Vaca, 1 Caballo")
     * y luego calcula el total de animales y el monto recaudado en el día.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarResumenPorDia(string $caravana = ''): array
    {
        $filtroCaravana = '';
        $params         = [];

        if (trim($caravana) !== '') {
            // Subconsulta correlacionada EXISTS: sólo días donde se vendió esa caravana
            $filtroCaravana = " AND EXISTS (
                SELECT 1
                  FROM ventas v2
                  JOIN detalle_ventas d2 ON d2.venta_id = v2.id AND d2.deleted_at IS NULL
                  JOIN animales a2       ON a2.id = d2.animal_id
                 WHERE fn_fecha_local(v2.fecha) = por_especie.fecha_dia
                   AND v2.deleted_at IS NULL
                   AND upper(a2.caravana) LIKE upper(:q)
            )";
            $params[':q'] = '%' . trim($caravana) . '%';
        }

        $sql = "SELECT
                    por_especie.fecha_dia,
                    to_char(por_especie.fecha_dia, 'DD-MM-YYYY') AS fecha_formateada,
                    SUM(por_especie.cant_especie)::int           AS total_animales,
                    STRING_AGG(
                        por_especie.cant_especie || ' ' || por_especie.especie_nombre,
                        ', ' ORDER BY por_especie.especie_nombre
                    )                                            AS desglose_tipos,
                    SUM(por_especie.subtotal_ars)                AS total_dia_ars,
                    SUM(por_especie.subtotal_usd)                AS total_dia_usd
                FROM (
                    SELECT
                        fn_fecha_local(v.fecha)                  AS fecha_dia,
                        e.nombre                                 AS especie_nombre,
                        COUNT(d.id)::int                         AS cant_especie,
                        SUM(d.precio_unitario_ars)               AS subtotal_ars,
                        ROUND(SUM(d.precio_unitario_ars / NULLIF(v.cotizacion_usd, 0)), 2) AS subtotal_usd
                    FROM ventas v
                    JOIN detalle_ventas d ON d.venta_id = v.id AND d.deleted_at IS NULL
                    JOIN animales a       ON a.id = d.animal_id
                    JOIN especies e       ON e.id = a.especie_id
                    WHERE v.deleted_at IS NULL
                    GROUP BY fn_fecha_local(v.fecha), e.nombre
                ) AS por_especie
                WHERE 1=1 {$filtroCaravana}
                GROUP BY por_especie.fecha_dia
                ORDER BY por_especie.fecha_dia DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Devuelve TODOS los animales específicos vendidos en una fecha dada
     * (formato AAAA-MM-DD), con JOIN de las 5 tablas (ventas, usuarios,
     * detalle_ventas, animales, especies).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarAnimalesVendidosPorDia(string $fechaIso, string $caravana = ''): array
    {
        $where  = 'v.deleted_at IS NULL AND fn_fecha_local(v.fecha) = :fecha';
        $params = [':fecha' => $fechaIso];

        if (trim($caravana) !== '') {
            $where       .= ' AND upper(a.caravana) LIKE upper(:q)';
            $params[':q'] = '%' . trim($caravana) . '%';
        }

        $sql = "SELECT
                    d.id                  AS detalle_id,
                    v.id                  AS venta_id,
                    to_char(v.fecha AT TIME ZONE 'America/Argentina/Mendoza', 'DD-MM-YYYY HH24:MI') AS fecha_hora,
                    v.comprador,
                    v.comprador_doc,
                    v.cotizacion_usd,
                    v.observaciones       AS venta_observaciones,
                    u.nombre              AS puestero_nombre,
                    a.id                  AS animal_id,
                    a.caravana,
                    a.sexo,
                    a.fecha_nacimiento,
                    e.nombre              AS especie_nombre,
                    d.edad_meses_venta,
                    d.peso_kg_venta,
                    d.precio_unitario_ars,
                    ROUND(d.precio_unitario_ars / NULLIF(v.cotizacion_usd, 0), 2) AS precio_usd
                  FROM ventas v
                  JOIN usuarios       u ON u.id = v.usuario_id
                  JOIN detalle_ventas d ON d.venta_id = v.id AND d.deleted_at IS NULL
                  JOIN animales       a ON a.id = d.animal_id
                  JOIN especies       e ON e.id = a.especie_id
                 WHERE {$where}
              ORDER BY v.fecha DESC, a.caravana ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Registra una venta por lote completa dentro de una transacción atómica.
     *
     * @param string   $usuarioId      UUID del Puestero/Admin que realiza la venta.
     * @param string   $fechaVenta     Fecha de la venta (AAAA-MM-DD).
     * @param string   $comprador      Nombre o razón social del comprador.
     * @param ?string  $compradorDoc   DNI o CUIT (validado con regex).
     * @param ?float   $cotizacionUsd  Cotización obtenida de DolarApiClient.
     * @param ?string  $observaciones  Notas opcionales del lote.
     * @param array<int, array{animal_id:string, precio_unitario_ars:float, peso_kg_venta:?float}> $items
     * @return string UUID de la venta creada.
     * @throws Throwable Si cualquier animal falla (se hace ROLLBACK completo).
     */
    public function registrarVentaPorLote(
        string  $usuarioId,
        string  $fechaVenta,
        string  $comprador,
        ?string $compradorDoc,
        ?float  $cotizacionUsd,
        ?string $observaciones,
        array   $items
    ): string {
        $ventaId = Uuid::v4();

        // Combinamos la fecha elegida por el Puestero con la hora actual de Mendoza
        $fechaHora = $fechaVenta . ' ' . date('H:i:sP');

        $this->db->beginTransaction();
        try {
            // 0) Verificación estricta de disponibilidad y Bloqueo por Sanidad por cada animal
            $sqlCheck = "SELECT a.id, a.caravana, a.estado,
                                EXISTS (
                                    SELECT 1 FROM vacunaciones v
                                     WHERE v.animal_id = a.id
                                       AND v.deleted_at IS NULL
                                       AND (v.proxima_dosis IS NULL OR v.proxima_dosis >= :fecha_venta)
                                ) AS tiene_vacuna_vigente
                           FROM animales a
                          WHERE a.id = :animal_id
                            AND a.deleted_at IS NULL
                          LIMIT 1";
            $stmtCheck = $this->db->prepare($sqlCheck);

            foreach ($items as $item) {
                $stmtCheck->execute([
                    ':animal_id'   => $item['animal_id'],
                    ':fecha_venta' => $fechaVenta,
                ]);
                $infoAnimal = $stmtCheck->fetch();
                if (!$infoAnimal) {
                    throw new RuntimeException('Uno de los animales seleccionados ya no existe en la base de datos.');
                }
                if ($infoAnimal['estado'] !== 'DISPONIBLE') {
                    throw new RuntimeException("El animal caravana {$infoAnimal['caravana']} ya no se encuentra DISPONIBLE.");
                }
                if (!(bool) $infoAnimal['tiene_vacuna_vigente']) {
                    throw new RuntimeException(
                        "Bloqueo por Sanidad: No se puede procesar la venta del animal {$infoAnimal['caravana']} porque no tiene su esquema de vacunación al día."
                    );
                }
            }

            // 1) Cabecera de la venta
            if ($this->soportaEstadoVenta()) {
                $sqlVenta = "INSERT INTO ventas
                                (id, usuario_id, fecha, comprador, comprador_doc, cotizacion_usd, estado, observaciones)
                             VALUES
                                (:id, :usuario_id, :fecha, :comprador, :comprador_doc, :cotizacion_usd, 'COMPLETADA', :observaciones)";
            } else {
                $sqlVenta = 'INSERT INTO ventas
                                (id, usuario_id, fecha, comprador, comprador_doc, cotizacion_usd, observaciones)
                             VALUES
                                (:id, :usuario_id, :fecha, :comprador, :comprador_doc, :cotizacion_usd, :observaciones)';
            }
            $stmtVenta = $this->db->prepare($sqlVenta);
            $stmtVenta->execute([
                ':id'             => $ventaId,
                ':usuario_id'     => $usuarioId,
                ':fecha'          => $fechaHora,
                ':comprador'      => trim($comprador),
                ':comprador_doc'  => $compradorDoc !== null && trim($compradorDoc) !== '' ? trim($compradorDoc) : null,
                ':cotizacion_usd' => $cotizacionUsd,
                ':observaciones'  => $observaciones !== null && trim($observaciones) !== '' ? trim($observaciones) : null,
            ]);

            // 2) Renglones del lote
            $sqlActualizarPeso = "UPDATE animales
                                     SET peso_kg    = :peso_kg,
                                         updated_at = now()
                                   WHERE id = :id AND estado = 'DISPONIBLE' AND deleted_at IS NULL";
            $stmtPeso = $this->db->prepare($sqlActualizarPeso);

            $sqlDetalle = 'INSERT INTO detalle_ventas
                              (id, venta_id, animal_id, peso_kg_venta, precio_unitario_ars)
                           VALUES
                              (:id, :venta_id, :animal_id, :peso_kg_venta, :precio_unitario_ars)';
            $stmtDetalle = $this->db->prepare($sqlDetalle);

            foreach ($items as $item) {
                if ($item['peso_kg_venta'] !== null && $item['peso_kg_venta'] > 0) {
                    $stmtPeso->execute([
                        ':peso_kg' => $item['peso_kg_venta'],
                        ':id'      => $item['animal_id'],
                    ]);
                }

                $stmtDetalle->execute([
                    ':id'                  => Uuid::v4(),
                    ':venta_id'            => $ventaId,
                    ':animal_id'           => $item['animal_id'],
                    ':peso_kg_venta'       => $item['peso_kg_venta'],
                    ':precio_unitario_ars' => $item['precio_unitario_ars'],
                ]);
            }

            $this->db->commit();
            return $ventaId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Devuelve únicamente la última venta registrada (con su estado y detalle de animales)
     * para mostrar dentro del componente colapsable de la pantalla principal de ventas.
     *
     * @return array<string, mixed>|null
     */
    public function obtenerUltimaVenta(): ?array
    {
        $lista = $this->listarHistorialCompleto('', 'TODOS', '', 1);
        return $lista[0] ?? null;
    }

    /**
     * Lista el historial histórico completo de ventas (COMPLETADA y ANULADA),
     * con filtros opcionales por caravana/comprador, estado y fecha (AAAA-MM-DD).
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarHistorialCompleto(
        string $q = '',
        string $estado = 'TODOS',
        string $fecha = '',
        ?int   $limite = null
    ): array {
        $condiciones = ['1=1'];
        $params      = [];

        if ($estado === 'COMPLETADA') {
            $condiciones[] = 'v.deleted_at IS NULL';
        } elseif ($estado === 'ANULADA') {
            $condiciones[] = 'v.deleted_at IS NOT NULL';
        }

        if ($fecha !== '') {
            $condiciones[]    = 'fn_fecha_local(v.fecha) = :fecha';
            $params[':fecha'] = $fecha;
        }

        if (trim($q) !== '') {
            $condiciones[] = '(
                upper(v.comprador) LIKE upper(:q_comp)
                OR EXISTS (
                    SELECT 1
                      FROM detalle_ventas d2
                      JOIN animales a2 ON a2.id = d2.animal_id
                     WHERE d2.venta_id = v.id
                       AND upper(a2.caravana) LIKE upper(:q_car)
                )
            )';
            $term              = '%' . trim($q) . '%';
            $params[':q_comp'] = $term;
            $params[':q_car']  = $term;
        }

        $where    = implode(' AND ', $condiciones);
        $limitSql = ($limite !== null && $limite > 0) ? ' LIMIT ' . (int) $limite : '';

        $sql = "SELECT v.id,
                       v.fecha,
                       to_char(v.fecha AT TIME ZONE 'America/Argentina/Mendoza', 'DD/MM/YYYY HH24:MI') AS fecha_hora,
                       fn_fecha_local(v.fecha) AS fecha_dia,
                       v.comprador,
                       v.comprador_doc,
                       v.cotizacion_usd,
                       v.observaciones,
                       v.deleted_at,
                       CASE WHEN v.deleted_at IS NOT NULL THEN 'ANULADA' ELSE 'COMPLETADA' END AS estado_venta,
                       u.nombre AS puestero_nombre,
                       COALESCE(t.cant_animales, 0)::int AS cant_animales,
                       COALESCE(t.total_ars, 0)          AS total_ars,
                       ROUND(COALESCE(t.total_ars, 0) / NULLIF(v.cotizacion_usd, 0), 2) AS total_usd
                  FROM ventas v
                  JOIN usuarios u ON u.id = v.usuario_id
             LEFT JOIN LATERAL (
                       SELECT COUNT(*)                 AS cant_animales,
                              SUM(d.precio_unitario_ars) AS total_ars
                         FROM detalle_ventas d
                        WHERE d.venta_id = v.id
                          AND (
                              (v.deleted_at IS NULL AND d.deleted_at IS NULL)
                              OR v.deleted_at IS NOT NULL
                          )
                  ) t ON TRUE
                 WHERE {$where}
              ORDER BY v.fecha DESC, v.created_at DESC{$limitSql}";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $ventas = $stmt->fetchAll();

        if (empty($ventas)) {
            return [];
        }

        // Cargar detalles de animales en una única consulta evitando N+1
        $placeholders = [];
        $detParams    = [];
        foreach ($ventas as $idx => $vt) {
            $ph                = ':vid_' . $idx;
            $placeholders[]    = $ph;
            $detParams[$ph]    = $vt['id'];
        }
        $inSql = implode(', ', $placeholders);

        $sqlDet = "SELECT d.venta_id,
                          d.animal_id,
                          d.edad_meses_venta,
                          d.peso_kg_venta,
                          d.precio_unitario_ars,
                          ROUND(d.precio_unitario_ars / NULLIF(v.cotizacion_usd, 0), 2) AS precio_usd,
                          a.caravana,
                          a.sexo,
                          e.nombre AS especie_nombre
                     FROM detalle_ventas d
                     JOIN ventas v   ON v.id = d.venta_id
                     JOIN animales a ON a.id = d.animal_id
                     JOIN especies e ON e.id = a.especie_id
                    WHERE d.venta_id IN ({$inSql})
                      AND (
                          (v.deleted_at IS NULL AND d.deleted_at IS NULL)
                          OR v.deleted_at IS NOT NULL
                      )
                 ORDER BY a.caravana ASC";
        $stmtDet = $this->db->prepare($sqlDet);
        $stmtDet->execute($detParams);

        $itemsPorVenta = [];
        foreach ($stmtDet->fetchAll() as $row) {
            $itemsPorVenta[(string) $row['venta_id']][] = $row;
        }

        foreach ($ventas as &$vt) {
            $vt['items'] = $itemsPorVenta[(string) $vt['id']] ?? [];
        }
        unset($vt);

        return $ventas;
    }

    /**
     * Anula una venta (Soft Delete): nunca borra filas de la BD.
     * Cambia su estado a ANULADA (deleted_at = now()) y revierte el estado
     * de los animales vendidos a DISPONIBLE.
     *
     * @return array{comprador:string, animales_revertidos:int}
     */
    public function anularVenta(string $ventaId): array
    {
        $this->db->beginTransaction();
        try {
            $stmtSel = $this->db->prepare(
                'SELECT id, comprador, deleted_at FROM ventas WHERE id = :id FOR UPDATE'
            );
            $stmtSel->execute([':id' => $ventaId]);
            $venta = $stmtSel->fetch();

            if (!$venta) {
                throw new RuntimeException('La venta indicada no existe.');
            }
            if ($venta['deleted_at'] !== null) {
                throw new RuntimeException('Esta venta ya se encuentra en estado ANULADA.');
            }

            if ($this->soportaEstadoVenta()) {
                $sqlUpdVenta = "UPDATE ventas
                                   SET estado     = 'ANULADA',
                                       deleted_at = now(),
                                       updated_at = now()
                                 WHERE id = :id AND deleted_at IS NULL";
            } else {
                $sqlUpdVenta = 'UPDATE ventas
                                   SET deleted_at = now(),
                                       updated_at = now()
                                 WHERE id = :id AND deleted_at IS NULL';
            }
            $this->db->prepare($sqlUpdVenta)->execute([':id' => $ventaId]);

            // Cascada lógica (idempotente junto al trigger de PostgreSQL)
            $this->db->prepare(
                'UPDATE detalle_ventas
                    SET deleted_at = now(),
                        updated_at = now()
                  WHERE venta_id = :id AND deleted_at IS NULL'
            )->execute([':id' => $ventaId]);

            $stmtRev = $this->db->prepare(
                "UPDATE animales
                    SET estado     = 'DISPONIBLE',
                        fecha_baja = NULL,
                        updated_at = now()
                  WHERE id IN (
                        SELECT animal_id FROM detalle_ventas WHERE venta_id = :id
                  )
                    AND estado = 'VENDIDO'"
            );
            $stmtRev->execute([':id' => $ventaId]);

            $stmtCount = $this->db->prepare(
                'SELECT COUNT(*) FROM detalle_ventas WHERE venta_id = :id'
            );
            $stmtCount->execute([':id' => $ventaId]);
            $cantAnimales = (int) $stmtCount->fetchColumn();

            $this->db->commit();
            return [
                'comprador'           => (string) $venta['comprador'],
                'animales_revertidos' => $cantAnimales,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
