<?php
declare(strict_types=1);

namespace App\Modelo;

use App\Modelo\Database;
use App\Modelo\Usuario;
use PDO;

/**
 * Acceso a datos CRUD de usuarios con sentencias preparadas PDO y borrado lógico.
 */
final class UsuarioDao
{
    private PDO $db;

    /**
     * Inicializa el DAO reutilizando una instancia PDO existente o solicitando la conexión Singleton.
     */
    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConexion();
    }

    /**
     * ¿Existe al menos un usuario no borrado en la tabla?
     * Si devuelve FALSE, el próximo en registrarse será automáticamente
     * ADMIN y ACTIVO (tanto en PHP como en el trigger de PostgreSQL).
     */
    public function existeAlgunUsuario(): bool
    {
        $stmt = $this->db->query('SELECT EXISTS (SELECT 1 FROM usuarios WHERE deleted_at IS NULL) AS hay');
        $fila = $stmt->fetch();
        return (bool) ($fila['hay'] ?? false);
    }

    /**
     * Cantidad de solicitudes de registro en estado PENDIENTE.
     * Se muestra como notificación en la barra del Administrador.
     */
    public function contarPendientes(): int
    {
        $stmt = $this->db->query(
            "SELECT COUNT(*) AS c FROM usuarios WHERE estado = 'PENDIENTE' AND deleted_at IS NULL"
        );
        $fila = $stmt->fetch();
        return (int) ($fila['c'] ?? 0);
    }

    /**
     * Busca un usuario no borrado por su email (insensible a mayúsculas).
     */
    public function buscarPorEmail(string $email): ?Usuario
    {
        $sql = 'SELECT * FROM usuarios
                 WHERE lower(email) = lower(:email)
                   AND deleted_at IS NULL
                 LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':email' => trim($email)]);
        $fila = $stmt->fetch();

        return $fila ? Usuario::desdeFila($fila) : null;
    }

    /**
     * Busca un usuario activo o pendiente por su UUID único descartando registros con borrado lógico.
     */
    public function buscarPorId(string $id): ?Usuario
    {
        $sql = 'SELECT * FROM usuarios WHERE id = :id AND deleted_at IS NULL LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        $fila = $stmt->fetch();

        return $fila ? Usuario::desdeFila($fila) : null;
    }

    /**
     * Lista todos los usuarios no borrados, poniendo primero las
     * solicitudes PENDIENTES para que el Administrador las vea arriba.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listarTodos(): array
    {
        $sql = "SELECT u.*,
                       adm.nombre AS verificado_por_nombre
                  FROM usuarios u
             LEFT JOIN usuarios adm ON adm.id = u.creado_por
                 WHERE u.deleted_at IS NULL
              ORDER BY (CASE WHEN u.estado = 'PENDIENTE' THEN 0
                             WHEN u.estado = 'ACTIVO'    THEN 1
                             ELSE 2 END),
                       u.created_at DESC";
        return $this->db->query($sql)->fetchAll();
    }

    /**
     * Inserta un nuevo usuario (su contraseña ya viene encriptada con Bcrypt).
     *  - Si es el 1° usuario de la base: el trigger fn_usuarios_alta()
     *    le asigna rol = 'ADMIN' y estado = 'ACTIVO'.
     *  - Si ya existe el Admin: el trigger fuerza estado = 'PENDIENTE'
     *    hasta que el Admin lo apruebe.
     */
    public function crear(Usuario $u): void
    {
        $sql = 'INSERT INTO usuarios (id, nombre, email, password_hash, rol, estado, creado_por)
                VALUES (:id, :nombre, :email, :hash, :rol, :estado, :creado_por)';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':id'         => $u->getId(),
            ':nombre'     => $u->getNombre(),
            ':email'      => $u->getEmail(),
            ':hash'       => $u->getPasswordHash(),
            ':rol'        => $u->getRol(),
            ':estado'     => $u->getEstado(),
            ':creado_por' => $u->getCreadoPor(),
        ]);
    }

    /**
     * El Administrador aprueba/modifica el rol y estado de un usuario,
     * dejando constancia en creado_por de qué Admin lo verificó.
     */
    public function actualizarPorAdmin(
        string $idUsuario,
        string $rol,
        string $estado,
        string $adminId
    ): void {
        $sql = 'UPDATE usuarios
                   SET rol        = :rol,
                       estado     = :estado,
                       creado_por = COALESCE(creado_por, :admin_id),
                       updated_at = now()
                 WHERE id = :id AND deleted_at IS NULL';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':id'       => $idUsuario,
            ':rol'      => $rol,
            ':estado'   => $estado,
            ':admin_id' => $adminId,
        ]);
    }

    /**
     * Borrado lógico (soft delete) para rechazar una solicitud o eliminar
     * un usuario. Libera su email (gracias al índice parcial WHERE deleted_at IS NULL)
     * y se propaga a la aplicación Java en el próximo sync.
     */
    public function eliminarLogico(string $idUsuario): void
    {
        $sql = "UPDATE usuarios
                   SET estado     = 'INACTIVO',
                       deleted_at = now(),
                       updated_at = now()
                 WHERE id = :id AND deleted_at IS NULL";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $idUsuario]);
    }
}
