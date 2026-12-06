<?php
declare(strict_types=1);

namespace App\Modelo;

use App\Modelo\Database;
use App\Modelo\Animal;
use PDO;

/**
 * Acceso a datos (CRUD, filtros por caravana/vacunación y stock) de la tabla animales.
 */
final class AnimalDao
{
    private PDO $db;

    /**
     * Inicializa el DAO inyectando la conexión PDO compartida o obteniéndola desde Database.
     */
    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConexion();
    }

    /**
     * Lista el conteo de stock por especie desde la vista SQL v_stock_por_especie.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarStockPorEspecie(): array
    {
        return $this->db->query('SELECT * FROM v_stock_por_especie ORDER BY especie')->fetchAll();
    }

    /**
     * Lista todas las especies activas (Vaca, Cabra, Caballo) con su regla
     * booleana requiere_peso.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarEspecies(): array
    {
        $sql = 'SELECT id, nombre, requiere_peso, descripcion
                  FROM especies
                 WHERE deleted_at IS NULL
              ORDER BY nombre ASC';
        return $this->db->query($sql)->fetchAll();
    }

    /**
     * Obtiene una especie por su UUID.
     *
     * @return array<string, mixed>|null
     */
    public function buscarEspeciePorId(string $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM especies WHERE id = :id AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /**
     * Resumen general de vacunación sobre los animales DISPONIBLES.
     * Usa subconsulta correlacionada EXISTS para determinar si tiene al
     * menos una vacuna aplicada cuya próxima dosis no esté vencida.
     *
     * @return array{disponibles:int, vacunados:int, faltan_vacunar:int, vendidos:int, muertos:int}
     */
    public function obtenerResumenSanitario(): array
    {
        $sql = "SELECT
                    COUNT(*) FILTER (WHERE a.estado = 'DISPONIBLE') AS disponibles,
                    COUNT(*) FILTER (
                        WHERE a.estado = 'DISPONIBLE'
                          AND EXISTS (
                              SELECT 1 FROM vacunaciones v
                               WHERE v.animal_id = a.id
                                 AND v.deleted_at IS NULL
                                 AND (v.proxima_dosis IS NULL OR v.proxima_dosis >= fn_fecha_local(now()))
                          )
                    ) AS vacunados,
                    COUNT(*) FILTER (
                        WHERE a.estado = 'DISPONIBLE'
                          AND NOT EXISTS (
                              SELECT 1 FROM vacunaciones v
                               WHERE v.animal_id = a.id
                                 AND v.deleted_at IS NULL
                                 AND (v.proxima_dosis IS NULL OR v.proxima_dosis >= fn_fecha_local(now()))
                          )
                    ) AS faltan_vacunar,
                    COUNT(*) FILTER (WHERE a.estado = 'VENDIDO') AS vendidos,
                    COUNT(*) FILTER (WHERE a.estado = 'MUERTO')  AS muertos
                FROM animales a
               WHERE a.deleted_at IS NULL";

        $fila = $this->db->query($sql)->fetch() ?: [];
        return [
            'disponibles'    => (int) ($fila['disponibles'] ?? 0),
            'vacunados'      => (int) ($fila['vacunados'] ?? 0),
            'faltan_vacunar' => (int) ($fila['faltan_vacunar'] ?? 0),
            'vendidos'       => (int) ($fila['vendidos'] ?? 0),
            'muertos'        => (int) ($fila['muertos'] ?? 0),
        ];
    }

    /**
     * Busca y filtra animales combinando:
     *  - $q: buscador por caravana (parcial o exacta, insensible a mayúsculas).
     *  - $especieId: UUID de especie (Vaca / Cabra / Caballo) o '' para todas.
     *  - $estado: DISPONIBLE | VENDIDO | MUERTO | TODOS.
     *  - $vacunacion: TODOS | VACUNADOS | FALTAN.
     *
     * Incluye JOIN con especies y usuarios + LATERAL / subconsultas para
     * traer la última vacuna aplicada y saber si está vacunado al día.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarConFiltros(
        string $q = '',
        string $especieId = '',
        string $estado = 'DISPONIBLE',
        string $vacunacion = 'TODOS'
    ): array {
        $condiciones = ['a.deleted_at IS NULL'];
        $params      = [];

        if (trim($q) !== '') {
            $condiciones[] = 'upper(a.caravana) LIKE upper(:q)';
            $params[':q']  = '%' . trim($q) . '%';
        }

        if ($especieId !== '') {
            $condiciones[]          = 'a.especie_id = :especie_id';
            $params[':especie_id']  = $especieId;
        }

        if ($estado !== '' && $estado !== 'TODOS') {
            $condiciones[]     = 'a.estado = :estado';
            $params[':estado'] = $estado;
        }

        // Expresión reutilizable: ¿tiene vacuna vigente hoy?
        $exprVacunaVigente = "EXISTS (
            SELECT 1 FROM vacunaciones v
             WHERE v.animal_id = a.id
               AND v.deleted_at IS NULL
               AND (v.proxima_dosis IS NULL OR v.proxima_dosis >= fn_fecha_local(now()))
        )";

        if ($vacunacion === 'VACUNADOS') {
            $condiciones[] = $exprVacunaVigente;
        } elseif ($vacunacion === 'FALTAN') {
            $condiciones[] = "NOT {$exprVacunaVigente}";
        }

        $where = implode(' AND ', $condiciones);

        $sql = "SELECT a.*,
                       e.nombre        AS especie_nombre,
                       e.requiere_peso AS especie_requiere_peso,
                       u.nombre        AS registrado_por_nombre,
                       ({$exprVacunaVigente}) AS tiene_vacuna_vigente,
                       (SELECT COUNT(*) FROM vacunaciones vc
                         WHERE vc.animal_id = a.id AND vc.deleted_at IS NULL) AS total_vacunas,
                       uv.vacuna           AS ultima_vacuna_nombre,
                       uv.fecha_aplicacion AS ultima_vacuna_fecha,
                       uv.proxima_dosis    AS ultima_vacuna_proxima
                  FROM animales a
                  JOIN especies e ON e.id = a.especie_id
                  JOIN usuarios u ON u.id = a.usuario_id
             LEFT JOIN LATERAL (
                       SELECT v2.vacuna, v2.fecha_aplicacion, v2.proxima_dosis
                         FROM vacunaciones v2
                        WHERE v2.animal_id = a.id
                          AND v2.deleted_at IS NULL
                     ORDER BY v2.fecha_aplicacion DESC, v2.created_at DESC
                        LIMIT 1
                  ) uv ON true
                 WHERE {$where}
              ORDER BY a.caravana ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Busca un animal por su ID con información de especie y vacunación.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorId(string $id): ?array
    {
        $sql = 'SELECT a.*,
                       e.nombre        AS especie_nombre,
                       e.requiere_peso AS especie_requiere_peso
                  FROM animales a
                  JOIN especies e ON e.id = a.especie_id
                 WHERE a.id = :id AND a.deleted_at IS NULL
                 LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /**
     * Busca un animal no borrado por su código de caravana exacto.
     *
     * @return array<string, mixed>|null
     */
    public function buscarPorCaravana(string $caravana): ?array
    {
        $sql = 'SELECT a.*, e.nombre AS especie_nombre, e.requiere_peso AS especie_requiere_peso
                  FROM animales a
                  JOIN especies e ON e.id = a.especie_id
                 WHERE upper(a.caravana) = upper(:caravana)
                   AND a.deleted_at IS NULL
                 LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':caravana' => trim($caravana)]);
        $fila = $stmt->fetch();
        return $fila ?: null;
    }

    /**
     * Alta de un nuevo animal (por nacimiento o ingreso al Puesto).
     */
    public function crear(Animal $a): void
    {
        $sql = 'INSERT INTO animales
                    (id, caravana, especie_id, usuario_id, sexo, fecha_nacimiento,
                     peso_kg, estado, estado_salud, fecha_baja, observaciones)
                VALUES
                    (:id, :caravana, :especie_id, :usuario_id, :sexo, :fecha_nacimiento,
                     :peso_kg, :estado, :estado_salud, :fecha_baja, :observaciones)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':id'               => $a->getId(),
            ':caravana'         => $a->getCaravana(),
            ':especie_id'       => $a->getEspecieId(),
            ':usuario_id'       => $a->getUsuarioId(),
            ':sexo'             => $a->getSexo(),
            ':fecha_nacimiento' => $a->getFechaNacimiento(),
            ':peso_kg'          => $a->getPesoKg(),
            ':estado'           => $a->getEstado(),
            ':estado_salud'     => $a->getEstadoSalud(),
            ':fecha_baja'       => $a->getFechaBaja(),
            ':observaciones'    => $a->getObservaciones(),
        ]);
    }

    /**
     * Actualiza los datos de un animal (caravana, especie, sexo, fecha de
     * nacimiento, peso en kg antes de vender, estado Disponible/Muerto y
     * observaciones).
     */
    public function actualizar(
        string  $id,
        string  $caravana,
        string  $especieId,
        string  $sexo,
        string  $fechaNacimiento,
        ?float  $pesoKg,
        string  $estado,
        ?string $fechaBaja,
        ?string $observaciones
    ): void {
        $sql = 'UPDATE animales
                   SET caravana         = :caravana,
                       especie_id       = :especie_id,
                       sexo             = :sexo,
                       fecha_nacimiento = :fecha_nacimiento,
                       peso_kg          = :peso_kg,
                       estado           = :estado,
                       fecha_baja       = :fecha_baja,
                       observaciones    = :observaciones,
                       updated_at       = now()
                 WHERE id = :id AND deleted_at IS NULL';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':id'               => $id,
            ':caravana'         => strtoupper(trim($caravana)),
            ':especie_id'       => $especieId,
            ':sexo'             => strtoupper(trim($sexo)),
            ':fecha_nacimiento' => $fechaNacimiento,
            ':peso_kg'          => $pesoKg,
            ':estado'           => $estado,
            ':fecha_baja'       => $fechaBaja,
            ':observaciones'    => $observaciones !== null && trim($observaciones) !== '' ? trim($observaciones) : null,
        ]);
    }

    /**
     * Registra la baja por muerte de un animal disponible.
     */
    public function registrarMuerte(string $id, string $fechaMuerte, ?string $motivo): void
    {
        $sql = "UPDATE animales
                   SET estado        = 'MUERTO',
                       fecha_baja    = :fecha_baja,
                       observaciones = COALESCE(:motivo, observaciones),
                       updated_at    = now()
                 WHERE id = :id AND deleted_at IS NULL AND estado = 'DISPONIBLE'";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':id'         => $id,
            ':fecha_baja' => $fechaMuerte,
            ':motivo'     => $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null,
        ]);
    }

    /**
     * Borrado lógico (por si se cargó una caravana por error y nunca fue vendida).
     */
    public function eliminarLogico(string $id): void
    {
        $sql = "UPDATE animales
                   SET deleted_at = now(),
                       updated_at = now()
                 WHERE id = :id AND deleted_at IS NULL AND estado <> 'VENDIDO'";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
    }
}
