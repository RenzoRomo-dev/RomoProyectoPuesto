<?php
declare(strict_types=1);

namespace App\Controlador;

/**
 * Generador y validador de identificadores únicos UUID v4.
 */
final class Uuid
{
    /** Expresión regular canónica para un UUID de 36 caracteres */
    public const REGEX = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    private function __construct() {}

    /**
     * Genera un UUID v4 aleatorio criptográficamente seguro.
     */
    public static function v4(): string
    {
        $bytes = random_bytes(16);
        // Bits de versión (0100 = v4) y variante RFC 4122 (10xx)
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * Comprueba si una cadena tiene formato UUID válido.
     */
    public static function esValido(?string $valor): bool
    {
        return $valor !== null && preg_match(self::REGEX, $valor) === 1;
    }
}
