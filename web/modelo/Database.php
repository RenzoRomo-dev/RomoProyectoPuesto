<?php
declare(strict_types=1);

namespace App\Modelo;

use PDO;
use PDOException;
use RuntimeException;

/**
 * Conexión PDO única (Singleton) hacia PostgreSQL en Supabase con SSL obligatorio.
 */
final class Database
{
    /** Única instancia de PDO durante el ciclo de vida del request */
    private static ?PDO $conexion = null;
    private static string $contextoUsuarioId  = '';
    private static string $contextoUsuarioRol = '';

    /** Constructor privado para impedir "new Database()" desde afuera */
    private function __construct() {}

    /**
     * Devuelve la conexión activa a PostgreSQL (la crea si aún no existe).
     *
     * @throws RuntimeException Si faltan credenciales o falla la conexión.
     */
    public static function getConexion(): PDO
    {
        if (self::$conexion instanceof PDO) {
            return self::$conexion;
        }

        $host    = Env::get('DB_HOST');
        $port    = Env::get('DB_PORT', '5432');
        $dbname  = Env::get('DB_NAME', 'postgres');
        $user    = Env::get('DB_USER');
        $pass    = Env::get('DB_PASS');
        $sslmode = Env::get('DB_SSLMODE', 'require');

        if ($host === '' || $user === '' || $pass === '') {
            throw new RuntimeException(
                'Faltan variables de conexión (DB_HOST, DB_USER, DB_PASS). ' .
                'Copiá web/.env.example como web/.env y completá tus datos de Supabase.'
            );
        }

        // DSN de PostgreSQL con SSL obligatorio (requerido por Supabase)
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s;sslmode=%s',
            $host,
            $port,
            $dbname,
            $sslmode
        );

        try {
            self::$conexion = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_TIMEOUT            => 10,
            ]);

            // Fijamos la zona horaria de la sesión SQL en Mendoza para que
            // current_date y las conversiones coincidan con el Puesto.
            self::$conexion->exec("SET TIME ZONE 'America/Argentina/Mendoza'");

            if (session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['usuario']['id'])) {
                self::establecerContextoUsuario(
                    (string) $_SESSION['usuario']['id'],
                    (string) ($_SESSION['usuario']['rol'] ?? '')
                );
            }

            return self::$conexion;
        } catch (PDOException $e) {
            // Nunca exponemos la contraseña ni el DSN completo al usuario final
            error_log('[Database] Error PDO: ' . $e->getMessage());
            throw new RuntimeException(
                'No se pudo conectar con la base de datos en la nube (Supabase). ' .
                'Detalle técnico: ' . $e->getMessage()
            );
        }
    }

    /**
     * Propagación de identidad de sesión hacia PostgreSQL (app.current_user_id y app.current_user_rol)
     * para que las políticas RLS y triggers de autoría en Supabase identifiquen al profesional conectado.
     */
    public static function establecerContextoUsuario(?string $usuarioId, ?string $rol): void
    {
        self::$contextoUsuarioId  = $usuarioId ?? '';
        self::$contextoUsuarioRol = $rol ?? '';

        if (!(self::$conexion instanceof PDO)) {
            return;
        }
        try {
            $stmt = self::$conexion->prepare(
                "SELECT set_config('app.current_user_id', :uid, false),
                        set_config('app.current_user_rol', :urol, false)"
            );
            $stmt->execute([
                ':uid'  => self::$contextoUsuarioId,
                ':urol' => self::$contextoUsuarioRol,
            ]);
        } catch (PDOException $e) {
            error_log('[Database] Error al configurar contexto RLS: ' . $e->getMessage());
        }
    }

    /**
     * Aplica el contexto RLS con ámbito local a la transacción actual (SET LOCAL / is_local = true),
     * garantizando compatibilidad tanto con Session Pooler (5432) como con Transaction Pooler (6543).
     */
    public static function aplicarContextoTransaccion(PDO $pdo): void
    {
        $uid  = self::$contextoUsuarioId;
        $urol = self::$contextoUsuarioRol;

        if ($uid === '' && session_status() === PHP_SESSION_ACTIVE && !empty($_SESSION['usuario']['id'])) {
            $uid  = (string) $_SESSION['usuario']['id'];
            $urol = (string) ($_SESSION['usuario']['rol'] ?? '');
        }
        if ($uid === '' && $urol === '') {
            return;
        }

        try {
            $stmt = $pdo->prepare(
                "SELECT set_config('app.current_user_id', :uid, true),
                        set_config('app.current_user_rol', :urol, true)"
            );
            $stmt->execute([
                ':uid'  => $uid,
                ':urol' => $urol,
            ]);
        } catch (PDOException $e) {
            error_log('[Database] Error al aplicar contexto RLS local en transacción: ' . $e->getMessage());
        }
    }
}
