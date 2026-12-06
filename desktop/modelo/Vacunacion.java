package modelo;

import java.time.LocalDate;
import java.util.List;
import java.util.Locale;

/**
 * Entidad Vacunacion: control sanitario aplicado por un veterinario al animal.
 */
public final class Vacunacion extends EntidadBase {

    public static final class ItemCatalogoVacuna {
        public final String nombre;
        public final int mesesRecurrencia;
        public final boolean obligatoria;

        public ItemCatalogoVacuna(String nombre, int mesesRecurrencia, boolean obligatoria) {
            this.nombre           = nombre;
            this.mesesRecurrencia = mesesRecurrencia;
            this.obligatoria      = obligatoria;
        }
    }

    private String animalId;
    private String animalCaravana;
    private String especieNombre;
    private String veterinarioId;
    private String veterinarioNombre;
    private String vacuna;
    private String fechaAplicacion;
    private String proximaDosis;
    private String estadoSaludResultante;
    private String observaciones;
    private boolean esRecurrente;

    /**
     * Constructor compatible con registros existentes (asume vacuna recurrente por defecto).
     */
    public Vacunacion(
            String id,
            String animalId,
            String veterinarioId,
            String vacuna,
            String fechaAplicacion,
            String proximaDosis,
            String estadoSaludResultante,
            String observaciones,
            String createdAt,
            String updatedAt,
            String deletedAt,
            boolean syncPendiente
    ) {
        this(id, animalId, veterinarioId, vacuna, fechaAplicacion, proximaDosis,
                estadoSaludResultante, observaciones, createdAt, updatedAt, deletedAt, syncPendiente, true);
    }

    /**
     * Inicializa una vacunación normalizando textos opcionales e indicando si es recurrente.
     */
    public Vacunacion(
            String id,
            String animalId,
            String veterinarioId,
            String vacuna,
            String fechaAplicacion,
            String proximaDosis,
            String estadoSaludResultante,
            String observaciones,
            String createdAt,
            String updatedAt,
            String deletedAt,
            boolean syncPendiente,
            boolean esRecurrente
    ) {
        super(id, createdAt, updatedAt, deletedAt, syncPendiente);
        this.animalId              = animalId;
        this.veterinarioId         = veterinarioId;
        this.vacuna                = vacuna != null ? vacuna.trim() : "";
        this.fechaAplicacion       = fechaAplicacion;
        this.proximaDosis          = (proximaDosis != null && !proximaDosis.isBlank()) ? proximaDosis.trim() : null;
        this.estadoSaludResultante = estadoSaludResultante != null ? estadoSaludResultante : Animal.SALUD_SANO;
        this.observaciones         = (observaciones != null && !observaciones.isBlank()) ? observaciones.trim() : null;
        this.esRecurrente          = esRecurrente;
    }

    /**
     * Devuelve el catálogo de vacunas disponibles según la especie del animal.
     */
    public static List<ItemCatalogoVacuna> obtenerCatalogoPorEspecie(String especieNombre) {
        String esp = especieNombre != null ? especieNombre.toLowerCase(Locale.ROOT) : "";
        if (esp.contains("caprino") || esp.contains("cabra")) {
            return List.of(
                    new ItemCatalogoVacuna("Brucella melitensis", 12, true),
                    new ItemCatalogoVacuna("Vacunación obligatoria", 6, true),
                    new ItemCatalogoVacuna("Carbunclo bacteridiano", 12, true),
                    new ItemCatalogoVacuna("Ectima contagioso", 12, false)
            );
        }
        if (esp.contains("equino") || esp.contains("caballo")) {
            return List.of(
                    new ItemCatalogoVacuna("Encefalomielitis equina", 12, true),
                    new ItemCatalogoVacuna("Vacunación obligatoria", 12, true),
                    new ItemCatalogoVacuna("Influenza equina", 6, true),
                    new ItemCatalogoVacuna("Tétanos", 12, false)
            );
        }
        return List.of(
                new ItemCatalogoVacuna("Fiebre Aftosa", 6, true),
                new ItemCatalogoVacuna("Vacunación obligatoria", 6, true),
                new ItemCatalogoVacuna("Brucelosis bovina", 12, true),
                new ItemCatalogoVacuna("Carbunclo bacteridiano", 12, true),
                new ItemCatalogoVacuna("Mancha y Gangrena", 12, false)
        );
    }

    /**
     * Devuelve la frecuencia estándar en meses de una vacuna según su especie y nombre.
     */
    public static int obtenerMesesRecurrencia(String vacuna, String especieNombre) {
        String vNorm = vacuna != null ? vacuna.trim().toLowerCase(Locale.ROOT) : "";
        for (ItemCatalogoVacuna item : obtenerCatalogoPorEspecie(especieNombre)) {
            if (item.nombre.toLowerCase(Locale.ROOT).equals(vNorm)) {
                return item.mesesRecurrencia;
            }
        }
        if (vNorm.contains("aftosa") || vNorm.contains("obligatoria") || vNorm.contains("influenza")) {
            return 6;
        }
        return 12;
    }

    /**
     * Calcula la próxima fecha de aplicación (AAAA-MM-DD) sumando los meses de recurrencia.
     */
    public static String calcularProximaFecha(String fechaAplicacionIso, String vacuna, String especieNombre) {
        LocalDate base = LocalDate.parse(fechaAplicacionIso.trim().substring(0, 10));
        int meses = obtenerMesesRecurrencia(vacuna, especieNombre);
        return base.plusMonths(meses).toString();
    }

    /**
     * Calcula las fechas de alerta automática: [0] = 1 mes antes, [1] = 1 semana antes.
     */
    public static String[] calcularFechasAlerta(String proximaDosisIso) {
        LocalDate lim = LocalDate.parse(proximaDosisIso.trim().substring(0, 10));
        return new String[]{
                lim.minusMonths(1).toString(),
                lim.minusDays(7).toString()
        };
    }

    /**
     * Exponen los datos de la vacunación y permiten inyectar información descriptiva obtenida mediante JOIN.
     */
    public String getAnimalId()              { return animalId; }
    public String getAnimalCaravana()        { return animalCaravana; }
    public String getEspecieNombre()         { return especieNombre; }
    public String getVeterinarioId()         { return veterinarioId; }
    public String getVeterinarioNombre()     { return veterinarioNombre; }
    public String getVacuna()                { return vacuna; }
    public String getFechaAplicacion()       { return fechaAplicacion; }
    public String getProximaDosis()          { return proximaDosis; }
    public String getEstadoSaludResultante() { return estadoSaludResultante; }
    public String getObservaciones()         { return observaciones; }
    public boolean isEsRecurrente()          { return esRecurrente; }

    public void setDatosJoin(String caravana, String especie, String veterinarioNombre) {
        this.animalCaravana    = caravana;
        this.especieNombre     = especie;
        this.veterinarioNombre = veterinarioNombre;
    }

    /**
     * Serializa el registro sanitario en formato JSON para su envío durante la sincronización PUSH.
     */
    @Override
    public String toJson() {
        return "{"
                + "\"id\":" + jsonStr(getId()) + ","
                + "\"animal_id\":" + jsonStr(animalId) + ","
                + "\"veterinario_id\":" + jsonStr(veterinarioId) + ","
                + "\"vacuna\":" + jsonStr(vacuna) + ","
                + "\"es_recurrente\":" + esRecurrente + ","
                + "\"fecha_aplicacion\":" + jsonStr(fechaAplicacion) + ","
                + "\"proxima_dosis\":" + jsonStr(proximaDosis) + ","
                + "\"estado_salud_resultante\":" + jsonStr(estadoSaludResultante) + ","
                + "\"observaciones\":" + jsonStr(observaciones) + ","
                + "\"created_at\":" + jsonStr(getCreatedAt()) + ","
                + "\"updated_at\":" + jsonStr(getUpdatedAt()) + ","
                + "\"deleted_at\":" + jsonStr(getDeletedAt())
                + "}";
    }
}
