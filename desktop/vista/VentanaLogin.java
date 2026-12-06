package vista;

import controlador.PuestoControlador;
import java.awt.BorderLayout;
import java.awt.Color;
import java.awt.Cursor;
import java.awt.Dimension;
import java.awt.Font;
import java.awt.GridBagConstraints;
import java.awt.GridBagLayout;
import java.awt.Insets;
import javax.swing.BorderFactory;
import javax.swing.JButton;
import javax.swing.JFrame;
import javax.swing.JLabel;
import javax.swing.JOptionPane;
import javax.swing.JPanel;
import javax.swing.JPasswordField;
import javax.swing.JTextField;
import javax.swing.SwingConstants;
import javax.swing.SwingWorker;
import modelo.Usuario;

/**
 * Pantalla de login Swing: intenta autenticar online y si no hay red valida en SQLite.
 */
public final class VentanaLogin extends JFrame {

    private static final Color COLOR_FONDO      = new Color(230, 234, 239);
    private static final Color COLOR_TARJETA    = new Color(244, 246, 248);
    private static final Color COLOR_BORDE      = new Color(205, 212, 220);
    private static final Color COLOR_PIZARRA    = new Color(43, 52, 61);
    private static final Color COLOR_SUBTITULO  = new Color(92, 102, 114);
    private static final Color COLOR_SALVIA     = new Color(58, 99, 81);
    private static final Color COLOR_TEXTO_BTN  = new Color(244, 246, 248);

    private final PuestoControlador controlador;
    private final JTextField txtEmail;
    private final JPasswordField txtPassword;
    private final JTextField txtUrlServidor;
    private final JButton btnIngresar;
    private final JLabel lblEstado;

    /**
     * Construye la ventana de inicio de sesión con campos para correo, contraseña, URL del servidor
     * y barra de estado, asociando los eventos del botón y tecla Enter al login asíncrono.
     */
    public VentanaLogin(PuestoControlador controlador) {
        super("Puesto Lavalle — Acceso al Sistema (Escritorio Offline / Online)");
        this.controlador = controlador;

        setDefaultCloseOperation(JFrame.EXIT_ON_CLOSE);
        setSize(520, 440);
        setLocationRelativeTo(null);
        setResizable(false);

        JPanel root = new JPanel(new BorderLayout(0, 14));
        root.setBorder(BorderFactory.createEmptyBorder(22, 32, 20, 32));
        root.setBackground(COLOR_FONDO);

        // Encabezado sobrio
        JLabel lblTitulo = new JLabel("Sistema de Administración de Puesto", SwingConstants.CENTER);
        lblTitulo.setFont(new Font("Segoe UI", Font.BOLD, 19));
        lblTitulo.setForeground(COLOR_PIZARRA);

        JLabel lblSub = new JLabel("Base Local SQLite (Offline)  ·  Sincronización con Supabase", SwingConstants.CENTER);
        lblSub.setFont(new Font("Segoe UI", Font.PLAIN, 12));
        lblSub.setForeground(COLOR_SUBTITULO);

        JPanel header = new JPanel(new BorderLayout(0, 5));
        header.setOpaque(false);
        header.add(lblTitulo, BorderLayout.NORTH);
        header.add(lblSub, BorderLayout.SOUTH);
        root.add(header, BorderLayout.NORTH);

        // Tarjeta central de formulario (tono marfil/piedra suave, sin blanco brillante)
        JPanel form = new JPanel(new GridBagLayout());
        form.setBackground(COLOR_TARJETA);
        form.setBorder(BorderFactory.createCompoundBorder(
                BorderFactory.createLineBorder(COLOR_BORDE, 1, true),
                BorderFactory.createEmptyBorder(20, 24, 20, 24)
        ));

        GridBagConstraints gbc = new GridBagConstraints();
        gbc.insets = new Insets(5, 4, 5, 4);
        gbc.fill = GridBagConstraints.HORIZONTAL;
        gbc.weightx = 1.0;

        Font fontLabel = new Font("Segoe UI", Font.BOLD, 12);

        gbc.gridx = 0; gbc.gridy = 0;
        JLabel lblCorreo = new JLabel("Correo electrónico:");
        lblCorreo.setFont(fontLabel);
        lblCorreo.setForeground(COLOR_PIZARRA);
        form.add(lblCorreo, gbc);

        txtEmail = new JTextField();
        txtEmail.setPreferredSize(new Dimension(280, 32));
        txtEmail.setFont(new Font("Segoe UI", Font.PLAIN, 13));
        gbc.gridy = 1;
        form.add(txtEmail, gbc);

        gbc.gridy = 2;
        JLabel lblPass = new JLabel("Contraseña privada:");
        lblPass.setFont(fontLabel);
        lblPass.setForeground(COLOR_PIZARRA);
        form.add(lblPass, gbc);

        txtPassword = new JPasswordField();
        txtPassword.setPreferredSize(new Dimension(280, 32));
        txtPassword.setFont(new Font("Segoe UI", Font.PLAIN, 13));
        gbc.gridy = 3;
        form.add(txtPassword, gbc);

        gbc.gridy = 4;
        JLabel lblSrv = new JLabel("Servidor de sincronización (Nube / Local):");
        lblSrv.setFont(new Font("Segoe UI", Font.PLAIN, 11));
        lblSrv.setForeground(COLOR_SUBTITULO);
        form.add(lblSrv, gbc);

        txtUrlServidor = new JTextField(controlador.getSyncWorker().getUrlBase());
        txtUrlServidor.setFont(new Font("Consolas", Font.PLAIN, 11));
        txtUrlServidor.setForeground(COLOR_SUBTITULO);
        txtUrlServidor.setPreferredSize(new Dimension(280, 28));
        gbc.gridy = 5;
        form.add(txtUrlServidor, gbc);

        btnIngresar = new JButton("Ingresar al Sistema");
        btnIngresar.setBackground(COLOR_SALVIA);
        btnIngresar.setForeground(COLOR_TEXTO_BTN);
        btnIngresar.setFocusPainted(false);
        btnIngresar.setFont(new Font("Segoe UI", Font.BOLD, 13));
        btnIngresar.setCursor(Cursor.getPredefinedCursor(Cursor.HAND_CURSOR));
        btnIngresar.setPreferredSize(new Dimension(280, 38));
        gbc.gridy = 6;
        gbc.insets = new Insets(16, 4, 4, 4);
        form.add(btnIngresar, gbc);

        root.add(form, BorderLayout.CENTER);

        lblEstado = new JLabel("Listo. Si se cortó el internet, ingresá con tu cuenta ya sincronizada.", SwingConstants.CENTER);
        lblEstado.setFont(new Font("Segoe UI", Font.PLAIN, 11));
        lblEstado.setForeground(COLOR_SUBTITULO);
        root.add(lblEstado, BorderLayout.SOUTH);

        setContentPane(root);

        btnIngresar.addActionListener(new java.awt.event.ActionListener() {
            @Override
            public void actionPerformed(java.awt.event.ActionEvent e) {
                ejecutarLogin();
            }
        });
        txtPassword.addActionListener(new java.awt.event.ActionListener() {
            @Override
            public void actionPerformed(java.awt.event.ActionEvent e) {
                ejecutarLogin();
            }
        });
    }

    /**
     * Ejecuta la autenticación mediante un SwingWorker en segundo plano para no congelar la interfaz
     * mientras intenta conectar con Render o verifica el hash Bcrypt local en modo offline.
     */
    private void ejecutarLogin() {
        String email = txtEmail.getText().trim();
        String pass  = new String(txtPassword.getPassword());
        String url   = txtUrlServidor.getText().trim();

        controlador.getSyncWorker().setUrlBase(url);
        btnIngresar.setEnabled(false);
        lblEstado.setText("Verificando credenciales y sincronizando con el servidor...");

        new SwingWorker<Usuario, Void>() {
            private Exception error;

            @Override
            protected Usuario doInBackground() {
                try {
                    return controlador.iniciarSesion(email, pass);
                } catch (Exception ex) {
                    this.error = ex;
                    return null;
                }
            }

            @Override
            protected void done() {
                btnIngresar.setEnabled(true);
                try {
                    Usuario u = get();
                    if (u != null) {
                        VentanaPrincipal vp = new VentanaPrincipal(controlador);
                        vp.setVisible(true);
                        dispose();
                    } else if (error != null) {
                        lblEstado.setText("Error de autenticación.");
                        JOptionPane.showMessageDialog(
                                VentanaLogin.this,
                                error.getMessage(),
                                "No se pudo iniciar sesión",
                                JOptionPane.WARNING_MESSAGE
                        );
                    }
                } catch (Exception ex) {
                    JOptionPane.showMessageDialog(
                            VentanaLogin.this,
                            ex.getMessage(),
                            "Error",
                            JOptionPane.ERROR_MESSAGE
                    );
                }
            }
        }.execute();
    }
}
