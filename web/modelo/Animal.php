<?php
declare(strict_types=1);

namespace App\Modelo;

use DateTimeImmutable;

/**
 * Entidad de dominio para un animal del puesto (caravana, especie, peso y salud).
 */
final class Animal extends EntidadBase
{
    public const ESTADO_DISPONIBLE = 'DISPONIBLE';
    public const ESTADO_VENDIDO    = 'VENDIDO';
    public const ESTADO_MUERTO     = 'MUERTO';

    public const ESTADOS_VALIDOS = [
        self::ESTADO_DISPONIBLE,
        self::ESTADO_VENDIDO,
        self::ESTADO_MUERTO,
    ];

    public const SALUD_SIN_CONTROL    = 'SIN_CONTROL';
    public const SALUD_SANO           = 'SANO';
    public const SALUD_EN_OBSERVACION = 'EN_OBSERVACION';
    public const SALUD_ENFERMO        = 'ENFERMO';

    private string  $caravana;
    private string  $especieId;
    private string  $usuarioId;
    private string  $sexo;
    private string  $fechaNacimiento;
    private ?float  $pesoKg;
    private string  $estado;
    private string  $estadoSalud;
    private ?string $fechaBaja;
    private ?string $observaciones;

    /**
     * Construye una instancia de Animal normalizando caravana/sexo a mayúsculas y limpiando observaciones vacías.
     */
    public function __construct(
        string  $id,
        string  $caravana,
        string  $especieId,
        string  $usuarioId,
        string  $sexo,
        string  $fechaNacimiento,
        ?float  $pesoKg,
        string  $estado = self::ESTADO_DISPONIBLE,
        string  $estadoSalud = self::SALUD_SIN_CONTROL,
        ?string $fechaBaja = null,
        ?string $observaciones = null,
        ?string $createdAt = null,
        ?string $updatedAt = null,
        ?string $deletedAt = null
    ) {
        parent::__construct($id, $createdAt, $updatedAt, $deletedAt);
        $this->caravana        = strtoupper(trim($caravana));
        $this->especieId       = $especieId;
        $this->usuarioId       = $usuarioId;
        $this->sexo            = strtoupper(trim($sexo));
        $this->fechaNacimiento = $fechaNacimiento;
        $this->pesoKg          = $pesoKg;
        $this->estado          = $estado;
        $this->estadoSalud     = $estadoSalud;
        $this->fechaBaja       = $fechaBaja;
        $this->observaciones   = $observaciones !== null && trim($observaciones) !== ''
            ? trim($observaciones)
            : null;
    }

    /**
     * Calcula la edad en meses cumplidos (entre fecha_nacimiento y hoy, o
     * hasta fecha_baja si el animal fue vendido/murió).
     */
    public static function calcularEdadMeses(string $fechaNac, ?string $fechaRef = null): int
    {
        $nac = new DateTimeImmutable($fechaNac);
        $fin = $fechaRef ? new DateTimeImmutable($fechaRef) : new DateTimeImmutable('today');
        if ($fin < $nac) {
            return 0;
        }
        $diff = $nac->diff($fin);
        return ($diff->y * 12) + $diff->m;
    }

    /**
     * Formatea los meses en un texto legible (ej: "1 año 2 m" o "5 meses").
     */
    public static function formatearEdad(string $fechaNac, ?string $fechaRef = null): string
    {
        $meses = self::calcularEdadMeses($fechaNac, $fechaRef);
        if ($meses < 12) {
            return $meses . ($meses === 1 ? ' mes' : ' meses');
        }
        $anios = intdiv($meses, 12);
        $resto = $meses % 12;
        $txt   = $anios . ($anios === 1 ? ' año' : ' años');
        return $resto > 0 ? "{$txt} {$resto} m" : $txt;
    }

    /**
     * Exponen los atributos encapsulados de solo lectura del animal.
     */
    public function getCaravana(): string        { return $this->caravana; }
    public function getEspecieId(): string       { return $this->especieId; }
    public function getUsuarioId(): string       { return $this->usuarioId; }
    public function getSexo(): string            { return $this->sexo; }
    public function getFechaNacimiento(): string { return $this->fechaNacimiento; }
    public function getPesoKg(): ?float          { return $this->pesoKg; }
    public function getEstado(): string          { return $this->estado; }
    public function getEstadoSalud(): string     { return $this->estadoSalud; }
    public function getFechaBaja(): ?string      { return $this->fechaBaja; }
    public function getObservaciones(): ?string  { return $this->observaciones; }

    /**
     * Implementación polimórfica que exporta las propiedades del animal como arreglo asociativo para respuestas JSON.
     */
    public function toArray(): array
    {
        return [
            'id'               => $this->id,
            'caravana'         => $this->caravana,
            'especie_id'       => $this->especieId,
            'usuario_id'       => $this->usuarioId,
            'sexo'             => $this->sexo,
            'fecha_nacimiento' => $this->fechaNacimiento,
            'peso_kg'          => $this->pesoKg,
            'estado'           => $this->estado,
            'estado_salud'     => $this->estadoSalud,
            'fecha_baja'       => $this->fechaBaja,
            'observaciones'    => $this->observaciones,
            'created_at'       => $this->createdAt,
            'updated_at'       => $this->updatedAt,
            'deleted_at'       => $this->deletedAt,
        ];
    }
}
