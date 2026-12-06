package modelo;

import java.time.Instant;
import java.util.UUID;

/**
 * Superclase abstracta del modelo: comparte el id UUID y las fechas de auditoría.
 */
public abstract class EntidadBase {

    private String id;
    private String createdAt;
    private String updatedAt;
    private String deletedAt;
    private boolean syncPendiente;

    /**
     * Constructor completo para hidratar desde SQLite o desde la API REST.
     */
    protected EntidadBase(
            String id,
            String createdAt,
            String updatedAt,
            String deletedAt,
            boolean syncPendiente
    ) {
        this.id = (id == null || id.isBlank()) ? UUID.randomUUID().toString() : id;
        String ahora = Instant.now().toString();
        this.createdAt = (createdAt == null || createdAt.isBlank()) ? ahora : createdAt;
        this.updatedAt = (updatedAt == null || updatedAt.isBlank()) ? ahora : updatedAt;
        this.deletedAt = (deletedAt != null && !deletedAt.isBlank()) ? deletedAt : null;
        this.syncPendiente = syncPendiente;
    }

    /**
     * Devuelve los metadatos comunes de identidad, auditoría temporal y estado de sincronización.
     */
    public String getId()                  { return id; }
    public String getCreatedAt()           { return createdAt; }
    public String getUpdatedAt()           { return updatedAt; }
    public String getDeletedAt()           { return deletedAt; }
    public boolean isSyncPendiente()       { return syncPendiente; }

    /**
     * Método polimórfico: serializa la entidad a JSON para el push de sincronización.
     */
    public abstract String toJson();

    /**
     * Escapa barras, comillas y saltos de línea para construir valores JSON válidos sin librerías externas.
     */
    protected static String jsonStr(String s) {
        if (s == null) {
            return "null";
        }
        String esc = s.replace("\\", "\\\\")
                      .replace("\"", "\\\"")
                      .replace("\r", "\\r")
                      .replace("\n", "\\n");
        return "\"" + esc + "\"";
    }
}
