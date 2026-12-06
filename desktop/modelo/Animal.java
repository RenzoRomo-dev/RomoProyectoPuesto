package modelo;

import java.time.LocalDate;
import java.time.Period;
import java.util.Locale;

/**
 * Entidad Animal: caravana, especie, edad en meses, regla de Chivito (< 1 año) y estado sanitario.
 */
public final class Animal extends EntidadBase {

    public static final String ESTADO_DISPONIBLE = "DISPONIBLE";
    public static final String ESTADO_VENDIDO    = "VENDIDO";
    public static final String ESTADO_MUERTO     = "MUERTO";

    public static final String SALUD_SIN_CONTROL    = "SIN_CONTROL";
    public static final String SALUD_SANO           = "SANO";
    public static final String SALUD_EN_OBSERVACION = "EN_OBSERVACION";
    public static final String SALUD_ENFERMO        = "ENFERMO";

    // UUIDs fijos de las 3 especies (idénticos en Supabase y SQLite)
    public static final String ESPECIE_VACA_ID    = "00000000-0000-0000-0000-000000000001";
    public static final String ESPECIE_CABRA_ID   = "00000000-0000-0000-0000-000000000002";
    public static final String ESPECIE_CABALLO_ID = "00000000-0000-0000-0000-000000000003";

    private String  caravana;
    private String  especieId;
    private String  especieNombre;
    private boolean especieRequierePeso;
    private String  usuarioId;
    private String  sexo;
    private String  fechaNacimiento;
    private Double  pesoKg;
    private String  estado;
    private String  estadoSalud;
    private String  fechaBaja;
    private String  observaciones;

    // Campos calculados por JOIN / subconsulta para las vistas
    private boolean tieneVacunaVigente;
    private String  ultimaVacunaNombre;

    /**
     * Inicializa un Animal normalizando caravana a mayúsculas, sexo y textos opcionales.
     */
    public Animal(
            String id,
            String caravana,
            String especieId,
            String especieNombre,
            boolean especieRequierePeso,
            String usuarioId,
            String sexo,
            String fechaNacimiento,
            Double pesoKg,
            String estado,
            String estadoSalud,
            String fechaBaja,
            String observaciones,
            String createdAt,
            String updatedAt,
            String deletedAt,
            boolean syncPendiente
    ) {
        super(id, createdAt, updatedAt, deletedAt, syncPendiente);
        this.caravana            = caravana != null ? caravana.trim().toUpperCase() : "";
        this.especieId           = especieId;
        this.especieNombre       = especieNombre != null ? especieNombre : "";
        this.especieRequierePeso = especieRequierePeso;
        this.usuarioId           = usuarioId;
        this.sexo                = sexo != null ? sexo.trim().toUpperCase() : "H";
        this.fechaNacimiento     = fechaNacimiento;
        this.pesoKg              = pesoKg;
        this.estado              = estado != null ? estado : ESTADO_DISPONIBLE;
        this.estadoSalud         = estadoSalud != null ? estadoSalud : SALUD_SIN_CONTROL;
        this.fechaBaja           = (fechaBaja != null && !fechaBaja.isBlank()) ? fechaBaja : null;
        this.observaciones       = (observaciones != null && !observaciones.isBlank()) ? observaciones.trim() : null;
    }

    /**
     * Calcula la edad en meses cumplidos entre fechaNacimiento y hoy (o fechaBaja).
     */
    public int getEdadMeses() {
        return calcularEdadMeses(this.fechaNacimiento, this.fechaBaja);
    }

    /**
     * Calcula los meses cumplidos entre la fecha de nacimiento y una fecha de referencia (o la fecha actual si sigue disponible).
     */
    public static int calcularEdadMeses(String fechaNacIso, String fechaRefIso) {
        try {
            LocalDate nac = LocalDate.parse(fechaNacIso.substring(0, 10));
            LocalDate fin = (fechaRefIso != null && fechaRefIso.length() >= 10)
                    ? LocalDate.parse(fechaRefIso.substring(0, 10))
                    : LocalDate.now();
            if (fin.isBefore(nac)) {
                return 0;
            }
            Period p = Period.between(nac, fin);
            return (p.getYears() * 12) + p.getMonths();
        } catch (Exception e) {
            return 0;
        }
    }

    /**
     * Formatea la edad del animal en un texto legible en años y meses para mostrar en tablas.
     */
    public String getEdadFormateada() {
        int meses = getEdadMeses();
        if (meses < 12) {
            return meses + (meses == 1 ? " mes" : " meses");
        }
        int anios = meses / 12;
        int resto = meses % 12;
        String txt = anios + (anios == 1 ? " año" : " años");
        return resto > 0 ? (txt + " " + resto + " m") : txt;
    }

    /**
     * Regla de negocio del Puesto: si es Caprino/Cabra y tiene menos de 1 año
     * (&lt; 12 meses), es un CHIVITO (precio fijo de $70.000 ARS por unidad).
     */
    public boolean esChivito() {
        return esChivito(this.especieNombre, getEdadMeses());
    }

    /**
     * Evalúa si una especie caprina corresponde a la categoría Chivito (edad menor a 1 año).
     */
    public static boolean esChivito(String especieNombre, int edadMeses) {
        if (especieNombre == null) {
            return false;
        }
        String esp = especieNombre.toLowerCase(Locale.ROOT);
        return (esp.contains("cabra") || esp.contains("caprino"))
                && edadMeses >= 0
                && edadMeses < 12;
    }

    /**
     * Exponen los atributos del animal y permiten asociar el resumen de su última vacunación.
     */
    public String getCaravana()            { return caravana; }
    public String getEspecieId()           { return especieId; }
    public String getEspecieNombre()       { return especieNombre; }
    public boolean isEspecieRequierePeso() { return especieRequierePeso; }
    public String getUsuarioId()           { return usuarioId; }
    public String getSexo()                { return sexo; }
    public String getFechaNacimiento()     { return fechaNacimiento; }
    public Double getPesoKg()              { return pesoKg; }
    public String getEstado()              { return estado; }
    public String getEstadoSalud()         { return estadoSalud; }
    public String getFechaBaja()           { return fechaBaja; }
    public String getObservaciones()       { return observaciones; }

    public boolean isTieneVacunaVigente()  { return tieneVacunaVigente; }
    public String getUltimaVacunaNombre()  { return ultimaVacunaNombre; }

    public void setDatosVacunacion(boolean vigente, String vacuna) {
        this.tieneVacunaVigente  = vigente;
        this.ultimaVacunaNombre  = vacuna;
    }

    /**
     * Serializa el animal en un objeto JSON compatible con la API REST de sincronización PHP.
     */
    @Override
    public String toJson() {
        return "{"
                + "\"id\":" + jsonStr(getId()) + ","
                + "\"caravana\":" + jsonStr(caravana) + ","
                + "\"especie_id\":" + jsonStr(especieId) + ","
                + "\"usuario_id\":" + jsonStr(usuarioId) + ","
                + "\"sexo\":" + jsonStr(sexo) + ","
                + "\"fecha_nacimiento\":" + jsonStr(fechaNacimiento) + ","
                + "\"peso_kg\":" + (pesoKg != null ? String.format(Locale.US, "%.2f", pesoKg) : "null") + ","
                + "\"estado\":" + jsonStr(estado) + ","
                + "\"estado_salud\":" + jsonStr(estadoSalud) + ","
                + "\"fecha_baja\":" + jsonStr(fechaBaja) + ","
                + "\"observaciones\":" + jsonStr(observaciones) + ","
                + "\"created_at\":" + jsonStr(getCreatedAt()) + ","
                + "\"updated_at\":" + jsonStr(getUpdatedAt()) + ","
                + "\"deleted_at\":" + jsonStr(getDeletedAt())
                + "}";
    }
}
