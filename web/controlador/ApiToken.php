<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Modelo\Env;
use App\Modelo\Usuario;

/**
 * Emisión y verificación de tokens firmados con HMAC-SHA256 para la app Java.
 */
final class ApiToken
{
    /** Duración del token: 7 días (pensado para el Puesto) */
    private const TTL_SEGUNDOS = 604800;

    private function __construct() {}

    /**
     * Genera un token firmado para el usuario autenticado.
     */
    public static function emitir(Usuario $u): string
    {
        $payload = [
            'sub'    => $u->getId(),
            'nombre' => $u->getNombre(),
            'email'  => $u->getEmail(),
            'rol'    => $u->getRol(),
            'exp'    => time() + self::TTL_SEGUNDOS,
        ];

        $b64 = self::b64Encode((string) json_encode($payload, JSON_UNESCAPED_UNICODE));
        $sig = self::b64Encode(hash_hmac('sha256', $b64, self::secret(), true));

        return $b64 . '.' . $sig;
    }

    /**
     * Verifica la firma y la expiración del token recibido en el header
     * Authorization: Bearer <token>.
     *
     * @return array{sub:string,nombre:string,email:string,rol:string,exp:int}|null
     */
    public static function verificar(?string $token): ?array
    {
        if ($token === null || !str_contains($token, '.')) {
            return null;
        }

        [$b64, $sigRecibida] = explode('.', $token, 2);
        $sigEsperada = self::b64Encode(hash_hmac('sha256', $b64, self::secret(), true));

        if (!hash_equals($sigEsperada, $sigRecibida)) {
            return null;
        }

        $json = self::b64Decode($b64);
        $data = json_decode($json, true);
        if (!is_array($data) || empty($data['sub']) || empty($data['exp'])) {
            return null;
        }

        if ((int) $data['exp'] < time()) {
            return null;
        }

        return $data;
    }

    /**
     * Extrae el token del encabezado HTTP (X-Api-Token o Authorization: Bearer ...)
     * o del parámetro GET/POST ?token=... (compatible con Apache en Render).
     */
    public static function desdeHeaderHttp(): ?string
    {
        if (!empty($_SERVER['HTTP_X_API_TOKEN'])) {
            return trim((string) $_SERVER['HTTP_X_API_TOKEN']);
        }

        $header = $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if ($header === '' && function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
            if (is_array($headers)) {
                foreach ($headers as $k => $v) {
                    if (strcasecmp((string) $k, 'Authorization') === 0) {
                        $header = (string) $v;
                        break;
                    }
                    if (strcasecmp((string) $k, 'X-Api-Token') === 0 && trim((string) $v) !== '') {
                        return trim((string) $v);
                    }
                }
            }
        }

        if (preg_match('/^Bearer\s+(.+)$/i', trim((string) $header), $m) === 1) {
            return trim($m[1]);
        }

        if (!empty($_GET['token'])) {
            return trim((string) $_GET['token']);
        }

        return null;
    }

    /**
     * Obtiene la clave secreta configurada en APP_SECRET para firmar y verificar los tokens HMAC.
     */
    private static function secret(): string
    {
        return Env::get('APP_SECRET', 'clave_por_defecto_proyecto_puesto_2026_segura');
    }

    /**
     * Codifica bytes binarios a Base64URL sin caracteres de relleno para transportarlos en cabeceras HTTP.
     */
    private static function b64Encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * Decodifica una cadena en Base64URL restaurando el relleno faltante antes de convertirla a texto binario.
     */
    private static function b64Decode(string $b64): string
    {
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }
        return (string) base64_decode(strtr($b64, '-_', '+/'));
    }
}
