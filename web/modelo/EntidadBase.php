<?php
declare(strict_types=1);

namespace App\Modelo;

/**
 * Clase base abstracta para las entidades del modelo (id UUID y fechas de auditoría).
 */
abstract class EntidadBase
{
    protected string  $id;
    protected ?string $createdAt;
    protected ?string $updatedAt;
    protected ?string $deletedAt;

    /**
     * Inicializa los metadatos comunes de identidad UUID y marcas temporales de auditoría.
     */
    public function __construct(
        string  $id,
        ?string $createdAt = null,
        ?string $updatedAt = null,
        ?string $deletedAt = null
    ) {
        $this->id        = $id;
        $this->createdAt = $createdAt;
        $this->updatedAt = $updatedAt;
        $this->deletedAt = $deletedAt;
    }

    /**
     * Devuelve el UUID único de la entidad y verifica si posee marca de borrado lógico.
     */
    public function getId(): string         { return $this->id; }

    public function estaBorrado(): bool
    {
        return $this->deletedAt !== null;
    }

    /**
     * Método polimórfico: cada subclase exporta sus atributos como array
     * asociativo para la serialización JSON de la API de sincronización.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(): array;
}
