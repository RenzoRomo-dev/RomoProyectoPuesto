import com.formdev.flatlaf.FlatLightLaf;
import controlador.PuestoControlador;
import controlador.SyncWorker;
import java.awt.Color;
import java.awt.Font;
import java.awt.Insets;
import javax.swing.SwingUtilities;
import javax.swing.UIManager;
import modelo.ConexionSqlite;
import modelo.PuestoDao;
import vista.VentanaLogin;

/**
 * Punto de entrada de la app de escritorio Java Swing (patrón MVC + SQLite offline).
 */
public final class Main {

    /**
     * Inicializa el tema visual, la base de datos SQLite local, las capas MVC
     * y el hilo en segundo plano antes de mostrar la ventana de acceso en el EDT.
     */
    public static void main(String[] args) {
        try {
            // 1) Configurar Look & Feel sobrio y mate (FlatLaf con paleta piedra/salvia suave)
            FlatLightLaf.setup();
            configurarTemaSobrio();

            // 2) Inicializar la base de datos local SQLite (crea las 6 tablas si no existen)
            ConexionSqlite.getConexion();
        } catch (Exception e) {
            e.printStackTrace();
        }

        // 3) Instanciar Modelo (DAO), Hilo de Sincronización y Controlador MVC
        PuestoDao dao = new PuestoDao();
        SyncWorker syncWorker = new SyncWorker(dao);
        PuestoControlador controlador = new PuestoControlador(dao, syncWorker);

        // 4) Iniciar el hilo en segundo plano (sincroniza con Supabase / Render)
        syncWorker.iniciarHiloSegundoPlano();

        final PuestoControlador controladorFinal = controlador;
        SwingUtilities.invokeLater(new Runnable() {
            @Override
            public void run() {
                VentanaLogin login = new VentanaLogin(controladorFinal);
                login.setVisible(true);
            }
        });
    }

    /**
     * Define colores mate, neutros y descansados en UIManager para paneles,
     * campos de texto, pestañas y tablas de toda la interfaz Swing.
     */
    private static void configurarTemaSobrio() {
        Color fondoGeneral    = new Color(234, 237, 241); // Gris piedra cálido
        Color superficiePanel = new Color(244, 246, 248); // Marfil / gris muy suave (no blanco puro)
        Color fondoInput      = new Color(250, 251, 252);
        Color textoPrincipal  = new Color(43, 50, 58);    // Carbón suave
        Color bordeSuave      = new Color(205, 212, 220);
        Color acentoSalvia    = new Color(58, 99, 81);    // Verde salvia/bosque apagado
        Color seleccionTabla  = new Color(214, 226, 220); // Selección verde grisáceo muy suave

        UIManager.put("Panel.background", fondoGeneral);
        UIManager.put("OptionPane.background", superficiePanel);
        UIManager.put("Label.foreground", textoPrincipal);

        // Bordes redondeados discretos y elegantes
        UIManager.put("Button.arc", 8);
        UIManager.put("Component.arc", 7);
        UIManager.put("TextComponent.arc", 6);
        UIManager.put("ScrollBar.thumbArc", 999);
        UIManager.put("ScrollBar.width", 10);

        // Inputs y combos descansados a la vista
        UIManager.put("TextField.background", fondoInput);
        UIManager.put("PasswordField.background", fondoInput);
        UIManager.put("ComboBox.background", fondoInput);
        UIManager.put("Component.borderColor", bordeSuave);
        UIManager.put("Component.focusedBorderColor", acentoSalvia);

        // Pestañas (TabbedPane) sobrias
        UIManager.put("TabbedPane.selectedBackground", superficiePanel);
        UIManager.put("TabbedPane.underlineColor", acentoSalvia);
        UIManager.put("TabbedPane.hoverColor", new Color(225, 230, 235));
        UIManager.put("TabbedPane.tabInsets", new Insets(8, 16, 8, 16));

        // Tablas limpias sin fondo blanco brillante
        UIManager.put("Table.background", new Color(247, 248, 250));
        UIManager.put("Table.alternateRowColor", new Color(239, 242, 246));
        UIManager.put("Table.selectionBackground", seleccionTabla);
        UIManager.put("Table.selectionForeground", textoPrincipal);
        UIManager.put("Table.gridColor", new Color(222, 227, 233));
        UIManager.put("Table.showHorizontalLines", true);
        UIManager.put("Table.showVerticalLines", false);
        UIManager.put("Table.cellMargins", new Insets(4, 8, 4, 8));
        UIManager.put("TableHeader.background", new Color(224, 229, 235));
        UIManager.put("TableHeader.foreground", new Color(51, 65, 85));
        UIManager.put("TableHeader.font", new Font("Segoe UI", Font.BOLD, 12));
        UIManager.put("TableHeader.height", 32);
    }
}
