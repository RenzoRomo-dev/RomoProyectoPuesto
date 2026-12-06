package controlador;

import java.net.URI;
import java.net.URLEncoder;
import java.net.http.HttpClient;
import java.net.http.HttpRequest;
import java.net.http.HttpResponse;
import java.nio.charset.StandardCharsets;
import java.time.Duration;
import java.time.LocalTime;
import java.time.format.DateTimeFormatter;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;
import java.util.concurrent.Executors;
import java.util.concurrent.ScheduledExecutorService;
import java.util.concurrent.TimeUnit;
import java.util.regex.Matcher;
import java.util.regex.Pattern;
import javax.swing.SwingUtilities;
import modelo.PuestoDao;
import modelo.Usuario;

/**
 * Hilo de sincronización en segundo plano: ejecuta ping, push y pull contra la API PHP.
 */
public final class SyncWorker {

    public static final String URL_API_DEFAULT = "https://proyecto-puesto.onrender.com/index.php";

    public interface SyncListener {
        void onEstadoSyncActualizado(boolean online, int pendientes, String detalle, boolean huboCambiosDatos);
    }

    private final PuestoDao dao;
    private final HttpClient http;
    private final ScheduledExecutorService scheduler;
    private SyncListener listener;
    private volatile String urlBase;

    /**
     * Inicializa el cliente HTTP nativo de Java 11+, recupera la URL configurada
     * en SQLite y crea un hilo demonio único para la sincronización periódica.
     */
    public SyncWorker(PuestoDao dao) {
        this.dao = dao;
        this.urlBase = dao.getMeta("api_url", URL_API_DEFAULT);
        this.http = HttpClient.newBuilder()
                .connectTimeout(Duration.ofSeconds(12))
                .followRedirects(HttpClient.Redirect.NORMAL)
                .build();
        this.scheduler = Executors.newSingleThreadScheduledExecutor(new java.util.concurrent.ThreadFactory() {
            @Override
            public Thread newThread(Runnable r) {
                Thread t = new Thread(r, "Puesto-SyncWorker-Thread");
                t.setDaemon(true);
                return t;
            }
        });
    }

    /**
     * Registra el listener de la vista y permite consultar o persistir la URL base de la API.
     */
    public void setListener(SyncListener listener) {
        this.listener = listener;
    }

    public String getUrlBase() {
        return urlBase;
    }

    public void setUrlBase(String nuevaUrl) {
        if (nuevaUrl != null && !nuevaUrl.isBlank()) {
            this.urlBase = nuevaUrl.trim();
            dao.setMeta("api_url", this.urlBase);
        }
    }

    /**
     * Inicia el ciclo automático de sincronización cada 20 segundos.
     */
    public void iniciarHiloSegundoPlano() {
        scheduler.scheduleWithFixedDelay(new Runnable() {
            @Override
            public void run() {
                ejecutarCicloSincronizacion();
            }
        }, 1, 20, TimeUnit.SECONDS);
    }

    /**
     * Dispara una ejecución inmediata del ciclo de sincronización sin esperar al próximo intervalo.
     */
    public void forzarSincronizacionAhora() {
        scheduler.execute(new Runnable() {
            @Override
            public void run() {
                ejecutarCicloSincronizacion();
            }
        });
    }

    /**
     * Intenta autenticar contra la API REST en la nube; si no hay internet,
     * devuelve null para que el Controlador verifique contra SQLite local.
     */
    public Usuario intentarLoginRemoto(String email, String password) throws Exception {
        String jsonReq = "{\"email\":\"" + escaparJson(email) + "\",\"password\":\"" + escaparJson(password) + "\"}";
        HttpRequest req = HttpRequest.newBuilder()
                .uri(URI.create(urlBase + "?r=api_login"))
                .timeout(Duration.ofSeconds(15))
                .header("Content-Type", "application/json; charset=UTF-8")
                .POST(HttpRequest.BodyPublishers.ofString(jsonReq, StandardCharsets.UTF_8))
                .build();

        HttpResponse<String> resp = http.send(req, HttpResponse.BodyHandlers.ofString(StandardCharsets.UTF_8));
        String body = resp.body();

        if (!extraerBool(body, "ok")) {
            String err = extraerCampo(body, "error");
            throw new IllegalStateException(err != null ? err : "Credenciales rechazadas por el servidor.");
        }

        String token = extraerCampo(body, "token");
        if (token != null && !token.isBlank()) {
            dao.setMeta("api_token", token);
        }

        String bloqueUsuario = extraerObjeto(body, "usuario");
        if (bloqueUsuario == null) {
            throw new IllegalStateException("Respuesta de login inválida.");
        }

        Map<String, String> campos = parsearObjetoPlano(bloqueUsuario);
        Usuario u = new Usuario(
                campos.get("id"),
                campos.get("nombre"),
                campos.get("email"),
                campos.get("password_hash"),
                campos.get("rol"),
                campos.get("estado"),
                campos.get("creado_por"),
                campos.get("created_at"),
                campos.get("updated_at"),
                campos.get("deleted_at"),
                false
        );

        // Guardamos el usuario (con su hash Bcrypt) en SQLite para futuros logins sin internet
        dao.guardarUsuarioDesdeServidor(u);
        return u;
    }

    /**
     * Ciclo completo: PING -> PUSH (subir cambios locales) -> PULL (bajar novedades).
     */
    public void ejecutarCicloSincronizacion() {
        int pendientesAntes = dao.contarCambiosPendientes();
        try {
            // Primero intenta la conexión directa con Supabase.
            boolean syncDirectoOk;
            try {
                syncDirectoOk = dao.sincronizarDirectoConSupabase();
            } catch (Exception e) {
                syncDirectoOk = false;
            }

            // Un solo ping a Render: trae cotizaciones y confirma si hay internet.
            boolean pingOk = false;
            try {
                HttpRequest pingReq = HttpRequest.newBuilder()
                        .uri(URI.create(urlBase + "?r=api_ping"))
                        .timeout(Duration.ofSeconds(12))
                        .GET()
                        .build();
                HttpResponse<String> pingResp = http.send(pingReq, HttpResponse.BodyHandlers.ofString(StandardCharsets.UTF_8));
                pingOk = pingResp.statusCode() == 200 && extraerBool(pingResp.body(), "ok");
                if (pingOk) {
                    guardarCotizacionesDesdePing(pingResp.body());
                }
            } catch (Exception ignored) {}

            if (syncDirectoOk) {
                int pendientesDespues = dao.contarCambiosPendientes();
                String hora = LocalTime.now().format(DateTimeFormatter.ofPattern("HH:mm:ss"));
                notificar(true, pendientesDespues, "ONLINE · Sincronizado con Supabase (" + hora + ")", true);
                return;
            }

            if (!pingOk) {
                notificar(false, pendientesAntes, "OFFLINE · Guardando en SQLite local", false);
                return;
            }

            String token = dao.getMeta("api_token", "");
            if (token.isBlank()) {
                notificar(true, pendientesAntes, "Online (iniciá sesión con internet una vez para activar Sync)", false);
                return;
            }

            boolean huboCambios = false;
            String avisoPush = null;
            String tokenEnc = URLEncoder.encode(token, StandardCharsets.UTF_8);

            // PUSH por API REST
            String payloadPush = dao.construirJsonPushPendientes();
            if (payloadPush != null) {
                HttpRequest pushReq = HttpRequest.newBuilder()
                        .uri(URI.create(urlBase + "?r=api_sync_push&token=" + tokenEnc))
                        .timeout(Duration.ofSeconds(20))
                        .header("Content-Type", "application/json; charset=UTF-8")
                        .header("Authorization", "Bearer " + token)
                        .header("X-Api-Token", token)
                        .POST(HttpRequest.BodyPublishers.ofString(payloadPush, StandardCharsets.UTF_8))
                        .build();

                HttpResponse<String> pushResp = http.send(pushReq, HttpResponse.BodyHandlers.ofString(StandardCharsets.UTF_8));
                String pushBody = pushResp.body();
                if (pushResp.statusCode() == 200 && extraerBool(pushBody, "ok")) {
                    if (marcarConfirmados(payloadPush, pushBody) > 0) {
                        huboCambios = true;
                    }
                    if (pushBody.contains("\"CONFLICTO\"")) {
                        String motivo = extraerCampo(pushBody, "motivo");
                        avisoPush = "Conflicto al subir: " + (motivo != null ? motivo : "revisar datos");
                    }
                } else {
                    String errPush = extraerCampo(pushBody, "error");
                    avisoPush = "Pendiente subir (" + (errPush != null ? errPush : "HTTP " + pushResp.statusCode()) + ")";
                }
            }

            // PULL por API REST
            String desde = dao.getMeta("ultimo_pull", "1970-01-01T00:00:00Z");
            String urlPull = urlBase + "?r=api_sync_pull&desde=" + URLEncoder.encode(desde, StandardCharsets.UTF_8)
                    + "&token=" + tokenEnc;

            HttpRequest pullReq = HttpRequest.newBuilder()
                    .uri(URI.create(urlPull))
                    .timeout(Duration.ofSeconds(20))
                    .header("Authorization", "Bearer " + token)
                    .header("X-Api-Token", token)
                    .GET()
                    .build();

            HttpResponse<String> pullResp = http.send(pullReq, HttpResponse.BodyHandlers.ofString(StandardCharsets.UTF_8));
            if (pullResp.statusCode() == 200 && extraerBool(pullResp.body(), "ok")) {
                String body = pullResp.body();
                String nuevoCursor = extraerCampo(body, "nuevo_cursor");

                List<Map<String, String>> usuarios     = extraerArrayDeObjetos(body, "usuarios");
                List<Map<String, String>> animales     = extraerArrayDeObjetos(body, "animales");
                List<Map<String, String>> vacunaciones = extraerArrayDeObjetos(body, "vacunaciones");
                List<Map<String, String>> ventas       = extraerArrayDeObjetos(body, "ventas");
                List<Map<String, String>> detalles     = extraerArrayDeObjetos(body, "detalle_ventas");

                if (!usuarios.isEmpty() || !animales.isEmpty() || !vacunaciones.isEmpty()
                        || !ventas.isEmpty() || !detalles.isEmpty()) {
                    dao.aplicarPullDesdeServidor(usuarios, animales, vacunaciones, ventas, detalles, nuevoCursor);
                    huboCambios = true;
                } else if (nuevoCursor != null) {
                    dao.setMeta("ultimo_pull", nuevoCursor);
                }
            }

            int pendientesDespues = dao.contarCambiosPendientes();
            String hora = LocalTime.now().format(DateTimeFormatter.ofPattern("HH:mm:ss"));
            String msgEstado = (avisoPush != null)
                    ? "ONLINE · " + avisoPush + " (" + hora + ")"
                    : "ONLINE · Sincronizado con Supabase (" + hora + ")";
            notificar(true, pendientesDespues, msgEstado, huboCambios);

        } catch (Exception e) {
            notificar(false, pendientesAntes, "OFFLINE · Guardando en SQLite local", false);
        }
    }

    /**
     * Marca en SQLite como sincronizados únicamente los registros que la API confirmó como OK o RECHAZADO,
     * manteniendo con sync_pendiente = 1 los que devolvieron CONFLICTO.
     */
    private int marcarConfirmados(String payloadEnviado, String respuesta) throws java.sql.SQLException {
        int total = 0;
        Pattern p = Pattern.compile("\"([0-9a-fA-F-]{36})\"\\s*:\\s*\\{\\s*\"estado\"\\s*:\\s*\"(\\w+)\"");
        for (String tabla : new String[]{"animales", "vacunaciones", "ventas", "detalle_ventas"}) {
            Map<String, String> enviados = new LinkedHashMap<>();
            for (Map<String, String> fila : extraerArrayDeObjetos(payloadEnviado, tabla)) {
                enviados.put(fila.get("id"), fila.get("updated_at"));
            }
            String bloque = extraerObjetoDirecto(respuesta, tabla);
            if (enviados.isEmpty() || bloque == null) {
                continue;
            }
            Map<String, String> confirmados = new LinkedHashMap<>();
            Matcher m = p.matcher(bloque);
            while (m.find()) {
                String id = m.group(1);
                String estado = m.group(2);
                if (enviados.containsKey(id) && ("OK".equals(estado) || "RECHAZADO".equals(estado))) {
                    confirmados.put(id, enviados.get(id));
                }
            }
            total += dao.marcarSincronizados(tabla, confirmados);
        }
        return total;
    }

    /**
     * Extrae del JSON de api_ping la cotización del dólar y precios sugeridos de carne
     * para guardarlos en sync_estado y usarlos offline en ventas.
     */
    private void guardarCotizacionesDesdePing(String json) {
        String dolar  = extraerNumeroComoString(json, "cotizacion_usd");
        String kgVaca = extraerNumeroComoString(json, "precio_kg_vaca_ars");
        String kgCab  = extraerNumeroComoString(json, "precio_kg_cabra_ars");
        String kgChiv = extraerNumeroComoString(json, "precio_kg_chivito_ars");
        String baseCh = extraerNumeroComoString(json, "precio_base_chivito_ars");

        if (dolar != null)  dao.setMeta("cotizacion_usd", dolar);
        if (kgVaca != null) dao.setMeta("precio_kg_vaca_ars", kgVaca);
        if (kgCab != null)  dao.setMeta("precio_kg_cabra_ars", kgCab);
        if (kgChiv != null) dao.setMeta("precio_kg_chivito_ars", kgChiv);
        if (baseCh != null) dao.setMeta("precio_base_chivito_ars", baseCh);
    }

    /**
     * Envía las actualizaciones de estado de red hacia el Event Dispatch Thread de Swing
     * mediante invokeLater para no bloquear ni corromper la interfaz gráfica.
     */
    private void notificar(final boolean online, final int pendientes, final String detalle, final boolean huboCambios) {
        if (listener != null) {
            SwingUtilities.invokeLater(new Runnable() {
                @Override
                public void run() {
                    listener.onEstadoSyncActualizado(online, pendientes, detalle, huboCambios);
                }
            });
        }
    }

    // Parser JSON liviano para respuestas de la API PHP

    /**
     * Escapa comillas y barras invertidas al serializar credenciales hacia el endpoint de login.
     */
    private static String escaparJson(String s) {
        if (s == null) return "";
        return s.replace("\\", "\\\\").replace("\"", "\\\"");
    }

    /**
     * Extrae un valor booleano, cadena o número desde una respuesta JSON utilizando expresiones regulares.
     */
    private static boolean extraerBool(String json, String clave) {
        if (json == null) return false;
        Pattern p = Pattern.compile("\"" + Pattern.quote(clave) + "\"\\s*:\\s*(true|false)");
        Matcher m = p.matcher(json);
        return m.find() && "true".equalsIgnoreCase(m.group(1));
    }

    private static String extraerCampo(String json, String clave) {
        if (json == null) return null;
        Pattern p = Pattern.compile("\"" + Pattern.quote(clave) + "\"\\s*:\\s*(?:\"((?:\\\\.|[^\"])*)\"|null)");
        Matcher m = p.matcher(json);
        if (m.find() && m.group(1) != null) {
            return desescaparJson(m.group(1));
        }
        return null;
    }

    private static String extraerNumeroComoString(String json, String clave) {
        if (json == null) return null;
        Pattern p = Pattern.compile("\"" + Pattern.quote(clave) + "\"\\s*:\\s*(-?\\d+(?:\\.\\d+)?)");
        Matcher m = p.matcher(json);
        return m.find() ? m.group(1) : null;
    }

    /**
     * Localiza y extrae sub-objetos o arreglos JSON completos respetando balanceo de llaves/corchetes y comillas.
     */
    private static String extraerObjeto(String json, String clave) {
        if (json == null) return null;
        int idx = json.indexOf("\"" + clave + "\"");
        if (idx < 0) return null;
        int ini = json.indexOf('{', idx);
        if (ini < 0) return null;
        int fin = buscarCierre(json, ini, '{', '}');
        return fin > ini ? json.substring(ini, fin + 1) : null;
    }

    // Devuelve el objeto de la clave solo si su valor es un objeto (no un array vacío).
    private static String extraerObjetoDirecto(String json, String clave) {
        if (json == null) return null;
        Matcher m = Pattern.compile("\"" + Pattern.quote(clave) + "\"\\s*:\\s*\\{").matcher(json);
        if (!m.find()) return null;
        int ini = m.end() - 1;
        int fin = buscarCierre(json, ini, '{', '}');
        return fin > ini ? json.substring(ini, fin + 1) : null;
    }

    private static List<Map<String, String>> extraerArrayDeObjetos(String json, String claveArray) {
        List<Map<String, String>> resultado = new ArrayList<>();
        if (json == null) return resultado;
        int idx = json.indexOf("\"" + claveArray + "\"");
        if (idx < 0) return resultado;
        int iniArr = json.indexOf('[', idx);
        if (iniArr < 0) return resultado;
        int finArr = buscarCierre(json, iniArr, '[', ']');
        if (finArr <= iniArr) return resultado;

        String contenido = json.substring(iniArr + 1, finArr);
        int pos = 0;
        while (pos < contenido.length()) {
            int iniObj = contenido.indexOf('{', pos);
            if (iniObj < 0) break;
            int finObj = buscarCierre(contenido, iniObj, '{', '}');
            if (finObj <= iniObj) break;
            String objStr = contenido.substring(iniObj, finObj + 1);
            resultado.add(parsearObjetoPlano(objStr));
            pos = finObj + 1;
        }
        return resultado;
    }

    /**
     * Encuentra el índice de cierre correspondiente a un bloque JSON abierto considerando caracteres escapados.
     */
    private static int buscarCierre(String s, int inicio, char abre, char cierra) {
        int nivel = 0;
        boolean enComillas = false;
        for (int i = inicio; i < s.length(); i++) {
            char c = s.charAt(i);
            if (c == '"' && (i == 0 || s.charAt(i - 1) != '\\')) {
                enComillas = !enComillas;
            } else if (!enComillas) {
                if (c == abre) nivel++;
                else if (c == cierra) {
                    nivel--;
                    if (nivel == 0) return i;
                }
            }
        }
        return -1;
    }

    /**
     * Convierte un objeto JSON plano en un mapa clave-valor y desescapa secuencias Unicode o caracteres especiales.
     */
    private static Map<String, String> parsearObjetoPlano(String objJson) {
        Map<String, String> map = new LinkedHashMap<>();
        Pattern p = Pattern.compile("\"([^\"]+)\"\\s*:\\s*(?:\"((?:\\\\.|[^\"])*)\"|null|(-?\\d+(?:\\.\\d+)?|true|false))");
        Matcher m = p.matcher(objJson);
        while (m.find()) {
            String k = m.group(1);
            String vStr = m.group(2);
            String vLit = m.group(3);
            if (vStr != null) {
                map.put(k, desescaparJson(vStr));
            } else if (vLit != null) {
                map.put(k, vLit);
            } else {
                map.put(k, null);
            }
        }
        return map;
    }

    private static String desescaparJson(String s) {
        StringBuilder sb = new StringBuilder(s.length());
        for (int i = 0; i < s.length(); i++) {
            char c = s.charAt(i);
            if (c == '\\' && i + 1 < s.length()) {
                char sig = s.charAt(++i);
                switch (sig) {
                    case '"':
                        sb.append('"');
                        break;
                    case '\\':
                        sb.append('\\');
                        break;
                    case '/':
                        sb.append('/');
                        break;
                    case 'n':
                        sb.append('\n');
                        break;
                    case 'r':
                        sb.append('\r');
                        break;
                    case 't':
                        sb.append('\t');
                        break;
                    case 'u':
                        if (i + 4 < s.length()) {
                            String hex = s.substring(i + 1, i + 5);
                            sb.append((char) Integer.parseInt(hex, 16));
                            i += 4;
                        }
                        break;
                    default:
                        sb.append(sig);
                        break;
                }
            } else {
                sb.append(c);
            }
        }
        return sb.toString();
    }
}
