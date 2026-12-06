package modelo;

import org.mindrot.jbcrypt.BCrypt;

/**
 * Entidad Usuario: incluye verificación Bcrypt compatible con PHP ($2y$ / $2a$) para login offline.
 */
public final class Usuario extends EntidadBase {

    public static final String ROL_ADMIN       = "ADMIN";
    public static final String ROL_PUESTERO    = "PUESTERO";
    public static final String ROL_VETERINARIO = "VETERINARIO";

    public static final String ESTADO_PENDIENTE = "PENDIENTE";
    public static final String ESTADO_ACTIVO    = "ACTIVO";
    public static final String ESTADO_INACTIVO  = "INACTIVO";

    private String nombre;
    private String email;
    private String passwordHash;
    private String rol;
    private String estado;
    private String creadoPor;

    /**
     * Construye una instancia de Usuario normalizando email, rol y estado heredando los metadatos base.
     */
    public Usuario(
            String id,
            String nombre,
            String email,
            String passwordHash,
            String rol,
            String estado,
            String creadoPor,
            String createdAt,
            String updatedAt,
            String deletedAt,
            boolean syncPendiente
    ) {
        super(id, createdAt, updatedAt, deletedAt, syncPendiente);
        this.nombre       = nombre != null ? nombre.trim() : "";
        this.email        = email != null ? email.trim().toLowerCase() : "";
        this.passwordHash = passwordHash != null ? passwordHash : "";
        this.rol          = rol != null ? rol.trim().toUpperCase() : ROL_PUESTERO;
        this.estado       = estado != null ? estado.trim().toUpperCase() : ESTADO_PENDIENTE;
        this.creadoPor    = (creadoPor != null && !creadoPor.isBlank()) ? creadoPor : null;
    }

    /**
     * Verifica una contraseña en texto plano contra el hash Bcrypt + Salt.
     * PHP genera hashes con prefijo "$2y$"; jBCrypt espera "$2a$", que es
     * exactamente el mismo algoritmo Blowfish.
     */
    public boolean verificarPassword(String passwordPlano) {
        if (passwordPlano == null || passwordHash == null || passwordHash.length() < 20) {
            return false;
        }
        String normalizado = passwordHash;
        if (normalizado.startsWith("$2y$") || normalizado.startsWith("$2b$")) {
            normalizado = "$2a$" + normalizado.substring(4);
        }
        try {
            return BCrypt.checkpw(passwordPlano, normalizado);
        } catch (Exception e) {
            return false;
        }
    }

    /**
     * Exponen los atributos encapsulados del usuario y validan si la cuenta está activa o pendiente.
     */
    public String getNombre()       { return nombre; }
    public String getEmail()        { return email; }
    public String getPasswordHash() { return passwordHash; }
    public String getRol()          { return rol; }
    public String getEstado()       { return estado; }
    public String getCreadoPor()    { return creadoPor; }

    public boolean estaActivo() {
        return ESTADO_ACTIVO.equalsIgnoreCase(estado) && getDeletedAt() == null;
    }

    public boolean estaPendiente() {
        return ESTADO_PENDIENTE.equalsIgnoreCase(estado) && getDeletedAt() == null;
    }

    /**
     * Serializa el usuario en formato JSON respetando los nombres de columna de la base de datos.
     */
    @Override
    public String toJson() {
        return "{"
                + "\"id\":" + jsonStr(getId()) + ","
                + "\"nombre\":" + jsonStr(nombre) + ","
                + "\"email\":" + jsonStr(email) + ","
                + "\"password_hash\":" + jsonStr(passwordHash) + ","
                + "\"rol\":" + jsonStr(rol) + ","
                + "\"estado\":" + jsonStr(estado) + ","
                + "\"creado_por\":" + jsonStr(creadoPor) + ","
                + "\"created_at\":" + jsonStr(getCreatedAt()) + ","
                + "\"updated_at\":" + jsonStr(getUpdatedAt()) + ","
                + "\"deleted_at\":" + jsonStr(getDeletedAt())
                + "}";
    }
}
