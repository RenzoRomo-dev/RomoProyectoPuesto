package controlador;

import java.time.LocalDate;
import java.util.regex.Pattern;

/**
 * Validaciones con expresiones regulares compartidas con la aplicación web PHP.
 */
public final class Validador {

    // Patrones compilados una sola vez para validar nombres, correos, caravanas, DNI/CUIT, vacunas y fechas ISO.
    private static final Pattern REGEX_NOMBRE        = Pattern.compile("^[\\p{L}\\s'.-]{3,80}$");
    private static final Pattern REGEX_EMAIL         = Pattern.compile("^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\\.[a-zA-Z]{2,}$");
    private static final Pattern REGEX_CARAVANA      = Pattern.compile("^[A-Za-z0-9][A-Za-z0-9-]{1,19}$");
    private static final Pattern REGEX_DOC_COMPRADOR = Pattern.compile("^(\\d{7,8}|\\d{2}-?\\d{8}-?\\d)$");
    private static final Pattern REGEX_VACUNA        = Pattern.compile("^[\\p{L}0-9\\s()./-]{2,80}$");
    private static final Pattern REGEX_FECHA_ISO     = Pattern.compile("^\\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\\d|3[01])$");

    private Validador() {}

    /**
     * Validan cadenas de texto (nombre, correo, caravana, documento opcional y nombre de vacuna) frente a sus regex.
     */
    public static boolean nombre(String v) {
        return v != null && REGEX_NOMBRE.matcher(v.trim()).matches();
    }

    public static boolean email(String v) {
        return v != null && REGEX_EMAIL.matcher(v.trim()).matches();
    }

    public static boolean caravana(String v) {
        return v != null && REGEX_CARAVANA.matcher(v.trim()).matches();
    }

    public static boolean documentoComprador(String v) {
        if (v == null || v.trim().isEmpty()) {
            return true; // opcional
        }
        return REGEX_DOC_COMPRADOR.matcher(v.trim()).matches();
    }

    public static boolean vacuna(String v) {
        return v != null && REGEX_VACUNA.matcher(v.trim()).matches();
    }

    /**
     * Comprueba que la fecha tenga formato AAAA-MM-DD válido y no sea posterior a la fecha actual.
     */
    public static boolean fechaIsoNoFutura(String v) {
        if (v == null || !REGEX_FECHA_ISO.matcher(v.trim()).matches()) {
            return false;
        }
        try {
            LocalDate d = LocalDate.parse(v.trim());
            return !d.isAfter(LocalDate.now());
        } catch (Exception e) {
            return false;
        }
    }

    /**
     * Comprueba que una fecha (como próxima dosis) cumpla con el formato AAAA-MM-DD y exista en el calendario.
     */
    public static boolean fechaIsoValida(String v) {
        if (v == null || !REGEX_FECHA_ISO.matcher(v.trim()).matches()) {
            return false;
        }
        try {
            LocalDate.parse(v.trim());
            return true;
        } catch (Exception e) {
            return false;
        }
    }
}
