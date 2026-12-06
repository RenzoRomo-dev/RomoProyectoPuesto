<?php
declare(strict_types=1);

namespace App\Controlador;

use App\Modelo\Database;
use App\Controlador\ApiToken;
use App\Controlador\DolarApiClient;
use App\Controlador\Uuid;
use App\Modelo\UsuarioDao;
use App\Modelo\Usuario;
use PDO;
use Throwable;

/**
 * API REST JSON para la app de escritorio Java (ping, login, push y pull).
 */
final class ApiSyncController
{
    private PDO        $db;
    private UsuarioDao $usuarioDao;

    /**
     * Inicializa las dependencias del controlador de sincronización API reutilizando o abriendo la conexión PDO y el DAO de usuarios.
     */
    public function __construct(?PDO $db = null, ?UsuarioDao $usuarioDao = null)
    {
        $this->db         = $db ?? Database::getConexion();
        $this->usuarioDao = $usuarioDao ?? new UsuarioDao($this->db);
    }

    /**
     * GET ?r=api_ping — Comprobación rápida de conectividad.
     */
    public function ping(): void
    {
        $stmt = $this->db->query('SELECT clock_timestamp() AS server_time');
        $row  = $stmt->fetch();

        $forzar  = isset($_GET['refrescar']) && $_GET['refrescar'] === '1';
        $dolar   = DolarApiClient::obtenerCotizacionOficial($forzar);
        $mercado = DolarApiClient::obtenerCotizacionesMercado($dolar);

        $this->responderJson(200, [
            'ok'                      => true,
            'servicio'                => 'Proyecto Puesto API Sync',
            'server_time'             => (string) ($row['server_time'] ?? date('c')),
            'cotizacion_usd'          => $dolar,
            'precio_kg_vaca_ars'      => $mercado['precio_kg_vaca_ars'],
            'precio_kg_cabra_ars'     => $mercado['precio_kg_cabra_ars'],
            'precio_kg_chivito_ars'   => $mercado['precio_base_chivito_ars'],
            'precio_base_chivito_ars' => $mercado['precio_base_chivito_ars'],
        ]);
    }

    /**
     * POST ?r=api_login — Login desde Java Swing.
     */
    public function login(): void
    {
        $body     = $this->leerJsonBody();
        $email    = trim((string) ($body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');

        if ($email === '' || $password === '') {
            $this->responderJson(400, ['ok' => false, 'error' => 'Ingresá correo y contraseña.']);
            return;
        }

        $usuario = $this->usuarioDao->buscarPorEmail($email);
        if ($usuario === null || !$usuario->verificarPassword($password)) {
            $this->responderJson(401, ['ok' => false, 'error' => 'Correo o contraseña incorrectos.']);
            return;
        }

        if ($usuario->estaPendiente()) {
            $this->responderJson(403, [
                'ok'    => false,
                'error' => 'Tu cuenta está PENDIENTE de aprobación por el Administrador.',
            ]);
            return;
        }

        if (!$usuario->estaActivo()) {
            $this->responderJson(403, ['ok' => false, 'error' => 'Tu cuenta está INACTIVA.']);
            return;
        }

        $this->responderJson(200, [
            'ok'      => true,
            'token'   => ApiToken::emitir($usuario),
            'usuario' => $usuario->toArray(),
        ]);
    }

    /**
     * POST ?r=api_sync_push — Sube a Supabase los cambios creados offline en Java.
     * Respeta el orden de claves foráneas:
     *   1) animales
     *   2) vacunaciones
     *   3) ventas + detalle_ventas
     */
    public function push(): void
    {
        $claims = $this->autenticarToken();
        if ($claims === null) {
            return;
        }

        $rolUsuario = (string) $claims['rol'];
        $body       = $this->leerJsonBody();

        $resultados = [
            'animales'       => [],
            'vacunaciones'   => [],
            'ventas'         => [],
            'detalle_ventas' => [],
        ];

        $this->db->beginTransaction();
        try {
            // 1) ANIMALES (permitido para PUESTERO y ADMIN)
            if (!empty($body['animales']) && is_array($body['animales'])) {
                foreach ($body['animales'] as $a) {
                    $id = (string) ($a['id'] ?? '');
                    if (!Uuid::esValido($id)) {
                        continue;
                    }
                    if (!in_array($rolUsuario, [Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO], true)) {
                        $resultados['animales'][$id] = ['estado' => 'RECHAZADO', 'motivo' => 'Rol sin permiso para modificar animales'];
                        continue;
                    }

                    $this->db->exec('SAVEPOINT sp_animal');
                    try {
                        $sql = 'INSERT INTO animales
                                    (id, caravana, especie_id, usuario_id, sexo, fecha_nacimiento,
                                     peso_kg, estado, estado_salud, fecha_baja, observaciones,
                                     created_at, updated_at, deleted_at)
                                VALUES
                                    (:id, :caravana, :especie_id, :usuario_id, :sexo, :fecha_nacimiento,
                                     :peso_kg, :estado, :estado_salud, :fecha_baja, :observaciones,
                                     COALESCE(:created_at::timestamptz, now()),
                                     COALESCE(:updated_at::timestamptz, now()),
                                     :deleted_at::timestamptz)
                                ON CONFLICT (id) DO UPDATE
                                   SET caravana         = EXCLUDED.caravana,
                                       especie_id       = EXCLUDED.especie_id,
                                       sexo             = EXCLUDED.sexo,
                                       fecha_nacimiento = EXCLUDED.fecha_nacimiento,
                                       peso_kg          = EXCLUDED.peso_kg,
                                       estado           = EXCLUDED.estado,
                                       estado_salud     = EXCLUDED.estado_salud,
                                       fecha_baja       = EXCLUDED.fecha_baja,
                                       observaciones    = EXCLUDED.observaciones,
                                       updated_at       = EXCLUDED.updated_at,
                                       deleted_at       = EXCLUDED.deleted_at
                                 WHERE EXCLUDED.updated_at >= animales.updated_at';

                        $stmt = $this->db->prepare($sql);
                        $stmt->execute([
                            ':id'               => $id,
                            ':caravana'         => strtoupper(trim((string) $a['caravana'])),
                            ':especie_id'       => (string) $a['especie_id'],
                            ':usuario_id'       => (string) ($a['usuario_id'] ?? $claims['sub']),
                            ':sexo'             => strtoupper(trim((string) ($a['sexo'] ?? 'H'))),
                            ':fecha_nacimiento' => (string) $a['fecha_nacimiento'],
                            ':peso_kg'          => isset($a['peso_kg']) && $a['peso_kg'] !== '' ? (float) $a['peso_kg'] : null,
                            ':estado'           => (string) ($a['estado'] ?? 'DISPONIBLE'),
                            ':estado_salud'     => (string) ($a['estado_salud'] ?? 'SIN_CONTROL'),
                            ':fecha_baja'       => !empty($a['fecha_baja']) ? (string) $a['fecha_baja'] : null,
                            ':observaciones'    => !empty($a['observaciones']) ? (string) $a['observaciones'] : null,
                            ':created_at'       => !empty($a['created_at']) ? (string) $a['created_at'] : null,
                            ':updated_at'       => !empty($a['updated_at']) ? (string) $a['updated_at'] : null,
                            ':deleted_at'       => !empty($a['deleted_at']) ? (string) $a['deleted_at'] : null,
                        ]);
                        $this->db->exec('RELEASE SAVEPOINT sp_animal');
                        $resultados['animales'][$id] = ['estado' => 'OK'];
                    } catch (Throwable $e) {
                        $this->db->exec('ROLLBACK TO SAVEPOINT sp_animal');
                        $resultados['animales'][$id] = ['estado' => 'CONFLICTO', 'motivo' => $e->getMessage()];
                    }
                }
            }

            // 2) VACUNACIONES (exclusivo VETERINARIO)
            if (!empty($body['vacunaciones']) && is_array($body['vacunaciones'])) {
                foreach ($body['vacunaciones'] as $v) {
                    $id = (string) ($v['id'] ?? '');
                    if (!Uuid::esValido($id)) {
                        continue;
                    }
                    if ($rolUsuario !== Usuario::ROL_VETERINARIO) {
                        $resultados['vacunaciones'][$id] = ['estado' => 'RECHAZADO', 'motivo' => 'Sólo un Veterinario puede sincronizar vacunaciones'];
                        continue;
                    }

                    $this->db->exec('SAVEPOINT sp_vac');
                    try {
                        $sql = 'INSERT INTO vacunaciones
                                    (id, animal_id, veterinario_id, vacuna, fecha_aplicacion,
                                     proxima_dosis, estado_salud_resultante, observaciones,
                                     created_at, updated_at, deleted_at)
                                VALUES
                                    (:id, :animal_id, :veterinario_id, :vacuna, :fecha_aplicacion,
                                     :proxima_dosis, :estado_salud_resultante, :observaciones,
                                     COALESCE(:created_at::timestamptz, now()),
                                     COALESCE(:updated_at::timestamptz, now()),
                                     :deleted_at::timestamptz)
                                ON CONFLICT (id) DO UPDATE
                                   SET vacuna                  = EXCLUDED.vacuna,
                                       fecha_aplicacion        = EXCLUDED.fecha_aplicacion,
                                       proxima_dosis           = EXCLUDED.proxima_dosis,
                                       estado_salud_resultante = EXCLUDED.estado_salud_resultante,
                                       observaciones           = EXCLUDED.observaciones,
                                       updated_at              = EXCLUDED.updated_at,
                                       deleted_at              = EXCLUDED.deleted_at
                                 WHERE EXCLUDED.updated_at >= vacunaciones.updated_at';

                        $stmt = $this->db->prepare($sql);
                        $stmt->execute([
                            ':id'                      => $id,
                            ':animal_id'               => (string) $v['animal_id'],
                            ':veterinario_id'          => (string) ($v['veterinario_id'] ?? $claims['sub']),
                            ':vacuna'                  => trim((string) $v['vacuna']),
                            ':fecha_aplicacion'        => (string) $v['fecha_aplicacion'],
                            ':proxima_dosis'           => !empty($v['proxima_dosis']) ? (string) $v['proxima_dosis'] : null,
                            ':estado_salud_resultante' => (string) $v['estado_salud_resultante'],
                            ':observaciones'           => !empty($v['observaciones']) ? (string) $v['observaciones'] : null,
                            ':created_at'              => !empty($v['created_at']) ? (string) $v['created_at'] : null,
                            ':updated_at'              => !empty($v['updated_at']) ? (string) $v['updated_at'] : null,
                            ':deleted_at'              => !empty($v['deleted_at']) ? (string) $v['deleted_at'] : null,
                        ]);
                        $this->db->exec('RELEASE SAVEPOINT sp_vac');
                        $resultados['vacunaciones'][$id] = ['estado' => 'OK'];
                    } catch (Throwable $e) {
                        $this->db->exec('ROLLBACK TO SAVEPOINT sp_vac');
                        $resultados['vacunaciones'][$id] = ['estado' => 'CONFLICTO', 'motivo' => $e->getMessage()];
                    }
                }
            }

            // 3) VENTAS (cabecera)
            $cotizacionFallback = null;
            if (!empty($body['ventas']) && is_array($body['ventas'])) {
                foreach ($body['ventas'] as $vt) {
                    $id = (string) ($vt['id'] ?? '');
                    if (!Uuid::esValido($id)) {
                        continue;
                    }
                    if (!in_array($rolUsuario, [Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO], true)) {
                        $resultados['ventas'][$id] = ['estado' => 'RECHAZADO', 'motivo' => 'Rol sin permiso para registrar ventas'];
                        continue;
                    }

                    $cot = isset($vt['cotizacion_usd']) && $vt['cotizacion_usd'] !== ''
                        ? (float) $vt['cotizacion_usd']
                        : null;
                    if ($cot === null) {
                        if ($cotizacionFallback === null) {
                            $cotizacionFallback = DolarApiClient::obtenerCotizacionOficial();
                        }
                        $cot = $cotizacionFallback;
                    }

                    $this->db->exec('SAVEPOINT sp_venta');
                    try {
                        $sql = 'INSERT INTO ventas
                                    (id, usuario_id, fecha, comprador, comprador_doc,
                                     cotizacion_usd, observaciones, created_at, updated_at, deleted_at)
                                VALUES
                                    (:id, :usuario_id, COALESCE(:fecha::timestamptz, now()),
                                     :comprador, :comprador_doc, :cotizacion_usd, :observaciones,
                                     COALESCE(:created_at::timestamptz, now()),
                                     COALESCE(:updated_at::timestamptz, now()),
                                     :deleted_at::timestamptz)
                                ON CONFLICT (id) DO UPDATE
                                   SET comprador      = EXCLUDED.comprador,
                                       comprador_doc  = EXCLUDED.comprador_doc,
                                       cotizacion_usd = COALESCE(EXCLUDED.cotizacion_usd, ventas.cotizacion_usd),
                                       observaciones  = EXCLUDED.observaciones,
                                       updated_at     = EXCLUDED.updated_at,
                                       deleted_at     = EXCLUDED.deleted_at
                                 WHERE EXCLUDED.updated_at >= ventas.updated_at';

                        $stmt = $this->db->prepare($sql);
                        $stmt->execute([
                            ':id'             => $id,
                            ':usuario_id'     => (string) ($vt['usuario_id'] ?? $claims['sub']),
                            ':fecha'          => !empty($vt['fecha']) ? (string) $vt['fecha'] : null,
                            ':comprador'      => trim((string) $vt['comprador']),
                            ':comprador_doc'  => !empty($vt['comprador_doc']) ? (string) $vt['comprador_doc'] : null,
                            ':cotizacion_usd' => $cot,
                            ':observaciones'  => !empty($vt['observaciones']) ? (string) $vt['observaciones'] : null,
                            ':created_at'     => !empty($vt['created_at']) ? (string) $vt['created_at'] : null,
                            ':updated_at'     => !empty($vt['updated_at']) ? (string) $vt['updated_at'] : null,
                            ':deleted_at'     => !empty($vt['deleted_at']) ? (string) $vt['deleted_at'] : null,
                        ]);
                        $this->db->exec('RELEASE SAVEPOINT sp_venta');
                        $resultados['ventas'][$id] = ['estado' => 'OK'];
                    } catch (Throwable $e) {
                        $this->db->exec('ROLLBACK TO SAVEPOINT sp_venta');
                        $resultados['ventas'][$id] = ['estado' => 'CONFLICTO', 'motivo' => $e->getMessage()];
                    }
                }
            }

            // 4) DETALLE_VENTAS (renglones del lote)
            if (!empty($body['detalle_ventas']) && is_array($body['detalle_ventas'])) {
                foreach ($body['detalle_ventas'] as $dv) {
                    $id = (string) ($dv['id'] ?? '');
                    if (!Uuid::esValido($id)) {
                        continue;
                    }
                    if (!in_array($rolUsuario, [Usuario::ROL_ADMIN, Usuario::ROL_PUESTERO], true)) {
                        $resultados['detalle_ventas'][$id] = ['estado' => 'RECHAZADO', 'motivo' => 'Sin permiso'];
                        continue;
                    }

                    $this->db->exec('SAVEPOINT sp_det');
                    try {
                        $sql = 'INSERT INTO detalle_ventas
                                    (id, venta_id, animal_id, edad_meses_venta, peso_kg_venta,
                                     precio_unitario_ars, created_at, updated_at, deleted_at)
                                VALUES
                                    (:id, :venta_id, :animal_id, :edad_meses_venta, :peso_kg_venta,
                                     :precio_unitario_ars,
                                     COALESCE(:created_at::timestamptz, now()),
                                     COALESCE(:updated_at::timestamptz, now()),
                                     :deleted_at::timestamptz)
                                ON CONFLICT (id) DO UPDATE
                                   SET peso_kg_venta       = EXCLUDED.peso_kg_venta,
                                       precio_unitario_ars = EXCLUDED.precio_unitario_ars,
                                       updated_at          = EXCLUDED.updated_at,
                                       deleted_at          = EXCLUDED.deleted_at
                                 WHERE EXCLUDED.updated_at >= detalle_ventas.updated_at';

                        $stmt = $this->db->prepare($sql);
                        $stmt->execute([
                            ':id'                  => $id,
                            ':venta_id'            => (string) $dv['venta_id'],
                            ':animal_id'           => (string) $dv['animal_id'],
                            ':edad_meses_venta'    => isset($dv['edad_meses_venta']) ? (int) $dv['edad_meses_venta'] : null,
                            ':peso_kg_venta'       => isset($dv['peso_kg_venta']) && $dv['peso_kg_venta'] !== '' ? (float) $dv['peso_kg_venta'] : null,
                            ':precio_unitario_ars' => (float) $dv['precio_unitario_ars'],
                            ':created_at'          => !empty($dv['created_at']) ? (string) $dv['created_at'] : null,
                            ':updated_at'          => !empty($dv['updated_at']) ? (string) $dv['updated_at'] : null,
                            ':deleted_at'          => !empty($dv['deleted_at']) ? (string) $dv['deleted_at'] : null,
                        ]);
                        $this->db->exec('RELEASE SAVEPOINT sp_det');
                        $resultados['detalle_ventas'][$id] = ['estado' => 'OK'];
                    } catch (Throwable $e) {
                        $this->db->exec('ROLLBACK TO SAVEPOINT sp_det');
                        $resultados['detalle_ventas'][$id] = ['estado' => 'CONFLICTO', 'motivo' => $e->getMessage()];
                    }
                }
            }

            $this->db->commit();
            $this->responderJson(200, ['ok' => true, 'resultados' => $resultados]);
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->responderJson(500, ['ok' => false, 'error' => $e->getMessage()]);
        }
    }

    /**
     * GET ?r=api_sync_pull&desde=ISO_TIMESTAMP
     * Devuelve todas las filas modificadas en el servidor desde el cursor.
     */
    public function pull(): void
    {
        $claims = $this->autenticarToken();
        if ($claims === null) {
            return;
        }

        $desde = trim((string) ($_GET['desde'] ?? '1970-01-01T00:00:00Z'));

        // Restamos 2 minutos de margen para no perder transacciones concurrentes
        $stmtCursor = $this->db->query('SELECT clock_timestamp() AS nuevo_cursor');
        $nuevoCursor = (string) ($stmtCursor->fetch()['nuevo_cursor'] ?? date('c'));

        $tablas = ['usuarios', 'especies', 'animales', 'vacunaciones', 'ventas', 'detalle_ventas'];
        $datos  = [];

        foreach ($tablas as $tabla) {
            $sql  = "SELECT * FROM {$tabla}
                      WHERE server_updated_at >= (:desde::timestamptz - INTERVAL '2 minutes')
                   ORDER BY server_updated_at ASC";
            $stmt = $this->db->prepare($sql);
            $stmt->execute([':desde' => $desde]);
            $datos[$tabla] = $stmt->fetchAll();
        }

        $this->responderJson(200, [
            'ok'           => true,
            'nuevo_cursor' => $nuevoCursor,
            'datos'        => $datos,
        ]);
    }

    /**
     * Valida el token Bearer de la petición HTTP y verifica que el usuario siga activo en PostgreSQL actualizando su rol vigente.
     *
     * @return array<string, mixed>|null
     */
    private function autenticarToken(): ?array
    {
        $token  = ApiToken::desdeHeaderHttp();
        $claims = ApiToken::verificar($token);
        if ($claims === null) {
            $this->responderJson(401, ['ok' => false, 'error' => 'Token de sincronización inválido o vencido.']);
            return null;
        }

        // Verificar que el usuario siga ACTIVO en Supabase
        $u = $this->usuarioDao->buscarPorId((string) $claims['sub']);
        if ($u === null || !$u->estaActivo()) {
            $this->responderJson(403, ['ok' => false, 'error' => 'Tu usuario ya no se encuentra ACTIVO en el servidor.']);
            return null;
        }

        // Actualizar el rol en caso de que el Admin lo haya cambiado en la web
        $claims['rol'] = $u->getRol();
        Database::establecerContextoUsuario($u->getId(), $u->getRol());
        return $claims;
    }

    /**
     * Lee el cuerpo crudo de la petición HTTP y lo decodifica como arreglo asociativo JSON (o arreglo vacío si es inválido).
     *
     * @return array<string, mixed>
     */
    private function leerJsonBody(): array
    {
        $raw  = (string) file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    /**
     * Envía una respuesta HTTP en formato JSON con el código de estado indicado y finaliza la ejecución del script.
     *
     * @param array<string, mixed> $payload
     */
    private function responderJson(int $status, array $payload): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
