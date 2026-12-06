<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Controlador\Session;
use App\Controlador\Uuid;
use App\Controlador\Validador;
use App\Modelo\AnimalDao;
use App\Modelo\VacunacionDao;
use App\Modelo\Animal;
use App\Modelo\Usuario;
use PDOException;

/**
 * Controlador de animales: listado, buscador por caravana, alta, edición y baja.
 */
final class AnimalController
{
    private AnimalDao     $animalDao;
    private VacunacionDao $vacunacionDao;

    /**
     * Inicializa los DAOs de animales y vacunaciones que utilizará el controlador del catálogo.
     */
    public function __construct(?AnimalDao $animalDao = null, ?VacunacionDao $vacunacionDao = null)
    {
        $this->animalDao     = $animalDao ?? new AnimalDao();
        $this->vacunacionDao = $vacunacionDao ?? new VacunacionDao();
    }

    /**
     * Listado general de animales con:
     *  - Tarjetas de conteo (Disponibles, Cuántos están vacunados al día,
     *    Cuántos faltan vacunar, Vendidos y Muertos).
     *  - Buscador por caravana (números y letras) + filtros por especie,
     *    estado y condición de vacunación (Todos / Vacunados / Faltan vacunar).
     *  - Formulario de alta (si el usuario es PUESTERO o ADMIN).
     */
    public function index(): void
    {
        Session::exigirLogin();

        $q          = trim((string) ($_GET['q'] ?? ''));
        $especieId  = trim((string) ($_GET['especie_id'] ?? ''));
        $estado     = strtoupper(trim((string) ($_GET['estado'] ?? 'DISPONIBLE')));
        $vacunacion = strtoupper(trim((string) ($_GET['vacunacion'] ?? 'TODOS')));

        if (!in_array($estado, ['DISPONIBLE', 'VENDIDO', 'MUERTO', 'TODOS'], true)) {
            $estado = 'DISPONIBLE';
        }
        if (!in_array($vacunacion, ['TODOS', 'VACUNADOS', 'FALTAN'], true)) {
            $vacunacion = 'TODOS';
        }
        if ($especieId !== '' && !Uuid::esValido($especieId)) {
            $especieId = '';
        }

        $especies = $this->animalDao->listarEspecies();
        $resumen  = $this->animalDao->obtenerResumenSanitario();
        $animales = $this->animalDao->buscarConFiltros($q, $especieId, $estado, $vacunacion);

        // Si se pidió editar un animal específico (?r=animales&editar=UUID)
        $animalEditar    = null;
        $vacunasDeAnimal = [];
        $editarId        = trim((string) ($_GET['editar'] ?? ''));
        if ($editarId !== '' && Uuid::esValido($editarId)) {
            $animalEditar = $this->animalDao->buscarPorId($editarId);
            if ($animalEditar !== null) {
                $vacunasDeAnimal = $this->vacunacionDao->listarPorAnimal($editarId);
            }
        }

        $rolActual    = Session::usuario()['rol'] ?? '';
        $puedeEditar  = in_array($rolActual, [Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO], true);
        $esVeterinario = ($rolActual === Usuario::ROL_VETERINARIO);

        $titulo = 'Gestión de Animales y Control de Caravanas';
        require __DIR__ . '/../vista/animales/index.php';
    }

    /**
     * Alta de un nuevo animal (nacimiento o ingreso).
     *  - Especie (Bovino, Caprino, Equino).
     *  - Fecha de nacimiento (para calcular la edad).
     *  - Peso en kg (obligatorio para Bovino/Caprino, opcional/nulo para Equino).
     *  - Estado inicial: DISPONIBLE.
     */
    public function crear(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=animales');
            exit;
        }

        $caravana        = strtoupper(trim((string) ($_POST['caravana'] ?? '')));
        $especieId       = trim((string) ($_POST['especie_id'] ?? ''));
        $sexo            = strtoupper(trim((string) ($_POST['sexo'] ?? 'H')));
        $fechaNacimiento = trim((string) ($_POST['fecha_nacimiento'] ?? ''));
        $pesoRaw         = trim((string) ($_POST['peso_kg'] ?? ''));
        $observaciones   = trim((string) ($_POST['observaciones'] ?? ''));

        $errores = $this->validarDatosAnimal($caravana, $especieId, $sexo, $fechaNacimiento, $pesoRaw, null);

        if (!empty($errores)) {
            Session::setFlash('danger', implode(' ', $errores));
            header('Location: index.php?r=animales');
            exit;
        }

        $pesoKg = ($pesoRaw === '') ? null : round((float) str_replace(',', '.', $pesoRaw), 2);

        $animal = new Animal(
            Uuid::v4(),
            $caravana,
            $especieId,
            Session::usuario()['id'],
            $sexo,
            $fechaNacimiento,
            $pesoKg,
            Animal::ESTADO_DISPONIBLE,
            Animal::SALUD_SIN_CONTROL,
            null,
            $observaciones
        );

        try {
            $this->animalDao->crear($animal);
            Session::setFlash('success', "Animal con caravana {$animal->getCaravana()} registrado correctamente.");
        } catch (PDOException $e) {
            Session::setFlash('danger', 'Error al registrar el animal: ' . $e->getMessage());
        }

        header('Location: index.php?r=animales');
        exit;
    }

    /**
     * Actualiza los datos de un animal (por ejemplo actualizar su peso en kg
     * antes de venderlo, corregir su caravana o registrar su baja por muerte).
     */
    public function actualizar(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=animales');
            exit;
        }

        $id              = trim((string) ($_POST['id'] ?? ''));
        $caravana        = strtoupper(trim((string) ($_POST['caravana'] ?? '')));
        $especieId       = trim((string) ($_POST['especie_id'] ?? ''));
        $sexo            = strtoupper(trim((string) ($_POST['sexo'] ?? 'H')));
        $fechaNacimiento = trim((string) ($_POST['fecha_nacimiento'] ?? ''));
        $pesoRaw         = trim((string) ($_POST['peso_kg'] ?? ''));
        $estado          = strtoupper(trim((string) ($_POST['estado'] ?? Animal::ESTADO_DISPONIBLE)));
        $observaciones   = trim((string) ($_POST['observaciones'] ?? ''));

        if (!Uuid::esValido($id)) {
            Session::setFlash('danger', 'Identificador de animal inválido.');
            header('Location: index.php?r=animales');
            exit;
        }

        $actual = $this->animalDao->buscarPorId($id);
        if ($actual === null) {
            Session::setFlash('danger', 'El animal que intentás editar no existe.');
            header('Location: index.php?r=animales');
            exit;
        }

        if ($actual['estado'] === Animal::ESTADO_VENDIDO) {
            Session::setFlash('warning', 'Un animal ya VENDIDO no puede modificarse porque sus datos quedaron congelados en la venta.');
            header('Location: index.php?r=animales&q=' . urlencode($actual['caravana']));
            exit;
        }

        if (!in_array($estado, [Animal::ESTADO_DISPONIBLE, Animal::ESTADO_MUERTO], true)) {
            $estado = Animal::ESTADO_DISPONIBLE;
        }

        $errores = $this->validarDatosAnimal($caravana, $especieId, $sexo, $fechaNacimiento, $pesoRaw, $id);
        if (!empty($errores)) {
            Session::setFlash('danger', implode(' ', $errores));
            header('Location: index.php?r=animales&editar=' . urlencode($id));
            exit;
        }

        $pesoKg    = ($pesoRaw === '') ? null : round((float) str_replace(',', '.', $pesoRaw), 2);
        $fechaBaja = ($estado === Animal::ESTADO_MUERTO)
            ? ($actual['fecha_baja'] ?? date('Y-m-d'))
            : null;

        try {
            $this->animalDao->actualizar(
                $id,
                $caravana,
                $especieId,
                $sexo,
                $fechaNacimiento,
                $pesoKg,
                $estado,
                $fechaBaja,
                $observaciones
            );
            Session::setFlash('success', "Animal {$caravana} actualizado correctamente.");
        } catch (PDOException $e) {
            Session::setFlash('danger', 'No se pudo actualizar el animal: ' . $e->getMessage());
        }

        header('Location: index.php?r=animales&q=' . urlencode($caravana));
        exit;
    }

    /**
     * Acción rápida para que el Puestero dé de baja un animal por MUERTE.
     */
    public function darBajaPorMuerte(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=animales');
            exit;
        }

        $id     = trim((string) ($_POST['id'] ?? ''));
        $motivo = trim((string) ($_POST['motivo'] ?? 'Baja por muerte en el Puesto'));

        if (!Uuid::esValido($id)) {
            Session::setFlash('danger', 'ID de animal inválido.');
            header('Location: index.php?r=animales');
            exit;
        }

        try {
            $this->animalDao->registrarMuerte($id, date('Y-m-d'), $motivo);
            Session::setFlash('warning', 'Se registró la baja por MUERTE del animal.');
        } catch (PDOException $e) {
            Session::setFlash('danger', 'Error al registrar la baja: ' . $e->getMessage());
        }

        header('Location: index.php?r=animales');
        exit;
    }

    /**
     * Borrado lógico de un registro cargado por error (siempre que no esté vendido).
     */
    public function eliminar(): void
    {
        Session::exigirRol([Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO]);

        if (!Session::verificarCsrf($_POST['csrf_token'] ?? null)) {
            Session::setFlash('danger', 'Token CSRF inválido.');
            header('Location: index.php?r=animales');
            exit;
        }

        $id = trim((string) ($_POST['id'] ?? ''));
        if (!Uuid::esValido($id)) {
            Session::setFlash('danger', 'ID de animal inválido.');
            header('Location: index.php?r=animales');
            exit;
        }

        $this->animalDao->eliminarLogico($id);
        Session::setFlash('info', 'Registro de animal eliminado.');
        header('Location: index.php?r=animales');
        exit;
    }

    /**
     * Validaciones con Expresiones Regulares + reglas de negocio de especie.
     *
     * @return string[]
     */
    private function validarDatosAnimal(
        string  $caravana,
        string  $especieId,
        string  $sexo,
        string  $fechaNacimiento,
        string  $pesoRaw,
        ?string $ignorarId
    ): array {
        $errores = [];

        if (!Validador::caravana($caravana)) {
            $errores[] = 'La caravana debe tener entre 2 y 20 caracteres alfanuméricos o guiones (ej: V-001, CAB12).';
        } else {
            $existente = $this->animalDao->buscarPorCaravana($caravana);
            if ($existente !== null && $existente['id'] !== $ignorarId) {
                $errores[] = "Ya existe otro animal registrado con la caravana {$caravana}.";
            }
        }

        $especie = Uuid::esValido($especieId) ? $this->animalDao->buscarEspeciePorId($especieId) : null;
        if ($especie === null) {
            $errores[] = 'Seleccioná una especie válida (Bovino, Caprino o Equino).';
        }

        if (!in_array($sexo, ['M', 'H'], true)) {
            $errores[] = 'El sexo debe ser M (Macho) o H (Hembra).';
        }

        if (!Validador::fechaIso($fechaNacimiento)) {
            $errores[] = 'La fecha de nacimiento no tiene un formato válido (AAAA-MM-DD).';
        } elseif ($fechaNacimiento > date('Y-m-d')) {
            $errores[] = 'La fecha de nacimiento no puede ser futura.';
        }

        // Regla del peso: obligatorio si especie.requiere_peso = TRUE (Bovino, Caprino),
        // no requerido para Equino.
        $requierePeso = (bool) ($especie['requiere_peso'] ?? true);
        if ($pesoRaw === '') {
            if ($requierePeso) {
                $nombreEsp = $especie['nombre'] ?? 'esta especie';
                $errores[] = "El peso en kg es obligatorio para {$nombreEsp}.";
            }
        } else {
            $pesoNum = (float) str_replace(',', '.', $pesoRaw);
            if (!is_numeric(str_replace(',', '.', $pesoRaw)) || $pesoNum <= 0 || $pesoNum > 2500) {
                $errores[] = 'El peso en kg debe ser un número mayor a 0 y menor a 2500.';
            }
        }

        return $errores;
    }
}
