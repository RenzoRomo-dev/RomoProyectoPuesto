package controlador;

import java.time.Instant;
import java.util.ArrayList;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Map;
import java.util.Set;
import java.util.UUID;
import modelo.Animal;
import modelo.PuestoDao;
import modelo.PuestoDao.ItemLoteVenta;
import modelo.Usuario;
import modelo.Vacunacion;

/**
 * Controlador principal MVC de la app de escritorio (login híbrido, reglas y sync).
 */
public final class PuestoControlador {

    private final PuestoDao dao;
    private final SyncWorker syncWorker;
    private Usuario usuarioActual;

    /**
     * Inyecta el DAO SQLite y el worker de sincronización para orquestar el flujo MVC.
     */
    public PuestoControlador(PuestoDao dao, SyncWorker syncWorker) {
        this.dao = dao;
        this.syncWorker = syncWorker;
    }

    /**
     * Exponen las dependencias del controlador y la sesión del usuario autenticado actual.
     */
    public PuestoDao getDao()           { return dao; }
    public SyncWorker getSyncWorker()   { return syncWorker; }
    public Usuario getUsuarioActual()   { return usuarioActual; }

    /**
     * Inicia sesión en modo Online (descargando token + base actualizada)
     * o en modo Offline (verificando Bcrypt contra SQLite si no hay red).
     */
    public Usuario iniciarSesion(String email, String password) throws Exception {
        if (!Validador.email(email) || password == null || password.isEmpty()) {
            throw new IllegalArgumentException("Ingresá un correo electrónico válido y tu contraseña.");
        }

        // 1) Intentar primero contra el servidor en la nube (Render -> Supabase)
        try {
            Usuario remoto = syncWorker.intentarLoginRemoto(email, password);
            this.usuarioActual = remoto;
            syncWorker.forzarSincronizacionAhora();
            return remoto;
        } catch (IllegalStateException credError) {
            // El servidor respondió que la clave es incorrecta o la cuenta está PENDIENTE/INACTIVA
            throw credError;
        } catch (Exception redError) {
            // 2) No hay internet en el Puesto -> Login Offline contra SQLite local
            Usuario local = dao.buscarUsuarioPorEmail(email);
            if (local == null) {
                throw new IllegalStateException(
                        "Sin conexión a internet y este usuario aún no está descargado en la PC del Puesto.\n"
                      + "Conectate una vez a internet para sincronizar tu cuenta."
                );
            }
            if (!local.verificarPassword(password)) {
                throw new IllegalStateException("Contraseña incorrecta (verificación offline Bcrypt).");
            }
            if (local.estaPendiente()) {
                throw new IllegalStateException("Tu cuenta figura PENDIENTE de aprobación por el Administrador.");
            }
            if (!local.estaActivo()) {
                throw new IllegalStateException("Tu cuenta figura INACTIVA.");
            }
            this.usuarioActual = local;
            return local;
        }
    }

    /**
     * Cierra la sesión actual limpiando la referencia en memoria del usuario logueado.
     */
    public void cerrarSesion() {
        this.usuarioActual = null;
    }

    /**
     * Evalúa si el usuario logueado tiene permisos de escritura sobre animales y ventas (ADMIN o PUESTERO).
     */
    public boolean puedeGestionarAnimalesYVentas() {
        if (usuarioActual == null) return false;
        String r = usuarioActual.getRol();
        return Usuario.ROL_ADMIN.equals(r) || Usuario.ROL_PUESTERO.equals(r);
    }

    /**
     * Verifica si el usuario actual posee el rol exclusivo VETERINARIO para aplicar vacunas.
     */
    public boolean esVeterinario() {
        return usuarioActual != null && Usuario.ROL_VETERINARIO.equals(usuarioActual.getRol());
    }

    /**
     * Verifica si el usuario actual es Administrador.
     */
    public boolean esAdministrador() {
        return usuarioActual != null && Usuario.ROL_ADMIN.equals(usuarioActual.getRol());
    }

    // Cotizaciones de Mercado (API Dólar + Kg Vaca/Cabra + Base Chivito)

    /**
     * Recupera desde sync_estado las cotizaciones cacheadas (dólar, kg bovino/caprino y piso chivito)
     * con respaldo en configuracion_precios local de SQLite.
     */
    public double getCotizacionUsd() {
        return parseDoubleSeguro(dao.getMeta("cotizacion_usd", "1500.0"), 1500.0);
    }

    public double getPrecioKgVacaArs() {
        Map<String, Double> base = dao.obtenerPreciosBaseLocal();
        String def = String.valueOf(base.getOrDefault("precio_kg_bovino_ars", 3500.0));
        return parseDoubleSeguro(dao.getMeta("precio_kg_vaca_ars", def), base.getOrDefault("precio_kg_bovino_ars", 3500.0));
    }

    public double getPrecioKgCabraArs() {
        Map<String, Double> base = dao.obtenerPreciosBaseLocal();
        String def = String.valueOf(base.getOrDefault("precio_kg_caprino_ars", 4500.0));
        return parseDoubleSeguro(dao.getMeta("precio_kg_cabra_ars", def), base.getOrDefault("precio_kg_caprino_ars", 4500.0));
    }

    public double getPrecioBaseChivitoArs() {
        Map<String, Double> base = dao.obtenerPreciosBaseLocal();
        String def = String.valueOf(base.getOrDefault("precio_fijo_chivito_ars", 70000.0));
        return parseDoubleSeguro(dao.getMeta("precio_base_chivito_ars", def), base.getOrDefault("precio_fijo_chivito_ars", 70000.0));
    }

    /**
     * Calcula el precio sugerido en ARS según las reglas del Puesto:
     *  - Chivito (Caprino menor a 1 año): precio fijo de $70.000 ARS por unidad sin importar peso.
     *  - Cabra adulta: Peso kg × Precio Kg Cabra.
     *  - Vaca: Peso kg × Precio Kg Vaca.
     *  - Caballo: no usa precio por kg (devuelve 0 para que el Puestero lo ingrese).
     */
    public double calcularPrecioSugeridoArs(Animal a, Double pesoOverride) {
        Double peso = pesoOverride != null ? pesoOverride : a.getPesoKg();
        int edadMeses = a.getEdadMeses();

        if (Animal.esChivito(a.getEspecieNombre(), edadMeses)) {
            return Math.round(getPrecioBaseChivitoArs() * 100.0) / 100.0;
        }

        String esp = a.getEspecieNombre().toLowerCase();
        if (esp.contains("vaca") || esp.contains("bovino")) {
            return (peso != null && peso > 0) ? Math.round(peso * getPrecioKgVacaArs() * 100.0) / 100.0 : 0.0;
        }
        if (esp.contains("cabra") || esp.contains("caprino")) {
            return (peso != null && peso > 0) ? Math.round(peso * getPrecioKgCabraArs() * 100.0) / 100.0 : 0.0;
        }
        return 0.0; // Equino
    }

    // Operaciones CRUD de Animales (Puestero / Admin)

    /**
     * Valida permisos, expresiones regulares, unicidad de caravana y peso obligatorio por especie
     * antes de persistir el alta o edición en SQLite y disparar la sincronización.
     */
    public void guardarAnimal(
            String idExistente,
            String caravana,
            String especieId,
            String sexo,
            String fechaNacimiento,
            String pesoTexto,
            String observaciones
    ) throws Exception {
        if (!puedeGestionarAnimalesYVentas()) {
            throw new IllegalAccessException("Sólo el Puestero o el Administrador pueden registrar o editar animales.");
        }
        if (!Validador.caravana(caravana)) {
            throw new IllegalArgumentException("La caravana debe tener entre 2 y 20 letras/números o guiones (ej: V-001, 12VCE2).");
        }
        if (!Validador.fechaIsoNoFutura(fechaNacimiento)) {
            throw new IllegalArgumentException("La fecha de nacimiento debe tener formato AAAA-MM-DD y no ser futura.");
        }

        Animal duplicado = dao.buscarAnimalPorCaravanaExacta(caravana);
        if (duplicado != null && (idExistente == null || !duplicado.getId().equals(idExistente))) {
            throw new IllegalArgumentException("Ya existe otro animal registrado con la caravana " + caravana.toUpperCase() + ".");
        }

        boolean esCaballo = Animal.ESPECIE_CABALLO_ID.equals(especieId);
        String nombreEspecie;
        switch (especieId) {
            case Animal.ESPECIE_VACA_ID:
                nombreEspecie = "Bovino";
                break;
            case Animal.ESPECIE_CABRA_ID:
                nombreEspecie = "Caprino";
                break;
            case Animal.ESPECIE_CABALLO_ID:
                nombreEspecie = "Equino";
                break;
            default:
                throw new IllegalArgumentException("Seleccioná una especie válida.");
        }

        Double pesoKg = null;
        if (pesoTexto == null || pesoTexto.trim().isEmpty()) {
            if (!esCaballo) {
                throw new IllegalArgumentException("El peso en kg es obligatorio para " + nombreEspecie + ".");
            }
        } else {
            try {
                pesoKg = Double.parseDouble(pesoTexto.trim().replace(',', '.'));
                if (pesoKg <= 0 || pesoKg > 2500) {
                    throw new NumberFormatException();
                }
            } catch (NumberFormatException e) {
                throw new IllegalArgumentException("El peso en kg debe ser un número válido entre 0.5 y 2500.");
            }
        }

        String ahora = Instant.now().toString();
        String idFinal = (idExistente != null && !idExistente.isBlank()) ? idExistente : UUID.randomUUID().toString();

        Animal animal = new Animal(
                idFinal,
                caravana.trim().toUpperCase(),
                especieId,
                nombreEspecie,
                !esCaballo,
                usuarioActual.getId(),
                sexo,
                fechaNacimiento.trim(),
                pesoKg,
                Animal.ESTADO_DISPONIBLE,
                duplicado != null ? duplicado.getEstadoSalud() : Animal.SALUD_SIN_CONTROL,
                null,
                observaciones,
                duplicado != null ? duplicado.getCreatedAt() : ahora,
                ahora,
                null,
                true
        );

        dao.guardarAnimalLocal(animal);
        syncWorker.forzarSincronizacionAhora();
    }

    /**
     * Registra la baja por muerte de un animal disponible y programa la subida al servidor.
     */
    public void registrarMuerte(String animalId, String motivo) throws Exception {
        if (!puedeGestionarAnimalesYVentas()) {
            throw new IllegalAccessException("Sin permisos para dar de baja animales.");
        }
        dao.registrarMuerteAnimal(animalId, motivo);
        syncWorker.forzarSincronizacionAhora();
    }

    // Operaciones de Vacunación (Exclusivo Veterinario)

    /**
     * Valida que el autor sea VETERINARIO, comprueba fechas/nombre de vacuna y guarda
     * transaccionalmente la dosis en SQLite antes de notificar al SyncWorker.
     */
    public void registrarVacunacion(
            String animalId,
            String vacuna,
            String fechaAplicacion,
            String proximaDosis,
            String estadoSaludResultante,
            String observaciones
    ) throws Exception {
        if (!esVeterinario()) {
            throw new IllegalAccessException("Sólo un usuario con rol VETERINARIO puede registrar vacunaciones.");
        }
        if (animalId == null || animalId.isBlank()) {
            throw new IllegalArgumentException("Seleccioná un animal disponible.");
        }
        if (!Validador.vacuna(vacuna)) {
            throw new IllegalArgumentException("Ingresá un nombre de vacuna válido (2 a 80 caracteres).");
        }
        if (!Validador.fechaIsoNoFutura(fechaAplicacion)) {
            throw new IllegalArgumentException("La fecha de aplicación debe ser AAAA-MM-DD y no futura.");
        }
        if (proximaDosis != null && !proximaDosis.trim().isEmpty()) {
            if (!Validador.fechaIsoValida(proximaDosis) || proximaDosis.trim().compareTo(fechaAplicacion.trim()) <= 0) {
                throw new IllegalArgumentException("La próxima dosis debe tener formato AAAA-MM-DD y ser posterior a la aplicación.");
            }
        }

        String ahora = Instant.now().toString();
        Vacunacion v = new Vacunacion(
                UUID.randomUUID().toString(),
                animalId,
                usuarioActual.getId(),
                vacuna,
                fechaAplicacion.trim(),
                (proximaDosis != null && !proximaDosis.isBlank()) ? proximaDosis.trim() : null,
                estadoSaludResultante,
                observaciones,
                ahora,
                ahora,
                null,
                true
        );

        dao.registrarVacunacionLocal(v);
        syncWorker.forzarSincronizacionAhora();
    }

    /**
     * Registra una o múltiples vacunas (checkboxes por especie) sobre uno o varios animales en lote,
     * calculando automáticamente la próxima fecha cuando es recurrente.
     */
    public int registrarVacunacionesEnLote(
            List<Animal> animalesObjetivo,
            List<String> vacunas,
            boolean esRecurrente,
            String fechaAplicacion,
            String proximaDosisManual,
            String estadoSaludResultante,
            String observaciones
    ) throws Exception {
        if (!esVeterinario()) {
            throw new IllegalAccessException("Sólo un usuario con rol VETERINARIO puede registrar vacunaciones.");
        }
        if (animalesObjetivo == null || animalesObjetivo.isEmpty()) {
            throw new IllegalArgumentException("Seleccioná al menos un animal disponible.");
        }
        if (vacunas == null || vacunas.isEmpty()) {
            throw new IllegalArgumentException("Marcá al menos una vacuna en los checkboxes o escribí otra vacuna.");
        }
        if (!Validador.fechaIsoNoFutura(fechaAplicacion)) {
            throw new IllegalArgumentException("La fecha de aplicación debe ser AAAA-MM-DD y no futura.");
        }
        String proxManual = (proximaDosisManual != null && !proximaDosisManual.trim().isEmpty())
                ? proximaDosisManual.trim()
                : null;
        if (proxManual != null) {
            if (!Validador.fechaIsoValida(proxManual) || proxManual.compareTo(fechaAplicacion.trim()) <= 0) {
                throw new IllegalArgumentException("La próxima dosis debe tener formato AAAA-MM-DD y ser posterior a la aplicación.");
            }
        }

        Set<String> vacunasUnicas = new LinkedHashSet<>();
        for (String v : vacunas) {
            if (v != null && !v.trim().isEmpty()) {
                String limpio = v.trim();
                if (!Validador.vacuna(limpio)) {
                    throw new IllegalArgumentException("Nombre de vacuna inválido: '" + limpio + "'.");
                }
                vacunasUnicas.add(limpio);
            }
        }
        if (vacunasUnicas.isEmpty()) {
            throw new IllegalArgumentException("Marcá al menos una vacuna válida.");
        }

        String ahora = Instant.now().toString();
        String fechaLimpia = fechaAplicacion.trim();
        List<Vacunacion> registros = new ArrayList<>();

        for (Animal an : animalesObjetivo) {
            if (Animal.ESTADO_MUERTO.equals(an.getEstado())) {
                throw new IllegalArgumentException("No se puede vacunar al animal muerto " + an.getCaravana() + ".");
            }
            for (String vacNombre : vacunasUnicas) {
                String prox;
                boolean rec;
                if (proxManual != null) {
                    prox = proxManual;
                    rec  = true;
                } else if (esRecurrente) {
                    prox = Vacunacion.calcularProximaFecha(fechaLimpia, vacNombre, an.getEspecieNombre());
                    rec  = true;
                } else {
                    prox = null;
                    rec  = false;
                }

                registros.add(new Vacunacion(
                        UUID.randomUUID().toString(),
                        an.getId(),
                        usuarioActual.getId(),
                        vacNombre,
                        fechaLimpia,
                        prox,
                        estadoSaludResultante,
                        observaciones,
                        ahora,
                        ahora,
                        null,
                        true,
                        rec
                ));
            }
        }

        dao.registrarLoteVacunacionesLocal(registros);
        syncWorker.forzarSincronizacionAhora();
        return registros.size();
    }

    /**
     * Edita un registro de vacunación propio del veterinario conectado.
     */
    public void actualizarVacunacionPropia(
            String id,
            String vacuna,
            String fechaAplicacion,
            String proximaDosis,
            boolean esRecurrente,
            String estadoSaludResultante,
            String observaciones
    ) throws Exception {
        if (!esVeterinario()) {
            throw new IllegalAccessException("Sólo un usuario con rol VETERINARIO puede editar vacunaciones.");
        }
        if (!Validador.vacuna(vacuna)) {
            throw new IllegalArgumentException("El nombre de la vacuna debe tener entre 2 y 80 caracteres.");
        }
        if (!Validador.fechaIsoNoFutura(fechaAplicacion)) {
            throw new IllegalArgumentException("La fecha de aplicación debe ser AAAA-MM-DD y no futura.");
        }
        String prox = (proximaDosis != null && !proximaDosis.trim().isEmpty()) ? proximaDosis.trim() : null;
        if (prox != null && (!Validador.fechaIsoValida(prox) || prox.compareTo(fechaAplicacion.trim()) <= 0)) {
            throw new IllegalArgumentException("La próxima dosis debe ser AAAA-MM-DD y posterior a la aplicación.");
        }

        boolean ok = dao.actualizarVacunacionPropiaLocal(
                id, usuarioActual.getId(), vacuna, fechaAplicacion, prox, esRecurrente, estadoSaludResultante, observaciones
        );
        if (!ok) {
            throw new IllegalStateException("No se encontró el registro o pertenece a otro profesional.");
        }
        syncWorker.forzarSincronizacionAhora();
    }

    /**
     * Elimina lógicamente (soft delete) una vacunación propia del veterinario conectado.
     */
    public void eliminarVacunacionPropia(String id) throws Exception {
        if (!esVeterinario()) {
            throw new IllegalAccessException("Sólo un usuario con rol VETERINARIO puede eliminar vacunaciones.");
        }
        boolean ok = dao.eliminarVacunacionPropiaLocal(id, usuarioActual.getId());
        if (!ok) {
            throw new IllegalStateException("No se encontró el registro o pertenece a otro profesional.");
        }
        syncWorker.forzarSincronizacionAhora();
    }

    // Operaciones de Venta por Lote (Puestero / Admin)

    /**
     * Valida permisos, comprador, precios y pesos de cada ítem del lote antes de grabar
     * la venta en una única transacción local y sincronizarla en segundo plano.
     */
    public String registrarVentaPorLote(
            String fechaVentaIso,
            String comprador,
            String compradorDoc,
            String observaciones,
            List<ItemLoteVenta> items
    ) throws Exception {
        if (!puedeGestionarAnimalesYVentas()) {
            throw new IllegalAccessException("Sólo el Puestero o el Administrador pueden registrar ventas.");
        }
        if (!Validador.fechaIsoNoFutura(fechaVentaIso)) {
            throw new IllegalArgumentException("La fecha de venta debe tener formato AAAA-MM-DD y no ser futura.");
        }
        if (!Validador.nombre(comprador)) {
            throw new IllegalArgumentException("El nombre del comprador debe tener entre 3 y 80 caracteres.");
        }
        if (!Validador.documentoComprador(compradorDoc)) {
            throw new IllegalArgumentException("El DNI o CUIT del comprador no tiene un formato válido.");
        }
        if (items == null || items.isEmpty()) {
            throw new IllegalArgumentException("Seleccioná al menos un animal para vender.");
        }

        for (ItemLoteVenta it : items) {
            if (!it.animal.isTieneVacunaVigente()) {
                throw new IllegalArgumentException(
                        "Bloqueo por Sanidad: No se puede procesar la venta del animal "
                      + it.animal.getCaravana() + " porque no tiene su esquema de vacunación al día."
                );
            }
            if (it.precioUnitarioArs <= 0) {
                throw new IllegalArgumentException("El precio de la caravana " + it.animal.getCaravana() + " debe ser mayor a $0.");
            }
            if (it.animal.isEspecieRequierePeso() && it.pesoVentaKg == null) {
                throw new IllegalArgumentException("El animal " + it.animal.getCaravana() + " requiere peso en kg para venderse.");
            }
            if (it.pesoVentaKg != null && (it.pesoVentaKg <= 0 || it.pesoVentaKg > 2500)) {
                throw new IllegalArgumentException("El peso de la caravana " + it.animal.getCaravana() + " debe ser mayor a 0 y hasta 2500 kg.");
            }
        }

        String ventaId = dao.registrarVentaPorLoteLocal(
                usuarioActual.getId(),
                fechaVentaIso.trim(),
                comprador.trim(),
                compradorDoc,
                getCotizacionUsd(),
                observaciones,
                items
        );

        syncWorker.forzarSincronizacionAhora();
        return ventaId;
    }

    /**
     * Anula una venta (Soft Delete) manteniendo el historial y devolviendo los animales a DISPONIBLE.
     */
    public int anularVenta(String ventaId) throws Exception {
        if (!puedeGestionarAnimalesYVentas()) {
            throw new IllegalAccessException("Sólo el Puestero o el Administrador pueden anular ventas.");
        }
        if (ventaId == null || ventaId.isBlank()) {
            throw new IllegalArgumentException("Seleccioná una venta válida para anular.");
        }
        int revertidos = dao.anularVentaLocal(ventaId);
        syncWorker.forzarSincronizacionAhora();
        return revertidos;
    }

    /**
     * Guarda los Precios Base configurados por el Administrador para los autocálculos de ventas.
     */
    public void guardarPreciosBase(String kgBovinoTxt, String kgCaprinoTxt, String fijoChivitoTxt) throws Exception {
        if (!esAdministrador()) {
            throw new IllegalAccessException("Sólo el Administrador puede modificar los Precios Base.");
        }
        double kgBovino    = parseDoublePositivo(kgBovinoTxt, "Precio Base Kg Bovino");
        double kgCaprino   = parseDoublePositivo(kgCaprinoTxt, "Precio Base Kg Caprino");
        double fijoChivito = parseDoublePositivo(fijoChivitoTxt, "Precio Fijo Chivito");

        dao.guardarPreciosBaseLocal(kgBovino, kgCaprino, fijoChivito, usuarioActual.getId());
        syncWorker.forzarSincronizacionAhora();
    }

    private static double parseDoublePositivo(String txt, String campo) {
        if (txt == null || txt.trim().isEmpty()) {
            throw new IllegalArgumentException("Debe completar el campo '" + campo + "'.");
        }
        try {
            double v = Double.parseDouble(txt.trim().replace(',', '.'));
            if (v <= 0) {
                throw new IllegalArgumentException("El campo '" + campo + "' debe ser mayor a $0.");
            }
            return Math.round(v * 100.0) / 100.0;
        } catch (NumberFormatException e) {
            throw new IllegalArgumentException("El campo '" + campo + "' debe ser un número válido.");
        }
    }

    /**
     * Convierte un texto numérico a double devolviendo un valor por defecto si falla el parseo.
     */
    private static double parseDoubleSeguro(String s, double def) {
        try {
            return Double.parseDouble(s);
        } catch (Exception e) {
            return def;
        }
    }
}
