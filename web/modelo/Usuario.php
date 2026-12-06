<?php
declare(strict_types=1);

namespace App\Modelo;

/**
 * Usuario del sistema (ADMIN, PUESTERO o VETERINARIO).
 * Guarda estado de aprobación y contraseña hasheada con Bcrypt.
 */
final class Usuario extends EntidadBase
{
    public const ROL_ADMIN       = 'ADMIN';
    public const ROL_PUESTERO    = 'PUESTERO';
    public const ROL_VETERINARIO = 'VETERINARIO';

    public const ESTADO_PENDIENTE = 'PENDIENTE';
    public const ESTADO_ACTIVO    = 'ACTIVO';
    public const ESTADO_INACTIVO  = 'INACTIVO';

    public const ROLES_VALIDOS = [
        self::ROL_ADMIN,
        self::ROL_PUESTERO,
        self::ROL_VETERINARIO,
    ];

    public const ESTADOS_VALIDOS = [
        self::ESTADO_PENDIENTE,
        self::ESTADO_ACTIVO,
        self::ESTADO_INACTIVO,
    ];

    private string  $nombre;
    private string  $email;
    private string  $passwordHash;
    private string  $rol;
    private string  $estado;
    private ?string $creadoPor;

    /**
     * Construye una instancia de Usuario normalizando nombre y correo electrónico a minúsculas.
     */
    public function __construct(
        string  $id,
        string  $nombre,
        string  $email,
        string  $passwordHash,
        string  $rol,
        string  $estado = self::ESTADO_PENDIENTE,
        ?string $creadoPor = null,
        ?string $createdAt = null,
        ?string $updatedAt = null,
        ?string $deletedAt = null
    ) {
        parent::__construct($id, $createdAt, $updatedAt, $deletedAt);
        $this->nombre       = trim($nombre);
        $this->email        = strtolower(trim($email));
        $this->passwordHash = $passwordHash;
        $this->rol          = $rol;
        $this->estado       = $estado;
        $this->creadoPor    = $creadoPor;
    }

    /**
     * Genera un hash Bcrypt (algoritmo 2y con salt aleatorio incluido).
     */
    public static function hashearPassword(string $passwordPlano): string
    {
        return password_hash($passwordPlano, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /**
     * Verifica una contraseña en texto plano contra el hash almacenado.
     */
    public function verificarPassword(string $passwordPlano): bool
    {
        return password_verify($passwordPlano, $this->passwordHash);
    }

    /**
     * Construye una instancia de Usuario desde una fila PDO (hidratación).
     *
     * @param array<string, mixed> $fila
     */
    public static function desdeFila(array $fila): self
    {
        return new self(
            (string) $fila['id'],
            (string) $fila['nombre'],
            (string) $fila['email'],
            (string) $fila['password_hash'],
            (string) $fila['rol'],
            (string) $fila['estado'],
            isset($fila['creado_por']) ? (string) $fila['creado_por'] : null,
            isset($fila['created_at']) ? (string) $fila['created_at'] : null,
            isset($fila['updated_at']) ? (string) $fila['updated_at'] : null,
            isset($fila['deleted_at']) ? (string) $fila['deleted_at'] : null
        );
    }

    /**
     * Exponen los atributos del usuario y evalúan si la cuenta se encuentra activa o pendiente de aprobación.
     */
    public function getNombre(): string       { return $this->nombre; }
    public function getEmail(): string        { return $this->email; }
    public function getPasswordHash(): string { return $this->passwordHash; }
    public function getRol(): string          { return $this->rol; }
    public function getEstado(): string       { return $this->estado; }
    public function getCreadoPor(): ?string   { return $this->creadoPor; }
    public function estaActivo(): bool        { return $this->estado === self::ESTADO_ACTIVO && !$this->estaBorrado(); }
    public function estaPendiente(): bool     { return $this->estado === self::ESTADO_PENDIENTE && !$this->estaBorrado(); }

    /**
     * Exporta los campos del usuario (incluyendo password_hash para login offline en Java) como arreglo asociativo.
     */
    public function toArray(): array
    {
        return [
            'id'            => $this->id,
            'nombre'        => $this->nombre,
            'email'         => $this->email,
            'password_hash' => $this->passwordHash,
            'rol'           => $this->rol,
            'estado'        => $this->estado,
            'creado_por'    => $this->creadoPor,
            'created_at'    => $this->createdAt,
            'updated_at'    => $this->updatedAt,
            'deleted_at'    => $this->deletedAt,
        ];
    }
}
