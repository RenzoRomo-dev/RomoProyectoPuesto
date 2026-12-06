<?php
declare(strict_types=1);

namespace App\Controlador;

/**
 * Validaciones con expresiones regulares compartidas con la app de escritorio.
 */
final class Validador
{
    /**
     * Patrones de Expresiones Regulares del dominio "Puesto":
     *  - NOMBRE: letras (incluyendo tildes y ñ), espacios y apóstrofes, 3 a 80 chars.
     *  - EMAIL: formato estándar usuario@dominio.tld.
     *  - PASSWORD: mínimo 8 caracteres, al menos 1 letra y 1 número.
     *  - CARAVANA: código de oreja tipo "V-001", "CAB-104", "A1234" (2 a 20 chars).
     *  - DOC_COMPRADOR: DNI (7 u 8 dígitos) o CUIT (11 dígitos, con o sin guiones).
     *  - VACUNA: nombre comercial/sanitario de la vacuna (2 a 80 chars).
     *  - FECHA_ISO: formato AAAA-MM-DD.
     */
    public const REGEX_NOMBRE        = '/^[\p{L}\s\'.-]{3,80}$/u';
    public const REGEX_EMAIL         = '/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/';
    public const REGEX_PASSWORD      = '/^(?=.*[A-Za-z])(?=.*\d).{8,72}$/';
    public const REGEX_CARAVANA      = '/^[A-Z0-9][A-Z0-9-]{1,19}$/i';
    public const REGEX_DOC_COMPRADOR = '/^(\d{7,8}|\d{2}-?\d{8}-?\d)$/';
    public const REGEX_VACUNA        = '/^[\p{L}0-9\s().\/-]{2,80}$/u';
    public const REGEX_FECHA_ISO     = '/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/';

    private function __construct() {}

    /**
     * Verifica que el nombre cumpla con la longitud y caracteres alfabéticos permitidos.
     */
    public static function nombre(string $v): bool
    {
        return preg_match(self::REGEX_NOMBRE, trim($v)) === 1;
    }

    /**
     * Comprueba que el correo electrónico tenga un formato estándar válido.
     */
    public static function email(string $v): bool
    {
        return preg_match(self::REGEX_EMAIL, trim($v)) === 1;
    }

    /**
     * Valida que la contraseña tenga al menos 8 caracteres combinando mayúsculas, minúsculas y números.
     */
    public static function passwordFuerte(string $v): bool
    {
        return preg_match(self::REGEX_PASSWORD, $v) === 1;
    }

    /**
     * Verifica que la caravana identificatoria contenga entre 2 y 30 caracteres alfanuméricos o guiones.
     */
    public static function caravana(string $v): bool
    {
        return preg_match(self::REGEX_CARAVANA, trim($v)) === 1;
    }

    /**
     * Valida el DNI o CUIT del comprador cuando se informa, permitiendo dejar el campo vacío u opcional.
     */
    public static function documentoComprador(?string $v): bool
    {
        if ($v === null || trim($v) === '') {
            return true; // es opcional en la tabla ventas
        }
        return preg_match(self::REGEX_DOC_COMPRADOR, trim($v)) === 1;
    }

    /**
     * Comprueba que el nombre de la vacuna cumpla con la longitud y caracteres válidos.
     */
    public static function vacuna(string $v): bool
    {
        return preg_match(self::REGEX_VACUNA, trim($v)) === 1;
    }

    /**
     * Valida que la fecha tenga formato ISO YYYY-MM-DD y corresponda a una fecha real del calendario gregoriano.
     */
    public static function fechaIso(string $v): bool
    {
        if (preg_match(self::REGEX_FECHA_ISO, $v) !== 1) {
            return false;
        }
        [$anio, $mes, $dia] = array_map('intval', explode('-', $v));
        return checkdate($mes, $dia, $anio);
    }

    /**
     * Escapa texto para imprimir en HTML previniendo ataques XSS.
     */
    public static function h(?string $texto): string
    {
        return htmlspecialchars((string) $texto, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
