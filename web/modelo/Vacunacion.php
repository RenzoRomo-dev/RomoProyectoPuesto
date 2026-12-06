<?php
declare(strict_types=1);

namespace App\Modelo;

use DateTimeImmutable;

/**
 * Entidad de control sanitario y vacunación (autoría exclusiva de VETERINARIO).
 */
final class Vacunacion extends EntidadBase
{
    public const ESTADOS_SALUD_RESULTANTES = [
        Animal::SALUD_SANO,
        Animal::SALUD_EN_OBSERVACION,
        Animal::SALUD_ENFERMO,
    ];

    /**
     * Catálogo de vacunas disponibles según la especie del animal, con su recurrencia estándar en meses.
     */
    public const VACUNAS_POR_ESPECIE = [
        'Caprino' => [
            ['nombre' => 'Brucella melitensis',    'meses_recurrencia' => 12, 'obligatoria' => true],
            ['nombre' => 'Vacunación obligatoria', 'meses_recurrencia' => 6,  'obligatoria' => true],
            ['nombre' => 'Carbunclo bacteridiano', 'meses_recurrencia' => 12, 'obligatoria' => true],
            ['nombre' => 'Ectima contagioso',      'meses_recurrencia' => 12, 'obligatoria' => false],
        ],
        'Bovino' => [
            ['nombre' => 'Fiebre Aftosa',          'meses_recurrencia' => 6,  'obligatoria' => true],
            ['nombre' => 'Vacunación obligatoria', 'meses_recurrencia' => 6,  'obligatoria' => true],
            ['nombre' => 'Brucelosis bovina',      'meses_recurrencia' => 12, 'obligatoria' => true],
            ['nombre' => 'Carbunclo bacteridiano', 'meses_recurrencia' => 12, 'obligatoria' => true],
            ['nombre' => 'Mancha y Gangrena',      'meses_recurrencia' => 12, 'obligatoria' => false],
        ],
        'Equino' => [
            ['nombre' => 'Encefalomielitis equina', 'meses_recurrencia' => 12, 'obligatoria' => true],
            ['nombre' => 'Vacunación obligatoria',  'meses_recurrencia' => 12, 'obligatoria' => true],
            ['nombre' => 'Influenza equina',        'meses_recurrencia' => 6,  'obligatoria' => true],
            ['nombre' => 'Tétanos',                 'meses_recurrencia' => 12, 'obligatoria' => false],
        ],
    ];

    private string  $animalId;
    private string  $veterinarioId;
    private string  $vacuna;
    private string  $fechaAplicacion;
    private ?string $proximaDosis;
    private string  $estadoSaludResultante;
    private ?string $observaciones;
    private bool    $esRecurrente;

    /**
     * Inicializa el registro sanitario saneando el nombre de la vacuna y valores opcionales de próxima dosis u observaciones.
     */
    public function __construct(
        string  $id,
        string  $animalId,
        string  $veterinarioId,
        string  $vacuna,
        string  $fechaAplicacion,
        ?string $proximaDosis,
        string  $estadoSaludResultante,
        ?string $observaciones = null,
        ?string $createdAt = null,
        ?string $updatedAt = null,
        ?string $deletedAt = null,
        bool    $esRecurrente = true
    ) {
        parent::__construct($id, $createdAt, $updatedAt, $deletedAt);
        $this->animalId              = $animalId;
        $this->veterinarioId         = $veterinarioId;
        $this->vacuna                = trim($vacuna);
        $this->fechaAplicacion       = $fechaAplicacion;
        $this->proximaDosis          = $proximaDosis !== null && trim($proximaDosis) !== '' ? trim($proximaDosis) : null;
        $this->estadoSaludResultante = $estadoSaludResultante;
        $this->observaciones         = $observaciones !== null && trim($observaciones) !== '' ? trim($observaciones) : null;
        $this->esRecurrente          = $esRecurrente;
    }

    /**
     * Normaliza texto a minúsculas de forma segura aunque no esté habilitada la extensión mbstring.
     */
    private static function aMinusculas(string $texto): string
    {
        return function_exists('mb_strtolower')
            ? mb_strtolower($texto, 'UTF-8')
            : strtolower($texto);
    }

    /**
     * Devuelve la cantidad de meses estándar de recurrencia según la especie y nombre de la vacuna.
     */
    public static function obtenerMesesRecurrencia(string $vacuna, ?string $especie = null): int
    {
        $vacNorm = self::aMinusculas(trim($vacuna));
        if ($especie !== null && isset(self::VACUNAS_POR_ESPECIE[$especie])) {
            foreach (self::VACUNAS_POR_ESPECIE[$especie] as $item) {
                if (self::aMinusculas($item['nombre']) === $vacNorm) {
                    return (int) $item['meses_recurrencia'];
                }
            }
        }
        foreach (self::VACUNAS_POR_ESPECIE as $lista) {
            foreach ($lista as $item) {
                if (self::aMinusculas($item['nombre']) === $vacNorm) {
                    return (int) $item['meses_recurrencia'];
                }
            }
        }
        if (str_contains($vacNorm, 'aftosa') || str_contains($vacNorm, 'obligatoria') || str_contains($vacNorm, 'influenza')) {
            return 6;
        }
        return 12;
    }

    /**
     * Calcula automáticamente la fecha de próxima aplicación para vacunas recurrentes.
     */
    public static function calcularProximaFecha(
        string  $fechaAplicacion,
        string  $vacuna,
        ?string $especie = null,
        ?int    $mesesCustom = null
    ): string {
        $meses = ($mesesCustom !== null && $mesesCustom > 0)
            ? $mesesCustom
            : self::obtenerMesesRecurrencia($vacuna, $especie);
        $base = new DateTimeImmutable($fechaAplicacion);
        return $base->modify("+{$meses} months")->format('Y-m-d');
    }

    /**
     * Calcula las fechas exactas en que se disparan las alertas (1 mes antes y 1 semana antes).
     *
     * @return array{alerta_1_mes:string, alerta_1_semana:string}
     */
    public static function calcularFechasAlerta(string $proximaDosis): array
    {
        $limite = new DateTimeImmutable($proximaDosis);
        return [
            'alerta_1_mes'    => $limite->modify('-1 month')->format('Y-m-d'),
            'alerta_1_semana' => $limite->modify('-7 days')->format('Y-m-d'),
        ];
    }

    /**
     * Exponen las propiedades de solo lectura de la vacunación aplicada.
     */
    public function getAnimalId(): string              { return $this->animalId; }
    public function getVeterinarioId(): string         { return $this->veterinarioId; }
    public function getVacuna(): string                { return $this->vacuna; }
    public function getFechaAplicacion(): string       { return $this->fechaAplicacion; }
    public function getProximaDosis(): ?string         { return $this->proximaDosis; }
    public function getEstadoSaludResultante(): string { return $this->estadoSaludResultante; }
    public function getObservaciones(): ?string        { return $this->observaciones; }
    public function isEsRecurrente(): bool             { return $this->esRecurrente; }

    /**
     * Serializa el registro de vacunación como arreglo asociativo para intercambio JSON.
     */
    public function toArray(): array
    {
        return [
            'id'                      => $this->id,
            'animal_id'               => $this->animalId,
            'veterinario_id'          => $this->veterinarioId,
            'vacuna'                  => $this->vacuna,
            'es_recurrente'           => $this->esRecurrente,
            'fecha_aplicacion'        => $this->fechaAplicacion,
            'proxima_dosis'           => $this->proximaDosis,
            'estado_salud_resultante' => $this->estadoSaludResultante,
            'observaciones'           => $this->observaciones,
            'created_at'              => $this->createdAt,
            'updated_at'              => $this->updatedAt,
            'deleted_at'              => $this->deletedAt,
        ];
    }
}
