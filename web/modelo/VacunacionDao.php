<?php
declare(strict_types=1);

namespace App\Modelo;

use App\Modelo\Database;
use App\Modelo\Vacunacion;
use PDO;
use Throwable;

/**
 * Acceso a datos de vacunaciones, alertas por vencimiento e historial sanitario.
 */
final class VacunacionDao
{
    private PDO   $db;
    private ?bool $tieneEsRecurrente = null;

    /**
     * Inicializa el DAO conectándose al Singleton PDO de PostgreSQL en Supabase.
     */
    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConexion();
    }

    /**
     * Detecta si la columna es_recurrente ya fue migrada en PostgreSQL.
     */
    private function soportaEsRecurrente(): bool
    {
        if ($this->tieneEsRecurrente !== null) {
            return $this->tieneEsRecurrente;
        }
        try {
            $stmt = $this->db->query(
                "SELECT 1 FROM information_schema.columns
                  WHERE table_schema = 'public'
                    AND table_name = 'vacunaciones'
                    AND column_name = 'es_recurrente'
                  LIMIT 1"
            );
            $this->tieneEsRecurrente = (bool) $stmt->fetchColumn();
        } catch (Throwable) {
            $this->tieneEsRecurrente = false;
        }
        return $this->tieneEsRecurrente;
    }

    /**
     * Lista las vacunaciones registradas (JOIN de vacunaciones + animales +
     * especies + usuarios veterinarios), con filtro opcional por caravana.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarHistorial(string $caravana = ''): array
    {
        $where  = 'v.deleted_at IS NULL AND a.deleted_at IS NULL';
        $params = [];

        if (trim($caravana) !== '') {
            $where              .= ' AND upper(a.caravana) LIKE upper(:caravana)';
            $params[':caravana'] = '%' . trim($caravana) . '%';
        }

        $sql = "SELECT v.*,
                       a.caravana,
                       a.estado       AS animal_estado,
                       a.estado_salud AS animal_estado_salud,
                       e.nombre       AS especie_nombre,
                       u.nombre       AS veterinario_nombre,
                       (v.proxima_dosis IS NULL OR v.proxima_dosis >= fn_fecha_local(now())) AS dosis_vigente
                  FROM vacunaciones v
                  JOIN animales a ON a.id = v.animal_id
                  JOIN especies e ON e.id = a.especie_id
                  JOIN usuarios u ON u.id = v.veterinario_id
                 WHERE {$where}
              ORDER BY v.fecha_aplicacion DESC, v.created_at DESC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Historial de vacunas de un animal específico.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarPorAnimal(string $animalId): array
    {
        $sql = 'SELECT v.*, u.nombre AS veterinario_nombre
                  FROM vacunaciones v
                  JOIN usuarios u ON u.id = v.veterinario_id
                 WHERE v.animal_id = :animal_id
                   AND v.deleted_at IS NULL
              ORDER BY v.fecha_aplicacion DESC, v.created_at DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':animal_id' => $animalId]);
        return $stmt->fetchAll();
    }

    /**
     * Busca un registro sanitario activo por su UUID.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorId(string $id): ?array
    {
        $sql = 'SELECT v.*,
                       a.caravana,
                       e.nombre AS especie_nombre,
                       u.nombre AS veterinario_nombre
                  FROM vacunaciones v
                  JOIN animales a ON a.id = v.animal_id
                  JOIN especies e ON e.id = a.especie_id
                  JOIN usuarios u ON u.id = v.veterinario_id
                 WHERE v.id = :id
                   AND v.deleted_at IS NULL
                 LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /**
     * Inserta un control sanitario / vacunación.
     * El trigger trg_vac_salud de PostgreSQL actualiza automáticamente
     * el campo estado_salud del animal en la tabla animales.
     */
    public function crear(Vacunacion $v): void
    {
        if ($this->soportaEsRecurrente()) {
            $sql = 'INSERT INTO vacunaciones
                        (id, animal_id, veterinario_id, vacuna, es_recurrente, fecha_aplicacion,
                         proxima_dosis, estado_salud_resultante, observaciones)
                    VALUES
                        (:id, :animal_id, :veterinario_id, :vacuna, :es_recurrente, :fecha_aplicacion,
                         :proxima_dosis, :estado_salud_resultante, :observaciones)';
            $params = [
                ':id'                      => $v->getId(),
                ':animal_id'               => $v->getAnimalId(),
                ':veterinario_id'          => $v->getVeterinarioId(),
                ':vacuna'                  => $v->getVacuna(),
                ':es_recurrente'           => $v->isEsRecurrente() ? 1 : 0,
                ':fecha_aplicacion'        => $v->getFechaAplicacion(),
                ':proxima_dosis'           => $v->getProximaDosis(),
                ':estado_salud_resultante' => $v->getEstadoSaludResultante(),
                ':observaciones'           => $v->getObservaciones(),
            ];
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':id', $params[':id']);
            $stmt->bindValue(':animal_id', $params[':animal_id']);
            $stmt->bindValue(':veterinario_id', $params[':veterinario_id']);
            $stmt->bindValue(':vacuna', $params[':vacuna']);
            $stmt->bindValue(':es_recurrente', $v->isEsRecurrente(), PDO::PARAM_BOOL);
            $stmt->bindValue(':fecha_aplicacion', $params[':fecha_aplicacion']);
            $stmt->bindValue(':proxima_dosis', $params[':proxima_dosis']);
            $stmt->bindValue(':estado_salud_resultante', $params[':estado_salud_resultante']);
            $stmt->bindValue(':observaciones', $params[':observaciones']);
            $stmt->execute();
            return;
        }

        $sql = 'INSERT INTO vacunaciones
                    (id, animal_id, veterinario_id, vacuna, fecha_aplicacion,
                     proxima_dosis, estado_salud_resultante, observaciones)
                VALUES
                    (:id, :animal_id, :veterinario_id, :vacuna, :fecha_aplicacion,
                     :proxima_dosis, :estado_salud_resultante, :observaciones)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':id'                      => $v->getId(),
            ':animal_id'               => $v->getAnimalId(),
            ':veterinario_id'          => $v->getVeterinarioId(),
            ':vacuna'                  => $v->getVacuna(),
            ':fecha_aplicacion'        => $v->getFechaAplicacion(),
            ':proxima_dosis'           => $v->getProximaDosis(),
            ':estado_salud_resultante' => $v->getEstadoSaludResultante(),
            ':observaciones'           => $v->getObservaciones(),
        ]);
    }

    /**
     * Registra múltiples vacunas aplicadas en un mismo acto clínico dentro de una transacción atómica.
     *
     * @param Vacunacion[] $registros
     */
    public function crearLoteVacunas(array $registros): void
    {
        if (empty($registros)) {
            return;
        }
        $this->db->beginTransaction();
        try {
            Database::aplicarContextoTransaccion($this->db);
            foreach ($registros as $reg) {
                $this->crear($reg);
            }
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Actualiza una vacunación únicamente si pertenece al veterinario en sesión.
     */
    public function actualizarPropia(
        string  $id,
        string  $veterinarioId,
        string  $vacuna,
        string  $fechaAplicacion,
        ?string $proximaDosis,
        string  $estadoSaludResultante,
        ?string $observaciones,
        bool    $esRecurrente = true
    ): bool {
        $existente = $this->buscarPorId($id);
        if ($existente === null || $existente['veterinario_id'] !== $veterinarioId) {
            return false;
        }

        $propiaTx = !$this->db->inTransaction();
        if ($propiaTx) {
            $this->db->beginTransaction();
        }
        try {
            Database::aplicarContextoTransaccion($this->db);

            if ($this->soportaEsRecurrente()) {
                $sql = 'UPDATE vacunaciones
                           SET vacuna                  = :vacuna,
                               es_recurrente           = :es_recurrente,
                               fecha_aplicacion        = :fecha_aplicacion,
                               proxima_dosis           = :proxima_dosis,
                               estado_salud_resultante = :estado_salud_resultante,
                               observaciones           = :observaciones,
                               updated_at              = now()
                         WHERE id = :id
                           AND veterinario_id = :veterinario_id
                           AND deleted_at IS NULL';
                $stmt = $this->db->prepare($sql);
                $stmt->bindValue(':id', $id);
                $stmt->bindValue(':veterinario_id', $veterinarioId);
                $stmt->bindValue(':vacuna', trim($vacuna));
                $stmt->bindValue(':es_recurrente', $esRecurrente, PDO::PARAM_BOOL);
                $stmt->bindValue(':fecha_aplicacion', $fechaAplicacion);
                $stmt->bindValue(':proxima_dosis', $proximaDosis !== null && trim($proximaDosis) !== '' ? trim($proximaDosis) : null);
                $stmt->bindValue(':estado_salud_resultante', $estadoSaludResultante);
                $stmt->bindValue(':observaciones', $observaciones !== null && trim($observaciones) !== '' ? trim($observaciones) : null);
                $stmt->execute();
            } else {
                $sql = 'UPDATE vacunaciones
                           SET vacuna                  = :vacuna,
                               fecha_aplicacion        = :fecha_aplicacion,
                               proxima_dosis           = :proxima_dosis,
                               estado_salud_resultante = :estado_salud_resultante,
                               observaciones           = :observaciones,
                               updated_at              = now()
                         WHERE id = :id
                           AND veterinario_id = :veterinario_id
                           AND deleted_at IS NULL';
                $stmt = $this->db->prepare($sql);
                $stmt->execute([
                    ':id'                      => $id,
                    ':veterinario_id'          => $veterinarioId,
                    ':vacuna'                  => trim($vacuna),
                    ':fecha_aplicacion'        => $fechaAplicacion,
                    ':proxima_dosis'           => $proximaDosis !== null && trim($proximaDosis) !== '' ? trim($proximaDosis) : null,
                    ':estado_salud_resultante' => $estadoSaludResultante,
                    ':observaciones'           => $observaciones !== null && trim($observaciones) !== '' ? trim($observaciones) : null,
                ]);
            }

            $actualizado = $stmt->rowCount() > 0;
            if ($actualizado) {
                $this->recalcularEstadoSaludAnimal((string) $existente['animal_id']);
            }
            if ($propiaTx) {
                $this->db->commit();
            }
            return $actualizado;
        } catch (Throwable $e) {
            if ($propiaTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Realiza el borrado lógico (soft delete) de una vacunación creada por el propio veterinario.
     */
    public function eliminarLogicoPropia(string $id, string $veterinarioId): bool
    {
        $existente = $this->buscarPorId($id);
        if ($existente === null || $existente['veterinario_id'] !== $veterinarioId) {
            return false;
        }

        $propiaTx = !$this->db->inTransaction();
        if ($propiaTx) {
            $this->db->beginTransaction();
        }
        try {
            Database::aplicarContextoTransaccion($this->db);

            $sql = 'UPDATE vacunaciones
                       SET deleted_at = now(),
                           updated_at = now()
                     WHERE id = :id
                       AND veterinario_id = :veterinario_id
                       AND deleted_at IS NULL';
            $stmt = $this->db->prepare($sql);
            $stmt->execute([
                ':id'             => $id,
                ':veterinario_id' => $veterinarioId,
            ]);

            $eliminado = $stmt->rowCount() > 0;
            if ($eliminado) {
                $this->recalcularEstadoSaludAnimal((string) $existente['animal_id']);
            }
            if ($propiaTx) {
                $this->db->commit();
            }
            return $eliminado;
        } catch (Throwable $e) {
            if ($propiaTx && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Lista alertas automáticas de vacunas recurrentes:
     *  - VENCIDA (días < 0)
     *  - ALERTA_1_SEMANA (0 a 7 días antes de la fecha límite)
     *  - ALERTA_1_MES (8 a 30 días antes de la fecha límite)
     * Toma la última aplicación vigente de cada vacuna por animal para evitar falsos positivos.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarAlertas(string $caravana = ''): array
    {
        $whereCar = '';
        $params   = [];
        if (trim($caravana) !== '') {
            $whereCar            = ' AND upper(a.caravana) LIKE upper(:caravana)';
            $params[':caravana'] = '%' . trim($caravana) . '%';
        }

        $sql = "SELECT ult.*,
                       CASE
                           WHEN ult.dias_restantes < 0 THEN 'VENCIDA'
                           WHEN ult.dias_restantes <= 7 THEN 'ALERTA_1_SEMANA'
                           WHEN ult.dias_restantes <= 30 THEN 'ALERTA_1_MES'
                           ELSE 'AL_DIA'
                       END AS nivel_alerta
                  FROM (
                      SELECT DISTINCT ON (v.animal_id, lower(v.vacuna))
                             v.id AS vacunacion_id,
                             v.animal_id,
                             a.caravana,
                             e.nombre AS especie_nombre,
                             v.veterinario_id,
                             u.nombre AS veterinario_nombre,
                             v.vacuna,
                             v.fecha_aplicacion,
                             v.proxima_dosis,
                             (v.proxima_dosis - fn_fecha_local(now()))::int AS dias_restantes
                        FROM vacunaciones v
                        JOIN animales a ON a.id = v.animal_id
                        JOIN especies e ON e.id = a.especie_id
                        JOIN usuarios u ON u.id = v.veterinario_id
                       WHERE v.deleted_at IS NULL
                         AND a.deleted_at IS NULL
                         AND a.estado = 'DISPONIBLE'
                         {$whereCar}
                    ORDER BY v.animal_id, lower(v.vacuna), v.fecha_aplicacion DESC, v.created_at DESC
                  ) ult
                 WHERE ult.proxima_dosis IS NOT NULL
                   AND ult.dias_restantes <= 30
              ORDER BY ult.dias_restantes ASC, ult.caravana ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Recalcula el estado_salud del animal en función de su último control activo o vuelve a SIN_CONTROL.
     */
    private function recalcularEstadoSaludAnimal(string $animalId): void
    {
        $sql = "UPDATE animales
                   SET estado_salud = COALESCE(
                           (SELECT v.estado_salud_resultante
                              FROM vacunaciones v
                             WHERE v.animal_id = :aid_sub
                               AND v.deleted_at IS NULL
                          ORDER BY v.fecha_aplicacion DESC, v.created_at DESC
                             LIMIT 1),
                           'SIN_CONTROL'
                       ),
                       updated_at = now()
                 WHERE id = :aid";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':aid_sub' => $animalId,
            ':aid'     => $animalId,
        ]);
    }
}
