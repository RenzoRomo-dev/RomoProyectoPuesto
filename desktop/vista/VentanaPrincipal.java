package vista;

import controlador.PuestoControlador;
import controlador.SyncWorker;
import java.awt.BorderLayout;
import java.awt.Color;
import java.awt.Component;
import java.awt.Cursor;
import java.awt.Dimension;
import java.awt.FlowLayout;
import java.awt.Font;
import java.awt.GridBagConstraints;
import java.awt.GridBagLayout;
import java.awt.GridLayout;
import java.awt.Insets;
import java.time.LocalDate;
import java.time.format.DateTimeFormatter;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import javax.swing.BorderFactory;
import javax.swing.BoxLayout;
import javax.swing.JButton;
import javax.swing.JCheckBox;
import javax.swing.JComboBox;
import javax.swing.JDialog;
import javax.swing.JFrame;
import javax.swing.JLabel;
import javax.swing.JOptionPane;
import javax.swing.JPanel;
import javax.swing.JScrollPane;
import javax.swing.JSplitPane;
import javax.swing.JTabbedPane;
import javax.swing.JTable;
import javax.swing.JTextField;
import javax.swing.ListSelectionModel;
import javax.swing.SwingConstants;
import javax.swing.border.EmptyBorder;
import javax.swing.table.DefaultTableCellRenderer;
import javax.swing.table.DefaultTableModel;
import modelo.Animal;
import modelo.PuestoDao.ItemLoteVenta;
import modelo.Usuario;
import modelo.Vacunacion;
import modelo.Vacunacion.ItemCatalogoVacuna;

/**
 * Ventana principal Swing con pestañas de Stock, Animales, Sanidad, Ventas e Historial.
 */
public final class VentanaPrincipal extends JFrame implements SyncWorker.SyncListener {

    // --- Paleta de colores sobria y mate (descansada para la vista) ---
    private static final Color COLOR_FONDO_BASE     = new Color(230, 234, 239); // Piedra grisáceo suave
    private static final Color COLOR_SUPERFICIE     = new Color(244, 246, 248); // Marfil/piedra claro (no blanco puro)
    private static final Color COLOR_TABLA_FONDO    = new Color(247, 248, 250);
    private static final Color COLOR_TABLA_ALT      = new Color(239, 242, 246);
    private static final Color COLOR_TABLA_SEL      = new Color(212, 224, 218);
    private static final Color COLOR_BORDE          = new Color(205, 212, 220);
    private static final Color COLOR_TOPBAR         = new Color(43, 52, 61);    // Pizarra carbón mate
    private static final Color COLOR_TEXTO_OSCURO   = new Color(43, 50, 58);
    private static final Color COLOR_TEXTO_MUTED    = new Color(95, 105, 117);
    private static final Color COLOR_SALVIA_MATE    = new Color(58, 99, 81);    // Verde salvia/bosque apagado
    private static final Color COLOR_BRONCE_MATE    = new Color(138, 101, 59);  // Ocre/bronce apagado
    private static final Color COLOR_ACERO_MATE     = new Color(78, 93, 108);   // Azul acero grisáceo apagado
    private static final Color COLOR_TERRACOTA_MATE = new Color(136, 68, 68);   // Terracota/borgoña apagado
    private static final Color COLOR_BTN_SEC        = new Color(224, 229, 235);

    private final PuestoControlador controlador;

    // Barra de estado superior (Sync + Usuario)
    private final JLabel lblBadgeSync;
    private final JLabel lblDetalleSync;

    // Tarjetas de conteo superior
    private final JLabel lblContDisponibles;
    private final JLabel lblContVacunados;
    private final JLabel lblContFaltan;
    private final JLabel lblContBajas;

    // Pestaña 1: Animales
    private JTextField txtBuscarCaravana;
    private JComboBox<String> cmbFiltroEspecie;
    private JComboBox<String> cmbFiltroEstado;
    private JComboBox<String> cmbFiltroVacuna;
    private DefaultTableModel modeloTablaAnimales;
    private JTable tablaAnimales;
    private List<Animal> listaAnimalesActual = new ArrayList<>();

    // Formulario Alta/Edición Animal
    private String idAnimalEditando = null;
    private JLabel lblTituloFormAnimal;
    private JTextField txtCaravanaForm;
    private JComboBox<String> cmbEspecieForm;
    private JComboBox<String> cmbSexoForm;
    private JTextField txtFechaNacForm;
    private JLabel lblPesoForm;
    private JTextField txtPesoForm;
    private JTextField txtObsAnimalForm;

    // Pestaña 2: Vacunaciones (Checkboxes por especie, Lote, Alertas y Autoría)
    private JTextField txtBuscarVacCaravana;
    private JLabel lblResumenAlertasVac;
    private JButton btnVerAlertasVac;
    private DefaultTableModel modeloTablaVacunas;
    private JTable tablaVacunas;
    private List<Vacunacion> listaVacunasActual = new ArrayList<>();
    private List<Map<String, Object>> listaAlertasVacActual = new ArrayList<>();
    private JComboBox<ComboAnimalItem> cmbAnimalVacunar;
    private JLabel lblFichaVetHeader;
    private JPanel panelCheckboxesVacunas;
    private final List<JCheckBox> checksVacunasEspecie = new ArrayList<>();
    private JTextField txtNombreVacuna;
    private JCheckBox chkVacunaRecurrente;
    private JTextField txtFechaAplicacion;
    private JTextField txtProximaDosis;
    private JLabel lblPreviewAlertasVac;
    private JComboBox<String> cmbSaludResultante;
    private JTextField txtObsVacuna;

    // Pestaña 3: Ventas, Toggle Habilitados y Última Venta Colapsable
    private DefaultTableModel modeloTablaPreciosRef;
    private JTextField txtFechaVenta;
    private JTextField txtComprador;
    private JTextField txtCompradorDoc;
    private JTextField txtObsVenta;
    private JTextField txtFiltroCaravanaVenta;
    private JCheckBox chkSoloHabilitadosVenta;
    private DefaultTableModel modeloTablaLoteDisponible;
    private JTable tablaLoteDisponible;
    private List<Animal> listaDisponiblesParaVenta = new ArrayList<>();
    private boolean actualizandoTablaLote = false;
    private JLabel lblTotalLoteResumen;

    private JButton btnToggleUltimaVenta;
    private JPanel panelUltimaVentaContenido;
    private JLabel lblUltimaVentaResumen;
    private DefaultTableModel modeloTablaUltimaVenta;
    private JButton btnAnularUltimaVenta;
    private String idUltimaVenta = null;

    // Pestaña 4: Historial Completo de Ventas (Completada / Anulada)
    private JTextField txtBuscarHistCompleto;
    private JComboBox<String> cmbFiltroEstadoVenta;
    private DefaultTableModel modeloTablaHistCompleto;
    private JTable tablaHistCompleto;
    private List<Map<String, Object>> listaHistCompleto = new ArrayList<>();

    // Pestaña 5: Configuración de Precios Base y Comparativa de Mercado
    private JTextField txtCfgKgBovino;
    private JTextField txtCfgKgCaprino;
    private JTextField txtCfgFijoChivito;
    private DefaultTableModel modeloTablaComparativaPrecios;

    /**
     * Construye el marco principal con barra de estado de sincronización, tarjetas de resumen,
     * pestañas filtradas por rol y registro como listener del hilo SyncWorker.
     */
    public VentanaPrincipal(PuestoControlador controlador) {
        super("Sistema de Administración de Puesto — Escritorio (SQLite Offline + Sync Supabase)");
        this.controlador = controlador;

        setDefaultCloseOperation(JFrame.EXIT_ON_CLOSE);
        setSize(1280, 780);
        setLocationRelativeTo(null);

        JPanel root = new JPanel(new BorderLayout(0, 10));
        root.setBackground(COLOR_FONDO_BASE);
        root.setBorder(new EmptyBorder(10, 14, 10, 14));

        // 1) Barra superior sobria en tono pizarra mate
        JPanel topBar = new JPanel(new BorderLayout(12, 0));
        topBar.setBackground(COLOR_TOPBAR);
        topBar.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(new Color(32, 39, 46), 1, true),
                new EmptyBorder(10, 16, 10, 16)
        ));

        Usuario u = controlador.getUsuarioActual();
        JLabel lblUsuario = new JLabel(
                "Puesto Lavalle   ·   Usuario: " + u.getNombre() + "  [" + u.getRol() + "]"
        );
        lblUsuario.setForeground(new Color(230, 235, 240));
        lblUsuario.setFont(new Font("Segoe UI", Font.BOLD, 14));
        topBar.add(lblUsuario, BorderLayout.WEST);

        JPanel syncPanel = new JPanel(new FlowLayout(FlowLayout.RIGHT, 10, 0));
        syncPanel.setOpaque(false);

        lblBadgeSync = new JLabel(" VERIFICANDO... ");
        lblBadgeSync.setOpaque(true);
        lblBadgeSync.setBackground(COLOR_ACERO_MATE);
        lblBadgeSync.setForeground(new Color(242, 245, 248));
        lblBadgeSync.setFont(new Font("Segoe UI", Font.BOLD, 11));
        lblBadgeSync.setBorder(new EmptyBorder(4, 8, 4, 8));

        lblDetalleSync = new JLabel("Conectando con base de datos...");
        lblDetalleSync.setForeground(new Color(200, 208, 216));
        lblDetalleSync.setFont(new Font("Segoe UI", Font.PLAIN, 12));

        JButton btnSyncAhora = crearBotonBarra("Sincronizar Ahora", new Color(64, 78, 92), new Color(235, 240, 245));
        btnSyncAhora.addActionListener(e -> {
            lblDetalleSync.setText("Sincronizando en segundo plano...");
            controlador.getSyncWorker().forzarSincronizacionAhora();
        });

        JButton btnSalir = crearBotonBarra("Cerrar Sesión", new Color(82, 64, 68), new Color(238, 230, 232));
        btnSalir.addActionListener(e -> {
            controlador.cerrarSesion();
            new VentanaLogin(controlador).setVisible(true);
            dispose();
        });

        syncPanel.add(lblBadgeSync);
        syncPanel.add(lblDetalleSync);
        syncPanel.add(btnSyncAhora);
        syncPanel.add(btnSalir);
        topBar.add(syncPanel, BorderLayout.EAST);

        // 2) Tarjetas de Conteo General con tonos tierra/salvia/pizarra apagados
        JPanel cardsPanel = new JPanel(new GridLayout(1, 4, 12, 0));
        cardsPanel.setOpaque(false);

        lblContDisponibles = new JLabel("0", SwingConstants.CENTER);
        lblContVacunados   = new JLabel("0", SwingConstants.CENTER);
        lblContFaltan      = new JLabel("0", SwingConstants.CENTER);
        lblContBajas       = new JLabel("0 / 0", SwingConstants.CENTER);

        cardsPanel.add(crearTarjetaConteo("Disponibles en el Puesto", lblContDisponibles, COLOR_TEXTO_OSCURO));
        cardsPanel.add(crearTarjetaConteo("Vacunados al Día", lblContVacunados, COLOR_SALVIA_MATE));
        cardsPanel.add(crearTarjetaConteo("Faltan Vacunar", lblContFaltan, COLOR_BRONCE_MATE));
        cardsPanel.add(crearTarjetaConteo("Vendidos / Muertos", lblContBajas, COLOR_ACERO_MATE));

        JPanel norte = new JPanel(new BorderLayout(0, 10));
        norte.setOpaque(false);
        norte.add(topBar, BorderLayout.NORTH);
        norte.add(cardsPanel, BorderLayout.SOUTH);
        root.add(norte, BorderLayout.NORTH);

        // 3) Pestañas principales
        JTabbedPane tabs = new JTabbedPane();
        tabs.setFont(new Font("Segoe UI", Font.BOLD, 13));
        tabs.setBackground(COLOR_FONDO_BASE);
        tabs.addTab("1. Animales y Buscador por Caravana", construirPanelAnimales());
        tabs.addTab("2. Sanidad y Vacunaciones", construirPanelVacunaciones());
        if (controlador.puedeGestionarAnimalesYVentas()) {
            tabs.addTab("3. Ventas y Cotizaciones", construirPanelVentas());
            tabs.addTab("4. Historial Completo de Ventas", construirPanelHistorialCompleto());
            tabs.addTab("5. Configuración de Precios Base", construirPanelConfigPrecios());
        }
        root.add(tabs, BorderLayout.CENTER);

        setContentPane(root);

        // Registrar el listener del hilo de sincronización y refrescar todas las tablas
        controlador.getSyncWorker().setListener(this);
        refrescarTodo();
        controlador.getSyncWorker().forzarSincronizacionAhora();
    }

    /**
     * Crea una tarjeta de indicador numérico con borde lateral de acento para el resumen superior.
     */
    private JPanel crearTarjetaConteo(String titulo, JLabel lblValor, Color colorAcento) {
        JPanel card = new JPanel(new BorderLayout(0, 4));
        card.setBackground(COLOR_SUPERFICIE);
        card.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createMatteBorder(0, 4, 0, 0, colorAcento),
                BorderFactory.createCompoundBorder(
                        BorderFactory.createLineBorder(COLOR_BORDE, 1),
                        new EmptyBorder(8, 12, 8, 12)
                )
        ));
        JLabel t = new JLabel(titulo, SwingConstants.CENTER);
        t.setFont(new Font("Segoe UI", Font.PLAIN, 12));
        t.setForeground(COLOR_TEXTO_MUTED);

        lblValor.setFont(new Font("Segoe UI", Font.BOLD, 21));
        lblValor.setForeground(colorAcento);

        card.add(t, BorderLayout.NORTH);
        card.add(lblValor, BorderLayout.CENTER);
        return card;
    }

    /**
     * Fábricas de botones estilizados (primario salvia, secundario neutro y barra superior) con cursor de mano.
     */
    private JButton crearBotonPrimario(String texto) {
        JButton b = new JButton(texto);
        b.setBackground(COLOR_SALVIA_MATE);
        b.setForeground(new Color(244, 246, 248));
        b.setFont(new Font("Segoe UI", Font.BOLD, 12));
        b.setFocusPainted(false);
        b.setCursor(Cursor.getPredefinedCursor(Cursor.HAND_CURSOR));
        b.setBorder(new EmptyBorder(8, 14, 8, 14));
        return b;
    }

    private JButton crearBotonSecundario(String texto) {
        JButton b = new JButton(texto);
        b.setBackground(COLOR_BTN_SEC);
        b.setForeground(COLOR_TEXTO_OSCURO);
        b.setFont(new Font("Segoe UI", Font.PLAIN, 12));
        b.setFocusPainted(false);
        b.setCursor(Cursor.getPredefinedCursor(Cursor.HAND_CURSOR));
        b.setBorder(new EmptyBorder(7, 12, 7, 12));
        return b;
    }

    private JButton crearBotonBarra(String texto, Color bg, Color fg) {
        JButton b = new JButton(texto);
        b.setBackground(bg);
        b.setForeground(fg);
        b.setFont(new Font("Segoe UI", Font.BOLD, 12));
        b.setFocusPainted(false);
        b.setCursor(Cursor.getPredefinedCursor(Cursor.HAND_CURSOR));
        b.setBorder(new EmptyBorder(6, 12, 6, 12));
        return b;
    }

    /**
     * Aplica alturas, fuentes, colores alternados y un renderizador semántico de estado sobre cada tabla Swing.
     */
    private void estilizarTabla(JTable tabla, JScrollPane scroll) {
        tabla.setRowHeight(28);
        tabla.setFont(new Font("Segoe UI", Font.PLAIN, 12));
        tabla.setBackground(COLOR_TABLA_FONDO);
        tabla.setForeground(COLOR_TEXTO_OSCURO);
        tabla.setSelectionBackground(COLOR_TABLA_SEL);
        tabla.setSelectionForeground(COLOR_TEXTO_OSCURO);
        tabla.setGridColor(new Color(220, 226, 232));
        tabla.setShowHorizontalLines(true);
        tabla.setShowVerticalLines(false);
        tabla.setFillsViewportHeight(true);

        if (scroll != null) {
            scroll.getViewport().setBackground(COLOR_TABLA_FONDO);
            scroll.setBorder(BorderFactory.createLineBorder(COLOR_BORDE));
        }

        DefaultTableCellRenderer rendererSobrio = new DefaultTableCellRenderer() {
            @Override
            public Component getTableCellRendererComponent(
                    JTable table, Object value, boolean isSelected, boolean hasFocus, int row, int column
            ) {
                Component c = super.getTableCellRendererComponent(table, value, isSelected, hasFocus, row, column);
                if (!isSelected) {
                    c.setBackground(row % 2 == 0 ? COLOR_TABLA_FONDO : COLOR_TABLA_ALT);
                    String txt = value != null ? value.toString() : "";
                    if (txt.contains("BLOQUEADO") || txt.equals("ANULADA") || txt.startsWith("VENCIDA")) {
                        c.setForeground(COLOR_TERRACOTA_MATE);
                    } else if (txt.contains("FALTA VACUNAR") || txt.contains("Pendiente subir") || txt.contains("ENFERMO")) {
                        c.setForeground(COLOR_BRONCE_MATE);
                    } else if (txt.startsWith("VACUNADO") || txt.equals("En Supabase") || txt.equals("SANO")
                            || txt.equals("COMPLETADA") || txt.startsWith("Al día") || txt.startsWith("Tuyo")) {
                        c.setForeground(COLOR_SALVIA_MATE);
                    } else {
                        c.setForeground(COLOR_TEXTO_OSCURO);
                    }
                } else {
                    c.setBackground(COLOR_TABLA_SEL);
                    c.setForeground(COLOR_TEXTO_OSCURO);
                }
                setBorder(new EmptyBorder(0, 8, 0, 8));
                return c;
            }
        };

        for (int i = 0; i < tabla.getColumnCount(); i++) {
            if (tabla.getColumnClass(i) != Boolean.class) {
                tabla.getColumnModel().getColumn(i).setCellRenderer(rendererSobrio);
            }
        }
    }

    // =================================================================
    // PESTAÑA 1: ANIMALES + BUSCADOR POR CARAVANA + FILTRO VACUNADOS
    // =================================================================
    /**
     * Construye la pestaña de Animales con barra de búsqueda/filtros, tabla de stock
     * y panel lateral de alta/edición visible sólo para Puestero o Administrador.
     */
    private JPanel construirPanelAnimales() {
        JPanel panel = new JPanel(new BorderLayout(10, 10));
        panel.setBackground(COLOR_FONDO_BASE);
        panel.setBorder(new EmptyBorder(10, 6, 6, 6));

        // Barra superior de búsqueda por caravana y filtros
        JPanel barraFiltros = new JPanel(new FlowLayout(FlowLayout.LEFT, 10, 6));
        barraFiltros.setBackground(COLOR_SUPERFICIE);
        barraFiltros.setBorder(BorderFactory.createLineBorder(COLOR_BORDE));

        barraFiltros.add(new JLabel("Buscar Caravana:"));
        txtBuscarCaravana = new JTextField(12);
        barraFiltros.add(txtBuscarCaravana);

        barraFiltros.add(new JLabel("Especie:"));
        cmbFiltroEspecie = new JComboBox<>(new String[]{"Todas", "Bovino", "Caprino", "Equino"});
        barraFiltros.add(cmbFiltroEspecie);

        barraFiltros.add(new JLabel("Estado:"));
        cmbFiltroEstado = new JComboBox<>(new String[]{"DISPONIBLE", "VENDIDO", "MUERTO", "TODOS"});
        barraFiltros.add(cmbFiltroEstado);

        barraFiltros.add(new JLabel("Vacunación:"));
        cmbFiltroVacuna = new JComboBox<>(new String[]{"TODOS", "VACUNADOS", "FALTAN"});
        barraFiltros.add(cmbFiltroVacuna);

        JButton btnBuscar = crearBotonPrimario("Filtrar / Buscar");
        btnBuscar.addActionListener(e -> refrescarTablaAnimales());
        barraFiltros.add(btnBuscar);

        JButton btnLimpiar = crearBotonSecundario("Ver Todos Disponibles");
        btnLimpiar.addActionListener(e -> {
            txtBuscarCaravana.setText("");
            cmbFiltroEspecie.setSelectedIndex(0);
            cmbFiltroEstado.setSelectedItem("DISPONIBLE");
            cmbFiltroVacuna.setSelectedItem("TODOS");
            refrescarTablaAnimales();
        });
        barraFiltros.add(btnLimpiar);

        panel.add(barraFiltros, BorderLayout.NORTH);

        // Tabla central de animales
        String[] cols = {
            "Caravana", "Especie / Categoría", "Sexo", "Fecha Nac.", "Edad",
            "Peso (kg)", "Vacunación", "Salud", "Estado", "Sync"
        };
        modeloTablaAnimales = new DefaultTableModel(cols, 0) {
            @Override
            public boolean isCellEditable(int r, int c) { return false; }
        };
        tablaAnimales = new JTable(modeloTablaAnimales);
        tablaAnimales.setSelectionMode(ListSelectionModel.SINGLE_SELECTION);
        JScrollPane scrollAnimales = new JScrollPane(tablaAnimales);
        estilizarTabla(tablaAnimales, scrollAnimales);

        JPanel centroTabla = new JPanel(new BorderLayout(0, 8));
        centroTabla.setOpaque(false);
        centroTabla.add(scrollAnimales, BorderLayout.CENTER);

        if (controlador.puedeGestionarAnimalesYVentas()) {
            JPanel accionesAnimal = new JPanel(new FlowLayout(FlowLayout.RIGHT, 10, 2));
            accionesAnimal.setOpaque(false);

            JButton btnCargarEdicion = crearBotonSecundario("Editar / Actualizar Peso del Seleccionado");
            btnCargarEdicion.addActionListener(e -> cargarAnimalSeleccionadoEnFormulario());

            JButton btnBajaMuerte = crearBotonBarra(
                    "Registrar Baja por Muerte",
                    new Color(236, 222, 222),
                    COLOR_TERRACOTA_MATE
            );
            btnBajaMuerte.addActionListener(e -> darBajaPorMuerteSeleccionado());

            accionesAnimal.add(btnCargarEdicion);
            accionesAnimal.add(btnBajaMuerte);
            centroTabla.add(accionesAnimal, BorderLayout.SOUTH);
        }

        // Formulario izquierdo de alta/edición (sólo Puestero / Admin)
        if (controlador.puedeGestionarAnimalesYVentas()) {
            JPanel form = construirFormularioAnimal();
            JSplitPane split = new JSplitPane(JSplitPane.HORIZONTAL_SPLIT, form, centroTabla);
            split.setDividerLocation(340);
            split.setBorder(null);
            split.setOpaque(false);
            panel.add(split, BorderLayout.CENTER);
        } else {
            panel.add(centroTabla, BorderLayout.CENTER);
        }

        return panel;
    }

    /**
     * Construye el formulario izquierdo de alta y edición de animales ocultando el campo de peso si la especie es Equino.
     */
    private JPanel construirFormularioAnimal() {
        JPanel form = new JPanel(new GridBagLayout());
        form.setBackground(COLOR_SUPERFICIE);
        form.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(COLOR_BORDE),
                new EmptyBorder(14, 14, 14, 14)
        ));

        GridBagConstraints gbc = new GridBagConstraints();
        gbc.insets = new Insets(4, 4, 4, 4);
        gbc.fill = GridBagConstraints.HORIZONTAL;
        gbc.weightx = 1.0;
        gbc.gridx = 0;

        lblTituloFormAnimal = new JLabel("Registrar Nuevo Animal (Alta)");
        lblTituloFormAnimal.setFont(new Font("Segoe UI", Font.BOLD, 14));
        lblTituloFormAnimal.setForeground(COLOR_TEXTO_OSCURO);
        gbc.gridy = 0;
        gbc.insets = new Insets(2, 4, 10, 4);
        form.add(lblTituloFormAnimal, gbc);

        gbc.insets = new Insets(4, 4, 4, 4);
        gbc.gridy = 1;
        form.add(new JLabel("Caravana (Números y Letras) *:"), gbc);
        txtCaravanaForm = new JTextField();
        gbc.gridy = 2;
        form.add(txtCaravanaForm, gbc);

        gbc.gridy = 3;
        form.add(new JLabel("Especie *:"), gbc);
        cmbEspecieForm = new JComboBox<>(new String[]{
            "Bovino",
            "Caprino",
            "Equino"
        });
        gbc.gridy = 4;
        form.add(cmbEspecieForm, gbc);

        gbc.gridy = 5;
        form.add(new JLabel("Sexo *:"), gbc);
        cmbSexoForm = new JComboBox<>(new String[]{"H", "M"});
        gbc.gridy = 6;
        form.add(cmbSexoForm, gbc);

        gbc.gridy = 7;
        form.add(new JLabel("Fecha de Nacimiento (AAAA-MM-DD) *:"), gbc);
        txtFechaNacForm = new JTextField(LocalDate.now().toString());
        gbc.gridy = 8;
        form.add(txtFechaNacForm, gbc);

        gbc.gridy = 9;
        lblPesoForm = new JLabel("Peso en kg:");
        form.add(lblPesoForm, gbc);
        txtPesoForm = new JTextField();
        gbc.gridy = 10;
        form.add(txtPesoForm, gbc);

        cmbEspecieForm.addActionListener(e -> {
            boolean requierePeso = cmbEspecieForm.getSelectedIndex() != 2;
            lblPesoForm.setVisible(requierePeso);
            txtPesoForm.setVisible(requierePeso);
            if (!requierePeso) {
                txtPesoForm.setText("");
            }
            form.revalidate();
            form.repaint();
        });

        gbc.gridy = 11;
        form.add(new JLabel("Observaciones:"), gbc);
        txtObsAnimalForm = new JTextField();
        gbc.gridy = 12;
        form.add(txtObsAnimalForm, gbc);

        JButton btnGuardar = crearBotonPrimario("Guardar Animal en SQLite + Sync");
        btnGuardar.addActionListener(e -> guardarAnimalDesdeFormulario());
        gbc.gridy = 13;
        gbc.insets = new Insets(12, 4, 4, 4);
        form.add(btnGuardar, gbc);

        JButton btnLimpiar = crearBotonSecundario("Cancelar / Modo Nuevo");
        btnLimpiar.addActionListener(e -> limpiarFormularioAnimal());
        gbc.gridy = 14;
        gbc.insets = new Insets(4, 4, 4, 4);
        form.add(btnLimpiar, gbc);

        return form;
    }

    /**
     * Envía los datos del formulario al controlador para validar y persistir el animal en SQLite y refresca las vistas.
     */
    private void guardarAnimalDesdeFormulario() {
        try {
            String especieId;
            switch (cmbEspecieForm.getSelectedIndex()) {
                case 0:
                    especieId = Animal.ESPECIE_VACA_ID;
                    break;
                case 1:
                    especieId = Animal.ESPECIE_CABRA_ID;
                    break;
                default:
                    especieId = Animal.ESPECIE_CABALLO_ID;
                    break;
            }

            controlador.guardarAnimal(
                    idAnimalEditando,
                    txtCaravanaForm.getText(),
                    especieId,
                    (String) cmbSexoForm.getSelectedItem(),
                    txtFechaNacForm.getText(),
                    txtPesoForm.getText(),
                    txtObsAnimalForm.getText()
            );

            limpiarFormularioAnimal();
            refrescarTodo();
            JOptionPane.showMessageDialog(
                    this,
                    "Animal guardado en SQLite local.\nEl hilo de sincronización lo subirá a Supabase automáticamente.",
                    "Guardado exitoso",
                    JOptionPane.INFORMATION_MESSAGE
            );
        } catch (Exception ex) {
            JOptionPane.showMessageDialog(this, ex.getMessage(), "Validación", JOptionPane.WARNING_MESSAGE);
        }
    }

    /**
     * Carga en el formulario los datos de la fila seleccionada en la tabla para editar peso o atributos antes de vender.
     */
    private void cargarAnimalSeleccionadoEnFormulario() {
        int fila = tablaAnimales.getSelectedRow();
        if (fila < 0 || fila >= listaAnimalesActual.size()) {
            JOptionPane.showMessageDialog(this, "Seleccioná un animal de la tabla primero.");
            return;
        }
        Animal a = listaAnimalesActual.get(fila);
        if (Animal.ESTADO_VENDIDO.equals(a.getEstado())) {
            JOptionPane.showMessageDialog(this, "Un animal VENDIDO ya tiene sus datos congelados en la venta.");
            return;
        }
        idAnimalEditando = a.getId();
        lblTituloFormAnimal.setText("Editando Caravana: " + a.getCaravana());
        txtCaravanaForm.setText(a.getCaravana());
        if (Animal.ESPECIE_VACA_ID.equals(a.getEspecieId())) cmbEspecieForm.setSelectedIndex(0);
        else if (Animal.ESPECIE_CABRA_ID.equals(a.getEspecieId())) cmbEspecieForm.setSelectedIndex(1);
        else cmbEspecieForm.setSelectedIndex(2);
        cmbSexoForm.setSelectedItem(a.getSexo());
        txtFechaNacForm.setText(a.getFechaNacimiento());
        txtPesoForm.setText(a.getPesoKg() != null ? String.valueOf(a.getPesoKg()) : "");
        txtObsAnimalForm.setText(a.getObservaciones() != null ? a.getObservaciones() : "");
    }

    /**
     * Restablece los campos del formulario de animales y vuelve al modo de alta nueva.
     */
    private void limpiarFormularioAnimal() {
        idAnimalEditando = null;
        if (lblTituloFormAnimal != null) {
            lblTituloFormAnimal.setText("Registrar Nuevo Animal (Alta)");
            txtCaravanaForm.setText("");
            cmbEspecieForm.setSelectedIndex(0);
            cmbSexoForm.setSelectedIndex(0);
            txtFechaNacForm.setText(LocalDate.now().toString());
            txtPesoForm.setText("");
            txtObsAnimalForm.setText("");
        }
    }

    /**
     * Solicita un motivo al usuario y registra la baja por muerte de un animal disponible.
     */
    private void darBajaPorMuerteSeleccionado() {
        int fila = tablaAnimales.getSelectedRow();
        if (fila < 0 || fila >= listaAnimalesActual.size()) {
            JOptionPane.showMessageDialog(this, "Seleccioná un animal disponible de la tabla.");
            return;
        }
        Animal a = listaAnimalesActual.get(fila);
        if (!Animal.ESTADO_DISPONIBLE.equals(a.getEstado())) {
            JOptionPane.showMessageDialog(this, "Sólo se puede dar de baja por muerte a un animal DISPONIBLE.");
            return;
        }
        String motivo = JOptionPane.showInputDialog(
                this,
                "Motivo / observación de la baja por muerte para " + a.getCaravana() + ":",
                "Baja por muerte en el Puesto"
        );
        if (motivo == null) return;
        try {
            controlador.registrarMuerte(a.getId(), motivo);
            refrescarTodo();
        } catch (Exception ex) {
            JOptionPane.showMessageDialog(this, ex.getMessage(), "Error", JOptionPane.ERROR_MESSAGE);
        }
    }

    // =================================================================
    // PESTAÑA 2: SANIDAD, CHECKBOXES POR ESPECIE, LOTE, ALERTAS Y RLS
    // =================================================================
    /**
     * Construye la pestaña de Sanidad y Vacunaciones con alertas automáticas (1 mes / 1 semana),
     * buscador por caravana, permisos de autoría y formulario con checkboxes por especie para el Veterinario.
     */
    private JPanel construirPanelVacunaciones() {
        JPanel panel = new JPanel(new BorderLayout(10, 10));
        panel.setBackground(COLOR_FONDO_BASE);
        panel.setBorder(new EmptyBorder(10, 6, 6, 6));

        JPanel barraTop = new JPanel(new BorderLayout(10, 4));
        barraTop.setBackground(COLOR_SUPERFICIE);
        barraTop.setBorder(BorderFactory.createLineBorder(COLOR_BORDE));

        JPanel barra = new JPanel(new FlowLayout(FlowLayout.LEFT, 10, 6));
        barra.setOpaque(false);
        barra.add(new JLabel("Buscar Caravana en Historial Sanitario:"));
        txtBuscarVacCaravana = new JTextField(14);
        barra.add(txtBuscarVacCaravana);

        JButton btnFiltrar = crearBotonPrimario("Buscar");
        btnFiltrar.addActionListener(e -> refrescarTablaVacunas());
        barra.add(btnFiltrar);

        JButton btnTodos = crearBotonSecundario("Ver Todo");
        btnTodos.addActionListener(e -> {
            txtBuscarVacCaravana.setText("");
            refrescarTablaVacunas();
        });
        barra.add(btnTodos);

        JPanel barraAlertas = new JPanel(new FlowLayout(FlowLayout.RIGHT, 10, 6));
        barraAlertas.setOpaque(false);
        lblResumenAlertasVac = new JLabel("Alertas: sin vencimientos próximos");
        lblResumenAlertasVac.setFont(new Font("Segoe UI", Font.BOLD, 12));
        lblResumenAlertasVac.setForeground(COLOR_BRONCE_MATE);
        barraAlertas.add(lblResumenAlertasVac);

        btnVerAlertasVac = crearBotonBarra("Ver Alertas (0)", new Color(242, 232, 214), COLOR_BRONCE_MATE);
        btnVerAlertasVac.addActionListener(e -> mostrarDialogoAlertasVacunacion());
        barraAlertas.add(btnVerAlertasVac);

        barraTop.add(barra, BorderLayout.WEST);
        barraTop.add(barraAlertas, BorderLayout.EAST);
        panel.add(barraTop, BorderLayout.NORTH);

        String[] cols = {
            "Fecha Aplicación", "Caravana", "Especie", "Vacuna Aplicada",
            "Próxima Dosis", "Salud Resultante", "Veterinario", "Observaciones", "Autoría"
        };
        modeloTablaVacunas = new DefaultTableModel(cols, 0) {
            @Override
            public boolean isCellEditable(int r, int c) { return false; }
        };
        tablaVacunas = new JTable(modeloTablaVacunas);
        tablaVacunas.setSelectionMode(ListSelectionModel.SINGLE_SELECTION);
        JScrollPane scrollVac = new JScrollPane(tablaVacunas);
        estilizarTabla(tablaVacunas, scrollVac);

        JPanel panelTablaVac = new JPanel(new BorderLayout(0, 6));
        panelTablaVac.setOpaque(false);
        panelTablaVac.add(scrollVac, BorderLayout.CENTER);

        if (controlador.esVeterinario()) {
            JPanel accionesVac = new JPanel(new FlowLayout(FlowLayout.RIGHT, 10, 2));
            accionesVac.setOpaque(false);

            JButton btnEditarPropia = crearBotonSecundario("Editar mi vacunación seleccionada");
            btnEditarPropia.addActionListener(e -> editarVacunacionSeleccionada());

            JButton btnEliminarPropia = crearBotonBarra(
                    "Eliminar mi vacunación seleccionada (Soft Delete)",
                    new Color(236, 222, 222),
                    COLOR_TERRACOTA_MATE
            );
            btnEliminarPropia.addActionListener(e -> eliminarVacunacionSeleccionada());

            accionesVac.add(btnEditarPropia);
            accionesVac.add(btnEliminarPropia);
            panelTablaVac.add(accionesVac, BorderLayout.SOUTH);

            JPanel formVet = construirFormularioVeterinario();
            JSplitPane split = new JSplitPane(JSplitPane.HORIZONTAL_SPLIT, formVet, panelTablaVac);
            split.setDividerLocation(400);
            split.setBorder(null);
            split.setOpaque(false);
            panel.add(split, BorderLayout.CENTER);
        } else {
            panel.add(panelTablaVac, BorderLayout.CENTER);
        }
        return panel;
    }

    /**
     * Construye el formulario clínico para el Veterinario con múltiples checkboxes por especie,
     * botón para aplicar lote de vacunas a varios animales y cálculo automático de recurrencia.
     */
    private JPanel construirFormularioVeterinario() {
        JPanel form = new JPanel(new GridBagLayout());
        form.setBackground(COLOR_SUPERFICIE);
        form.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(COLOR_BORDE),
                new EmptyBorder(12, 12, 12, 12)
        ));

        GridBagConstraints gbc = new GridBagConstraints();
        gbc.insets = new Insets(3, 4, 3, 4);
        gbc.fill = GridBagConstraints.HORIZONTAL;
        gbc.weightx = 1.0;
        gbc.gridx = 0;

        JLabel t = new JLabel("Registrar Vacunación (Veterinario)");
        t.setFont(new Font("Segoe UI", Font.BOLD, 14));
        t.setForeground(COLOR_TEXTO_OSCURO);
        gbc.gridy = 0;
        form.add(t, gbc);

        gbc.gridy = 1;
        form.add(new JLabel("Animal Disponible (Caravana) *:"), gbc);
        cmbAnimalVacunar = new JComboBox<>();
        cmbAnimalVacunar.addActionListener(e -> actualizarCheckboxesVacunasPorEspecie());
        gbc.gridy = 2;
        form.add(cmbAnimalVacunar, gbc);

        JButton btnLote = crearBotonSecundario("Aplicar lote de vacunas a varios animales");
        btnLote.addActionListener(e -> abrirDialogoLoteVacunas());
        gbc.gridy = 3;
        form.add(btnLote, gbc);

        JPanel fichaBox = new JPanel(new BorderLayout(0, 6));
        fichaBox.setBackground(Color.WHITE);
        fichaBox.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(COLOR_BORDE),
                new EmptyBorder(8, 10, 8, 10)
        ));

        lblFichaVetHeader = new JLabel("Seleccioná un animal...");
        lblFichaVetHeader.setFont(new Font("Segoe UI", Font.BOLD, 11));
        lblFichaVetHeader.setForeground(COLOR_TEXTO_OSCURO);
        fichaBox.add(lblFichaVetHeader, BorderLayout.NORTH);

        panelCheckboxesVacunas = new JPanel(new GridLayout(0, 2, 6, 4));
        panelCheckboxesVacunas.setOpaque(false);
        fichaBox.add(panelCheckboxesVacunas, BorderLayout.CENTER);

        gbc.gridy = 4;
        form.add(fichaBox, gbc);

        gbc.gridy = 5;
        form.add(new JLabel("Otra vacuna adicional (opcional):"), gbc);
        txtNombreVacuna = new JTextField();
        gbc.gridy = 6;
        form.add(txtNombreVacuna, gbc);

        chkVacunaRecurrente = new JCheckBox("Vacuna recurrente (alertas 1 mes y 1 semana antes)", true);
        chkVacunaRecurrente.setOpaque(false);
        chkVacunaRecurrente.setFont(new Font("Segoe UI", Font.BOLD, 11));
        chkVacunaRecurrente.addActionListener(e -> {
            if (txtProximaDosis != null) {
                txtProximaDosis.setEnabled(chkVacunaRecurrente.isSelected());
                if (!chkVacunaRecurrente.isSelected()) txtProximaDosis.setText("");
            }
            actualizarPreviewAlertasDesktop();
        });
        gbc.gridy = 7;
        form.add(chkVacunaRecurrente, gbc);

        JPanel fechasRow = new JPanel(new GridLayout(2, 2, 6, 2));
        fechasRow.setOpaque(false);
        fechasRow.add(new JLabel("Fecha Aplicación *:"));
        fechasRow.add(new JLabel("Próxima Dosis (auto/opcional):"));
        txtFechaAplicacion = new JTextField(LocalDate.now().toString());
        txtProximaDosis    = new JTextField();
        fechasRow.add(txtFechaAplicacion);
        fechasRow.add(txtProximaDosis);
        gbc.gridy = 8;
        form.add(fechasRow, gbc);

        lblPreviewAlertasVac = new JLabel(" ");
        lblPreviewAlertasVac.setFont(new Font("Segoe UI", Font.PLAIN, 11));
        lblPreviewAlertasVac.setForeground(COLOR_TEXTO_MUTED);
        gbc.gridy = 9;
        form.add(lblPreviewAlertasVac, gbc);

        gbc.gridy = 10;
        form.add(new JLabel("Estado de Salud Resultante *:"), gbc);
        cmbSaludResultante = new JComboBox<>(new String[]{"SANO", "EN_OBSERVACION", "ENFERMO"});
        gbc.gridy = 11;
        form.add(cmbSaludResultante, gbc);

        gbc.gridy = 12;
        form.add(new JLabel("Observaciones clínicas:"), gbc);
        txtObsVacuna = new JTextField();
        gbc.gridy = 13;
        form.add(txtObsVacuna, gbc);

        JButton btnGuardar = crearBotonPrimario("Guardar Vacunas Aplicadas y Salud");
        btnGuardar.addActionListener(e -> guardarVacunacionIndividualDesdeFormulario());
        gbc.gridy = 14;
        gbc.insets = new Insets(8, 4, 2, 4);
        form.add(btnGuardar, gbc);

        return form;
    }

    private void actualizarCheckboxesVacunasPorEspecie() {
        if (panelCheckboxesVacunas == null || cmbAnimalVacunar == null) return;
        panelCheckboxesVacunas.removeAll();
        checksVacunasEspecie.clear();

        ComboAnimalItem sel = (ComboAnimalItem) cmbAnimalVacunar.getSelectedItem();
        if (sel == null) {
            lblFichaVetHeader.setText("Sin animales disponibles para vacunar.");
            panelCheckboxesVacunas.revalidate();
            panelCheckboxesVacunas.repaint();
            return;
        }

        String fechaArg = formatearFechaArg(txtFechaAplicacion != null ? txtFechaAplicacion.getText() : LocalDate.now().toString());
        String vetNom = controlador.getUsuarioActual() != null ? controlador.getUsuarioActual().getNombre() : "Veterinario";
        String espVisual = sel.animal.getEspecieNombre().toLowerCase(Locale.ROOT);
        lblFichaVetHeader.setText(
                espVisual + ": (" + sel.animal.getCaravana() + ")  fecha:" + fechaArg + "  vet:(" + vetNom + ")"
        );

        List<ItemCatalogoVacuna> cat = Vacunacion.obtenerCatalogoPorEspecie(sel.animal.getEspecieNombre());
        for (ItemCatalogoVacuna item : cat) {
            JCheckBox chk = new JCheckBox(item.nombre + " (" + item.mesesRecurrencia + "m)");
            chk.setActionCommand(item.nombre);
            chk.setOpaque(false);
            chk.setFont(new Font("Segoe UI", Font.PLAIN, 12));
            chk.addActionListener(ev -> actualizarPreviewAlertasDesktop());
            checksVacunasEspecie.add(chk);
            panelCheckboxesVacunas.add(chk);
        }

        panelCheckboxesVacunas.revalidate();
        panelCheckboxesVacunas.repaint();
        actualizarPreviewAlertasDesktop();
    }

    private void actualizarPreviewAlertasDesktop() {
        if (lblPreviewAlertasVac == null) return;
        if (!chkVacunaRecurrente.isSelected()) {
            lblPreviewAlertasVac.setText("Dosis única: sin alertas programadas.");
            return;
        }
        ComboAnimalItem sel = (ComboAnimalItem) cmbAnimalVacunar.getSelectedItem();
        if (sel == null) {
            lblPreviewAlertasVac.setText(" ");
            return;
        }
        String fechaBase = txtFechaAplicacion.getText().trim();
        String proxManual = txtProximaDosis.getText().trim();
        try {
            if (!proxManual.isEmpty()) {
                String[] al = Vacunacion.calcularFechasAlerta(proxManual);
                lblPreviewAlertasVac.setText("Próx: " + formatearFechaArg(proxManual)
                        + " · Alertas: " + formatearFechaArg(al[0]) + " y " + formatearFechaArg(al[1]));
                return;
            }
            for (JCheckBox chk : checksVacunasEspecie) {
                if (chk.isSelected()) {
                    String prox = Vacunacion.calcularProximaFecha(fechaBase, chk.getActionCommand(), sel.animal.getEspecieNombre());
                    String[] al = Vacunacion.calcularFechasAlerta(prox);
                    lblPreviewAlertasVac.setText(chk.getActionCommand() + " -> Próx: " + formatearFechaArg(prox)
                            + " (Alertas " + formatearFechaArg(al[0]) + " / " + formatearFechaArg(al[1]) + ")");
                    return;
                }
            }
            lblPreviewAlertasVac.setText("Marcá una vacuna para calcular próxima fecha y alertas.");
        } catch (Exception ignored) {
            lblPreviewAlertasVac.setText("Fecha inválida (use AAAA-MM-DD).");
        }
    }

    private void guardarVacunacionIndividualDesdeFormulario() {
        ComboAnimalItem sel = (ComboAnimalItem) cmbAnimalVacunar.getSelectedItem();
        if (sel == null) {
            JOptionPane.showMessageDialog(this, "No hay un animal seleccionado.");
            return;
        }
        List<String> vacunas = new ArrayList<>();
        for (JCheckBox chk : checksVacunasEspecie) {
            if (chk.isSelected()) {
                vacunas.add(chk.getActionCommand());
            }
        }
        String extra = txtNombreVacuna.getText().trim();
        if (!extra.isEmpty()) {
            vacunas.add(extra);
        }
        try {
            int n = controlador.registrarVacunacionesEnLote(
                    List.of(sel.animal),
                    vacunas,
                    chkVacunaRecurrente.isSelected(),
                    txtFechaAplicacion.getText(),
                    txtProximaDosis.getText(),
                    (String) cmbSaludResultante.getSelectedItem(),
                    txtObsVacuna.getText()
            );
            txtNombreVacuna.setText("");
            txtProximaDosis.setText("");
            txtObsVacuna.setText("");
            refrescarTodo();
            JOptionPane.showMessageDialog(this, "Se registraron " + n + " vacuna(s) en SQLite.");
        } catch (Exception ex) {
            JOptionPane.showMessageDialog(this, ex.getMessage(), "Validación", JOptionPane.WARNING_MESSAGE);
        }
    }

    /**
     * Diálogo modal para aplicar un lote de vacunas a múltiples animales de la misma especie en un paso.
     */
    private void abrirDialogoLoteVacunas() {
        List<Animal> disponibles = controlador.getDao().buscarAnimales("", "", "DISPONIBLE", "TODOS");
        if (disponibles.isEmpty()) {
            JOptionPane.showMessageDialog(this, "No hay animales disponibles para vacunar.");
            return;
        }

        JDialog dlg = new JDialog(this, "Aplicar Lote de Vacunas a Varios Animales", true);
        dlg.setSize(640, 520);
        dlg.setLocationRelativeTo(this);
        dlg.setLayout(new BorderLayout(10, 10));

        JPanel top = new JPanel(new FlowLayout(FlowLayout.LEFT, 10, 6));
        top.add(new JLabel("Especie del lote:"));
        JComboBox<String> cmbEsp = new JComboBox<>(new String[]{"Bovino", "Caprino", "Equino"});
        top.add(cmbEsp);
        JButton btnTodos = crearBotonSecundario("Marcar todos");
        JButton btnFaltan = crearBotonSecundario("Solo faltantes");
        top.add(btnTodos);
        top.add(btnFaltan);
        dlg.add(top, BorderLayout.NORTH);

        JPanel panelAnim = new JPanel();
        panelAnim.setLayout(new BoxLayout(panelAnim, BoxLayout.Y_AXIS));
        JPanel panelVacs = new JPanel(new GridLayout(0, 2, 6, 4));
        panelVacs.setBorder(BorderFactory.createTitledBorder("Vacunas a aplicar al lote"));

        List<JCheckBox> chksAnimales = new ArrayList<>();
        List<Animal> animalesFiltrados = new ArrayList<>();
        List<JCheckBox> chksVacs = new ArrayList<>();

        Runnable recargarPorEspecie = () -> {
            String espSel = (String) cmbEsp.getSelectedItem();
            panelAnim.removeAll();
            chksAnimales.clear();
            animalesFiltrados.clear();
            for (Animal a : disponibles) {
                if (espSel != null && espSel.equalsIgnoreCase(a.getEspecieNombre())) {
                    JCheckBox c = new JCheckBox(
                            a.getCaravana() + " (" + (a.isTieneVacunaVigente() ? "Al día" : "FALTA VACUNAR") + ")"
                    );
                    c.putClientProperty("vacunado", a.isTieneVacunaVigente());
                    chksAnimales.add(c);
                    animalesFiltrados.add(a);
                    panelAnim.add(c);
                }
            }
            panelVacs.removeAll();
            chksVacs.clear();
            for (ItemCatalogoVacuna iv : Vacunacion.obtenerCatalogoPorEspecie(espSel)) {
                JCheckBox cv = new JCheckBox(iv.nombre + " (" + iv.mesesRecurrencia + "m)");
                cv.setActionCommand(iv.nombre);
                chksVacs.add(cv);
                panelVacs.add(cv);
            }
            panelAnim.revalidate();
            panelAnim.repaint();
            panelVacs.revalidate();
            panelVacs.repaint();
        };

        cmbEsp.addActionListener(e -> recargarPorEspecie.run());
        btnTodos.addActionListener(e -> chksAnimales.forEach(c -> c.setSelected(true)));
        btnFaltan.addActionListener(e -> chksAnimales.forEach(c ->
                c.setSelected(!Boolean.TRUE.equals(c.getClientProperty("vacunado")))
        ));
        recargarPorEspecie.run();

        JPanel centro = new JPanel(new GridLayout(2, 1, 8, 8));
        centro.setBorder(new EmptyBorder(6, 12, 6, 12));
        JScrollPane scAnim = new JScrollPane(panelAnim);
        scAnim.setBorder(BorderFactory.createTitledBorder("Seleccionar animales"));
        centro.add(scAnim);
        centro.add(panelVacs);
        dlg.add(centro, BorderLayout.CENTER);

        JPanel sur = new JPanel(new FlowLayout(FlowLayout.RIGHT, 10, 8));
        JCheckBox chkRec = new JCheckBox("Vacuna recurrente", true);
        JComboBox<String> cmbSal = new JComboBox<>(new String[]{"SANO", "EN_OBSERVACION", "ENFERMO"});
        JTextField txtFechaLote = new JTextField(LocalDate.now().toString(), 9);
        JButton btnAplicar = crearBotonPrimario("Aplicar Lote de Vacunas");
        btnAplicar.addActionListener(e -> {
            List<Animal> selecAn = new ArrayList<>();
            for (int i = 0; i < chksAnimales.size(); i++) {
                if (chksAnimales.get(i).isSelected()) {
                    selecAn.add(animalesFiltrados.get(i));
                }
            }
            List<String> selecVac = new ArrayList<>();
            for (JCheckBox cv : chksVacs) {
                if (cv.isSelected()) selecVac.add(cv.getActionCommand());
            }
            try {
                int tot = controlador.registrarVacunacionesEnLote(
                        selecAn, selecVac, chkRec.isSelected(), txtFechaLote.getText(), "",
                        (String) cmbSal.getSelectedItem(), "Aplicación en lote"
                );
                dlg.dispose();
                refrescarTodo();
                JOptionPane.showMessageDialog(this, "Se registraron " + tot + " dosis en lote correctamente.");
            } catch (Exception ex) {
                JOptionPane.showMessageDialog(dlg, ex.getMessage(), "Validación", JOptionPane.WARNING_MESSAGE);
            }
        });
        sur.add(new JLabel("Fecha:"));
        sur.add(txtFechaLote);
        sur.add(chkRec);
        sur.add(cmbSal);
        sur.add(btnAplicar);
        dlg.add(sur, BorderLayout.SOUTH);

        dlg.setVisible(true);
    }

    private void editarVacunacionSeleccionada() {
        int fila = tablaVacunas.getSelectedRow();
        if (fila < 0 || fila >= listaVacunasActual.size()) {
            JOptionPane.showMessageDialog(this, "Seleccioná primero una vacunación de la tabla.");
            return;
        }
        Vacunacion v = listaVacunasActual.get(fila);
        String myId = controlador.getUsuarioActual() != null ? controlador.getUsuarioActual().getId() : "";
        if (!myId.equals(v.getVeterinarioId())) {
            JOptionPane.showMessageDialog(
                    this,
                    "Seguridad RLS: Sólo podés editar registros médicos que vos mismo creaste.",
                    "Acceso denegado",
                    JOptionPane.WARNING_MESSAGE
            );
            return;
        }

        JTextField tVac = new JTextField(v.getVacuna(), 18);
        JTextField tFec = new JTextField(v.getFechaAplicacion(), 10);
        JTextField tPrx = new JTextField(v.getProximaDosis() != null ? v.getProximaDosis() : "", 10);
        JCheckBox cRec  = new JCheckBox("Vacuna recurrente", v.isEsRecurrente());
        JComboBox<String> cSal = new JComboBox<>(new String[]{"SANO", "EN_OBSERVACION", "ENFERMO"});
        cSal.setSelectedItem(v.getEstadoSaludResultante());
        JTextField tObs = new JTextField(v.getObservaciones() != null ? v.getObservaciones() : "", 18);

        JPanel p = new JPanel(new GridLayout(0, 2, 6, 6));
        p.add(new JLabel("Vacuna *:"));       p.add(tVac);
        p.add(new JLabel("Fecha Aplic. *:")); p.add(tFec);
        p.add(new JLabel("Próxima Dosis:"));  p.add(tPrx);
        p.add(new JLabel("Recurrencia:"));    p.add(cRec);
        p.add(new JLabel("Salud:"));          p.add(cSal);
        p.add(new JLabel("Observaciones:"));  p.add(tObs);

        int opt = JOptionPane.showConfirmDialog(
                this, p, "Editar Vacunación (" + v.getAnimalCaravana() + ")", JOptionPane.OK_CANCEL_OPTION
        );
        if (opt != JOptionPane.OK_OPTION) return;
        try {
            String proxFinal = tPrx.getText().trim();
            if (cRec.isSelected() && proxFinal.isEmpty()) {
                proxFinal = Vacunacion.calcularProximaFecha(tFec.getText().trim(), tVac.getText().trim(), v.getEspecieNombre());
            }
            controlador.actualizarVacunacionPropia(
                    v.getId(), tVac.getText(), tFec.getText(), proxFinal,
                    cRec.isSelected(), (String) cSal.getSelectedItem(), tObs.getText()
            );
            refrescarTodo();
            JOptionPane.showMessageDialog(this, "Vacunación actualizada correctamente.");
        } catch (Exception ex) {
            JOptionPane.showMessageDialog(this, ex.getMessage(), "Error", JOptionPane.WARNING_MESSAGE);
        }
    }

    private void eliminarVacunacionSeleccionada() {
        int fila = tablaVacunas.getSelectedRow();
        if (fila < 0 || fila >= listaVacunasActual.size()) {
            JOptionPane.showMessageDialog(this, "Seleccioná primero una vacunación de la tabla.");
            return;
        }
        Vacunacion v = listaVacunasActual.get(fila);
        String myId = controlador.getUsuarioActual() != null ? controlador.getUsuarioActual().getId() : "";
        if (!myId.equals(v.getVeterinarioId())) {
            JOptionPane.showMessageDialog(
                    this,
                    "Seguridad RLS: Sólo podés eliminar registros médicos que vos mismo creaste.",
                    "Acceso denegado",
                    JOptionPane.WARNING_MESSAGE
            );
            return;
        }
        int conf = JOptionPane.showConfirmDialog(
                this,
                "¿Eliminar lógicamente la vacunación '" + v.getVacuna() + "' de " + v.getAnimalCaravana() + "?",
                "Confirmar Soft Delete",
                JOptionPane.YES_NO_OPTION
        );
        if (conf != JOptionPane.YES_OPTION) return;
        try {
            controlador.eliminarVacunacionPropia(v.getId());
            refrescarTodo();
        } catch (Exception ex) {
            JOptionPane.showMessageDialog(this, ex.getMessage(), "Error", JOptionPane.ERROR_MESSAGE);
        }
    }

    private void mostrarDialogoAlertasVacunacion() {
        String[] cols = {"Urgencia", "Caravana", "Especie", "Vacuna", "Aplicada", "Fecha Límite", "Días"};
        DefaultTableModel m = new DefaultTableModel(cols, 0) {
            @Override
            public boolean isCellEditable(int r, int c) { return false; }
        };
        for (Map<String, Object> al : listaAlertasVacActual) {
            int dias = (Integer) al.get("dias_restantes");
            String niv = (String) al.get("nivel_alerta");
            String etq;
            switch (niv) {
                case "VENCIDA":
                    etq = "VENCIDA (" + Math.abs(dias) + "d)";
                    break;
                case "ALERTA_1_SEMANA":
                    etq = "ALERTA 1 SEMANA (" + dias + "d)";
                    break;
                default:
                    etq = "ALERTA 1 MES (" + dias + "d)";
                    break;
            }
            m.addRow(new Object[]{
                etq,
                al.get("caravana"),
                al.get("especie_nombre"),
                al.get("vacuna"),
                formatearFechaArg((String) al.get("fecha_aplicacion")),
                formatearFechaArg((String) al.get("proxima_dosis")),
                dias
            });
        }
        JTable t = new JTable(m);
        JScrollPane sc = new JScrollPane(t);
        estilizarTabla(t, sc);
        sc.setPreferredSize(new Dimension(760, 320));
        JOptionPane.showMessageDialog(
                this, sc, "Alertas Automáticas de Vacunas Recurrentes (1 mes / 1 semana antes)",
                JOptionPane.INFORMATION_MESSAGE
        );
    }

    // =================================================================
    // PESTAÑA 3: VENTAS, TOGGLE HABILITADOS Y ÚLTIMA VENTA COLAPSABLE
    // =================================================================
    private JPanel construirPanelVentas() {
        JPanel panel = new JPanel(new BorderLayout(0, 10));
        panel.setBackground(COLOR_FONDO_BASE);
        panel.setBorder(new EmptyBorder(10, 6, 6, 6));

        JPanel panelAltaVenta = new JPanel(new BorderLayout(0, 8));
        panelAltaVenta.setBackground(COLOR_SUPERFICIE);
        panelAltaVenta.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(COLOR_BORDE),
                new EmptyBorder(10, 12, 10, 12)
        ));

        JPanel norteVenta = new JPanel(new GridLayout(2, 1, 0, 4));
        norteVenta.setOpaque(false);

        JPanel formCabecera = new JPanel(new FlowLayout(FlowLayout.LEFT, 8, 2));
        formCabecera.setOpaque(false);
        formCabecera.add(new JLabel("Fecha Venta *:"));
        txtFechaVenta = new JTextField(LocalDate.now().toString(), 9);
        formCabecera.add(txtFechaVenta);

        formCabecera.add(new JLabel("Comprador *:"));
        txtComprador = new JTextField(15);
        formCabecera.add(txtComprador);

        formCabecera.add(new JLabel("DNI/CUIT:"));
        txtCompradorDoc = new JTextField(10);
        formCabecera.add(txtCompradorDoc);

        formCabecera.add(new JLabel("Obs:"));
        txtObsVenta = new JTextField(12);
        formCabecera.add(txtObsVenta);

        JPanel barraFiltrosVenta = new JPanel(new FlowLayout(FlowLayout.LEFT, 10, 2));
        barraFiltrosVenta.setOpaque(false);
        chkSoloHabilitadosVenta = new JCheckBox("Solo habilitados para vender (vacunación al día)");
        chkSoloHabilitadosVenta.setOpaque(false);
        chkSoloHabilitadosVenta.setFont(new Font("Segoe UI", Font.BOLD, 12));
        chkSoloHabilitadosVenta.addActionListener(e -> refrescarTablaLoteDisponibles());
        barraFiltrosVenta.add(chkSoloHabilitadosVenta);

        barraFiltrosVenta.add(new JLabel("Filtrar Caravana:"));
        txtFiltroCaravanaVenta = new JTextField(12);
        txtFiltroCaravanaVenta.addActionListener(e -> refrescarTablaLoteDisponibles());
        barraFiltrosVenta.add(txtFiltroCaravanaVenta);

        JButton btnFiltrarLote = crearBotonSecundario("Filtrar");
        btnFiltrarLote.addActionListener(e -> refrescarTablaLoteDisponibles());
        barraFiltrosVenta.add(btnFiltrarLote);

        norteVenta.add(formCabecera);
        norteVenta.add(barraFiltrosVenta);
        panelAltaVenta.add(norteVenta, BorderLayout.NORTH);

        String[] colsLote = {
            "Vender (Check)", "Caravana", "Tipo / Categoría", "Sanidad",
            "Peso Venta (kg)", "Precio Individual ARS *", "Equiv. USD"
        };
        modeloTablaLoteDisponible = new DefaultTableModel(colsLote, 0) {
            @Override
            public Class<?> getColumnClass(int columnIndex) {
                return columnIndex == 0 ? Boolean.class : String.class;
            }

            @Override
            public boolean isCellEditable(int row, int col) {
                if (row < 0 || row >= listaDisponiblesParaVenta.size()) return false;
                Animal a = listaDisponiblesParaVenta.get(row);
                boolean esEquino = esEquino(a);
                if (col == 0) return a.isTieneVacunaVigente();
                if (col == 4) return !esEquino;
                if (col == 5) return esEquino;
                return false;
            }
        };
        modeloTablaLoteDisponible.addTableModelListener(e -> {
            if (actualizandoTablaLote) return;
            if (e.getColumn() == 4 || e.getColumn() == 0) {
                int r = e.getFirstRow();
                if (r >= 0 && r < listaDisponiblesParaVenta.size()) {
                    recalcularFilaLote(r);
                }
            }
            recalcularTotalesLoteEnVivo();
        });

        tablaLoteDisponible = new JTable(modeloTablaLoteDisponible);
        JScrollPane scrollLote = new JScrollPane(tablaLoteDisponible);
        estilizarTabla(tablaLoteDisponible, scrollLote);
        scrollLote.setPreferredSize(new Dimension(800, 230));

        JPanel panelPreciosLateral = new JPanel(new BorderLayout(0, 6));
        panelPreciosLateral.setBackground(COLOR_SUPERFICIE);
        panelPreciosLateral.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(COLOR_BORDE),
                new EmptyBorder(8, 10, 8, 10)
        ));

        JPanel cabPrecios = new JPanel(new BorderLayout());
        cabPrecios.setOpaque(false);
        JLabel lblTitPrecios = new JLabel("Precios Base y Dólar API");
        lblTitPrecios.setFont(new Font("Segoe UI", Font.BOLD, 12));
        lblTitPrecios.setForeground(COLOR_TEXTO_OSCURO);
        cabPrecios.add(lblTitPrecios, BorderLayout.WEST);

        JButton btnActPrecios = crearBotonSecundario("Actualizar");
        btnActPrecios.setBorder(new EmptyBorder(3, 8, 3, 8));
        btnActPrecios.addActionListener(e -> {
            controlador.getSyncWorker().forzarSincronizacionAhora();
            refrescarTablaLoteDisponibles();
        });
        cabPrecios.add(btnActPrecios, BorderLayout.EAST);
        panelPreciosLateral.add(cabPrecios, BorderLayout.NORTH);

        String[] colsRef = {"Concepto", "Valor (ARS)", "Equiv. USD"};
        modeloTablaPreciosRef = new DefaultTableModel(colsRef, 0) {
            @Override
            public boolean isCellEditable(int r, int c) { return false; }
        };
        JTable tablaRef = new JTable(modeloTablaPreciosRef);
        JScrollPane scrollRef = new JScrollPane(tablaRef);
        estilizarTabla(tablaRef, scrollRef);
        scrollRef.setPreferredSize(new Dimension(340, 185));
        panelPreciosLateral.add(scrollRef, BorderLayout.CENTER);

        JPanel pieVenta = new JPanel(new BorderLayout());
        pieVenta.setOpaque(false);
        lblTotalLoteResumen = new JLabel("Seleccionados: 0 animal(es) · Total: $0,00 ARS · Equivalente: USD 0,00");
        lblTotalLoteResumen.setFont(new Font("Segoe UI", Font.BOLD, 13));
        lblTotalLoteResumen.setForeground(COLOR_TEXTO_OSCURO);
        pieVenta.add(lblTotalLoteResumen, BorderLayout.WEST);

        JButton btnConfirmarVenta = crearBotonPrimario("Confirmar Venta");
        btnConfirmarVenta.addActionListener(e -> confirmarVentaPorLote());
        pieVenta.add(btnConfirmarVenta, BorderLayout.EAST);

        panelAltaVenta.add(scrollLote, BorderLayout.CENTER);
        panelAltaVenta.add(pieVenta, BorderLayout.SOUTH);

        JSplitPane splitSuperiorVenta = new JSplitPane(JSplitPane.HORIZONTAL_SPLIT, panelAltaVenta, panelPreciosLateral);
        splitSuperiorVenta.setDividerLocation(860);
        splitSuperiorVenta.setBorder(null);
        splitSuperiorVenta.setOpaque(false);

        JPanel panelColapsableUltima = new JPanel(new BorderLayout(0, 6));
        panelColapsableUltima.setBackground(COLOR_SUPERFICIE);
        panelColapsableUltima.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(COLOR_BORDE),
                new EmptyBorder(8, 12, 8, 12)
        ));

        JPanel headerUltima = new JPanel(new BorderLayout(10, 0));
        headerUltima.setOpaque(false);

        JPanel izqUltima = new JPanel(new FlowLayout(FlowLayout.LEFT, 10, 0));
        izqUltima.setOpaque(false);
        btnToggleUltimaVenta = crearBotonSecundario("Mostrar Última Venta");
        lblUltimaVentaResumen = new JLabel("Sin ventas registradas todavía.");
        lblUltimaVentaResumen.setFont(new Font("Segoe UI", Font.BOLD, 12));
        izqUltima.add(btnToggleUltimaVenta);
        izqUltima.add(lblUltimaVentaResumen);
        headerUltima.add(izqUltima, BorderLayout.WEST);

        btnAnularUltimaVenta = crearBotonBarra("Anular Última Venta", new Color(236, 222, 222), COLOR_TERRACOTA_MATE);
        btnAnularUltimaVenta.setVisible(false);
        btnAnularUltimaVenta.addActionListener(e -> anularVentaPorId(idUltimaVenta));
        headerUltima.add(btnAnularUltimaVenta, BorderLayout.EAST);

        panelUltimaVentaContenido = new JPanel(new BorderLayout());
        panelUltimaVentaContenido.setOpaque(false);
        panelUltimaVentaContenido.setVisible(false);

        String[] colsUlt = {"Caravana", "Tipo / Categoría", "Edad Congelada", "Peso Congelado", "Precio ARS", "Equiv. USD"};
        modeloTablaUltimaVenta = new DefaultTableModel(colsUlt, 0) {
            @Override
            public boolean isCellEditable(int r, int c) { return false; }
        };
        JTable tablaUlt = new JTable(modeloTablaUltimaVenta);
        JScrollPane scrollUlt = new JScrollPane(tablaUlt);
        estilizarTabla(tablaUlt, scrollUlt);
        scrollUlt.setPreferredSize(new Dimension(800, 125));
        panelUltimaVentaContenido.add(scrollUlt, BorderLayout.CENTER);

        btnToggleUltimaVenta.addActionListener(e -> {
            boolean mostrar = !panelUltimaVentaContenido.isVisible();
            panelUltimaVentaContenido.setVisible(mostrar);
            btnToggleUltimaVenta.setText(mostrar ? "Ocultar Última Venta" : "Mostrar Última Venta");
            panelColapsableUltima.revalidate();
            panelColapsableUltima.repaint();
        });

        panelColapsableUltima.add(headerUltima, BorderLayout.NORTH);
        panelColapsableUltima.add(panelUltimaVentaContenido, BorderLayout.CENTER);

        panel.add(splitSuperiorVenta, BorderLayout.CENTER);
        panel.add(panelColapsableUltima, BorderLayout.SOUTH);

        return panel;
    }

    // =================================================================
    // PESTAÑA 4: HISTORIAL COMPLETO DE VENTAS (COMPLETADA / ANULADA)
    // =================================================================
    private JPanel construirPanelHistorialCompleto() {
        JPanel panel = new JPanel(new BorderLayout(10, 10));
        panel.setBackground(COLOR_FONDO_BASE);
        panel.setBorder(new EmptyBorder(10, 6, 6, 6));

        JPanel barra = new JPanel(new FlowLayout(FlowLayout.LEFT, 10, 6));
        barra.setBackground(COLOR_SUPERFICIE);
        barra.setBorder(BorderFactory.createLineBorder(COLOR_BORDE));
        barra.add(new JLabel("Buscar Caravana o Comprador:"));
        txtBuscarHistCompleto = new JTextField(16);
        barra.add(txtBuscarHistCompleto);

        barra.add(new JLabel("Estado:"));
        cmbFiltroEstadoVenta = new JComboBox<>(new String[]{"TODOS", "COMPLETADA", "ANULADA"});
        barra.add(cmbFiltroEstadoVenta);

        JButton btnFiltrar = crearBotonPrimario("Filtrar");
        btnFiltrar.addActionListener(e -> refrescarHistorialCompletoVentas());
        barra.add(btnFiltrar);

        JButton btnLimpiar = crearBotonSecundario("Ver Todo");
        btnLimpiar.addActionListener(e -> {
            txtBuscarHistCompleto.setText("");
            cmbFiltroEstadoVenta.setSelectedIndex(0);
            refrescarHistorialCompletoVentas();
        });
        barra.add(btnLimpiar);
        panel.add(barra, BorderLayout.NORTH);

        String[] cols = {"Fecha", "Comprador", "Estado", "Cant.", "Animales Incluidos", "Total ARS", "Total USD", "Puestero"};
        modeloTablaHistCompleto = new DefaultTableModel(cols, 0) {
            @Override
            public boolean isCellEditable(int r, int c) { return false; }
        };
        tablaHistCompleto = new JTable(modeloTablaHistCompleto);
        tablaHistCompleto.setSelectionMode(ListSelectionModel.SINGLE_SELECTION);
        JScrollPane scroll = new JScrollPane(tablaHistCompleto);
        estilizarTabla(tablaHistCompleto, scroll);
        panel.add(scroll, BorderLayout.CENTER);

        JPanel pie = new JPanel(new FlowLayout(FlowLayout.RIGHT, 10, 4));
        pie.setOpaque(false);
        JButton btnAnularSel = crearBotonBarra(
                "Anular Venta Seleccionada (Soft Delete)",
                new Color(236, 222, 222),
                COLOR_TERRACOTA_MATE
        );
        btnAnularSel.addActionListener(e -> {
            int fila = tablaHistCompleto.getSelectedRow();
            if (fila < 0 || fila >= listaHistCompleto.size()) {
                JOptionPane.showMessageDialog(this, "Seleccioná una venta del historial primero.");
                return;
            }
            Map<String, Object> vt = listaHistCompleto.get(fila);
            if ("ANULADA".equals(vt.get("estado_venta"))) {
                JOptionPane.showMessageDialog(this, "Esta venta ya se encuentra en estado ANULADA.");
                return;
            }
            anularVentaPorId((String) vt.get("id"));
        });
        pie.add(btnAnularSel);
        panel.add(pie, BorderLayout.SOUTH);

        return panel;
    }

    // =================================================================
    // PESTAÑA 5: CONFIGURACIÓN DE PRECIOS BASE Y COMPARATIVA DE MERCADO
    // =================================================================
    private JPanel construirPanelConfigPrecios() {
        JPanel panel = new JPanel(new BorderLayout(12, 12));
        panel.setBackground(COLOR_FONDO_BASE);
        panel.setBorder(new EmptyBorder(10, 6, 6, 6));

        JPanel form = new JPanel(new GridBagLayout());
        form.setBackground(COLOR_SUPERFICIE);
        form.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(COLOR_BORDE),
                new EmptyBorder(16, 16, 16, 16)
        ));

        GridBagConstraints gbc = new GridBagConstraints();
        gbc.insets = new Insets(6, 4, 6, 4);
        gbc.fill = GridBagConstraints.HORIZONTAL;
        gbc.weightx = 1.0;
        gbc.gridx = 0;

        JLabel tit = new JLabel("Configurar Precios Base (ARS)");
        tit.setFont(new Font("Segoe UI", Font.BOLD, 15));
        gbc.gridy = 0;
        form.add(tit, gbc);

        gbc.gridy = 1;
        form.add(new JLabel("Precio Base Carne Bovino (ARS / Kg) *:"), gbc);
        txtCfgKgBovino = new JTextField(14);
        gbc.gridy = 2;
        form.add(txtCfgKgBovino, gbc);

        gbc.gridy = 3;
        form.add(new JLabel("Precio Base Carne Caprino Adulto (ARS / Kg) *:"), gbc);
        txtCfgKgCaprino = new JTextField(14);
        gbc.gridy = 4;
        form.add(txtCfgKgCaprino, gbc);

        gbc.gridy = 5;
        form.add(new JLabel("Precio Fijo Chivito (< 1 año · por Unidad) *:"), gbc);
        txtCfgFijoChivito = new JTextField(14);
        gbc.gridy = 6;
        form.add(txtCfgFijoChivito, gbc);

        boolean esAdmin = controlador.esAdministrador();
        txtCfgKgBovino.setEditable(esAdmin);
        txtCfgKgCaprino.setEditable(esAdmin);
        txtCfgFijoChivito.setEditable(esAdmin);

        JButton btnGuardarCfg = crearBotonPrimario(
                esAdmin ? "Guardar Precios Base en SQLite + Sync" : "Solo Administrador puede editar"
        );
        btnGuardarCfg.setEnabled(esAdmin);
        btnGuardarCfg.addActionListener(e -> {
            try {
                controlador.guardarPreciosBase(
                        txtCfgKgBovino.getText(),
                        txtCfgKgCaprino.getText(),
                        txtCfgFijoChivito.getText()
                );
                refrescarTodo();
                JOptionPane.showMessageDialog(
                        this,
                        "Precios Base actualizados correctamente para los autocálculos de Ventas."
                );
            } catch (Exception ex) {
                JOptionPane.showMessageDialog(this, ex.getMessage(), "Validación", JOptionPane.WARNING_MESSAGE);
            }
        });
        gbc.gridy = 7;
        gbc.insets = new Insets(14, 4, 4, 4);
        form.add(btnGuardarCfg, gbc);

        String[] colsCmp = {"Categoría / Regla", "Precio Propio (ARS)", "Propio (USD)", "Mercado API (ARS)", "Mercado (USD)"};
        modeloTablaComparativaPrecios = new DefaultTableModel(colsCmp, 0) {
            @Override
            public boolean isCellEditable(int r, int c) { return false; }
        };
        JTable tablaCmp = new JTable(modeloTablaComparativaPrecios);
        JScrollPane scrollCmp = new JScrollPane(tablaCmp);
        estilizarTabla(tablaCmp, scrollCmp);

        JSplitPane split = new JSplitPane(JSplitPane.HORIZONTAL_SPLIT, form, scrollCmp);
        split.setDividerLocation(370);
        split.setBorder(null);
        split.setOpaque(false);
        panel.add(split, BorderLayout.CENTER);
        return panel;
    }

    private static boolean esEquino(Animal a) {
        if (a == null) return false;
        String e = a.getEspecieNombre() != null ? a.getEspecieNombre().toLowerCase(Locale.ROOT) : "";
        return !a.isEspecieRequierePeso() || e.contains("equino") || e.contains("caballo");
    }

    private void recalcularFilaLote(int row) {
        if (row < 0 || row >= listaDisponiblesParaVenta.size()) return;
        Animal a = listaDisponiblesParaVenta.get(row);
        if (esEquino(a)) {
            actualizandoTablaLote = true;
            try {
                double usd = controlador.getCotizacionUsd();
                String precioStr = String.valueOf(modeloTablaLoteDisponible.getValueAt(row, 5)).replace(',', '.').trim();
                double p = Double.parseDouble(precioStr);
                modeloTablaLoteDisponible.setValueAt(
                        (p > 0 && usd > 0) ? String.format(Locale.US, "USD %.2f", p / usd) : "Manual",
                        row, 6
                );
            } catch (Exception ignored) {
                modeloTablaLoteDisponible.setValueAt("Manual", row, 6);
            } finally {
                actualizandoTablaLote = false;
            }
            return;
        }

        String pesoStr = String.valueOf(modeloTablaLoteDisponible.getValueAt(row, 4)).replace(',', '.').trim();
        Double peso = null;
        try {
            if (!pesoStr.isEmpty()) peso = Double.parseDouble(pesoStr);
        } catch (NumberFormatException ignored) {}

        double sug = controlador.calcularPrecioSugeridoArs(a, peso);
        double usd = controlador.getCotizacionUsd();
        actualizandoTablaLote = true;
        try {
            modeloTablaLoteDisponible.setValueAt(sug > 0 ? String.format(Locale.US, "%.2f", sug) : "", row, 5);
            modeloTablaLoteDisponible.setValueAt(
                    (sug > 0 && usd > 0) ? String.format(Locale.US, "USD %.2f", sug / usd) : "USD 0.00",
                    row, 6
            );
        } finally {
            actualizandoTablaLote = false;
        }
    }

    private void recalcularTotalesLoteEnVivo() {
        if (modeloTablaLoteDisponible == null) return;
        int cant = 0;
        double sumaArs = 0.0;
        double dolar = controlador.getCotizacionUsd();

        for (int i = 0; i < modeloTablaLoteDisponible.getRowCount(); i++) {
            Boolean marcado = (Boolean) modeloTablaLoteDisponible.getValueAt(i, 0);
            if (Boolean.TRUE.equals(marcado)) {
                cant++;
                String precioStr = String.valueOf(modeloTablaLoteDisponible.getValueAt(i, 5)).replace(',', '.').trim();
                try {
                    double p = Double.parseDouble(precioStr);
                    if (p > 0) {
                        sumaArs += p;
                        if (i < listaDisponiblesParaVenta.size() && esEquino(listaDisponiblesParaVenta.get(i)) && !actualizandoTablaLote) {
                            actualizandoTablaLote = true;
                            try {
                                modeloTablaLoteDisponible.setValueAt(
                                        dolar > 0 ? String.format(Locale.US, "USD %.2f", p / dolar) : "USD 0.00",
                                        i, 6
                                );
                            } finally {
                                actualizandoTablaLote = false;
                            }
                        }
                    }
                } catch (NumberFormatException ignored) {}
            }
        }
        double sumaUsd = dolar > 0 ? (sumaArs / dolar) : 0.0;
        if (lblTotalLoteResumen != null) {
            lblTotalLoteResumen.setText(String.format(
                    Locale.forLanguageTag("es-AR"),
                    "Seleccionados: %d animal(es)  ·  Total: $%,.2f ARS  ·  Equivalente: USD %,.2f",
                    cant, sumaArs, sumaUsd
            ));
        }
    }

    private void confirmarVentaPorLote() {
        if (tablaLoteDisponible.isEditing()) {
            tablaLoteDisponible.getCellEditor().stopCellEditing();
        }

        if (txtFechaVenta.getText().trim().isEmpty()) {
            JOptionPane.showMessageDialog(this, "Debe completar el campo obligatorio: 'Fecha Venta'.", "Validación", JOptionPane.WARNING_MESSAGE);
            txtFechaVenta.requestFocus();
            return;
        }
        if (txtComprador.getText().trim().isEmpty()) {
            JOptionPane.showMessageDialog(this, "Debe completar el campo obligatorio: 'Comprador'.", "Validación", JOptionPane.WARNING_MESSAGE);
            txtComprador.requestFocus();
            return;
        }

        List<ItemLoteVenta> items = new ArrayList<>();
        for (int i = 0; i < modeloTablaLoteDisponible.getRowCount(); i++) {
            Boolean marcado = (Boolean) modeloTablaLoteDisponible.getValueAt(i, 0);
            if (!Boolean.TRUE.equals(marcado)) continue;

            Animal a = listaDisponiblesParaVenta.get(i);
            if (!a.isTieneVacunaVigente()) {
                JOptionPane.showMessageDialog(
                        this,
                        "Bloqueo por Sanidad: el animal " + a.getCaravana() + " no tiene su vacunación al día.",
                        "Bloqueo Sanitario",
                        JOptionPane.WARNING_MESSAGE
                );
                return;
            }

            boolean equino = esEquino(a);
            Double pesoVenta = null;
            double precioArs;

            if (equino) {
                String precioStr = String.valueOf(modeloTablaLoteDisponible.getValueAt(i, 5)).replace(',', '.').trim();
                if (precioStr.isEmpty()) {
                    JOptionPane.showMessageDialog(
                            this,
                            "Debe ingresar manualmente el campo 'Precio Individual ARS' para el Equino caravana " + a.getCaravana() + ".",
                            "Validación",
                            JOptionPane.WARNING_MESSAGE
                    );
                    return;
                }
                try {
                    precioArs = Double.parseDouble(precioStr);
                } catch (NumberFormatException e) {
                    JOptionPane.showMessageDialog(this, "Precio manual inválido en caravana " + a.getCaravana() + ".");
                    return;
                }
            } else {
                String pesoStr = String.valueOf(modeloTablaLoteDisponible.getValueAt(i, 4)).replace(',', '.').trim();
                if (pesoStr.isEmpty()) {
                    JOptionPane.showMessageDialog(
                            this,
                            "Debe completar el campo 'Peso Venta (kg)' para la caravana " + a.getCaravana() + ".",
                            "Validación",
                            JOptionPane.WARNING_MESSAGE
                    );
                    return;
                }
                try {
                    pesoVenta = Double.parseDouble(pesoStr);
                } catch (NumberFormatException e) {
                    JOptionPane.showMessageDialog(this, "Peso inválido en la caravana " + a.getCaravana() + ".");
                    return;
                }
                precioArs = controlador.calcularPrecioSugeridoArs(a, pesoVenta);
            }

            items.add(new ItemLoteVenta(a, pesoVenta, precioArs));
        }

        if (items.isEmpty()) {
            JOptionPane.showMessageDialog(this, "Debe seleccionar al menos un animal en la columna 'Vender (Check)'.", "Validación", JOptionPane.WARNING_MESSAGE);
            return;
        }

        try {
            controlador.registrarVentaPorLote(
                    txtFechaVenta.getText(),
                    txtComprador.getText(),
                    txtCompradorDoc.getText(),
                    txtObsVenta.getText(),
                    items
            );
            txtComprador.setText("");
            txtCompradorDoc.setText("");
            txtObsVenta.setText("");
            refrescarTodo();
            JOptionPane.showMessageDialog(
                    this,
                    "¡Venta registrada con éxito en SQLite (" + items.size() + " animal/es)!\n"
                  + "Podés verla en 'Mostrar Última Venta' o en la pestaña 'Historial Completo de Ventas'.",
                    "Venta Registrada",
                    JOptionPane.INFORMATION_MESSAGE
            );
        } catch (Exception ex) {
            JOptionPane.showMessageDialog(this, ex.getMessage(), "Validación de Venta", JOptionPane.WARNING_MESSAGE);
        }
    }

    private void anularVentaPorId(String ventaId) {
        if (ventaId == null || ventaId.isBlank()) return;
        int conf = JOptionPane.showConfirmDialog(
                this,
                "¿Seguro que querés ANULAR esta venta? El registro quedará en el historial como ANULADA (Soft Delete) y los animales volverán a DISPONIBLE.",
                "Confirmar Anulación",
                JOptionPane.YES_NO_OPTION
        );
        if (conf != JOptionPane.YES_OPTION) return;
        try {
            int rev = controlador.anularVenta(ventaId);
            refrescarTodo();
            JOptionPane.showMessageDialog(
                    this,
                    "Venta anulada (Soft Delete). " + rev + " animal(es) regresaron al estado DISPONIBLE."
            );
        } catch (Exception ex) {
            JOptionPane.showMessageDialog(this, ex.getMessage(), "Error al anular", JOptionPane.ERROR_MESSAGE);
        }
    }

    // =================================================================
    // REFRESCO DE VISTAS Y EVENTO DEL HILO SYNCWORKER
    // =================================================================

    /**
     * Actualiza las tarjetas superiores de conteo sanitario y recarga todas las tablas
     * de animales, vacunaciones y ventas visibles según el rol del usuario.
     */
    public void refrescarTodo() {
        Map<String, Integer> res = controlador.getDao().obtenerResumenSanitario();
        lblContDisponibles.setText(String.valueOf(res.getOrDefault("disponibles", 0)));
        lblContVacunados.setText(String.valueOf(res.getOrDefault("vacunados", 0)));
        lblContFaltan.setText(String.valueOf(res.getOrDefault("faltan_vacunar", 0)));
        lblContBajas.setText(res.getOrDefault("vendidos", 0) + " / " + res.getOrDefault("muertos", 0));

        refrescarTablaAnimales();
        refrescarTablaVacunas();
        if (controlador.puedeGestionarAnimalesYVentas()) {
            refrescarTablaLoteDisponibles();
            refrescarUltimaVenta();
            refrescarHistorialCompletoVentas();
            refrescarPanelConfigPrecios();
        }
    }

    /**
     * Consulta los animales filtrados en SQLite y repuebla la tabla principal de stock.
     */
    private void refrescarTablaAnimales() {
        String q = txtBuscarCaravana != null ? txtBuscarCaravana.getText() : "";
        String espId = "";
        if (cmbFiltroEspecie != null) {
            switch (cmbFiltroEspecie.getSelectedIndex()) {
                case 1:
                    espId = Animal.ESPECIE_VACA_ID;
                    break;
                case 2:
                    espId = Animal.ESPECIE_CABRA_ID;
                    break;
                case 3:
                    espId = Animal.ESPECIE_CABALLO_ID;
                    break;
                default:
                    espId = "";
                    break;
            }
        }
        String est = cmbFiltroEstado != null ? (String) cmbFiltroEstado.getSelectedItem() : "DISPONIBLE";
        String vac = cmbFiltroVacuna != null ? (String) cmbFiltroVacuna.getSelectedItem() : "TODOS";

        listaAnimalesActual = controlador.getDao().buscarAnimales(q, espId, est, vac);
        modeloTablaAnimales.setRowCount(0);

        for (Animal a : listaAnimalesActual) {
            String tipo = a.getEspecieNombre() + (a.esChivito() ? " [CHIVITO]" : "");
            String pesoTxt = a.getPesoKg() != null
                    ? String.format(Locale.US, "%.2f", a.getPesoKg())
                    : "Por unidad (Equino)";
            String vacTxt = a.isTieneVacunaVigente()
                    ? "VACUNADO (" + (a.getUltimaVacunaNombre() != null ? a.getUltimaVacunaNombre() : "") + ")"
                    : "FALTA VACUNAR";
            String syncTxt = a.isSyncPendiente() ? "Pendiente subir" : "En Supabase";

            modeloTablaAnimales.addRow(new Object[]{
                a.getCaravana(),
                tipo,
                a.getSexo(),
                a.getFechaNacimiento(),
                a.getEdadFormateada(),
                pesoTxt,
                vacTxt,
                a.getEstadoSalud(),
                a.getEstado(),
                syncTxt
            });
        }
    }

    /**
     * Recarga el historial de dosis aplicadas, alertas automáticas y selector del Veterinario.
     */
    private void refrescarTablaVacunas() {
        String q = txtBuscarVacCaravana != null ? txtBuscarVacCaravana.getText() : "";
        listaVacunasActual = controlador.getDao().listarHistorialVacunaciones(q);
        String myId = controlador.getUsuarioActual() != null ? controlador.getUsuarioActual().getId() : "";

        modeloTablaVacunas.setRowCount(0);
        for (Vacunacion v : listaVacunasActual) {
            String autoria = myId.equals(v.getVeterinarioId()) ? "Tuyo (Editable)" : "Otro profesional";
            modeloTablaVacunas.addRow(new Object[]{
                v.getFechaAplicacion(),
                v.getAnimalCaravana(),
                v.getEspecieNombre(),
                v.getVacuna(),
                v.getProximaDosis() != null ? v.getProximaDosis() : "Dosis única",
                v.getEstadoSaludResultante(),
                v.getVeterinarioNombre(),
                v.getObservaciones() != null ? v.getObservaciones() : "",
                autoria
            });
        }

        listaAlertasVacActual = controlador.getDao().listarAlertasVacunacion(q);
        int venc = 0, sem = 0, mes = 0;
        for (Map<String, Object> al : listaAlertasVacActual) {
            String niv = (String) al.get("nivel_alerta");
            if ("VENCIDA".equals(niv)) venc++;
            else if ("ALERTA_1_SEMANA".equals(niv)) sem++;
            else mes++;
        }
        if (btnVerAlertasVac != null) {
            btnVerAlertasVac.setText("Ver Alertas (" + listaAlertasVacActual.size() + ")");
        }
        if (lblResumenAlertasVac != null) {
            lblResumenAlertasVac.setText(
                    listaAlertasVacActual.isEmpty()
                            ? "Alertas: al día"
                            : String.format("Alertas -> Vencidas: %d · 1 semana: %d · 1 mes: %d", venc, sem, mes)
            );
        }

        if (cmbAnimalVacunar != null) {
            String prevId = cmbAnimalVacunar.getSelectedItem() instanceof ComboAnimalItem it
                    ? it.animal.getId()
                    : null;
            cmbAnimalVacunar.removeAllItems();
            List<Animal> disp = controlador.getDao().buscarAnimales("", "", "DISPONIBLE", "TODOS");
            int idxSel = 0;
            for (int i = 0; i < disp.size(); i++) {
                Animal a = disp.get(i);
                cmbAnimalVacunar.addItem(new ComboAnimalItem(a));
                if (prevId != null && prevId.equals(a.getId())) {
                    idxSel = i;
                }
            }
            if (cmbAnimalVacunar.getItemCount() > 0) {
                cmbAnimalVacunar.setSelectedIndex(idxSel);
            }
            actualizarCheckboxesVacunasPorEspecie();
        }
    }

    private void refrescarTablaLoteDisponibles() {
        if (modeloTablaLoteDisponible == null) return;
        double usd      = controlador.getCotizacionUsd();
        double kgVaca   = controlador.getPrecioKgVacaArs();
        double kgCabra  = controlador.getPrecioKgCabraArs();
        double baseChiv = controlador.getPrecioBaseChivitoArs();
        Locale locAr    = Locale.forLanguageTag("es-AR");

        if (modeloTablaPreciosRef != null) {
            modeloTablaPreciosRef.setRowCount(0);
            modeloTablaPreciosRef.addRow(new Object[]{
                "Precio kg carne Bovino",
                String.format(locAr, "$%,.2f / kg", kgVaca),
                usd > 0 ? String.format(locAr, "USD %,.2f", kgVaca / usd) : "-"
            });
            modeloTablaPreciosRef.addRow(new Object[]{
                "Precio kg carne Caprino",
                String.format(locAr, "$%,.2f / kg", kgCabra),
                usd > 0 ? String.format(locAr, "USD %,.2f", kgCabra / usd) : "-"
            });
            modeloTablaPreciosRef.addRow(new Object[]{
                "Chivito (< 1 año · Fijo)",
                String.format(locAr, "$%,.0f", baseChiv),
                usd > 0 ? String.format(locAr, "USD %,.2f", baseChiv / usd) : "-"
            });
            modeloTablaPreciosRef.addRow(new Object[]{
                "Equino (Por unidad)",
                "Manual",
                "Según Dólar"
            });
            modeloTablaPreciosRef.addRow(new Object[]{
                "Cotización Dólar API",
                String.format(locAr, "$%,.2f", usd),
                "USD 1,00"
            });
        }

        String qCar = txtFiltroCaravanaVenta != null ? txtFiltroCaravanaVenta.getText().trim() : "";
        String filtroVac = (chkSoloHabilitadosVenta != null && chkSoloHabilitadosVenta.isSelected()) ? "VACUNADOS" : "TODOS";
        listaDisponiblesParaVenta = controlador.getDao().buscarAnimales(qCar, "", "DISPONIBLE", filtroVac);

        actualizandoTablaLote = true;
        try {
            modeloTablaLoteDisponible.setRowCount(0);
            for (Animal a : listaDisponiblesParaVenta) {
                boolean equino = esEquino(a);
                String cat = a.getEspecieNombre() + " (" + a.getSexo() + ")" + (a.esChivito() ? " [CHIVITO <1a]" : "");
                String sanidadTxt = a.isTieneVacunaVigente() ? "Al día" : "BLOQUEADO POR SANIDAD";
                String pesoStr = equino
                        ? "Por unidad (sin peso)"
                        : (a.getPesoKg() != null ? String.format(Locale.US, "%.2f", a.getPesoKg()) : "");
                double sugeridoArs = equino ? 0.0 : controlador.calcularPrecioSugeridoArs(a, a.getPesoKg());
                String precioStr = (!equino && sugeridoArs > 0) ? String.format(Locale.US, "%.2f", sugeridoArs) : "";
                String eqUsdStr = equino
                        ? "Manual"
                        : ((sugeridoArs > 0 && usd > 0) ? String.format(Locale.US, "USD %.2f", sugeridoArs / usd) : "USD 0.00");

                modeloTablaLoteDisponible.addRow(new Object[]{
                    Boolean.FALSE,
                    a.getCaravana(),
                    cat,
                    sanidadTxt,
                    pesoStr,
                    precioStr,
                    eqUsdStr
                });
            }
        } finally {
            actualizandoTablaLote = false;
        }
        recalcularTotalesLoteEnVivo();
    }

    @SuppressWarnings("unchecked")
    private void refrescarUltimaVenta() {
        if (modeloTablaUltimaVenta == null) return;
        Map<String, Object> ult = controlador.getDao().obtenerUltimaVentaLocal();
        modeloTablaUltimaVenta.setRowCount(0);
        if (ult == null) {
            idUltimaVenta = null;
            lblUltimaVentaResumen.setText("Sin ventas registradas todavía.");
            btnAnularUltimaVenta.setVisible(false);
            return;
        }

        idUltimaVenta = (String) ult.get("id");
        String est = (String) ult.get("estado_venta");
        Locale locAr = Locale.forLanguageTag("es-AR");
        lblUltimaVentaResumen.setText(String.format(
                locAr,
                "Última venta: %s · %s · %d animal(es) · $%,.2f ARS (USD %,.2f) · [%s]",
                ult.get("fecha_formateada"),
                ult.get("comprador"),
                (Integer) ult.get("cant_animales"),
                (Double) ult.get("total_ars"),
                (Double) ult.get("total_usd"),
                est
        ));
        btnAnularUltimaVenta.setVisible("COMPLETADA".equals(est));

        List<Map<String, Object>> items = (List<Map<String, Object>>) ult.get("items");
        if (items != null) {
            for (Map<String, Object> it : items) {
                Double peso = (Double) it.get("peso_kg_venta");
                modeloTablaUltimaVenta.addRow(new Object[]{
                    it.get("caravana"),
                    it.get("especie_y_sexo"),
                    it.get("edad_meses_venta") + " meses",
                    peso != null ? String.format(Locale.US, "%.2f kg", peso) : "Por unidad (Equino)",
                    String.format(locAr, "$%,.2f", (Double) it.get("precio_unitario_ars")),
                    String.format(locAr, "USD %,.2f", (Double) it.get("precio_usd"))
                });
            }
        }
    }

    private void refrescarHistorialCompletoVentas() {
        if (modeloTablaHistCompleto == null) return;
        String q   = txtBuscarHistCompleto != null ? txtBuscarHistCompleto.getText() : "";
        String est = cmbFiltroEstadoVenta != null ? (String) cmbFiltroEstadoVenta.getSelectedItem() : "TODOS";
        listaHistCompleto = controlador.getDao().listarHistorialCompletoVentas(q, est);
        modeloTablaHistCompleto.setRowCount(0);
        Locale locAr = Locale.forLanguageTag("es-AR");

        for (Map<String, Object> vt : listaHistCompleto) {
            modeloTablaHistCompleto.addRow(new Object[]{
                vt.get("fecha_formateada"),
                vt.get("comprador"),
                vt.get("estado_venta"),
                vt.get("cant_animales"),
                vt.get("resumen_animales") != null ? vt.get("resumen_animales") : "",
                String.format(locAr, "$%,.2f", (Double) vt.get("total_ars")),
                String.format(locAr, "USD %,.2f", (Double) vt.get("total_usd")),
                vt.get("puestero_nombre")
            });
        }
    }

    private void refrescarPanelConfigPrecios() {
        if (txtCfgKgBovino == null || modeloTablaComparativaPrecios == null) return;
        double propioVaca  = controlador.getPrecioKgVacaArs();
        double propioCabra = controlador.getPrecioKgCabraArs();
        double propioChiv  = controlador.getPrecioBaseChivitoArs();
        double usd         = controlador.getCotizacionUsd();

        txtCfgKgBovino.setText(String.format(Locale.US, "%.2f", propioVaca));
        txtCfgKgCaprino.setText(String.format(Locale.US, "%.2f", propioCabra));
        txtCfgFijoChivito.setText(String.format(Locale.US, "%.2f", propioChiv));

        double mercVaca  = usd * 2.20;
        double mercCabra = usd * 2.85;
        double mercChiv  = usd * 50.00;
        Locale locAr = Locale.forLanguageTag("es-AR");

        modeloTablaComparativaPrecios.setRowCount(0);
        modeloTablaComparativaPrecios.addRow(new Object[]{
            "Bovino (Peso × Kg)",
            String.format(locAr, "$%,.2f / kg", propioVaca),
            usd > 0 ? String.format(locAr, "USD %,.2f", propioVaca / usd) : "-",
            String.format(locAr, "$%,.2f / kg", mercVaca),
            "USD 2,20"
        });
        modeloTablaComparativaPrecios.addRow(new Object[]{
            "Caprino adulto (Peso × Kg)",
            String.format(locAr, "$%,.2f / kg", propioCabra),
            usd > 0 ? String.format(locAr, "USD %,.2f", propioCabra / usd) : "-",
            String.format(locAr, "$%,.2f / kg", mercCabra),
            "USD 2,85"
        });
        modeloTablaComparativaPrecios.addRow(new Object[]{
            "Chivito (< 1 año · Fijo)",
            String.format(locAr, "$%,.2f", propioChiv),
            usd > 0 ? String.format(locAr, "USD %,.2f", propioChiv / usd) : "-",
            String.format(locAr, "$%,.2f", mercChiv),
            "USD 50,00"
        });
        modeloTablaComparativaPrecios.addRow(new Object[]{
            "Cotización Dólar API",
            String.format(locAr, "$%,.2f", usd),
            "USD 1,00",
            String.format(locAr, "$%,.2f", usd),
            "USD 1,00"
        });
    }

    private static String formatearFechaArg(String iso) {
        if (iso == null || iso.trim().length() < 10) return "";
        String f = iso.trim().substring(0, 10);
        try {
            return LocalDate.parse(f).format(DateTimeFormatter.ofPattern("dd/MM/yyyy"));
        } catch (Exception e) {
            return f;
        }
    }

    /**
     * Callback ejecutado en el EDT cuando SyncWorker finaliza un ciclo: actualiza el badge
     * ONLINE/OFFLINE, el conteo de pendientes y refresca la UI si llegaron cambios nuevos.
     */
    @Override
    public void onEstadoSyncActualizado(boolean online, int pendientes, String detalle, boolean huboCambiosDatos) {
        if (online) {
            lblBadgeSync.setText(" ONLINE ");
            lblBadgeSync.setBackground(COLOR_SALVIA_MATE);
        } else {
            lblBadgeSync.setText(" OFFLINE (MODO PUESTO) ");
            lblBadgeSync.setBackground(COLOR_BRONCE_MATE);
        }
        lblDetalleSync.setText(detalle + " · Pendientes locales: " + pendientes);

        if (huboCambiosDatos) {
            refrescarTodo();
        }
    }

    private static final class ComboAnimalItem {
        final Animal animal;
        ComboAnimalItem(Animal animal) { this.animal = animal; }
        @Override
        public String toString() {
            return animal.getCaravana() + " — " + animal.getEspecieNombre()
                    + (animal.isTieneVacunaVigente() ? " (Vacunado)" : " (FALTA VACUNAR)");
        }
    }
}
