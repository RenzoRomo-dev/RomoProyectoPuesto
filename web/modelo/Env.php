<?php
declare(strict_types=1);

namespace App\Modelo;

/**
 * Cargador liviano de variables desde el archivo .env (sin pisar las del sistema).
 */
final class Env
{
    /** @var array<string, string> Variables cargadas en memoria */
    private static array $vars = [];

    /** Indica si el archivo .env ya fue procesado */
    private static bool $cargado = false;

    /** Constructor privado: clase estática de utilidad */
    private function __construct() {}

    /**
     * Lee un archivo .env línea por línea (formato CLAVE=VALOR).
     */
    public static function cargar(string $rutaArchivo): void
    {
        if (self::$cargado) {
            return;
        }
        self::$cargado = true;

        if (!is_file($rutaArchivo) || !is_readable($rutaArchivo)) {
            return; // En producción puede no existir el archivo .env
        }

        $lineas = file($rutaArchivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lineas === false) {
            return;
        }

        foreach ($lineas as $linea) {
            $linea = trim($linea);
            // Ignorar comentarios o líneas sin '='
            if ($linea === '' || str_starts_with($linea, '#') || !str_contains($linea, '=')) {
                continue;
            }

            [$clave, $valor] = explode('=', $linea, 2);
            $clave = trim($clave);
            $valor = trim($valor, " \t\n\r\0\x0B\"'");

            self::$vars[$clave] = $valor;
        }
    }

    /**
     * Obtiene una variable de entorno o devuelve el valor por defecto.
     */
    public static function get(string $clave, string $defecto = ''): string
    {
        // 1) Variable del sistema operativo (Render / Docker)
        $valSistema = getenv($clave);
        if ($valSistema !== false && $valSistema !== '') {
            return (string) $valSistema;
        }

        // 2) Superglobal $_ENV
        if (isset($_ENV[$clave]) && $_ENV[$clave] !== '') {
            return (string) $_ENV[$clave];
        }

        // 3) Archivo .env local
        return self::$vars[$clave] ?? $defecto;
    }
}
