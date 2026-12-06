<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Modelo\Usuario;

/**
 * Manejo de sesión PHP, cookies HttpOnly, tokens CSRF y control de acceso por rol.
 */
final class Session
{
    private function __construct() {}

    /**
     * Inicia la sesión PHP con parámetros endurecidos.
     */
    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $esHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_name('PUESTO_SESSID');
        session_set_cookie_params([
            'lifetime' => 0,          // Expira al cerrar el navegador
            'path'     => '/',
            'secure'   => $esHttps,   // En producción HTTPS solo viaja cifrada
            'httponly' => true,       // Inaccesible desde document.cookie (anti-XSS)
            'samesite' => 'Lax',
        ]);

        session_start();

        // Generar token CSRF si aún no existe en la sesión
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    /**
     * Guarda los datos del usuario autenticado y regenera el ID de sesión.
     */
    public static function login(Usuario $u): void
    {
        self::iniciar();
        session_regenerate_id(true);

        $_SESSION['usuario'] = [
            'id'     => $u->getId(),
            'nombre' => $u->getNombre(),
            'email'  => $u->getEmail(),
            'rol'    => $u->getRol(),
        ];

        \App\Modelo\Database::establecerContextoUsuario($u->getId(), $u->getRol());
    }

    /**
     * Destruye por completo la sesión y su cookie.
     */
    public static function cerrar(): void
    {
        self::iniciar();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $p['path'],
                $p['domain'],
                (bool) $p['secure'],
                (bool) $p['httponly']
            );
        }
        session_destroy();
    }

    /**
     * Devuelve los datos del usuario logueado o null si no hay sesión.
     *
     * @return array{id:string,nombre:string,email:string,rol:string}|null
     */
    public static function usuario(): ?array
    {
        self::iniciar();
        return $_SESSION['usuario'] ?? null;
    }

    /**
     * Indica si existe un usuario autenticado almacenado en la sesión PHP actual.
     */
    public static function estaAutenticado(): bool
    {
        return self::usuario() !== null;
    }

    /**
     * Exige que el usuario haya iniciado sesión; si no, redirige al login.
     */
    public static function exigirLogin(): void
    {
        if (!self::estaAutenticado()) {
            self::setFlash('warning', 'Debés iniciar sesión para acceder al sistema.');
            header('Location: index.php?r=login');
            exit;
        }
    }

    /**
     * Exige que el usuario tenga uno de los roles permitidos.
     *
     * @param string[] $rolesPermitidos Ej: ['ADMIN', 'PUESTERO']
     */
    public static function exigirRol(array $rolesPermitidos): void
    {
        self::exigirLogin();
        $rolActual = self::usuario()['rol'] ?? '';

        if (!in_array($rolActual, $rolesPermitidos, true)) {
            http_response_code(403);
            self::setFlash('danger', 'No tenés permisos para realizar esta acción (Rol actual: ' . $rolActual . ').');
            header('Location: index.php?r=dashboard');
            exit;
        }
    }

    // Mensajes Flash (duran una sola petición, para alertas Bootstrap)

    /**
     * Almacena un mensaje flash temporal (éxito, advertencia o error) para mostrarlo tras la próxima redirección.
     */
    public static function setFlash(string $tipo, string $mensaje): void
    {
        self::iniciar();
        $_SESSION['flash'] = ['tipo' => $tipo, 'mensaje' => $mensaje];
    }

    /**
     * Recupera y elimina de la sesión el mensaje flash pendiente para renderizarlo una sola vez.
     *
     * @return array{tipo:string,mensaje:string}|null
     */
    public static function getFlash(): ?array
    {
        self::iniciar();
        $flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        return $flash;
    }

    // Protección CSRF para formularios POST

    /**
     * Devuelve el token anti-CSRF vigente de la sesión actual para insertarlo en formularios POST.
     */
    public static function csrfToken(): string
    {
        self::iniciar();
        return (string) $_SESSION['csrf_token'];
    }

    /**
     * Compara en tiempo constante el token CSRF enviado por el formulario contra el almacenado en sesión.
     */
    public static function verificarCsrf(?string $tokenRecibido): bool
    {
        self::iniciar();
        return is_string($tokenRecibido)
            && hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $tokenRecibido);
    }
}
