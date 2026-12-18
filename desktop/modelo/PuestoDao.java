package modelo;

import java.sql.Connection;
import java.sql.PreparedStatement;
import java.sql.ResultSet;
import java.sql.SQLException;
import java.time.Instant;
import java.time.LocalDate;
import java.time.temporal.ChronoUnit;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.UUID;

/**
 * Acceso a datos sobre SQLite local: CRUD offline, JOINs, subconsultas y sync push/pull.
 */
public final class PuestoDao {

    // 0. METADATOS DE SINCRONIZACIÓN (tabla sync_estado)

    /**
     * Lee un valor de configuración o cursor de sincronización desde la tabla local sync_estado.
     */
    public synchronized String getMeta(String clave, String defecto) {
        String sql = "SELECT valor FROM sync_estado WHERE clave = ?";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            ps.setString(1, clave);
            try (ResultSet rs = ps.executeQuery()) {
                if (rs.next()) {
                    String v = rs.getString("valor");
                    return v != null ? v : defecto;
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return defecto;
    }

    /**
     * Inserta o actualiza una clave de configuración o cursor en sync_estado mediante UPSERT.
     */
    public synchronized void setMeta(String clave, String valor) {
        String sql = "INSERT INTO sync_estado (clave, valor) VALUES (?, ?) "
                   + "ON CONFLICT(clave) DO UPDATE SET valor = excluded.valor";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            ps.setString(1, clave);
            ps.setString(2, valor);
            ps.executeUpdate();
        } catch (SQLException e) {
            e.printStackTrace();
        }
    }

    /**
     * Cuenta el total de registros locales que tienen sync_pendiente = 1
     * esperando que vuelva el internet para subir a Supabase.
     */
    public synchronized int contarCambiosPendientes() {
        String sql =
            "SELECT " +
            "    (SELECT COUNT(*) FROM animales       WHERE sync_pendiente = 1) + " +
            "    (SELECT COUNT(*) FROM vacunaciones   WHERE sync_pendiente = 1) + " +
            "    (SELECT COUNT(*) FROM ventas         WHERE sync_pendiente = 1) + " +
            "    (SELECT COUNT(*) FROM detalle_ventas WHERE sync_pendiente = 1) AS total";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql);
             ResultSet rs = ps.executeQuery()) {
            if (rs.next()) {
                return rs.getInt("total");
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return 0;
    }

    // 1. USUARIOS (Login Offline y Sincronización)

    /**
     * Busca un usuario activo o pendiente en SQLite por email para permitir el inicio de sesión sin internet.
     */
    public synchronized Usuario buscarUsuarioPorEmail(String email) {
        String sql = "SELECT * FROM usuarios WHERE lower(email) = lower(?) AND deleted_at IS NULL LIMIT 1";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            ps.setString(1, email != null ? email.trim() : "");
            try (ResultSet rs = ps.executeQuery()) {
                if (rs.next()) {
                    return mapearUsuario(rs);
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return null;
    }

    /**
     * Guarda o actualiza en SQLite un usuario descargado desde la API, manteniendo su hash Bcrypt para uso offline.
     */
    public synchronized void guardarUsuarioDesdeServidor(Usuario u) throws SQLException {
        String sql =
            "INSERT INTO usuarios " +
            "    (id, nombre, email, password_hash, rol, estado, creado_por, " +
            "     created_at, updated_at, deleted_at, sync_pendiente) " +
            "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0) " +
            "ON CONFLICT(id) DO UPDATE SET " +
            "    nombre         = excluded.nombre, " +
            "    email          = excluded.email, " +
            "    password_hash  = excluded.password_hash, " +
            "    rol            = excluded.rol, " +
            "    estado         = excluded.estado, " +
            "    creado_por     = excluded.creado_por, " +
            "    updated_at     = excluded.updated_at, " +
            "    deleted_at     = excluded.deleted_at, " +
            "    sync_pendiente = 0";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            ps.setString(1, u.getId());
            ps.setString(2, u.getNombre());
            ps.setString(3, u.getEmail());
            ps.setString(4, u.getPasswordHash());
            ps.setString(5, u.getRol());
            ps.setString(6, u.getEstado());
            ps.setString(7, u.getCreadoPor());
            ps.setString(8, u.getCreatedAt());
            ps.setString(9, u.getUpdatedAt());
            ps.setString(10, u.getDeletedAt());
            ps.executeUpdate();
        }
    }

    /**
     * Convierte la fila actual del ResultSet en un objeto de dominio Usuario.
     */
    private Usuario mapearUsuario(ResultSet rs) throws SQLException {
        return new Usuario(
                rs.getString("id"),
                rs.getString("nombre"),
                rs.getString("email"),
                rs.getString("password_hash"),
                rs.getString("rol"),
                rs.getString("estado"),
                rs.getString("creado_por"),
                rs.getString("created_at"),
                rs.getString("updated_at"),
                rs.getString("deleted_at"),
                rs.getInt("sync_pendiente") == 1
        );
    }

    // 2. ANIMALES (CRUD Local, Buscador por Caravana y Conteo Vacunas)

    /**
     * Resumen sanitario global (Disponibles, Vacunados al día, Faltan vacunar,
     * Vendidos y Muertos) usando subconsulta correlacionada EXISTS.
     */
    public synchronized Map<String, Integer> obtenerResumenSanitario() {
        Map<String, Integer> res = new LinkedHashMap<>();
        res.put("disponibles", 0);
        res.put("vacunados", 0);
        res.put("faltan_vacunar", 0);
        res.put("vendidos", 0);
        res.put("muertos", 0);

        String hoy = LocalDate.now().toString();
        String sql =
            "SELECT " +
            "    SUM(CASE WHEN a.estado = 'DISPONIBLE' THEN 1 ELSE 0 END) AS disponibles, " +
            "    SUM(CASE WHEN a.estado = 'DISPONIBLE' AND EXISTS ( " +
            "        SELECT 1 FROM vacunaciones v " +
            "         WHERE v.animal_id = a.id " +
            "           AND v.deleted_at IS NULL " +
            "           AND (v.proxima_dosis IS NULL OR v.proxima_dosis = '' OR substr(v.proxima_dosis,1,10) >= ?) " +
            "    ) THEN 1 ELSE 0 END) AS vacunados, " +
            "    SUM(CASE WHEN a.estado = 'DISPONIBLE' AND NOT EXISTS ( " +
            "        SELECT 1 FROM vacunaciones v " +
            "         WHERE v.animal_id = a.id " +
            "           AND v.deleted_at IS NULL " +
            "           AND (v.proxima_dosis IS NULL OR v.proxima_dosis = '' OR substr(v.proxima_dosis,1,10) >= ?) " +
            "    ) THEN 1 ELSE 0 END) AS faltan_vacunar, " +
            "    SUM(CASE WHEN a.estado = 'VENDIDO' THEN 1 ELSE 0 END) AS vendidos, " +
            "    SUM(CASE WHEN a.estado = 'MUERTO'  THEN 1 ELSE 0 END) AS muertos " +
            "FROM animales a " +
            "WHERE a.deleted_at IS NULL";

        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            ps.setString(1, hoy);
            ps.setString(2, hoy);
            try (ResultSet rs = ps.executeQuery()) {
                if (rs.next()) {
                    res.put("disponibles", rs.getInt("disponibles"));
                    res.put("vacunados", rs.getInt("vacunados"));
                    res.put("faltan_vacunar", rs.getInt("faltan_vacunar"));
                    res.put("vendidos", rs.getInt("vendidos"));
                    res.put("muertos", rs.getInt("muertos"));
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return res;
    }

    /**
     * Busca y filtra animales combinando:
     *  - qCaravana: buscador por caravana (números y letras).
     *  - especieId: UUID de especie o "" para todas.
     *  - estado: DISPONIBLE | VENDIDO | MUERTO | TODOS.
     *  - vacunacion: TODOS | VACUNADOS | FALTAN.
     */
    public synchronized List<Animal> buscarAnimales(
            String qCaravana,
            String especieId,
            String estado,
            String vacunacion
    ) {
        List<Animal> lista = new ArrayList<>();
        String hoy = LocalDate.now().toString();

        String exprVacunaVigente =
            "EXISTS ( " +
            "    SELECT 1 FROM vacunaciones v " +
            "     WHERE v.animal_id = a.id " +
            "       AND v.deleted_at IS NULL " +
            "       AND (v.proxima_dosis IS NULL OR v.proxima_dosis = '' OR substr(v.proxima_dosis,1,10) >= ?) " +
            ")";

        StringBuilder sb = new StringBuilder(
            "SELECT a.*, " +
            "       e.nombre        AS especie_nombre, " +
            "       e.requiere_peso AS especie_requiere_peso, " +
            "       CASE WHEN ").append(exprVacunaVigente).append(
            "      THEN 1 ELSE 0 END AS tiene_vacuna_vigente, " +
            "      (SELECT v2.vacuna FROM vacunaciones v2 " +
            "        WHERE v2.animal_id = a.id AND v2.deleted_at IS NULL " +
            "        ORDER BY v2.fecha_aplicacion DESC, v2.created_at DESC LIMIT 1) AS ultima_vacuna_nombre " +
            " FROM animales a " +
            " JOIN especies e ON e.id = a.especie_id " +
            "WHERE a.deleted_at IS NULL");

        List<Object> params = new ArrayList<>();
        params.add(hoy);

        if (qCaravana != null && !qCaravana.trim().isEmpty()) {
            sb.append(" AND upper(a.caravana) LIKE upper(?)");
            params.add("%" + qCaravana.trim() + "%");
        }
        if (especieId != null && !especieId.trim().isEmpty()) {
            sb.append(" AND a.especie_id = ?");
            params.add(especieId.trim());
        }
        if (estado != null && !estado.isEmpty() && !"TODOS".equalsIgnoreCase(estado)) {
            sb.append(" AND a.estado = ?");
            params.add(estado.toUpperCase());
        }
        if ("VACUNADOS".equalsIgnoreCase(vacunacion)) {
            sb.append(" AND ").append(exprVacunaVigente);
            params.add(hoy);
        } else if ("FALTAN".equalsIgnoreCase(vacunacion)) {
            sb.append(" AND NOT ").append(exprVacunaVigente);
            params.add(hoy);
        }

        sb.append(" ORDER BY a.caravana ASC");

        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sb.toString())) {
            for (int i = 0; i < params.size(); i++) {
                ps.setObject(i + 1, params.get(i));
            }
            try (ResultSet rs = ps.executeQuery()) {
                while (rs.next()) {
                    Animal a = mapearAnimal(rs);
                    a.setDatosVacunacion(
                            rs.getInt("tiene_vacuna_vigente") == 1,
                            rs.getString("ultima_vacuna_nombre")
                    );
                    lista.add(a);
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return lista;
    }

    /**
     * Busca un animal disponible o histórico por coincidencia exacta de caravana para validar duplicados.
     */
    public synchronized Animal buscarAnimalPorCaravanaExacta(String caravana) {
        String sql =
            "SELECT a.*, e.nombre AS especie_nombre, e.requiere_peso AS especie_requiere_peso " +
            "  FROM animales a " +
            "  JOIN especies e ON e.id = a.especie_id " +
            " WHERE upper(a.caravana) = upper(?) AND a.deleted_at IS NULL " +
            " LIMIT 1";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            ps.setString(1, caravana.trim());
            try (ResultSet rs = ps.executeQuery()) {
                if (rs.next()) {
                    return mapearAnimal(rs);
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return null;
    }

    /**
     * Guarda un animal nuevo o editado en SQLite con sync_pendiente = 1.
     */
    public synchronized void guardarAnimalLocal(Animal a) throws SQLException {
        String sql =
            "INSERT INTO animales " +
            "    (id, caravana, especie_id, usuario_id, sexo, fecha_nacimiento, " +
            "     peso_kg, estado, estado_salud, fecha_baja, observaciones, " +
            "     created_at, updated_at, deleted_at, sync_pendiente) " +
            "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1) " +
            "ON CONFLICT(id) DO UPDATE SET " +
            "    caravana         = excluded.caravana, " +
            "    especie_id       = excluded.especie_id, " +
            "    sexo             = excluded.sexo, " +
            "    fecha_nacimiento = excluded.fecha_nacimiento, " +
            "    peso_kg          = excluded.peso_kg, " +
            "    estado           = excluded.estado, " +
            "    estado_salud     = excluded.estado_salud, " +
            "    fecha_baja       = excluded.fecha_baja, " +
            "    observaciones    = excluded.observaciones, " +
            "    updated_at       = excluded.updated_at, " +
            "    deleted_at       = excluded.deleted_at, " +
            "    sync_pendiente   = 1";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            ps.setString(1, a.getId());
            ps.setString(2, a.getCaravana());
            ps.setString(3, a.getEspecieId());
            ps.setString(4, a.getUsuarioId());
            ps.setString(5, a.getSexo());
            ps.setString(6, a.getFechaNacimiento());
            if (a.getPesoKg() != null) {
                ps.setDouble(7, a.getPesoKg());
            } else {
                ps.setNull(7, java.sql.Types.REAL);
            }
            ps.setString(8, a.getEstado());
            ps.setString(9, a.getEstadoSalud());
            ps.setString(10, a.getFechaBaja());
            ps.setString(11, a.getObservaciones());
            ps.setString(12, a.getCreatedAt());
            ps.setString(13, a.getUpdatedAt());
            ps.setString(14, a.getDeletedAt());
            ps.executeUpdate();
        }
    }

    /**
     * Marca un animal disponible como MUERTO en SQLite y lo deja con sync_pendiente = 1 para subir el cambio.
     */
    public synchronized void registrarMuerteAnimal(String animalId, String motivo) throws SQLException {
        String ahora = Instant.now().toString();
        String hoy   = LocalDate.now().toString();
        String sql =
            "UPDATE animales " +
            "   SET estado         = 'MUERTO', " +
            "       fecha_baja     = ?, " +
            "       observaciones  = COALESCE(?, observaciones), " +
            "       updated_at     = ?, " +
            "       sync_pendiente = 1 " +
            " WHERE id = ? AND estado = 'DISPONIBLE' AND deleted_at IS NULL";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            ps.setString(1, hoy);
            ps.setString(2, (motivo != null && !motivo.isBlank()) ? motivo.trim() : null);
            ps.setString(3, ahora);
            ps.setString(4, animalId);
            ps.executeUpdate();
        }
    }

    /**
     * Construye una instancia de Animal a partir de una fila obtenida de SQLite con JOIN a especies.
     */
    private Animal mapearAnimal(ResultSet rs) throws SQLException {
        double p = rs.getDouble("peso_kg");
        Double peso = rs.wasNull() ? null : p;
        return new Animal(
                rs.getString("id"),
                rs.getString("caravana"),
                rs.getString("especie_id"),
                rs.getString("especie_nombre"),
                rs.getInt("especie_requiere_peso") == 1,
                rs.getString("usuario_id"),
                rs.getString("sexo"),
                rs.getString("fecha_nacimiento"),
                peso,
                rs.getString("estado"),
                rs.getString("estado_salud"),
                rs.getString("fecha_baja"),
                rs.getString("observaciones"),
                rs.getString("created_at"),
                rs.getString("updated_at"),
                rs.getString("deleted_at"),
                rs.getInt("sync_pendiente") == 1
        );
    }

    // 3. VACUNACIONES (Exclusivo Veterinario en Escritura / Todos Lectura)

    /**
     * Lista el historial cronológico de vacunaciones en SQLite haciendo JOIN con animales, especies y usuarios.
     */
    public synchronized List<Vacunacion> listarHistorialVacunaciones(String qCaravana) {
        List<Vacunacion> lista = new ArrayList<>();
        StringBuilder sb = new StringBuilder(
            "   SELECT v.*, " +
            "          a.caravana, " +
            "          e.nombre AS especie_nombre, " +
            "          COALESCE(u.nombre, 'Veterinario') AS veterinario_nombre " +
            "     FROM vacunaciones v " +
            "     JOIN animales a ON a.id = v.animal_id " +
            "     JOIN especies e ON e.id = a.especie_id " +
            "LEFT JOIN usuarios u ON u.id = v.veterinario_id " +
            "    WHERE v.deleted_at IS NULL AND a.deleted_at IS NULL");

        boolean tieneFiltro = (qCaravana != null && !qCaravana.trim().isEmpty());
        if (tieneFiltro) {
            sb.append(" AND upper(a.caravana) LIKE upper(?)");
        }
        sb.append(" ORDER BY v.fecha_aplicacion DESC, v.created_at DESC");

        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sb.toString())) {
            if (tieneFiltro) {
                ps.setString(1, "%" + qCaravana.trim() + "%");
            }
            try (ResultSet rs = ps.executeQuery()) {
                while (rs.next()) {
                    Vacunacion vc = new Vacunacion(
                            rs.getString("id"),
                            rs.getString("animal_id"),
                            rs.getString("veterinario_id"),
                            rs.getString("vacuna"),
                            rs.getString("fecha_aplicacion"),
                            rs.getString("proxima_dosis"),
                            rs.getString("estado_salud_resultante"),
                            rs.getString("observaciones"),
                            rs.getString("created_at"),
                            rs.getString("updated_at"),
                            rs.getString("deleted_at"),
                            rs.getInt("sync_pendiente") == 1,
                            rs.getInt("es_recurrente") == 1
                    );
                    vc.setDatosJoin(
                            rs.getString("caravana"),
                            rs.getString("especie_nombre"),
                            rs.getString("veterinario_nombre")
                    );
                    lista.add(vc);
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return lista;
    }

    /**
     * Registra una vacunación dentro de una transacción local SQLite y
     * actualiza automáticamente el estado_salud del animal (igual que el
     * trigger de PostgreSQL).
     */
    public synchronized void registrarVacunacionLocal(Vacunacion v) throws SQLException {
        registrarLoteVacunacionesLocal(List.of(v));
    }

    /**
     * Registra múltiples vacunaciones (múltiples checkboxes y/o varios animales en lote)
     * dentro de una única transacción SQLite y actualiza el estado de salud de los animales.
     */
    public synchronized void registrarLoteVacunacionesLocal(List<Vacunacion> registros) throws SQLException {
        if (registros == null || registros.isEmpty()) {
            return;
        }
        Connection cn = ConexionSqlite.getConexion();
        boolean autoCommitOriginal = cn.getAutoCommit();
        cn.setAutoCommit(false);
        try {
            String sqlIns =
                "INSERT INTO vacunaciones " +
                "    (id, animal_id, veterinario_id, vacuna, es_recurrente, fecha_aplicacion, " +
                "     proxima_dosis, estado_salud_resultante, observaciones, " +
                "     created_at, updated_at, deleted_at, sync_pendiente) " +
                "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 1)";
            try (PreparedStatement ps = cn.prepareStatement(sqlIns)) {
                for (Vacunacion v : registros) {
                    ps.setString(1, v.getId());
                    ps.setString(2, v.getAnimalId());
                    ps.setString(3, v.getVeterinarioId());
                    ps.setString(4, v.getVacuna());
                    ps.setInt(5, v.isEsRecurrente() ? 1 : 0);
                    ps.setString(6, v.getFechaAplicacion());
                    ps.setString(7, v.getProximaDosis());
                    ps.setString(8, v.getEstadoSaludResultante());
                    ps.setString(9, v.getObservaciones());
                    ps.setString(10, v.getCreatedAt());
                    ps.setString(11, v.getUpdatedAt());
                    ps.executeUpdate();
                }
            }

            for (Vacunacion v : registros) {
                recalcularEstadoSaludAnimalLocal(cn, v.getAnimalId(), v.getUpdatedAt());
            }

            cn.commit();
        } catch (SQLException e) {
            cn.rollback();
            throw e;
        } finally {
            cn.setAutoCommit(autoCommitOriginal);
        }
    }

    /**
     * Edita una vacunación propia del veterinario creador en SQLite (misma regla de autoría RLS).
     */
    public synchronized boolean actualizarVacunacionPropiaLocal(
            String id,
            String veterinarioId,
            String vacuna,
            String fechaAplicacion,
            String proximaDosis,
            boolean esRecurrente,
            String estadoSaludResultante,
            String observaciones
    ) throws SQLException {
        String ahora = Instant.now().toString();
        Connection cn = ConexionSqlite.getConexion();
        boolean autoOriginal = cn.getAutoCommit();
        cn.setAutoCommit(false);
        try {
            String animalId = null;
            try (PreparedStatement psSel = cn.prepareStatement(
                    "SELECT animal_id, veterinario_id FROM vacunaciones WHERE id = ? AND deleted_at IS NULL LIMIT 1")) {
                psSel.setString(1, id);
                try (ResultSet rs = psSel.executeQuery()) {
                    if (!rs.next()) {
                        cn.rollback();
                        return false;
                    }
                    if (!veterinarioId.equals(rs.getString("veterinario_id"))) {
                        throw new SQLException("Seguridad RLS: Sólo podés editar los registros médicos que vos mismo creaste.");
                    }
                    animalId = rs.getString("animal_id");
                }
            }

            String sqlUpd =
                "UPDATE vacunaciones " +
                "   SET vacuna                  = ?, " +
                "       es_recurrente           = ?, " +
                "       fecha_aplicacion        = ?, " +
                "       proxima_dosis           = ?, " +
                "       estado_salud_resultante = ?, " +
                "       observaciones           = ?, " +
                "       updated_at              = ?, " +
                "       sync_pendiente          = 1 " +
                " WHERE id = ? AND veterinario_id = ? AND deleted_at IS NULL";
            try (PreparedStatement ps = cn.prepareStatement(sqlUpd)) {
                ps.setString(1, vacuna.trim());
                ps.setInt(2, esRecurrente ? 1 : 0);
                ps.setString(3, fechaAplicacion.trim());
                ps.setString(4, (proximaDosis != null && !proximaDosis.isBlank()) ? proximaDosis.trim() : null);
                ps.setString(5, estadoSaludResultante);
                ps.setString(6, (observaciones != null && !observaciones.isBlank()) ? observaciones.trim() : null);
                ps.setString(7, ahora);
                ps.setString(8, id);
                ps.setString(9, veterinarioId);
                ps.executeUpdate();
            }

            recalcularEstadoSaludAnimalLocal(cn, animalId, ahora);
            cn.commit();
            return true;
        } catch (SQLException e) {
            cn.rollback();
            throw e;
        } finally {
            cn.setAutoCommit(autoOriginal);
        }
    }

    /**
     * Borrado lógico (soft delete) de una vacunación propia del veterinario creador en SQLite.
     */
    public synchronized boolean eliminarVacunacionPropiaLocal(String id, String veterinarioId) throws SQLException {
        String ahora = Instant.now().toString();
        Connection cn = ConexionSqlite.getConexion();
        boolean autoOriginal = cn.getAutoCommit();
        cn.setAutoCommit(false);
        try {
            String animalId = null;
            try (PreparedStatement psSel = cn.prepareStatement(
                    "SELECT animal_id, veterinario_id FROM vacunaciones WHERE id = ? AND deleted_at IS NULL LIMIT 1")) {
                psSel.setString(1, id);
                try (ResultSet rs = psSel.executeQuery()) {
                    if (!rs.next()) {
                        cn.rollback();
                        return false;
                    }
                    if (!veterinarioId.equals(rs.getString("veterinario_id"))) {
                        throw new SQLException("Seguridad RLS: Sólo podés eliminar los registros médicos que vos mismo creaste.");
                    }
                    animalId = rs.getString("animal_id");
                }
            }

            try (PreparedStatement ps = cn.prepareStatement(
                    "UPDATE vacunaciones SET deleted_at = ?, updated_at = ?, sync_pendiente = 1 "
                  + "WHERE id = ? AND veterinario_id = ? AND deleted_at IS NULL")) {
                ps.setString(1, ahora);
                ps.setString(2, ahora);
                ps.setString(3, id);
                ps.setString(4, veterinarioId);
                ps.executeUpdate();
            }

            recalcularEstadoSaludAnimalLocal(cn, animalId, ahora);
            cn.commit();
            return true;
        } catch (SQLException e) {
            cn.rollback();
            throw e;
        } finally {
            cn.setAutoCommit(autoOriginal);
        }
    }

    /**
     * Lista alertas automáticas de vacunas recurrentes (VENCIDA, ALERTA_1_SEMANA <= 7d, ALERTA_1_MES <= 30d)
     * evaluando la última aplicación vigente de cada vacuna por animal disponible.
     */
    public synchronized List<Map<String, Object>> listarAlertasVacunacion(String qCaravana) {
        List<Map<String, Object>> alertas = new ArrayList<>();
        StringBuilder sb = new StringBuilder(
            "SELECT v.id AS vacunacion_id, " +
            "       v.animal_id, " +
            "       a.caravana, " +
            "       e.nombre AS especie_nombre, " +
            "       v.vacuna, " +
            "       v.fecha_aplicacion, " +
            "       v.proxima_dosis " +
            "  FROM vacunaciones v " +
            "  JOIN animales a ON a.id = v.animal_id " +
            "  JOIN especies e ON e.id = a.especie_id " +
            " WHERE v.deleted_at IS NULL " +
            "   AND a.deleted_at IS NULL " +
            "   AND a.estado = 'DISPONIBLE'");
        boolean tieneFiltro = qCaravana != null && !qCaravana.trim().isEmpty();
        if (tieneFiltro) {
            sb.append(" AND upper(a.caravana) LIKE upper(?)");
        }
        sb.append(" ORDER BY v.fecha_aplicacion DESC, v.created_at DESC");

        Map<String, Map<String, Object>> ultimasPorAnimalVacuna = new LinkedHashMap<>();
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sb.toString())) {
            if (tieneFiltro) {
                ps.setString(1, "%" + qCaravana.trim() + "%");
            }
            LocalDate hoy = LocalDate.now();
            try (ResultSet rs = ps.executeQuery()) {
                while (rs.next()) {
                    String aid = rs.getString("animal_id");
                    String vac = rs.getString("vacuna");
                    String clave = aid + "|" + (vac != null ? vac.trim().toLowerCase(Locale.ROOT) : "");
                    if (ultimasPorAnimalVacuna.containsKey(clave)) {
                        continue; // Ya nos quedamos con la dosis más reciente de esta vacuna para el animal
                    }
                    String prox = rs.getString("proxima_dosis");
                    Map<String, Object> fila = new LinkedHashMap<>();
                    fila.put("vacunacion_id", rs.getString("vacunacion_id"));
                    fila.put("animal_id", aid);
                    fila.put("caravana", rs.getString("caravana"));
                    fila.put("especie_nombre", rs.getString("especie_nombre"));
                    fila.put("vacuna", vac);
                    fila.put("fecha_aplicacion", rs.getString("fecha_aplicacion"));
                    fila.put("proxima_dosis", prox);

                    if (prox != null && prox.length() >= 10) {
                        long dias = ChronoUnit.DAYS.between(hoy, LocalDate.parse(prox.substring(0, 10)));
                        fila.put("dias_restantes", (int) dias);
                        if (dias <= 30) {
                            String nivel = dias < 0 ? "VENCIDA" : (dias <= 7 ? "ALERTA_1_SEMANA" : "ALERTA_1_MES");
                            fila.put("nivel_alerta", nivel);
                            ultimasPorAnimalVacuna.put(clave, fila);
                            continue;
                        }
                    }
                    // Registramos igualmente clave vacía para que una dosis más vieja no dispare alerta
                    ultimasPorAnimalVacuna.put(clave, null);
                }
            }
        } catch (Exception e) {
            e.printStackTrace();
        }

        for (Map<String, Object> m : ultimasPorAnimalVacuna.values()) {
            if (m != null) {
                alertas.add(m);
            }
        }
        java.util.Collections.sort(alertas, new Comparator<Map<String, Object>>() {
            @Override
            public int compare(Map<String, Object> a, Map<String, Object> b) {
                return Integer.compare((Integer) a.get("dias_restantes"), (Integer) b.get("dias_restantes"));
            }
        });
        return alertas;
    }

    /**
     * Recalcula el estado_salud de un animal en SQLite a partir de su vacunación activa más reciente.
     */
    private static void recalcularEstadoSaludAnimalLocal(Connection cn, String animalId, String ahora) throws SQLException {
        String nuevoEstado = Animal.SALUD_SIN_CONTROL;
        try (PreparedStatement psSel = cn.prepareStatement(
                "SELECT estado_salud_resultante FROM vacunaciones "
              + "WHERE animal_id = ? AND deleted_at IS NULL "
              + "ORDER BY fecha_aplicacion DESC, created_at DESC LIMIT 1")) {
            psSel.setString(1, animalId);
            try (ResultSet rs = psSel.executeQuery()) {
                if (rs.next()) {
                    nuevoEstado = rs.getString("estado_salud_resultante");
                }
            }
        }
        try (PreparedStatement psUpd = cn.prepareStatement(
                "UPDATE animales SET estado_salud = ?, updated_at = ?, sync_pendiente = 1 WHERE id = ?")) {
            psUpd.setString(1, nuevoEstado);
            psUpd.setString(2, ahora);
            psUpd.setString(3, animalId);
            psUpd.executeUpdate();
        }
    }

    // 4. VENTAS POR LOTE E HISTORIAL AGRUPADO POR DÍA

    public static final class ItemLoteVenta {
        public final Animal animal;
        public final Double pesoVentaKg;
        public final double precioUnitarioArs;

        public ItemLoteVenta(Animal animal, Double pesoVentaKg, double precioUnitarioArs) {
            this.animal            = animal;
            this.pesoVentaKg       = pesoVentaKg;
            this.precioUnitarioArs = precioUnitarioArs;
        }
    }

    /**
     * Registra una Venta por Lote en SQLite dentro de UNA SOLA transacción:
     *  1. Crea la cabecera en "ventas" con sync_pendiente = 1.
     *  2. Por cada animal del lote, congela edad_meses_venta, peso_kg_venta
     *     y precio_unitario_ars en "detalle_ventas".
     *  3. Cambia el estado del animal a 'VENDIDO' (desaparece de disponibles).
     */
    public synchronized String registrarVentaPorLoteLocal(
            String usuarioId,
            String fechaVentaIso,
            String comprador,
            String compradorDoc,
            Double cotizacionUsd,
            String observaciones,
            List<ItemLoteVenta> items
    ) throws SQLException {
        String ventaId = UUID.randomUUID().toString();
        String ahora   = Instant.now().toString();
        String fechaTs = fechaVentaIso + "T12:00:00-03:00";

        Connection cn = ConexionSqlite.getConexion();
        boolean autoCommitOriginal = cn.getAutoCommit();
        cn.setAutoCommit(false);

        try {
            // Verificación estricta de Bloqueo por Sanidad y disponibilidad antes de vender
            String sqlCheckSanidad =
                "SELECT a.caravana, a.estado, " +
                "       EXISTS ( " +
                "           SELECT 1 FROM vacunaciones v " +
                "            WHERE v.animal_id = a.id " +
                "              AND v.deleted_at IS NULL " +
                "              AND (v.proxima_dosis IS NULL OR v.proxima_dosis = '' OR substr(v.proxima_dosis,1,10) >= ?) " +
                "       ) AS tiene_vacuna_vigente " +
                "  FROM animales a " +
                " WHERE a.id = ? AND a.deleted_at IS NULL " +
                " LIMIT 1";
            try (PreparedStatement psChk = cn.prepareStatement(sqlCheckSanidad)) {
                for (ItemLoteVenta it : items) {
                    psChk.setString(1, fechaVentaIso);
                    psChk.setString(2, it.animal.getId());
                    try (ResultSet rsChk = psChk.executeQuery()) {
                        if (!rsChk.next()) {
                            throw new SQLException("El animal " + it.animal.getCaravana() + " ya no existe.");
                        }
                        if (!"DISPONIBLE".equals(rsChk.getString("estado"))) {
                            throw new SQLException("El animal " + rsChk.getString("caravana") + " ya no está DISPONIBLE.");
                        }
                        if (rsChk.getInt("tiene_vacuna_vigente") != 1) {
                            throw new SQLException(
                                    "Bloqueo por Sanidad: No se puede procesar la venta del animal "
                                  + rsChk.getString("caravana") + " porque no tiene su esquema de vacunación al día."
                            );
                        }
                    }
                }
            }

            String sqlVenta =
                "INSERT INTO ventas " +
                "    (id, usuario_id, fecha, comprador, comprador_doc, cotizacion_usd, " +
                "     estado, observaciones, created_at, updated_at, deleted_at, sync_pendiente) " +
                "VALUES (?, ?, ?, ?, ?, ?, 'COMPLETADA', ?, ?, ?, NULL, 1)";
            try (PreparedStatement psV = cn.prepareStatement(sqlVenta)) {
                psV.setString(1, ventaId);
                psV.setString(2, usuarioId);
                psV.setString(3, fechaTs);
                psV.setString(4, comprador.trim());
                psV.setString(5, (compradorDoc != null && !compradorDoc.isBlank()) ? compradorDoc.trim() : null);
                if (cotizacionUsd != null && cotizacionUsd > 0) {
                    psV.setDouble(6, cotizacionUsd);
                } else {
                    psV.setNull(6, java.sql.Types.REAL);
                }
                psV.setString(7, (observaciones != null && !observaciones.isBlank()) ? observaciones.trim() : null);
                psV.setString(8, ahora);
                psV.setString(9, ahora);
                psV.executeUpdate();
            }

            String sqlDet =
                "INSERT INTO detalle_ventas " +
                "    (id, venta_id, animal_id, edad_meses_venta, peso_kg_venta, " +
                "     precio_unitario_ars, created_at, updated_at, deleted_at, sync_pendiente) " +
                "VALUES (?, ?, ?, ?, ?, ?, ?, ?, NULL, 1)";

            String sqlUpdAnimal =
                "UPDATE animales " +
                "   SET estado         = 'VENDIDO', " +
                "       fecha_baja     = ?, " +
                "       peso_kg        = COALESCE(?, peso_kg), " +
                "       updated_at     = ?, " +
                "       sync_pendiente = 1 " +
                " WHERE id = ?";

            try (PreparedStatement psD = cn.prepareStatement(sqlDet);
                 PreparedStatement psA = cn.prepareStatement(sqlUpdAnimal)) {

                for (ItemLoteVenta it : items) {
                    int edadMeses = Animal.calcularEdadMeses(it.animal.getFechaNacimiento(), fechaVentaIso);
                    Double pesoFinal = it.pesoVentaKg != null ? it.pesoVentaKg : it.animal.getPesoKg();

                    psD.setString(1, UUID.randomUUID().toString());
                    psD.setString(2, ventaId);
                    psD.setString(3, it.animal.getId());
                    psD.setInt(4, edadMeses);
                    if (pesoFinal != null) {
                        psD.setDouble(5, pesoFinal);
                    } else {
                        psD.setNull(5, java.sql.Types.REAL);
                    }
                    psD.setDouble(6, it.precioUnitarioArs);
                    psD.setString(7, ahora);
                    psD.setString(8, ahora);
                    psD.executeUpdate();

                    psA.setString(1, fechaVentaIso);
                    if (pesoFinal != null) {
                        psA.setDouble(2, pesoFinal);
                    } else {
                        psA.setNull(2, java.sql.Types.REAL);
                    }
                    psA.setString(3, ahora);
                    psA.setString(4, it.animal.getId());
                    psA.executeUpdate();
                }
            }

            cn.commit();
            return ventaId;
        } catch (SQLException e) {
            cn.rollback();
            throw e;
        } finally {
            cn.setAutoCommit(autoCommitOriginal);
        }
    }

    /**
     * 1° Nivel del Historial: Ventas agrupadas por DÍA (ej: 13-10-2026,
     * 14-11-2026) con la cantidad total de animales vendidos y el desglose
     * por tipo/especie (ej: "2 Vaca, 1 Cabra").
     */
    public synchronized List<Map<String, Object>> listarResumenVentasPorDia(String qCaravana) {
        List<Map<String, Object>> lista = new ArrayList<>();
        String filtroCaravana = "";
        if (qCaravana != null && !qCaravana.trim().isEmpty()) {
            filtroCaravana =
                "AND EXISTS ( " +
                "    SELECT 1 FROM ventas v2 " +
                "    JOIN detalle_ventas d2 ON d2.venta_id = v2.id AND d2.deleted_at IS NULL " +
                "    JOIN animales a2 ON a2.id = d2.animal_id " +
                "    WHERE substr(v2.fecha, 1, 10) = por_especie.fecha_dia " +
                "      AND v2.deleted_at IS NULL " +
                "      AND upper(a2.caravana) LIKE upper(?) " +
                ")";
        }

        String sql =
            "SELECT " +
            "    por_especie.fecha_dia, " +
            "    SUM(por_especie.cant_especie) AS total_animales, " +
            "    GROUP_CONCAT(por_especie.cant_especie || ' ' || por_especie.especie_nombre, ', ') AS desglose_tipos, " +
            "    SUM(por_especie.subtotal_ars) AS total_dia_ars, " +
            "    SUM(por_especie.subtotal_usd) AS total_dia_usd " +
            "FROM ( " +
            "    SELECT " +
            "        substr(v.fecha, 1, 10) AS fecha_dia, " +
            "        e.nombre               AS especie_nombre, " +
            "        COUNT(d.id)            AS cant_especie, " +
            "        SUM(d.precio_unitario_ars) AS subtotal_ars, " +
            "        SUM(CASE WHEN v.cotizacion_usd > 0 THEN d.precio_unitario_ars / v.cotizacion_usd ELSE 0 END) AS subtotal_usd " +
            "    FROM ventas v " +
            "    JOIN detalle_ventas d ON d.venta_id = v.id AND d.deleted_at IS NULL " +
            "    JOIN animales a       ON a.id = d.animal_id " +
            "    JOIN especies e       ON e.id = a.especie_id " +
            "    WHERE v.deleted_at IS NULL " +
            "    GROUP BY substr(v.fecha, 1, 10), e.nombre " +
            ") AS por_especie " +
            "WHERE 1=1 " + filtroCaravana +
            " GROUP BY por_especie.fecha_dia " +
            "ORDER BY por_especie.fecha_dia DESC";

        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            if (qCaravana != null && !qCaravana.trim().isEmpty()) {
                ps.setString(1, "%" + qCaravana.trim() + "%");
            }
            try (ResultSet rs = ps.executeQuery()) {
                while (rs.next()) {
                    String fIso = rs.getString("fecha_dia");
                    String fArg = formatearFechaArg(fIso);
                    Map<String, Object> fila = new LinkedHashMap<>();
                    fila.put("fecha_dia", fIso);
                    fila.put("fecha_formateada", fArg);
                    fila.put("total_animales", rs.getInt("total_animales"));
                    fila.put("desglose_tipos", rs.getString("desglose_tipos"));
                    fila.put("total_dia_ars", rs.getDouble("total_dia_ars"));
                    fila.put("total_dia_usd", rs.getDouble("total_dia_usd"));
                    lista.add(fila);
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return lista;
    }

    /**
     * 2° Nivel del Historial: al seleccionar un día, devuelve qué animales
     * específicos (caravanas, tipo, si era Chivito, edad congelada, peso
     * congelado, comprador y precio) se vendieron en esa fecha.
     */
    public synchronized List<Map<String, Object>> listarAnimalesVendidosPorDia(String fechaIso, String qCaravana) {
        List<Map<String, Object>> lista = new ArrayList<>();
        StringBuilder sb = new StringBuilder(
            "   SELECT " +
            "       a.caravana, " +
            "       a.sexo, " +
            "       e.nombre AS especie_nombre, " +
            "       d.edad_meses_venta, " +
            "       d.peso_kg_venta, " +
            "       d.precio_unitario_ars, " +
            "       CASE WHEN v.cotizacion_usd > 0 THEN d.precio_unitario_ars / v.cotizacion_usd ELSE 0 END AS precio_usd, " +
            "       v.comprador, " +
            "       COALESCE(u.nombre, 'Puestero') AS puestero_nombre " +
            "     FROM ventas v " +
            "     JOIN detalle_ventas d ON d.venta_id = v.id AND d.deleted_at IS NULL " +
            "     JOIN animales a       ON a.id = d.animal_id " +
            "     JOIN especies e       ON e.id = a.especie_id " +
            "LEFT JOIN usuarios u       ON u.id = v.usuario_id " +
            "    WHERE v.deleted_at IS NULL " +
            "      AND substr(v.fecha, 1, 10) = ?");

        boolean tieneFiltro = (qCaravana != null && !qCaravana.trim().isEmpty());
        if (tieneFiltro) {
            sb.append(" AND upper(a.caravana) LIKE upper(?)");
        }
        sb.append(" ORDER BY a.caravana ASC");

        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sb.toString())) {
            ps.setString(1, fechaIso);
            if (tieneFiltro) {
                ps.setString(2, "%" + qCaravana.trim() + "%");
            }
            try (ResultSet rs = ps.executeQuery()) {
                while (rs.next()) {
                    Map<String, Object> m = new LinkedHashMap<>();
                    String esp = rs.getString("especie_nombre");
                    int edadM  = rs.getInt("edad_meses_venta");
                    boolean esChivito = Animal.esChivito(esp, edadM);

                    m.put("caravana", rs.getString("caravana"));
                    m.put("especie_y_sexo", esp + " (" + rs.getString("sexo") + ")" + (esChivito ? " [CHIVITO]" : ""));
                    m.put("edad_meses_venta", edadM);
                    double p = rs.getDouble("peso_kg_venta");
                    m.put("peso_kg_venta", rs.wasNull() ? null : p);
                    m.put("comprador", rs.getString("comprador"));
                    m.put("puestero_nombre", rs.getString("puestero_nombre"));
                    m.put("precio_unitario_ars", rs.getDouble("precio_unitario_ars"));
                    m.put("precio_usd", rs.getDouble("precio_usd"));
                    lista.add(m);
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return lista;
    }

    /**
     * Devuelve la última venta registrada en SQLite (con estado COMPLETADA o ANULADA y su detalle)
     * para el componente colapsable de la pestaña de Ventas.
     */
    public synchronized Map<String, Object> obtenerUltimaVentaLocal() {
        List<Map<String, Object>> lista = listarHistorialCompletoVentas("", "TODOS", 1);
        if (lista.isEmpty()) {
            return null;
        }
        Map<String, Object> ultima = lista.get(0);
        String ventaId = (String) ultima.get("id");
        boolean anulada = "ANULADA".equals(ultima.get("estado_venta"));

        List<Map<String, Object>> items = new ArrayList<>();
        String sqlDet =
            "SELECT d.edad_meses_venta, " +
            "       d.peso_kg_venta, " +
            "       d.precio_unitario_ars, " +
            "       CASE WHEN v.cotizacion_usd > 0 THEN d.precio_unitario_ars / v.cotizacion_usd ELSE 0 END AS precio_usd, " +
            "       a.caravana, " +
            "       a.sexo, " +
            "       e.nombre AS especie_nombre " +
            "  FROM detalle_ventas d " +
            "  JOIN ventas v   ON v.id = d.venta_id " +
            "  JOIN animales a ON a.id = d.animal_id " +
            "  JOIN especies e ON e.id = a.especie_id " +
            " WHERE d.venta_id = ? " +
            "   AND (? = 1 OR d.deleted_at IS NULL) " +
            " ORDER BY a.caravana ASC";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sqlDet)) {
            ps.setString(1, ventaId);
            ps.setInt(2, anulada ? 1 : 0);
            try (ResultSet rs = ps.executeQuery()) {
                while (rs.next()) {
                    Map<String, Object> it = new LinkedHashMap<>();
                    String esp = rs.getString("especie_nombre");
                    int edadM = rs.getInt("edad_meses_venta");
                    boolean esChiv = Animal.esChivito(esp, edadM);
                    it.put("caravana", rs.getString("caravana"));
                    it.put("especie_nombre", esp);
                    it.put("especie_y_sexo", esp + " (" + rs.getString("sexo") + ")" + (esChiv ? " [CHIVITO]" : ""));
                    it.put("edad_meses_venta", edadM);
                    double p = rs.getDouble("peso_kg_venta");
                    it.put("peso_kg_venta", rs.wasNull() ? null : p);
                    it.put("precio_unitario_ars", rs.getDouble("precio_unitario_ars"));
                    it.put("precio_usd", rs.getDouble("precio_usd"));
                    items.add(it);
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        ultima.put("items", items);
        return ultima;
    }

    /**
     * Lista el historial completo de ventas (COMPLETADA y ANULADA) para la pestaña independiente.
     */
    public synchronized List<Map<String, Object>> listarHistorialCompletoVentas(String q, String estadoFiltro) {
        return listarHistorialCompletoVentas(q, estadoFiltro, null);
    }

    private List<Map<String, Object>> listarHistorialCompletoVentas(String q, String estadoFiltro, Integer limite) {
        List<Map<String, Object>> lista = new ArrayList<>();
        StringBuilder sb = new StringBuilder(
            "   SELECT v.id, " +
            "          v.fecha, " +
            "          v.comprador, " +
            "          v.comprador_doc, " +
            "          v.cotizacion_usd, " +
            "          v.observaciones, " +
            "          v.deleted_at, " +
            "          CASE WHEN v.deleted_at IS NOT NULL OR v.estado = 'ANULADA' THEN 'ANULADA' ELSE 'COMPLETADA' END AS estado_venta, " +
            "          COALESCE(u.nombre, 'Puestero') AS puestero_nombre, " +
            "          (SELECT COUNT(*) " +
            "             FROM detalle_ventas d " +
            "            WHERE d.venta_id = v.id " +
            "              AND (v.deleted_at IS NOT NULL OR d.deleted_at IS NULL)) AS cant_animales, " +
            "          (SELECT COALESCE(SUM(d.precio_unitario_ars), 0) " +
            "             FROM detalle_ventas d " +
            "            WHERE d.venta_id = v.id " +
            "              AND (v.deleted_at IS NOT NULL OR d.deleted_at IS NULL)) AS total_ars, " +
            "          (SELECT GROUP_CONCAT(a.caravana || ' (' || e.nombre || ')', ', ') " +
            "             FROM detalle_ventas d " +
            "             JOIN animales a ON a.id = d.animal_id " +
            "             JOIN especies e ON e.id = a.especie_id " +
            "            WHERE d.venta_id = v.id " +
            "              AND (v.deleted_at IS NOT NULL OR d.deleted_at IS NULL)) AS resumen_animales " +
            "     FROM ventas v " +
            "LEFT JOIN usuarios u ON u.id = v.usuario_id " +
            "    WHERE 1=1");

        List<Object> params = new ArrayList<>();
        if ("COMPLETADA".equalsIgnoreCase(estadoFiltro)) {
            sb.append(" AND v.deleted_at IS NULL AND COALESCE(v.estado, 'COMPLETADA') <> 'ANULADA'");
        } else if ("ANULADA".equalsIgnoreCase(estadoFiltro)) {
            sb.append(" AND (v.deleted_at IS NOT NULL OR v.estado = 'ANULADA')");
        }

        if (q != null && !q.trim().isEmpty()) {
            sb.append(
                "AND ( " +
                "    upper(v.comprador) LIKE upper(?) " +
                "    OR EXISTS ( " +
                "        SELECT 1 FROM detalle_ventas d2 " +
                "        JOIN animales a2 ON a2.id = d2.animal_id " +
                "        WHERE d2.venta_id = v.id " +
                "          AND upper(a2.caravana) LIKE upper(?) " +
                "    ) " +
                ")");
            String term = "%" + q.trim() + "%";
            params.add(term);
            params.add(term);
        }

        sb.append(" ORDER BY v.fecha DESC, v.created_at DESC");
        if (limite != null && limite > 0) {
            sb.append(" LIMIT ").append(limite);
        }

        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sb.toString())) {
            for (int i = 0; i < params.size(); i++) {
                ps.setObject(i + 1, params.get(i));
            }
            try (ResultSet rs = ps.executeQuery()) {
                while (rs.next()) {
                    Map<String, Object> fila = new LinkedHashMap<>();
                    String fechaRaw = rs.getString("fecha");
                    String fechaDia = (fechaRaw != null && fechaRaw.length() >= 10) ? fechaRaw.substring(0, 10) : "";
                    double totalArs = rs.getDouble("total_ars");
                    double cotUsd   = rs.getDouble("cotizacion_usd");
                    double totalUsd = (!rs.wasNull() && cotUsd > 0) ? (totalArs / cotUsd) : 0.0;

                    fila.put("id", rs.getString("id"));
                    fila.put("fecha", fechaRaw);
                    fila.put("fecha_formateada", formatearFechaArg(fechaDia));
                    fila.put("comprador", rs.getString("comprador"));
                    fila.put("comprador_doc", rs.getString("comprador_doc"));
                    fila.put("cotizacion_usd", cotUsd > 0 ? cotUsd : null);
                    fila.put("observaciones", rs.getString("observaciones"));
                    fila.put("deleted_at", rs.getString("deleted_at"));
                    fila.put("estado_venta", rs.getString("estado_venta"));
                    fila.put("puestero_nombre", rs.getString("puestero_nombre"));
                    fila.put("cant_animales", rs.getInt("cant_animales"));
                    fila.put("total_ars", totalArs);
                    fila.put("total_usd", totalUsd);
                    fila.put("resumen_animales", rs.getString("resumen_animales"));
                    lista.add(fila);
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return lista;
    }

    /**
     * Anula una venta localmente (Soft Delete): cambia su estado a ANULADA,
     * conserva todo el historial y revierte los animales vendidos a DISPONIBLE.
     */
    public synchronized int anularVentaLocal(String ventaId) throws SQLException {
        String ahora = Instant.now().toString();
        Connection cn = ConexionSqlite.getConexion();
        boolean autoOriginal = cn.getAutoCommit();
        cn.setAutoCommit(false);
        try {
            try (PreparedStatement psCheck = cn.prepareStatement(
                    "SELECT deleted_at, estado FROM ventas WHERE id = ? LIMIT 1")) {
                psCheck.setString(1, ventaId);
                try (ResultSet rs = psCheck.executeQuery()) {
                    if (!rs.next()) {
                        throw new SQLException("La venta indicada no existe.");
                    }
                    if (rs.getString("deleted_at") != null || "ANULADA".equalsIgnoreCase(rs.getString("estado"))) {
                        throw new SQLException("Esta venta ya se encuentra en estado ANULADA.");
                    }
                }
            }

            try (PreparedStatement psV = cn.prepareStatement(
                    "UPDATE ventas SET estado = 'ANULADA', deleted_at = ?, updated_at = ?, sync_pendiente = 1 "
                  + "WHERE id = ? AND deleted_at IS NULL")) {
                psV.setString(1, ahora);
                psV.setString(2, ahora);
                psV.setString(3, ventaId);
                psV.executeUpdate();
            }

            try (PreparedStatement psD = cn.prepareStatement(
                    "UPDATE detalle_ventas SET deleted_at = ?, updated_at = ?, sync_pendiente = 1 "
                  + "WHERE venta_id = ? AND deleted_at IS NULL")) {
                psD.setString(1, ahora);
                psD.setString(2, ahora);
                psD.setString(3, ventaId);
                psD.executeUpdate();
            }

            int revertidos;
            try (PreparedStatement psA = cn.prepareStatement(
                    "UPDATE animales SET estado = 'DISPONIBLE', fecha_baja = NULL, updated_at = ?, sync_pendiente = 1 "
                  + "WHERE id IN (SELECT animal_id FROM detalle_ventas WHERE venta_id = ?) AND estado = 'VENDIDO'")) {
                psA.setString(1, ahora);
                psA.setString(2, ventaId);
                revertidos = psA.executeUpdate();
            }

            cn.commit();
            return revertidos;
        } catch (SQLException e) {
            cn.rollback();
            throw e;
        } finally {
            cn.setAutoCommit(autoOriginal);
        }
    }

    // 4b. CONFIGURACIÓN DE PRECIOS BASE (SQLite + Sync)

    /**
     * Lee los precios base configurados en SQLite (o desde sync_estado si la tabla está vacía).
     */
    public synchronized Map<String, Double> obtenerPreciosBaseLocal() {
        Map<String, Double> res = new LinkedHashMap<>();
        res.put("precio_kg_bovino_ars", 3500.0);
        res.put("precio_kg_caprino_ars", 4500.0);
        res.put("precio_fijo_chivito_ars", 70000.0);

        String sql = "SELECT clave, valor_numerico FROM configuracion_precios";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql);
             ResultSet rs = ps.executeQuery()) {
            while (rs.next()) {
                double val = rs.getDouble("valor_numerico");
                if (val > 0) {
                    res.put(rs.getString("clave"), val);
                }
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return res;
    }

    /**
     * Guarda los precios base en SQLite (con sync_pendiente = 1) y actualiza sync_estado
     * para consumo inmediato en los autocálculos de ventas offline.
     */
    public synchronized void guardarPreciosBaseLocal(
            double kgBovino,
            double kgCaprino,
            double fijoChivito,
            String adminId
    ) throws SQLException {
        String ahora = Instant.now().toString();
        String sql =
            "INSERT INTO configuracion_precios (clave, valor_numerico, actualizado_por, updated_at, sync_pendiente) " +
            "VALUES (?, ?, ?, ?, 1) " +
            "ON CONFLICT(clave) DO UPDATE SET " +
            "    valor_numerico  = excluded.valor_numerico, " +
            "    actualizado_por = excluded.actualizado_por, " +
            "    updated_at      = excluded.updated_at, " +
            "    sync_pendiente  = 1";
        Connection cn = ConexionSqlite.getConexion();
        boolean autoOriginal = cn.getAutoCommit();
        cn.setAutoCommit(false);
        try {
            try (PreparedStatement ps = cn.prepareStatement(sql)) {
                ps.setString(1, "precio_kg_bovino_ars");
                ps.setDouble(2, kgBovino);
                ps.setString(3, adminId);
                ps.setString(4, ahora);
                ps.executeUpdate();

                ps.setString(1, "precio_kg_caprino_ars");
                ps.setDouble(2, kgCaprino);
                ps.setString(3, adminId);
                ps.setString(4, ahora);
                ps.executeUpdate();

                ps.setString(1, "precio_fijo_chivito_ars");
                ps.setDouble(2, fijoChivito);
                ps.setString(3, adminId);
                ps.setString(4, ahora);
                ps.executeUpdate();
            }
            cn.commit();
        } catch (SQLException e) {
            cn.rollback();
            throw e;
        } finally {
            cn.setAutoCommit(autoOriginal);
        }

        setMeta("precio_kg_vaca_ars", String.valueOf(kgBovino));
        setMeta("precio_kg_cabra_ars", String.valueOf(kgCaprino));
        setMeta("precio_base_chivito_ars", String.valueOf(fijoChivito));
    }

    /**
     * Convierte una fecha ISO AAAA-MM-DD a formato argentino DD-MM-AAAA para mostrar en el historial.
     */
    public static String formatearFechaArg(String iso) {
        if (iso == null || iso.length() < 10) {
            return iso != null ? iso : "";
        }
        return iso.substring(8, 10) + "-" + iso.substring(5, 7) + "-" + iso.substring(0, 4);
    }

    // 5. EMPAQUETADO DE LOTE PENDIENTE PARA SUBIR A SUPABASE (PUSH)

    /**
     * Empaqueta todos los registros con sync_pendiente = 1 en un único JSON respetando el orden de claves foráneas.
     * Devuelve null si no hay cambios locales pendientes de subir.
     */
    public synchronized String construirJsonPushPendientes() {
        List<String> jsonAnimales = new ArrayList<>();
        for (Animal a : buscarAnimalesPendientes()) {
            jsonAnimales.add(a.toJson());
        }

        List<String> jsonVacunas = new ArrayList<>();
        for (Vacunacion v : buscarVacunacionesPendientes()) {
            jsonVacunas.add(v.toJson());
        }

        List<String> jsonVentas   = buscarVentasPendientesJson();
        List<String> jsonDetalles = buscarDetallesPendientesJson();

        if (jsonAnimales.isEmpty() && jsonVacunas.isEmpty() && jsonVentas.isEmpty() && jsonDetalles.isEmpty()) {
            return null;
        }

        return "{"
                + "\"animales\":[" + String.join(",", jsonAnimales) + "],"
                + "\"vacunaciones\":[" + String.join(",", jsonVacunas) + "],"
                + "\"ventas\":[" + String.join(",", jsonVentas) + "],"
                + "\"detalle_ventas\":[" + String.join(",", jsonDetalles) + "]"
                + "}";
    }

    /**
     * Recupera de SQLite los animales marcados con sync_pendiente = 1 junto con los metadatos de su especie.
     */
    private List<Animal> buscarAnimalesPendientes() {
        List<Animal> l = new ArrayList<>();
        String sql =
            "SELECT a.*, e.nombre AS especie_nombre, e.requiere_peso AS especie_requiere_peso " +
            "  FROM animales a JOIN especies e ON e.id = a.especie_id " +
            " WHERE a.sync_pendiente = 1";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql);
             ResultSet rs = ps.executeQuery()) {
            while (rs.next()) {
                l.add(mapearAnimal(rs));
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return l;
    }

    /**
     * Recupera de SQLite las vacunaciones pendientes de sincronizar hacia el servidor.
     */
    private List<Vacunacion> buscarVacunacionesPendientes() {
        List<Vacunacion> l = new ArrayList<>();
        String sql = "SELECT * FROM vacunaciones WHERE sync_pendiente = 1";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql);
             ResultSet rs = ps.executeQuery()) {
            while (rs.next()) {
                l.add(new Vacunacion(
                        rs.getString("id"),
                        rs.getString("animal_id"),
                        rs.getString("veterinario_id"),
                        rs.getString("vacuna"),
                        rs.getString("fecha_aplicacion"),
                        rs.getString("proxima_dosis"),
                        rs.getString("estado_salud_resultante"),
                        rs.getString("observaciones"),
                        rs.getString("created_at"),
                        rs.getString("updated_at"),
                        rs.getString("deleted_at"),
                        true,
                        rs.getInt("es_recurrente") == 1
                ));
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return l;
    }

    /**
     * Consulta las cabeceras de ventas pendientes de subida y las serializa manualmente a objetos JSON.
     */
    private List<String> buscarVentasPendientesJson() {
        List<String> l = new ArrayList<>();
        String sql = "SELECT * FROM ventas WHERE sync_pendiente = 1";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql);
             ResultSet rs = ps.executeQuery()) {
            while (rs.next()) {
                double cot = rs.getDouble("cotizacion_usd");
                String cotStr = rs.wasNull() ? "null" : String.format(Locale.US, "%.4f", cot);
                String j = "{"
                        + "\"id\":" + EntidadBase.jsonStr(rs.getString("id")) + ","
                        + "\"usuario_id\":" + EntidadBase.jsonStr(rs.getString("usuario_id")) + ","
                        + "\"fecha\":" + EntidadBase.jsonStr(rs.getString("fecha")) + ","
                        + "\"comprador\":" + EntidadBase.jsonStr(rs.getString("comprador")) + ","
                        + "\"comprador_doc\":" + EntidadBase.jsonStr(rs.getString("comprador_doc")) + ","
                        + "\"cotizacion_usd\":" + cotStr + ","
                        + "\"observaciones\":" + EntidadBase.jsonStr(rs.getString("observaciones")) + ","
                        + "\"created_at\":" + EntidadBase.jsonStr(rs.getString("created_at")) + ","
                        + "\"updated_at\":" + EntidadBase.jsonStr(rs.getString("updated_at")) + ","
                        + "\"deleted_at\":" + EntidadBase.jsonStr(rs.getString("deleted_at"))
                        + "}";
                l.add(j);
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return l;
    }

    /**
     * Consulta los renglones de detalle_ventas pendientes de subida y los serializa a formato JSON.
     */
    private List<String> buscarDetallesPendientesJson() {
        List<String> l = new ArrayList<>();
        String sql = "SELECT * FROM detalle_ventas WHERE sync_pendiente = 1";
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql);
             ResultSet rs = ps.executeQuery()) {
            while (rs.next()) {
                double peso = rs.getDouble("peso_kg_venta");
                String pesoStr = rs.wasNull() ? "null" : String.format(Locale.US, "%.2f", peso);
                String j = "{"
                        + "\"id\":" + EntidadBase.jsonStr(rs.getString("id")) + ","
                        + "\"venta_id\":" + EntidadBase.jsonStr(rs.getString("venta_id")) + ","
                        + "\"animal_id\":" + EntidadBase.jsonStr(rs.getString("animal_id")) + ","
                        + "\"edad_meses_venta\":" + rs.getInt("edad_meses_venta") + ","
                        + "\"peso_kg_venta\":" + pesoStr + ","
                        + "\"precio_unitario_ars\":" + String.format(Locale.US, "%.2f", rs.getDouble("precio_unitario_ars")) + ","
                        + "\"created_at\":" + EntidadBase.jsonStr(rs.getString("created_at")) + ","
                        + "\"updated_at\":" + EntidadBase.jsonStr(rs.getString("updated_at")) + ","
                        + "\"deleted_at\":" + EntidadBase.jsonStr(rs.getString("deleted_at"))
                        + "}";
                l.add(j);
            }
        } catch (SQLException e) {
            e.printStackTrace();
        }
        return l;
    }

    /**
     * Marca todos los registros subidos con éxito como sync_pendiente = 0.
     */
    public synchronized void marcarTodoSincronizado() throws SQLException {
        Connection cn = ConexionSqlite.getConexion();
        try (java.sql.Statement st = cn.createStatement()) {
            st.execute("UPDATE animales       SET sync_pendiente = 0 WHERE sync_pendiente = 1");
            st.execute("UPDATE vacunaciones   SET sync_pendiente = 0 WHERE sync_pendiente = 1");
            st.execute("UPDATE ventas         SET sync_pendiente = 0 WHERE sync_pendiente = 1");
            st.execute("UPDATE detalle_ventas SET sync_pendiente = 0 WHERE sync_pendiente = 1");
        }
    }

    // Marca como subidos los ids confirmados por el servidor.
    // Si el registro se editó mientras se subía, queda pendiente.
    public synchronized int marcarSincronizados(String tabla, Map<String, String> idsConUpdatedAt) throws SQLException {
        if (!List.of("animales", "vacunaciones", "ventas", "detalle_ventas").contains(tabla) || idsConUpdatedAt.isEmpty()) {
            return 0;
        }
        String sql = "UPDATE " + tabla + " SET sync_pendiente = 0 "
                   + "WHERE id = ? AND sync_pendiente = 1 AND (? IS NULL OR updated_at = ?)";
        int total = 0;
        try (PreparedStatement ps = ConexionSqlite.getConexion().prepareStatement(sql)) {
            for (Map.Entry<String, String> e : idsConUpdatedAt.entrySet()) {
                ps.setString(1, e.getKey());
                ps.setString(2, e.getValue());
                ps.setString(3, e.getValue());
                total += ps.executeUpdate();
            }
        }
        return total;
    }

    // 6. APLICAR DATOS DESCARGADOS DESDE SUPABASE (PULL TRANSACCIONAL)

    /**
     * Aplica en SQLite todos los registros descargados en el PULL dentro de una única transacción,
     * protegiendo las filas locales con sync_pendiente = 1 y actualizando el cursor ultimo_pull.
     */
    public synchronized void aplicarPullDesdeServidor(
            List<Map<String, String>> usuarios,
            List<Map<String, String>> animales,
            List<Map<String, String>> vacunaciones,
            List<Map<String, String>> ventas,
            List<Map<String, String>> detalles,
            String nuevoCursor
    ) throws SQLException {
        Connection cn = ConexionSqlite.getConexion();
        boolean autoOriginal = cn.getAutoCommit();
        cn.setAutoCommit(false);

        try {
            // 1) Usuarios
            String sqlU =
                "INSERT INTO usuarios " +
                "    (id, nombre, email, password_hash, rol, estado, creado_por, " +
                "     created_at, updated_at, deleted_at, sync_pendiente) " +
                "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0) " +
                "ON CONFLICT(id) DO UPDATE SET " +
                "    nombre = excluded.nombre, " +
                "    email = excluded.email, " +
                "    password_hash = excluded.password_hash, " +
                "    rol = excluded.rol, " +
                "    estado = excluded.estado, " +
                "    creado_por = excluded.creado_por, " +
                "    updated_at = excluded.updated_at, " +
                "    deleted_at = excluded.deleted_at, " +
                "    sync_pendiente = 0";
            try (PreparedStatement ps = cn.prepareStatement(sqlU)) {
                for (Map<String, String> u : usuarios) {
                    ps.setString(1, u.get("id"));
                    ps.setString(2, u.getOrDefault("nombre", ""));
                    ps.setString(3, u.getOrDefault("email", ""));
                    ps.setString(4, u.getOrDefault("password_hash", ""));
                    ps.setString(5, u.getOrDefault("rol", "PUESTERO"));
                    ps.setString(6, u.getOrDefault("estado", "ACTIVO"));
                    ps.setString(7, u.get("creado_por"));
                    ps.setString(8, u.getOrDefault("created_at", Instant.now().toString()));
                    ps.setString(9, u.getOrDefault("updated_at", Instant.now().toString()));
                    ps.setString(10, u.get("deleted_at"));
                    ps.executeUpdate();
                }
            }

            // 2) Animales (no pisa cambios locales con sync_pendiente = 1)
            String sqlA =
                "INSERT INTO animales " +
                "    (id, caravana, especie_id, usuario_id, sexo, fecha_nacimiento, " +
                "     peso_kg, estado, estado_salud, fecha_baja, observaciones, " +
                "     created_at, updated_at, deleted_at, sync_pendiente) " +
                "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0) " +
                "ON CONFLICT(id) DO UPDATE SET " +
                "    caravana         = excluded.caravana, " +
                "    especie_id       = excluded.especie_id, " +
                "    sexo             = excluded.sexo, " +
                "    fecha_nacimiento = excluded.fecha_nacimiento, " +
                "    peso_kg          = excluded.peso_kg, " +
                "    estado           = excluded.estado, " +
                "    estado_salud     = excluded.estado_salud, " +
                "    fecha_baja       = excluded.fecha_baja, " +
                "    observaciones    = excluded.observaciones, " +
                "    updated_at       = excluded.updated_at, " +
                "    deleted_at       = excluded.deleted_at, " +
                "    sync_pendiente   = 0 " +
                "WHERE animales.sync_pendiente = 0";
            try (PreparedStatement ps = cn.prepareStatement(sqlA)) {
                for (Map<String, String> a : animales) {
                    String duplicadoLocal = buscarDuplicadoLocalPendiente(cn, a);
                    ps.setString(1, a.get("id"));
                    ps.setString(2, a.getOrDefault("caravana", ""));
                    ps.setString(3, a.getOrDefault("especie_id", Animal.ESPECIE_VACA_ID));
                    ps.setString(4, a.getOrDefault("usuario_id", ""));
                    ps.setString(5, a.getOrDefault("sexo", "H"));
                    ps.setString(6, cortarFecha(a.get("fecha_nacimiento")));
                    String pStr = a.get("peso_kg");
                    if (pStr != null && !pStr.isBlank()) {
                        ps.setDouble(7, Double.parseDouble(pStr));
                    } else {
                        ps.setNull(7, java.sql.Types.REAL);
                    }
                    ps.setString(8, a.getOrDefault("estado", "DISPONIBLE"));
                    ps.setString(9, a.getOrDefault("estado_salud", "SIN_CONTROL"));
                    ps.setString(10, cortarFecha(a.get("fecha_baja")));
                    ps.setString(11, a.get("observaciones"));
                    ps.setString(12, a.getOrDefault("created_at", Instant.now().toString()));
                    ps.setString(13, a.getOrDefault("updated_at", Instant.now().toString()));
                    ps.setString(14, a.get("deleted_at"));
                    ps.executeUpdate();
                    if (duplicadoLocal != null) {
                        fusionarAnimalDuplicado(cn, duplicadoLocal, a.get("id"));
                    }
                }
            }

            // 3) Vacunaciones
            String sqlV =
                "INSERT INTO vacunaciones " +
                "    (id, animal_id, veterinario_id, vacuna, es_recurrente, fecha_aplicacion, " +
                "     proxima_dosis, estado_salud_resultante, observaciones, " +
                "     created_at, updated_at, deleted_at, sync_pendiente) " +
                "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0) " +
                "ON CONFLICT(id) DO UPDATE SET " +
                "    vacuna                  = excluded.vacuna, " +
                "    es_recurrente           = excluded.es_recurrente, " +
                "    fecha_aplicacion        = excluded.fecha_aplicacion, " +
                "    proxima_dosis           = excluded.proxima_dosis, " +
                "    estado_salud_resultante = excluded.estado_salud_resultante, " +
                "    observaciones           = excluded.observaciones, " +
                "    updated_at              = excluded.updated_at, " +
                "    deleted_at              = excluded.deleted_at, " +
                "    sync_pendiente          = 0 " +
                "WHERE vacunaciones.sync_pendiente = 0";
            try (PreparedStatement ps = cn.prepareStatement(sqlV)) {
                for (Map<String, String> v : vacunaciones) {
                    String esRecStr = v.get("es_recurrente");
                    int esRec = (esRecStr == null || "true".equalsIgnoreCase(esRecStr) || "1".equals(esRecStr) || "t".equalsIgnoreCase(esRecStr)) ? 1 : 0;
                    ps.setString(1, v.get("id"));
                    ps.setString(2, v.get("animal_id"));
                    ps.setString(3, v.get("veterinario_id"));
                    ps.setString(4, v.getOrDefault("vacuna", ""));
                    ps.setInt(5, esRec);
                    ps.setString(6, cortarFecha(v.get("fecha_aplicacion")));
                    ps.setString(7, cortarFecha(v.get("proxima_dosis")));
                    ps.setString(8, v.getOrDefault("estado_salud_resultante", "SANO"));
                    ps.setString(9, v.get("observaciones"));
                    ps.setString(10, v.getOrDefault("created_at", Instant.now().toString()));
                    ps.setString(11, v.getOrDefault("updated_at", Instant.now().toString()));
                    ps.setString(12, v.get("deleted_at"));
                    ps.executeUpdate();
                }
            }

            // 4) Ventas
            String sqlVt =
                "INSERT INTO ventas " +
                "    (id, usuario_id, fecha, comprador, comprador_doc, cotizacion_usd, " +
                "     estado, observaciones, created_at, updated_at, deleted_at, sync_pendiente) " +
                "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0) " +
                "ON CONFLICT(id) DO UPDATE SET " +
                "    comprador      = excluded.comprador, " +
                "    comprador_doc  = excluded.comprador_doc, " +
                "    cotizacion_usd = excluded.cotizacion_usd, " +
                "    estado         = excluded.estado, " +
                "    observaciones  = excluded.observaciones, " +
                "    updated_at     = excluded.updated_at, " +
                "    deleted_at     = excluded.deleted_at, " +
                "    sync_pendiente = 0 " +
                "WHERE ventas.sync_pendiente = 0";
            try (PreparedStatement ps = cn.prepareStatement(sqlVt)) {
                for (Map<String, String> vt : ventas) {
                    String estVt = vt.get("deleted_at") != null
                            ? "ANULADA"
                            : vt.getOrDefault("estado", "COMPLETADA");
                    ps.setString(1, vt.get("id"));
                    ps.setString(2, vt.get("usuario_id"));
                    ps.setString(3, vt.getOrDefault("fecha", LocalDate.now().toString()));
                    ps.setString(4, vt.getOrDefault("comprador", ""));
                    ps.setString(5, vt.get("comprador_doc"));
                    String cStr = vt.get("cotizacion_usd");
                    if (cStr != null && !cStr.isBlank()) {
                        ps.setDouble(6, Double.parseDouble(cStr));
                    } else {
                        ps.setNull(6, java.sql.Types.REAL);
                    }
                    ps.setString(7, estVt);
                    ps.setString(8, vt.get("observaciones"));
                    ps.setString(9, vt.getOrDefault("created_at", Instant.now().toString()));
                    ps.setString(10, vt.getOrDefault("updated_at", Instant.now().toString()));
                    ps.setString(11, vt.get("deleted_at"));
                    ps.executeUpdate();
                }
            }

            // 5) Detalle de ventas
            String sqlDv =
                "INSERT INTO detalle_ventas " +
                "    (id, venta_id, animal_id, edad_meses_venta, peso_kg_venta, " +
                "     precio_unitario_ars, created_at, updated_at, deleted_at, sync_pendiente) " +
                "VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0) " +
                "ON CONFLICT(id) DO UPDATE SET " +
                "    peso_kg_venta       = excluded.peso_kg_venta, " +
                "    precio_unitario_ars = excluded.precio_unitario_ars, " +
                "    updated_at          = excluded.updated_at, " +
                "    deleted_at          = excluded.deleted_at, " +
                "    sync_pendiente      = 0 " +
                "WHERE detalle_ventas.sync_pendiente = 0";
            try (PreparedStatement ps = cn.prepareStatement(sqlDv)) {
                for (Map<String, String> dv : detalles) {
                    ps.setString(1, dv.get("id"));
                    ps.setString(2, dv.get("venta_id"));
                    ps.setString(3, dv.get("animal_id"));
                    ps.setInt(4, Integer.parseInt(dv.getOrDefault("edad_meses_venta", "0")));
                    String pStr = dv.get("peso_kg_venta");
                    if (pStr != null && !pStr.isBlank()) {
                        ps.setDouble(5, Double.parseDouble(pStr));
                    } else {
                        ps.setNull(5, java.sql.Types.REAL);
                    }
                    ps.setDouble(6, Double.parseDouble(dv.getOrDefault("precio_unitario_ars", "0")));
                    ps.setString(7, dv.getOrDefault("created_at", Instant.now().toString()));
                    ps.setString(8, dv.getOrDefault("updated_at", Instant.now().toString()));
                    ps.setString(9, dv.get("deleted_at"));
                    ps.executeUpdate();
                }
            }

            cn.commit();
            if (nuevoCursor != null && !nuevoCursor.isBlank()) {
                setMeta("ultimo_pull", nuevoCursor);
            }
        } catch (SQLException e) {
            cn.rollback();
            throw e;
        } finally {
            cn.setAutoCommit(autoOriginal);
        }
    }

    // Busca un animal local sin subir que tenga la misma caravana que uno del servidor.
    private static String buscarDuplicadoLocalPendiente(Connection cn, Map<String, String> remoto) throws SQLException {
        String caravana = remoto.get("caravana");
        if (caravana == null || caravana.isBlank() || remoto.get("deleted_at") != null) {
            return null;
        }
        String sql =
            "SELECT id FROM animales " +
            " WHERE upper(caravana) = upper(?) AND id <> ? " +
            "   AND sync_pendiente = 1 AND deleted_at IS NULL " +
            " LIMIT 1";
        try (PreparedStatement ps = cn.prepareStatement(sql)) {
            ps.setString(1, caravana.trim());
            ps.setString(2, remoto.get("id"));
            try (ResultSet rs = ps.executeQuery()) {
                return rs.next() ? rs.getString("id") : null;
            }
        }
    }

    // Pasa vacunas y ventas del duplicado local al animal del servidor y borra el duplicado.
    private static void fusionarAnimalDuplicado(Connection cn, String idLocal, String idServidor) throws SQLException {
        try (PreparedStatement psV = cn.prepareStatement(
                 "UPDATE vacunaciones SET animal_id = ?, sync_pendiente = 1 WHERE animal_id = ?");
             PreparedStatement psD = cn.prepareStatement(
                 "UPDATE detalle_ventas SET animal_id = ?, sync_pendiente = 1 WHERE animal_id = ?");
             PreparedStatement psA = cn.prepareStatement("DELETE FROM animales WHERE id = ?")) {
            psV.setString(1, idServidor);
            psV.setString(2, idLocal);
            psV.executeUpdate();
            psD.setString(1, idServidor);
            psD.setString(2, idLocal);
            psD.executeUpdate();
            psA.setString(1, idLocal);
            psA.executeUpdate();
        }
    }

    /**
     * Trunca una cadena de fecha ISO-8601 a los primeros 10 caracteres (AAAA-MM-DD) para SQLite.
     */
    private static String cortarFecha(String f) {
        if (f == null || f.isBlank()) {
            return null;
        }
        return f.length() >= 10 ? f.substring(0, 10) : f;
    }

    // 7. SINCRONIZACIÓN JDBC DIRECTA CONTRA SUPABASE (FALLBACK / TURBO)

    /**
     * Lee las credenciales de Supabase desde el archivo .env local o del proyecto web hermano
     * para habilitar la sincronización JDBC directa.
     */
    private static Map<String, String> cargarVariablesEnv() {
        Map<String, String> env = new LinkedHashMap<>();
        java.io.File base = ConexionSqlite.resolverDirectorioBase().toPath().toAbsolutePath().normalize().toFile();
        java.io.File padre = base.getParentFile();
        java.io.File[] candidatos = {
            new java.io.File(".env"),
            new java.io.File(base, ".env"),
            padre != null ? new java.io.File(padre, ".env") : null,
            padre != null ? new java.io.File(new java.io.File(padre, "proyectoPuesto-web"), ".env") : null,
            new java.io.File("/var/www/puesto/.env"),
            new java.io.File("/var/www/html/ies9024/romo/proyectoPuesto-web/.env")
        };
        for (java.io.File f : candidatos) {
            if (f != null && f.exists() && f.isFile()) {
                try (java.io.BufferedReader br = new java.io.BufferedReader(
                        new java.io.FileReader(f, java.nio.charset.StandardCharsets.UTF_8))) {
                    String linea;
                    while ((linea = br.readLine()) != null) {
                        linea = linea.trim();
                        if (linea.isEmpty() || linea.startsWith("#") || !linea.contains("=")) continue;
                        int idx = linea.indexOf('=');
                        String k = linea.substring(0, idx).trim();
                        String v = linea.substring(idx + 1).trim();
                        env.putIfAbsent(k, v);
                    }
                } catch (Exception ignored) {}
            }
        }
        return env;
    }

    /**
     * Abre una conexión JDBC directa con cifrado SSL obligatorio hacia PostgreSQL en Supabase.
     */
    private Connection abrirConexionSupabase() throws SQLException {
        Map<String, String> env = cargarVariablesEnv();
        String host = env.getOrDefault("DB_HOST", "").trim();
        String port = env.getOrDefault("DB_PORT", "5432").trim();
        String name = env.getOrDefault("DB_NAME", "postgres").trim();
        String user = env.getOrDefault("DB_USER", "").trim();
        String pass = env.getOrDefault("DB_PASS", "").trim();
        if (host.isEmpty() || user.isEmpty() || pass.isEmpty()) {
            throw new SQLException("No hay credenciales de Supabase en .env");
        }
        java.sql.DriverManager.setLoginTimeout(8);
        String url = "jdbc:postgresql://" + host + ":" + port + "/" + name + "?sslmode=require";
        return java.sql.DriverManager.getConnection(url, user, pass);
    }

    /**
     * Sincroniza directamente SQLite <-> Supabase PostgreSQL vía JDBC:
     *  1) Sube (PUSH) animales, vacunaciones, ventas y detalle_ventas con sync_pendiente = 1.
     *  2) Marca sync_pendiente = 0 en SQLite.
     *  3) Descarga (PULL) usuarios, animales, vacunaciones, ventas y detalle_ventas de Supabase.
     */
    public synchronized boolean sincronizarDirectoConSupabase() throws SQLException {
        SQLException errorPush = null;
        try (Connection pg = abrirConexionSupabase()) {
            pg.setAutoCommit(false);
            try {
                // --- A) PUSH: Animales pendientes ---
                List<Animal> animPend = buscarAnimalesPendientes();
                if (!animPend.isEmpty()) {
                    String sqlUpsertA =
                        "INSERT INTO animales " +
                        "    (id, caravana, especie_id, usuario_id, sexo, fecha_nacimiento, " +
                        "     peso_kg, estado, estado_salud, fecha_baja, observaciones, " +
                        "     created_at, updated_at, deleted_at) " +
                        "VALUES " +
                        "    (?::uuid, ?, ?::uuid, ?::uuid, ?, LEAST(?::date, current_date), " +
                        "     ?, ?, ?, ?::date, ?, " +
                        "     COALESCE(?::timestamptz, now()), " +
                        "     COALESCE(?::timestamptz, now()), " +
                        "     ?::timestamptz) " +
                        "ON CONFLICT (id) DO UPDATE SET " +
                        "    caravana         = EXCLUDED.caravana, " +
                        "    especie_id       = EXCLUDED.especie_id, " +
                        "    sexo             = EXCLUDED.sexo, " +
                        "    fecha_nacimiento = EXCLUDED.fecha_nacimiento, " +
                        "    peso_kg          = EXCLUDED.peso_kg, " +
                        "    estado           = EXCLUDED.estado, " +
                        "    estado_salud     = EXCLUDED.estado_salud, " +
                        "    fecha_baja       = EXCLUDED.fecha_baja, " +
                        "    observaciones    = EXCLUDED.observaciones, " +
                        "    updated_at       = EXCLUDED.updated_at, " +
                        "    deleted_at       = EXCLUDED.deleted_at";
                    try (PreparedStatement ps = pg.prepareStatement(sqlUpsertA)) {
                        for (Animal a : animPend) {
                            ps.setString(1, a.getId());
                            ps.setString(2, a.getCaravana().trim().toUpperCase());
                            ps.setString(3, a.getEspecieId());
                            ps.setString(4, a.getUsuarioId());
                            ps.setString(5, a.getSexo());
                            ps.setString(6, cortarFecha(a.getFechaNacimiento()));
                            if (a.getPesoKg() != null) {
                                ps.setBigDecimal(7, java.math.BigDecimal.valueOf(a.getPesoKg()));
                            } else {
                                ps.setNull(7, java.sql.Types.NUMERIC);
                            }
                            ps.setString(8, a.getEstado());
                            ps.setString(9, a.getEstadoSalud());
                            ps.setString(10, cortarFecha(a.getFechaBaja()));
                            ps.setString(11, a.getObservaciones());
                            ps.setString(12, a.getCreatedAt());
                            ps.setString(13, a.getUpdatedAt());
                            ps.setString(14, a.getDeletedAt());
                            ps.executeUpdate();
                        }
                    }
                }

                // --- B) PUSH: Vacunaciones pendientes ---
                List<Vacunacion> vacPend = buscarVacunacionesPendientes();
                if (!vacPend.isEmpty()) {
                    String sqlUpsertV =
                        "INSERT INTO vacunaciones " +
                        "    (id, animal_id, veterinario_id, vacuna, fecha_aplicacion, " +
                        "     proxima_dosis, estado_salud_resultante, observaciones, " +
                        "     created_at, updated_at, deleted_at) " +
                        "VALUES " +
                        "    (?::uuid, ?::uuid, ?::uuid, ?, LEAST(?::date, current_date), " +
                        "     ?::date, ?, ?, " +
                        "     COALESCE(?::timestamptz, now()), " +
                        "     COALESCE(?::timestamptz, now()), " +
                        "     ?::timestamptz) " +
                        "ON CONFLICT (id) DO UPDATE SET " +
                        "    vacuna                  = EXCLUDED.vacuna, " +
                        "    fecha_aplicacion        = EXCLUDED.fecha_aplicacion, " +
                        "    proxima_dosis           = EXCLUDED.proxima_dosis, " +
                        "    estado_salud_resultante = EXCLUDED.estado_salud_resultante, " +
                        "    observaciones           = EXCLUDED.observaciones, " +
                        "    updated_at              = EXCLUDED.updated_at, " +
                        "    deleted_at              = EXCLUDED.deleted_at";
                    try (PreparedStatement ps = pg.prepareStatement(sqlUpsertV)) {
                        for (Vacunacion v : vacPend) {
                            ps.setString(1, v.getId());
                            ps.setString(2, v.getAnimalId());
                            ps.setString(3, v.getVeterinarioId());
                            ps.setString(4, v.getVacuna());
                            ps.setString(5, cortarFecha(v.getFechaAplicacion()));
                            ps.setString(6, cortarFecha(v.getProximaDosis()));
                            ps.setString(7, v.getEstadoSaludResultante());
                            ps.setString(8, v.getObservaciones());
                            ps.setString(9, v.getCreatedAt());
                            ps.setString(10, v.getUpdatedAt());
                            ps.setString(11, v.getDeletedAt());
                            ps.executeUpdate();
                        }
                    }
                }

                // --- C) PUSH: Ventas pendientes ---
                Connection cnLocal = ConexionSqlite.getConexion();
                try (PreparedStatement psSelV = cnLocal.prepareStatement("SELECT * FROM ventas WHERE sync_pendiente = 1");
                     ResultSet rsV = psSelV.executeQuery()) {
                    String sqlUpsertVt =
                        "INSERT INTO ventas " +
                        "    (id, usuario_id, fecha, comprador, comprador_doc, " +
                        "     cotizacion_usd, observaciones, created_at, updated_at, deleted_at) " +
                        "VALUES " +
                        "    (?::uuid, ?::uuid, COALESCE(?::timestamptz, now()), ?, ?, " +
                        "     ?, ?, " +
                        "     COALESCE(?::timestamptz, now()), " +
                        "     COALESCE(?::timestamptz, now()), " +
                        "     ?::timestamptz) " +
                        "ON CONFLICT (id) DO UPDATE SET " +
                        "    comprador      = EXCLUDED.comprador, " +
                        "    comprador_doc  = EXCLUDED.comprador_doc, " +
                        "    cotizacion_usd = COALESCE(EXCLUDED.cotizacion_usd, ventas.cotizacion_usd), " +
                        "    observaciones  = EXCLUDED.observaciones, " +
                        "    updated_at     = EXCLUDED.updated_at, " +
                        "    deleted_at     = EXCLUDED.deleted_at";
                    try (PreparedStatement psPgV = pg.prepareStatement(sqlUpsertVt)) {
                        while (rsV.next()) {
                            psPgV.setString(1, rsV.getString("id"));
                            psPgV.setString(2, rsV.getString("usuario_id"));
                            psPgV.setString(3, rsV.getString("fecha"));
                            psPgV.setString(4, rsV.getString("comprador"));
                            psPgV.setString(5, rsV.getString("comprador_doc"));
                            double cot = rsV.getDouble("cotizacion_usd");
                            if (!rsV.wasNull() && cot > 0) {
                                psPgV.setBigDecimal(6, java.math.BigDecimal.valueOf(cot));
                            } else {
                                psPgV.setNull(6, java.sql.Types.NUMERIC);
                            }
                            psPgV.setString(7, rsV.getString("observaciones"));
                            psPgV.setString(8, rsV.getString("created_at"));
                            psPgV.setString(9, rsV.getString("updated_at"));
                            psPgV.setString(10, rsV.getString("deleted_at"));
                            psPgV.executeUpdate();
                        }
                    }
                }

                // --- D) PUSH: Detalle de Ventas pendientes ---
                try (PreparedStatement psSelD = cnLocal.prepareStatement("SELECT * FROM detalle_ventas WHERE sync_pendiente = 1");
                     ResultSet rsD = psSelD.executeQuery()) {
                    String sqlUpsertDv =
                        "INSERT INTO detalle_ventas " +
                        "    (id, venta_id, animal_id, edad_meses_venta, peso_kg_venta, " +
                        "     precio_unitario_ars, created_at, updated_at, deleted_at) " +
                        "VALUES " +
                        "    (?::uuid, ?::uuid, ?::uuid, ?, ?, " +
                        "     ?, " +
                        "     COALESCE(?::timestamptz, now()), " +
                        "     COALESCE(?::timestamptz, now()), " +
                        "     ?::timestamptz) " +
                        "ON CONFLICT (id) DO UPDATE SET " +
                        "    peso_kg_venta       = EXCLUDED.peso_kg_venta, " +
                        "    precio_unitario_ars = EXCLUDED.precio_unitario_ars, " +
                        "    updated_at          = EXCLUDED.updated_at, " +
                        "    deleted_at          = EXCLUDED.deleted_at";
                    try (PreparedStatement psPgD = pg.prepareStatement(sqlUpsertDv)) {
                        while (rsD.next()) {
                            psPgD.setString(1, rsD.getString("id"));
                            psPgD.setString(2, rsD.getString("venta_id"));
                            psPgD.setString(3, rsD.getString("animal_id"));
                            psPgD.setInt(4, rsD.getInt("edad_meses_venta"));
                            double peso = rsD.getDouble("peso_kg_venta");
                            if (!rsD.wasNull()) {
                                psPgD.setBigDecimal(5, java.math.BigDecimal.valueOf(peso));
                            } else {
                                psPgD.setNull(5, java.sql.Types.NUMERIC);
                            }
                            psPgD.setBigDecimal(6, java.math.BigDecimal.valueOf(rsD.getDouble("precio_unitario_ars")));
                            psPgD.setString(7, rsD.getString("created_at"));
                            psPgD.setString(8, rsD.getString("updated_at"));
                            psPgD.setString(9, rsD.getString("deleted_at"));
                            psPgD.executeUpdate();
                        }
                    }
                }

                pg.commit();
                marcarTodoSincronizado();
            } catch (SQLException e) {
                // Si la subida falla, igual se baja el padrón para resolver caravanas duplicadas.
                pg.rollback();
                errorPush = e;
            }

            // --- E) PULL: Descargar padrón completo desde Supabase a SQLite ---
            List<Map<String, String>> usuarios     = leerTablaPg(pg, "SELECT * FROM usuarios ORDER BY server_updated_at");
            List<Map<String, String>> animales     = leerTablaPg(pg, "SELECT * FROM animales ORDER BY server_updated_at");
            List<Map<String, String>> vacunaciones = leerTablaPg(pg, "SELECT * FROM vacunaciones ORDER BY server_updated_at");
            List<Map<String, String>> ventas       = leerTablaPg(pg, "SELECT * FROM ventas ORDER BY server_updated_at");
            List<Map<String, String>> detalles     = leerTablaPg(pg, "SELECT * FROM detalle_ventas ORDER BY server_updated_at");

            aplicarPullDesdeServidor(usuarios, animales, vacunaciones, ventas, detalles, Instant.now().toString());
            sincronizarPreciosConSupabase(pg);
            if (errorPush != null) {
                throw errorPush;
            }
            return true;
        }
    }

    /**
     * Sincroniza la tabla configuracion_precios entre SQLite y Supabase cuando está disponible.
     */
    private void sincronizarPreciosConSupabase(Connection pg) {
        try {
            Connection cnLocal = ConexionSqlite.getConexion();
            try (PreparedStatement psPend = cnLocal.prepareStatement(
                    "SELECT clave, valor_numerico, actualizado_por FROM configuracion_precios WHERE sync_pendiente = 1");
                 ResultSet rsPend = psPend.executeQuery()) {
                String sqlUpsert =
                    "INSERT INTO configuracion_precios (clave, valor_numerico, actualizado_por, updated_at) " +
                    "VALUES (?, ?, NULLIF(?, '')::uuid, now()) " +
                    "ON CONFLICT (clave) DO UPDATE SET " +
                    "    valor_numerico  = EXCLUDED.valor_numerico, " +
                    "    actualizado_por = EXCLUDED.actualizado_por, " +
                    "    updated_at      = now()";
                try (PreparedStatement psPg = pg.prepareStatement(sqlUpsert)) {
                    while (rsPend.next()) {
                        psPg.setString(1, rsPend.getString("clave"));
                        psPg.setBigDecimal(2, java.math.BigDecimal.valueOf(rsPend.getDouble("valor_numerico")));
                        String adm = rsPend.getString("actualizado_por");
                        psPg.setString(3, adm != null ? adm : "");
                        psPg.executeUpdate();
                    }
                }
            }
            try (java.sql.Statement stMark = cnLocal.createStatement()) {
                stMark.execute("UPDATE configuracion_precios SET sync_pendiente = 0 WHERE sync_pendiente = 1");
            }

            List<Map<String, String>> preciosPg = leerTablaPg(pg, "SELECT clave, valor_numerico, updated_at FROM configuracion_precios");
            String sqlLocal =
                "INSERT INTO configuracion_precios (clave, valor_numerico, updated_at, sync_pendiente) " +
                "VALUES (?, ?, ?, 0) " +
                "ON CONFLICT(clave) DO UPDATE SET " +
                "    valor_numerico = excluded.valor_numerico, " +
                "    updated_at     = excluded.updated_at, " +
                "    sync_pendiente = 0 " +
                "WHERE configuracion_precios.sync_pendiente = 0";
            try (PreparedStatement psLoc = cnLocal.prepareStatement(sqlLocal)) {
                for (Map<String, String> row : preciosPg) {
                    String clave = row.get("clave");
                    String valS  = row.get("valor_numerico");
                    if (clave == null || valS == null) continue;
                    double val = Double.parseDouble(valS);
                    psLoc.setString(1, clave);
                    psLoc.setDouble(2, val);
                    psLoc.setString(3, row.getOrDefault("updated_at", Instant.now().toString()));
                    psLoc.executeUpdate();

                    if ("precio_kg_bovino_ars".equals(clave)) {
                        setMeta("precio_kg_vaca_ars", String.valueOf(val));
                    } else if ("precio_kg_caprino_ars".equals(clave)) {
                        setMeta("precio_kg_cabra_ars", String.valueOf(val));
                    } else if ("precio_fijo_chivito_ars".equals(clave)) {
                        setMeta("precio_base_chivito_ars", String.valueOf(val));
                    }
                }
            }
        } catch (Exception ignored) {
            // Si aún no existe configuracion_precios en Supabase, se mantiene la configuración local
        }
    }

    /**
     * Ejecuta una consulta sobre PostgreSQL y convierte cada fila en un mapa columna-valor genérico.
     */
    private List<Map<String, String>> leerTablaPg(Connection pg, String sql) throws SQLException {
        List<Map<String, String>> lista = new ArrayList<>();
        try (PreparedStatement ps = pg.prepareStatement(sql);
             ResultSet rs = ps.executeQuery()) {
            java.sql.ResultSetMetaData md = rs.getMetaData();
            int cols = md.getColumnCount();
            while (rs.next()) {
                Map<String, String> fila = new LinkedHashMap<>();
                for (int i = 1; i <= cols; i++) {
                    String col = md.getColumnLabel(i);
                    Object val = rs.getObject(i);
                    fila.put(col, val != null ? val.toString() : null);
                }
                lista.add(fila);
            }
        }
        return lista;
    }

}
