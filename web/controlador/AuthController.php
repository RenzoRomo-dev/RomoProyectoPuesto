<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Controlador\Session;
use App\Controlador\Uuid;
use App\Controlador\Validador;
use App\Modelo\UsuarioDao;
use App\Modelo\Usuario;
use PDOException;

/**
 * Controlador de login, registro (1° usuario = ADMIN, siguientes = PENDIENTE)
 * y aprobación de cuentas por parte del Administrador.
 */
final class AuthController
{
    private UsuarioDao $usuarioDao;

    /**
     * Inicializa el controlador de autenticación con su acceso a datos de usuarios.
     */
    public function __construct(?UsuarioDao $usuarioDao = null)
    {
        $this->usuarioDao = $usuarioDao ?? new UsuarioDao();
    }

    /**
     * Muestra la pantalla de Login. Si todavía no hay ningún usuario en
     * la base de datos, lleva directo al formulario de registro avisando
     * que esa primera cuenta será el Administrador.
     */
    public function mostrarLogin(): void
    {
        if (Session::estaAutenticado()) {
            header('Location: index.php?r=dashboard');
            exit;
        }

        if (!$this->usuarioDao->existeAlgunUsuario()) {
            header('Location: index.php?r=registro');
            exit;
        }

        $titulo = 'Iniciar Sesión';
        require __DIR__ . '/../vista/auth/login.php';
    }

    /**
     * Procesa el formulario POST de Login.
     */
    public function procesarLogin(): void
    {
        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Sesión expirada o token CSRF inválido. Intentá de nuevo.');
            header('Location: index.php?r=login');
            exit;
        }

        $email    = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!Validador::email($email) || $password === '') {
            Session::setFlash('danger', 'Ingresá un correo electrónico válido y tu contraseña.');
            header('Location: index.php?r=login');
            exit;
        }

        $usuario = $this->usuarioDao->buscarPorEmail($email);

        if ($usuario === null || !$usuario->verificarPassword($password)) {
            Session::setFlash('danger', 'Correo o contraseña incorrectos.');
            header('Location: index.php?r=login');
            exit;
        }

        // Si se registró pero el Admin todavía no lo aprobó:
        if ($usuario->estaPendiente()) {
            Session::setFlash(
                'warning',
                'Tu solicitud de registro está PENDIENTE de aprobación por el Administrador del Puesto.'
            );
            header('Location: index.php?r=login');
            exit;
        }

        if (!$usuario->estaActivo()) {
            Session::setFlash('danger', 'Tu cuenta se encuentra INACTIVA. Consultá al Administrador.');
            header('Location: index.php?r=login');
            exit;
        }

        Session::login($usuario);
        Session::setFlash('success', 'Bienvenido/a, ' . $usuario->getNombre() . ' (' . $usuario->getRol() . ').');
        header('Location: index.php?r=dashboard');
        exit;
    }

    /**
     * Muestra el formulario de Registro de Usuario (donde cada persona
     * define su propia contraseña privada).
     *  - Si es el 1° usuario del sistema, la vista informa que será ADMIN.
     *  - Si ya existe el Admin, permite elegir el rol solicitado (Puestero
     *    o Veterinario) y avisa que quedará pendiente de aprobación.
     */
    public function mostrarRegistro(): void
    {
        if (Session::estaAutenticado()) {
            header('Location: index.php?r=dashboard');
            exit;
        }

        $esPrimerUsuario = !$this->usuarioDao->existeAlgunUsuario();
        $titulo          = $esPrimerUsuario
            ? 'Registro del Primer Usuario (Administrador)'
            : 'Solicitar Registro de Usuario';

        require __DIR__ . '/../vista/auth/registro.php';
    }

    /**
     * Procesa el formulario de auto-registro.
     */
    public function procesarRegistro(): void
    {
        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=registro');
            exit;
        }

        $nombre        = trim((string) ($_POST['nombre'] ?? ''));
        $email         = trim((string) ($_POST['email'] ?? ''));
        $password      = (string) ($_POST['password'] ?? '');
        $password2     = (string) ($_POST['password2'] ?? '');
        $rolSolicitado = strtoupper(trim((string) ($_POST['rol_solicitado'] ?? Usuario::ROL_PUESTERO)));

        // En el auto-registro sólo se puede solicitar PUESTERO o VETERINARIO
        if (!in_array($rolSolicitado, [Usuario::ROL_PUESTERO, Usuario::ROL_VETERINARIO], true)) {
            $rolSolicitado = Usuario::ROL_PUESTERO;
        }

        $errores = $this->validarDatosUsuario($nombre, $email, $password, $password2);
        if ($this->usuarioDao->buscarPorEmail($email) !== null) {
            $errores[] = 'Ya existe una cuenta o solicitud con ese correo electrónico.';
        }

        if (!empty($errores)) {
            Session::setFlash('danger', implode(' ', $errores));
            header('Location: index.php?r=registro');
            exit;
        }

        $esPrimerUsuario = !$this->usuarioDao->existeAlgunUsuario();

        $usuario = new Usuario(
            Uuid::v4(),
            $nombre,
            $email,
            Usuario::hashearPassword($password),
            $esPrimerUsuario ? Usuario::ROL_ADMIN : $rolSolicitado,
            $esPrimerUsuario ? Usuario::ESTADO_ACTIVO : Usuario::ESTADO_PENDIENTE,
            null
        );

        try {
            $this->usuarioDao->crear($usuario);

            // Releer desde la BD para reflejar lo que decidió el trigger fn_usuarios_alta()
            $creado = $this->usuarioDao->buscarPorId($usuario->getId()) ?? $usuario;

            if ($creado->estaActivo() && $creado->getRol() === Usuario::ROL_ADMIN) {
                Session::login($creado);
                Session::setFlash(
                    'success',
                    '¡Cuenta creada! Por ser el primer usuario del sistema, fuiste asignado automáticamente como ADMINISTRADOR.'
                );
                header('Location: index.php?r=usuarios');
                exit;
            }

            Session::setFlash(
                'info',
                'Solicitud enviada correctamente con el rol ' . $creado->getRol() .
                '. Podrás iniciar sesión en cuanto el Administrador apruebe tu cuenta.'
            );
            header('Location: index.php?r=login');
            exit;
        } catch (PDOException $e) {
            error_log('[Registro] ' . $e->getMessage());
            Session::setFlash('danger', 'No se pudo completar el registro: ' . $e->getMessage());
            header('Location: index.php?r=registro');
            exit;
        }
    }

    /**
     * Panel exclusivo del ADMIN para aprobar solicitudes, cambiar áreas/roles
     * o eliminar usuarios. El Admin nunca ve ni genera contraseñas.
     */
    public function listarUsuarios(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN]);
        $usuarios   = $this->usuarioDao->listarTodos();
        $pendientes = $this->usuarioDao->contarPendientes();
        $titulo     = 'Administración y Verificación de Usuarios';
        require __DIR__ . '/../vista/usuarios/index.php';
    }

    /**
     * Permite al ADMIN aprobar una solicitud, cambiar el rol (por ej. si se
     * registró como Puestero pero era Veterinario) o suspender la cuenta.
     */
    public function cambiarEstadoUsuario(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=usuarios');
            exit;
        }

        $id     = (string) ($_POST['id'] ?? '');
        $rol    = strtoupper(trim((string) ($_POST['rol'] ?? '')));
        $estado = strtoupper(trim((string) ($_POST['estado'] ?? '')));

        if (!Uuid::esValido($id)
            || !in_array($rol, Usuario::ROLES_VALIDOS, true)
            || !in_array($estado, Usuario::ESTADOS_VALIDOS, true)) {
            Session::setFlash('danger', 'Datos inválidos para actualizar el usuario.');
            header('Location: index.php?r=usuarios');
            exit;
        }

        $adminId = Session::usuario()['id'];
        if ($id === $adminId && ($estado !== Usuario::ESTADO_ACTIVO || $rol !== Usuario::ROL_ADMIN)) {
            Session::setFlash('warning', 'No podés quitarte el rol de Administrador ni desactivar tu propia cuenta en uso.');
            header('Location: index.php?r=usuarios');
            exit;
        }

        $this->usuarioDao->actualizarPorAdmin($id, $rol, $estado, $adminId);
        Session::setFlash('success', 'Permisos y estado del usuario actualizados correctamente.');
        header('Location: index.php?r=usuarios');
        exit;
    }

    /**
     * Permite al ADMIN rechazar una solicitud o eliminar un usuario (borrado lógico).
     */
    public function eliminarUsuario(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=usuarios');
            exit;
        }

        $id      = (string) ($_POST['id'] ?? '');
        $adminId = Session::usuario()['id'];

        if (!Uuid::esValido($id)) {
            Session::setFlash('danger', 'Identificador de usuario inválido.');
            header('Location: index.php?r=usuarios');
            exit;
        }

        if ($id === $adminId) {
            Session::setFlash('warning', 'No podés eliminar tu propia cuenta de Administrador en uso.');
            header('Location: index.php?r=usuarios');
            exit;
        }

        $this->usuarioDao->eliminarLogico($id);
        Session::setFlash('info', 'El usuario / solicitud fue eliminado del sistema.');
        header('Location: index.php?r=usuarios');
        exit;
    }

    /**
     * Cierra la sesión HTTP actual, deja un aviso flash y redirige a la pantalla de login.
     */
    public function logout(): void
    {
        Session::cerrar();
        Session::setFlash('info', 'Cerraste sesión correctamente.');
        header('Location: index.php?r=login');
        exit;
    }

    /**
     * Validaciones con Expresiones Regulares para el registro.
     *
     * @return string[]
     */
    private function validarDatosUsuario(
        string $nombre,
        string $email,
        string $password,
        string $password2
    ): array {
        $errores = [];
        if (!Validador::nombre($nombre)) {
            $errores[] = 'El nombre debe tener entre 3 y 80 letras.';
        }
        if (!Validador::email($email)) {
            $errores[] = 'El formato del correo electrónico no es válido.';
        }
        if (!Validador::passwordFuerte($password)) {
            $errores[] = 'La contraseña debe tener al menos 8 caracteres, incluyendo letras y números.';
        }
        if ($password !== $password2) {
            $errores[] = 'Las contraseñas no coinciden.';
        }
        return $errores;
    }
}
