package modelo;

import java.io.File;
import java.sql.Connection;
import java.sql.DriverManager;
import java.sql.SQLException;
import java.sql.Statement;

/**
 * Conector JDBC único (Singleton) hacia la base local SQLite (.runtime/puesto_local.db).
 * Crea las tablas locales y configura claves foráneas + modo WAL para trabajar offline.
 */
public final class ConexionSqlite {

    private static final String NOMBRE_DB = "puesto_local.db";
    private static Connection conexion;

    // Constructor privado para garantizar el patrón Singleton e impedir instanciación externa.
    private ConexionSqlite() {}

    /**
     * Resuelve el directorio raíz del proyecto aunque la app se ejecute desde un JAR,
     * un acceso directo .desktop en Linux o IntelliJ IDEA.
     */
    public static File resolverDirectorioBase() {
        File cwd = new File(".");
        if (new File(cwd, "Main.java").isFile()
                || new File(cwd, "PuestoDesktop.jar").isFile()
                || new File(new File(new File(cwd, ".runtime"), "lib"), "sqlite-jdbc.jar").isFile()) {
            return cwd;
        }
        try {
            java.security.CodeSource cs = ConexionSqlite.class.getProtectionDomain().getCodeSource();
            if (cs != null && cs.getLocation() != null) {
                File origen = new File(cs.getLocation().toURI());
                if (origen.isFile() && origen.getName().toLowerCase(java.util.Locale.ROOT).endsWith(".jar")) {
                    File dirJar = origen.getParentFile();
                    if (dirJar != null) {
                        return dirJar;
                    }
                }
                if (origen.isDirectory()) {
                    String norm = origen.getAbsolutePath().replace('\\', '/');
                    if (norm.endsWith("/.runtime/classes")) {
                        File raiz = origen.getParentFile().getParentFile();
                        if (raiz != null) {
                            return raiz;
                        }
                    }
                    if (norm.endsWith("/out/production/proyectoPuesto-desktop")) {
                        File raiz = origen.getParentFile().getParentFile().getParentFile();
                        if (raiz != null) {
                            return raiz;
                        }
                    }
                }
            }
        } catch (Exception ignored) {
            // Si no se puede inspeccionar el CodeSource, continúa con el directorio de trabajo actual
        }
        return cwd;
    }

    /**
     * Devuelve la conexión JDBC única a SQLite, creando la carpeta .runtime, activando
     * claves foráneas/modo WAL y asegurando que el esquema local esté inicializado.
     */
    public static synchronized Connection getConexion() throws SQLException {
        if (conexion != null && !conexion.isClosed()) {
            return conexion;
        }

        // Crea el directorio .runtime si aún no existe para alojar la base de datos local.
        File base = resolverDirectorioBase();
        File dir = new File(base, ".runtime");
        if (!dir.exists()) {
            dir.mkdirs();
        }

        // Evita fallos al extraer la librería nativa de SQLite si /tmp tiene restricciones en Linux.
        String sqliteTmp = System.getProperty("org.sqlite.tmpdir");
        if (sqliteTmp == null || sqliteTmp.isBlank()) {
            System.setProperty("org.sqlite.tmpdir", dir.toPath().toAbsolutePath().normalize().toString());
        }

        // Abre la conexión JDBC contra el archivo SQLite local.
        File dbFile = new File(dir, NOMBRE_DB);
        String url = "jdbc:sqlite:" + dbFile.getPath();
        conexion = DriverManager.getConnection(url);

        try (Statement st = conexion.createStatement()) {
            // Activar claves foráneas y modo WAL para concurrencia segura con el hilo SyncWorker
            st.execute("PRAGMA foreign_keys = ON;");
            st.execute("PRAGMA journal_mode = WAL;");
            st.execute("PRAGMA busy_timeout = 5000;");
        }

        inicializarEsquema(conexion);
        return conexion;
    }

    /**
     * Crea si no existen la tabla técnica sync_estado y las 6 tablas de negocio en SQLite,
     * además de precargar el catálogo fijo de especies con los mismos UUID de Supabase.
     */
    private static void inicializarEsquema(Connection cn) throws SQLException {
        try (Statement st = cn.createStatement()) {
            // Tabla técnica de estado de sincronización y sesión guardada
            st.execute(
                "CREATE TABLE IF NOT EXISTS sync_estado ( " +
                "    clave TEXT PRIMARY KEY, " +
                "    valor TEXT " +
                ");");

            // 1. USUARIOS
            st.execute(
                "CREATE TABLE IF NOT EXISTS usuarios ( " +
                "    id                TEXT PRIMARY KEY, " +
                "    nombre            TEXT NOT NULL, " +
                "    email             TEXT NOT NULL, " +
                "    password_hash     TEXT NOT NULL, " +
                "    rol               TEXT NOT NULL CHECK (rol IN ('ADMIN','PUESTERO','VETERINARIO')), " +
                "    estado            TEXT NOT NULL DEFAULT 'PENDIENTE' CHECK (estado IN ('PENDIENTE','ACTIVO','INACTIVO')), " +
                "    creado_por        TEXT NULL, " +
                "    created_at        TEXT NOT NULL, " +
                "    updated_at        TEXT NOT NULL, " +
                "    deleted_at        TEXT NULL, " +
                "    sync_pendiente    INTEGER NOT NULL DEFAULT 0 " +
                ");");

            // 2. ESPECIES (con los mismos 3 UUIDs fijos que Supabase)
            st.execute(
                "CREATE TABLE IF NOT EXISTS especies ( " +
                "    id                TEXT PRIMARY KEY, " +
                "    nombre            TEXT NOT NULL, " +
                "    requiere_peso     INTEGER NOT NULL DEFAULT 1, " +
                "    descripcion       TEXT NULL, " +
                "    created_at        TEXT NOT NULL DEFAULT (datetime('now')), " +
                "    updated_at        TEXT NOT NULL DEFAULT (datetime('now')), " +
                "    deleted_at        TEXT NULL, " +
                "    sync_pendiente    INTEGER NOT NULL DEFAULT 0 " +
                ");");

            st.execute(
                "INSERT OR IGNORE INTO especies (id, nombre, requiere_peso, descripcion) VALUES " +
                "('00000000-0000-0000-0000-000000000001', 'Bovino',  1, 'Bovino para venta/consumo'), " +
                "('00000000-0000-0000-0000-000000000002', 'Caprino', 1, 'Caprino para venta/consumo'), " +
                "('00000000-0000-0000-0000-000000000003', 'Equino',  0, 'Equino, no se vende por kg');");
            st.execute("UPDATE especies SET nombre = 'Bovino'  WHERE id = '00000000-0000-0000-0000-000000000001';");
            st.execute("UPDATE especies SET nombre = 'Caprino' WHERE id = '00000000-0000-0000-0000-000000000002';");
            st.execute("UPDATE especies SET nombre = 'Equino'  WHERE id = '00000000-0000-0000-0000-000000000003';");

            // 3. ANIMALES
            st.execute(
                "CREATE TABLE IF NOT EXISTS animales ( " +
                "    id                TEXT PRIMARY KEY, " +
                "    caravana          TEXT NOT NULL, " +
                "    especie_id        TEXT NOT NULL REFERENCES especies(id), " +
                "    usuario_id        TEXT NOT NULL, " +
                "    sexo              TEXT NOT NULL CHECK (sexo IN ('M','H')), " +
                "    fecha_nacimiento  TEXT NOT NULL, " +
                "    peso_kg           REAL NULL, " +
                "    estado            TEXT NOT NULL DEFAULT 'DISPONIBLE' CHECK (estado IN ('DISPONIBLE','VENDIDO','MUERTO')), " +
                "    estado_salud      TEXT NOT NULL DEFAULT 'SIN_CONTROL' CHECK (estado_salud IN ('SIN_CONTROL','SANO','EN_OBSERVACION','ENFERMO')), " +
                "    fecha_baja        TEXT NULL, " +
                "    observaciones     TEXT NULL, " +
                "    created_at        TEXT NOT NULL, " +
                "    updated_at        TEXT NOT NULL, " +
                "    deleted_at        TEXT NULL, " +
                "    sync_pendiente    INTEGER NOT NULL DEFAULT 1 " +
                ");");

            // 4. VACUNACIONES
            st.execute(
                "CREATE TABLE IF NOT EXISTS vacunaciones ( " +
                "    id                      TEXT PRIMARY KEY, " +
                "    animal_id               TEXT NOT NULL REFERENCES animales(id), " +
                "    veterinario_id          TEXT NOT NULL, " +
                "    vacuna                  TEXT NOT NULL, " +
                "    fecha_aplicacion        TEXT NOT NULL, " +
                "    proxima_dosis           TEXT NULL, " +
                "    estado_salud_resultante TEXT NOT NULL CHECK (estado_salud_resultante IN ('SANO','EN_OBSERVACION','ENFERMO')), " +
                "    observaciones           TEXT NULL, " +
                "    created_at              TEXT NOT NULL, " +
                "    updated_at              TEXT NOT NULL, " +
                "    deleted_at              TEXT NULL, " +
                "    sync_pendiente          INTEGER NOT NULL DEFAULT 1 " +
                ");");

            // 5. VENTAS
            st.execute(
                "CREATE TABLE IF NOT EXISTS ventas ( " +
                "    id                TEXT PRIMARY KEY, " +
                "    usuario_id        TEXT NOT NULL, " +
                "    fecha             TEXT NOT NULL, " +
                "    comprador         TEXT NOT NULL, " +
                "    comprador_doc     TEXT NULL, " +
                "    cotizacion_usd    REAL NULL, " +
                "    observaciones     TEXT NULL, " +
                "    created_at        TEXT NOT NULL, " +
                "    updated_at        TEXT NOT NULL, " +
                "    deleted_at        TEXT NULL, " +
                "    sync_pendiente    INTEGER NOT NULL DEFAULT 1 " +
                ");");

            // 6. DETALLE_VENTAS
            st.execute(
                "CREATE TABLE IF NOT EXISTS detalle_ventas ( " +
                "    id                  TEXT PRIMARY KEY, " +
                "    venta_id            TEXT NOT NULL REFERENCES ventas(id), " +
                "    animal_id           TEXT NOT NULL REFERENCES animales(id), " +
                "    edad_meses_venta    INTEGER NOT NULL, " +
                "    peso_kg_venta       REAL NULL, " +
                "    precio_unitario_ars REAL NOT NULL, " +
                "    created_at          TEXT NOT NULL, " +
                "    updated_at          TEXT NOT NULL, " +
                "    deleted_at          TEXT NULL, " +
                "    sync_pendiente      INTEGER NOT NULL DEFAULT 1 " +
                ");");

            // 7. CONFIGURACION_PRECIOS (Precios Base configurables para autocálculo offline)
            st.execute(
                "CREATE TABLE IF NOT EXISTS configuracion_precios ( " +
                "    clave          TEXT PRIMARY KEY, " +
                "    valor_numerico REAL NOT NULL, " +
                "    descripcion    TEXT NULL, " +
                "    actualizado_por TEXT NULL, " +
                "    updated_at     TEXT NOT NULL DEFAULT (datetime('now')), " +
                "    sync_pendiente INTEGER NOT NULL DEFAULT 0 " +
                ");");
            st.execute(
                "INSERT OR IGNORE INTO configuracion_precios (clave, valor_numerico, descripcion) VALUES " +
                "('precio_kg_bovino_ars',    3500.0,  'Precio base por Kg de carne Bovino'), " +
                "('precio_kg_caprino_ars',   4500.0,  'Precio base por Kg de carne Caprino adulto'), " +
                "('precio_fijo_chivito_ars', 70000.0, 'Precio fijo por unidad de Chivito (< 1 año)');");

            // Migraciones incrementales seguras sobre bases SQLite locales existentes
            agregarColumnaSiNoExiste(st, "vacunaciones", "es_recurrente", "INTEGER NOT NULL DEFAULT 1");
            agregarColumnaSiNoExiste(st, "ventas", "estado", "TEXT NOT NULL DEFAULT 'COMPLETADA'");
        }
    }

    /**
     * Agrega una columna en SQLite si aún no existe en la tabla local.
     */
    private static void agregarColumnaSiNoExiste(Statement st, String tabla, String columna, String definicion) {
        try {
            st.execute("ALTER TABLE " + tabla + " ADD COLUMN " + columna + " " + definicion + ";");
        } catch (SQLException ignored) {
            // La columna ya existe en la tabla local
        }
    }
}
