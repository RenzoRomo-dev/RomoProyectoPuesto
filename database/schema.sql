-- =====================================================================
--  PROYECTO PUESTO - Esquema principal (Supabase / PostgreSQL 15+)
--  Archivo : database/schema.sql   (rama main)
--  Versión : 1.0  (Fase 3)
--
--  Contenido:
--    0. Funciones genéricas
--    1. usuarios        4. vacunaciones
--    2. especies        5. ventas
--    3. animales        6. detalle_ventas
--    7. Vistas (JOIN multitabla + consultas anidadas)
--    8. Seguridad (RLS + revocar acceso a la API pública de Supabase)
--
--  Convenciones de TODAS las tablas:
--    id                UUID generado en el cliente (o por defecto aquí).
--    created_at        Alta del registro.
--    updated_at        Hora REAL de la última modificación (la envía el
--                      cliente). Se usa para resolver conflictos de sync
--                      con la regla "gana la última modificación".
--    server_updated_at Hora en que el SERVIDOR recibió el cambio (trigger).
--                      Es el cursor de descarga del sync: no depende del
--                      reloj de la PC del Puesto.
--    deleted_at        Borrado lógico. Nunca se hace DELETE físico, así
--                      los borrados también se sincronizan.
--
--  IMPORTANTE (sincronización): la API hace UPSERT
--  (INSERT ... ON CONFLICT (id) DO UPDATE). En PostgreSQL los triggers
--  BEFORE INSERT se disparan aunque la fila termine yendo por el camino
--  UPDATE. Por eso cada trigger de validación de altas empieza con un
--  "guardia": si el id ya existe, es un reenvío/actualización y no se
--  vuelven a aplicar reglas que sólo tienen sentido en el alta.
-- =====================================================================


-- =====================================================================
-- 0. FUNCIONES GENÉRICAS
-- =====================================================================

-- ---------------------------------------------------------------------
-- fn_touch_server_ts: marca la hora del servidor en cada INSERT/UPDATE.
-- clock_timestamp() devuelve la hora real de cada fila; now() quedaría
-- fija durante toda la transacción.
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_touch_server_ts()
RETURNS TRIGGER AS $$
BEGIN
    NEW.server_updated_at := clock_timestamp();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- ---------------------------------------------------------------------
-- fn_fecha_local: convierte un timestamptz a fecha de Argentina.
-- Supabase trabaja en UTC; sin esto, una venta a las 22:00 en Lavalle
-- quedaría registrada con la fecha del día siguiente.
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_fecha_local(p_ts TIMESTAMPTZ)
RETURNS DATE AS $$
    SELECT (p_ts AT TIME ZONE 'America/Argentina/Mendoza')::date;
$$ LANGUAGE sql STABLE;


-- =====================================================================
-- 1. USUARIOS
-- =====================================================================
-- Crea la tabla principal de usuarios con UUID, credenciales Bcrypt, rol, estado de aprobación y auditoría temporal.
CREATE TABLE IF NOT EXISTS usuarios (
    id                UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    nombre            VARCHAR(80)  NOT NULL,
    email             VARCHAR(120) NOT NULL,
    -- Hash bcrypt (costo 12). El salt aleatorio va DENTRO del hash:
    -- $2y$12$<22 caracteres de salt><31 caracteres de hash>
    password_hash     VARCHAR(255) NOT NULL,
    rol               VARCHAR(12)  NOT NULL
                      CHECK (rol IN ('ADMIN','PUESTERO','VETERINARIO')),
    estado            VARCHAR(10)  NOT NULL DEFAULT 'PENDIENTE'
                      CHECK (estado IN ('PENDIENTE','ACTIVO','INACTIVO')),
    -- Autorrelación: qué Administrador aprobó/verificó a este usuario.
    creado_por        UUID NULL REFERENCES usuarios(id) ON DELETE SET NULL,
    created_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    server_updated_at TIMESTAMPTZ  NOT NULL DEFAULT now(),
    deleted_at        TIMESTAMPTZ  NULL
);

-- Garantiza correo electrónico único (insensible a mayúsculas) entre usuarios no borrados e indexa el cursor de sync.
CREATE UNIQUE INDEX IF NOT EXISTS ux_usuarios_email
    ON usuarios (lower(email)) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS ix_usuarios_sync ON usuarios (server_updated_at);

-- ---------------------------------------------------------------------
-- REGLA DE NEGOCIO: rol dinámico y cola de aprobación.
--  * Si la tabla está vacía, el primer usuario que se registra queda
--    automáticamente como ADMIN y ACTIVO (listo para entrar).
--  * Si ya hay un ADMIN, cualquiera puede enviar su solicitud de
--    registro eligiendo su propia contraseña (privada), pero el trigger
--    fuerza estado = 'PENDIENTE' (y si pidió rol ADMIN se lo baja a
--    PUESTERO). Ningún usuario PENDIENTE o INACTIVO puede iniciar sesión
--    hasta que un ADMIN lo apruebe desde su panel.
--  * Si en cambio creado_por apunta a un ADMIN activo, se respeta el
--    rol y estado indicados.
-- pg_advisory_xact_lock serializa altas simultáneas: si dos personas
-- se registran en el mismo instante con la tabla vacía, la segunda
-- espera a que termine la primera y queda PENDIENTE.
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_usuarios_alta()
RETURNS TRIGGER AS $$
BEGIN
    PERFORM pg_advisory_xact_lock(hashtext('puesto_registro_usuarios'));

    -- Guardia de UPSERT: el usuario ya existe => es una actualización.
    IF EXISTS (SELECT 1 FROM usuarios WHERE id = NEW.id) THEN
        RETURN NEW;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM usuarios WHERE deleted_at IS NULL) THEN
        -- Primer usuario del sistema => Administrador activo automático
        NEW.rol        := 'ADMIN';
        NEW.estado     := 'ACTIVO';
        NEW.creado_por := NULL;
    ELSIF NEW.creado_por IS NOT NULL AND EXISTS (
        SELECT 1 FROM usuarios
         WHERE id = NEW.creado_por
           AND rol = 'ADMIN'
           AND estado = 'ACTIVO'
           AND deleted_at IS NULL
    ) THEN
        -- Alta/aprobación directa firmada por un ADMIN activo
        RETURN NEW;
    ELSE
        -- Solicitud de auto-registro: la contraseña la eligió el propio
        -- usuario, pero queda en espera de aprobación del Administrador
        -- y nunca puede auto-asignarse el rol ADMIN.
        IF NEW.rol = 'ADMIN' THEN
            NEW.rol := 'PUESTERO';
        END IF;
        NEW.estado     := 'PENDIENTE';
        NEW.creado_por := NULL;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Asocia los triggers de alta y marca de tiempo del servidor sobre la tabla usuarios.
DROP TRIGGER IF EXISTS trg_usuarios_alta ON usuarios;
CREATE TRIGGER trg_usuarios_alta
    BEFORE INSERT ON usuarios
    FOR EACH ROW EXECUTE FUNCTION fn_usuarios_alta();

DROP TRIGGER IF EXISTS trg_usuarios_ts ON usuarios;
CREATE TRIGGER trg_usuarios_ts
    BEFORE INSERT OR UPDATE ON usuarios
    FOR EACH ROW EXECUTE FUNCTION fn_touch_server_ts();


-- =====================================================================
-- 2. ESPECIES (catálogo)
-- =====================================================================
-- Crea la tabla catálogo de especies (Bovino, Caprino, Equino) centralizando si requieren peso obligatorio al registrar o vender.
CREATE TABLE IF NOT EXISTS especies (
    id                UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    nombre            VARCHAR(40)  NOT NULL,
    -- Regla centralizada: FALSE para especies que no se venden por kg (caballos).
    requiere_peso     BOOLEAN      NOT NULL DEFAULT TRUE,
    descripcion       VARCHAR(255) NULL,
    created_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    server_updated_at TIMESTAMPTZ  NOT NULL DEFAULT now(),
    deleted_at        TIMESTAMPTZ  NULL
);

-- Impide duplicar nombres de especie activos y registra el trigger de timestamp del servidor.
CREATE UNIQUE INDEX IF NOT EXISTS ux_especies_nombre
    ON especies (lower(nombre)) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS ix_especies_sync ON especies (server_updated_at);

DROP TRIGGER IF EXISTS trg_especies_ts ON especies;
CREATE TRIGGER trg_especies_ts
    BEFORE INSERT OR UPDATE ON especies
    FOR EACH ROW EXECUTE FUNCTION fn_touch_server_ts();

-- Datos iniciales con UUID FIJOS: SQLite (escritorio) y Supabase tienen
-- los mismos IDs desde el primer día, sin necesidad de sincronizarlos.
-- ON CONFLICT DO NOTHING permite volver a ejecutar el script sin errores.
INSERT INTO especies (id, nombre, requiere_peso, descripcion) VALUES
    ('00000000-0000-0000-0000-000000000001', 'Bovino',  TRUE,  'Bovino para venta/consumo'),
    ('00000000-0000-0000-0000-000000000002', 'Caprino', TRUE,  'Caprino para venta/consumo'),
    ('00000000-0000-0000-0000-000000000003', 'Equino',  FALSE, 'Equino, no se vende por kg')
ON CONFLICT (id) DO NOTHING;


-- =====================================================================
-- 2b. CONFIGURACION_PRECIOS (Precios base por Kg y tarifa fija Chivito)
-- =====================================================================
-- Almacena los precios base de carne configurados por el Administrador
-- para los autocálculos del módulo de ventas y comparativa de mercado.
CREATE TABLE IF NOT EXISTS configuracion_precios (
    clave             VARCHAR(50) PRIMARY KEY,
    valor_numerico    NUMERIC(14,2) NOT NULL CHECK (valor_numerico > 0),
    descripcion       VARCHAR(120) NULL,
    actualizado_por   UUID NULL REFERENCES usuarios(id) ON DELETE SET NULL,
    updated_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    server_updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

DROP TRIGGER IF EXISTS trg_config_precios_ts ON configuracion_precios;
CREATE TRIGGER trg_config_precios_ts
    BEFORE INSERT OR UPDATE ON configuracion_precios
    FOR EACH ROW EXECUTE FUNCTION fn_touch_server_ts();

INSERT INTO configuracion_precios (clave, valor_numerico, descripcion) VALUES
    ('precio_kg_bovino_ars',  3500.00,  'Precio base por Kg de carne Bovino (Vaca/Ternero)'),
    ('precio_kg_caprino_ars', 4500.00,  'Precio base por Kg de carne Caprino adulto (>= 1 año)'),
    ('precio_fijo_chivito_ars', 70000.00, 'Precio fijo por unidad de Chivito (Caprino < 1 año)')
ON CONFLICT (clave) DO NOTHING;


-- =====================================================================
-- 3. ANIMALES
-- =====================================================================
-- Crea la tabla principal de animales con claves foráneas a especies y usuarios, restricciones de estado/salud y coherencia de fechas de baja.
CREATE TABLE IF NOT EXISTS animales (
    id                UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    caravana          VARCHAR(20)  NOT NULL,      -- identificación (validada con regex en las apps)
    especie_id        UUID NOT NULL REFERENCES especies(id) ON DELETE RESTRICT,
    usuario_id        UUID NOT NULL REFERENCES usuarios(id) ON DELETE RESTRICT,  -- quién lo registró
    sexo              CHAR(1)      NOT NULL CHECK (sexo IN ('M','H')),
    fecha_nacimiento  DATE         NOT NULL,      -- base para calcular la edad
    peso_kg           NUMERIC(7,2) NULL CHECK (peso_kg IS NULL OR peso_kg > 0),
    estado            VARCHAR(10)  NOT NULL DEFAULT 'DISPONIBLE'
                      CHECK (estado IN ('DISPONIBLE','VENDIDO','MUERTO')),
    estado_salud      VARCHAR(15)  NOT NULL DEFAULT 'SIN_CONTROL'
                      CHECK (estado_salud IN ('SIN_CONTROL','SANO','EN_OBSERVACION','ENFERMO')),
    fecha_baja        DATE         NULL,          -- fecha de muerte o de venta
    observaciones     VARCHAR(255) NULL,
    created_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    server_updated_at TIMESTAMPTZ  NOT NULL DEFAULT now(),
    deleted_at        TIMESTAMPTZ  NULL,
    -- Coherencia: DISPONIBLE <=> sin fecha de baja.
    CONSTRAINT ck_animales_baja CHECK (
        (estado = 'DISPONIBLE' AND fecha_baja IS NULL) OR
        (estado <> 'DISPONIBLE' AND fecha_baja IS NOT NULL)
    ),
    CONSTRAINT ck_animales_fechas CHECK (fecha_baja IS NULL OR fecha_baja >= fecha_nacimiento)
);

-- Índices para garantizar caravana única activa, acelerar filtros por especie/estado y soportar el pull de sincronización.
CREATE UNIQUE INDEX IF NOT EXISTS ux_animales_caravana
    ON animales (upper(caravana)) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS ix_animales_especie_estado ON animales (especie_id, estado);
CREATE INDEX IF NOT EXISTS ix_animales_sync ON animales (server_updated_at);

-- ---------------------------------------------------------------------
-- REGLAS de animales (un CHECK no puede consultar otra tabla, por eso
-- se resuelven con trigger):
--  * Peso obligatorio si la especie lo requiere (vacas, cabras).
--  * La fecha de nacimiento no puede ser futura (se valida sólo cuando
--    cambia, para no rechazar reenvíos de sync de datos ya válidos).
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_animales_validar()
RETURNS TRIGGER AS $$
DECLARE
    v_requiere      BOOLEAN;
    v_validar_fecha BOOLEAN;
BEGIN
    SELECT requiere_peso INTO v_requiere FROM especies WHERE id = NEW.especie_id;

    IF NEW.peso_kg IS NULL AND v_requiere THEN
        RAISE EXCEPTION 'El peso en kg es obligatorio para esta especie (caravana %)', NEW.caravana;
    END IF;

    -- En un INSERT la variable OLD no tiene datos: por eso se separa
    -- el caso con un IF en lugar de evaluarlo todo en una sola expresión.
    IF TG_OP = 'INSERT' THEN
        v_validar_fecha := TRUE;
    ELSE
        v_validar_fecha := NEW.fecha_nacimiento IS DISTINCT FROM OLD.fecha_nacimiento;
    END IF;

    IF v_validar_fecha AND NEW.fecha_nacimiento > fn_fecha_local(now()) THEN
        RAISE EXCEPTION 'La fecha de nacimiento no puede ser futura (caravana %)', NEW.caravana;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- Registra los triggers de validación de peso/fecha y marca temporal del servidor sobre la tabla animales.
DROP TRIGGER IF EXISTS trg_animales_validar ON animales;
CREATE TRIGGER trg_animales_validar
    BEFORE INSERT OR UPDATE ON animales
    FOR EACH ROW EXECUTE FUNCTION fn_animales_validar();

DROP TRIGGER IF EXISTS trg_animales_ts ON animales;
CREATE TRIGGER trg_animales_ts
    BEFORE INSERT OR UPDATE ON animales
    FOR EACH ROW EXECUTE FUNCTION fn_touch_server_ts();


-- =====================================================================
-- 4. VACUNACIONES (controles sanitarios)
-- =====================================================================
-- Crea la tabla de controles sanitarios y vacunaciones vinculando cada dosis a un animal y a un veterinario.
CREATE TABLE IF NOT EXISTS vacunaciones (
    id                       UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    animal_id                UUID NOT NULL REFERENCES animales(id) ON DELETE RESTRICT,
    veterinario_id           UUID NOT NULL REFERENCES usuarios(id) ON DELETE RESTRICT,
    vacuna                   VARCHAR(80)  NOT NULL,      -- ej: "Aftosa", "Brucella melitensis"
    es_recurrente            BOOLEAN NOT NULL DEFAULT TRUE,
    fecha_aplicacion         DATE NOT NULL,
    proxima_dosis            DATE NULL,                  -- NULL = dosis única o calculada por recurrencia
    estado_salud_resultante  VARCHAR(15) NOT NULL
                             CHECK (estado_salud_resultante IN ('SANO','EN_OBSERVACION','ENFERMO')),
    observaciones            VARCHAR(255) NULL,
    created_at               TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at               TIMESTAMPTZ NOT NULL DEFAULT now(),
    server_updated_at        TIMESTAMPTZ NOT NULL DEFAULT now(),
    deleted_at               TIMESTAMPTZ NULL,
    CONSTRAINT ck_vac_proxima CHECK (proxima_dosis IS NULL OR proxima_dosis > fecha_aplicacion)
);

-- Índices para consultar el historial sanitario por animal en orden cronológico y sincronizar cambios recientes.
CREATE INDEX IF NOT EXISTS ix_vacunaciones_animal ON vacunaciones (animal_id, fecha_aplicacion DESC);
CREATE INDEX IF NOT EXISTS ix_vacunaciones_sync ON vacunaciones (server_updated_at);

-- ---------------------------------------------------------------------
-- BEFORE INSERT - REGLAS:
--  * Sólo un usuario con rol VETERINARIO y ACTIVO puede ser autor.
--  * No se vacunan animales muertos.
--  * La fecha de aplicación no puede ser futura.
--  * Si es_recurrente = TRUE y no se envió proxima_dosis, calcula la
--    próxima fecha automáticamente (180 días semestral o 1 año anual).
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_vacunaciones_validar()
RETURNS TRIGGER AS $$
BEGIN
    -- Guardia de UPSERT (reenvío del sync).
    IF EXISTS (SELECT 1 FROM vacunaciones WHERE id = NEW.id) THEN
        RETURN NEW;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM usuarios
                    WHERE id = NEW.veterinario_id
                      AND rol = 'VETERINARIO'
                      AND estado = 'ACTIVO'
                      AND deleted_at IS NULL) THEN
        RAISE EXCEPTION 'Sólo un Veterinario activo puede registrar vacunaciones';
    END IF;

    IF (SELECT estado FROM animales WHERE id = NEW.animal_id) = 'MUERTO' THEN
        RAISE EXCEPTION 'No se puede vacunar un animal muerto';
    END IF;

    IF NEW.fecha_aplicacion > fn_fecha_local(now()) THEN
        RAISE EXCEPTION 'La fecha de aplicación no puede ser futura';
    END IF;

    IF COALESCE(NEW.es_recurrente, TRUE) AND NEW.proxima_dosis IS NULL THEN
        IF lower(NEW.vacuna) LIKE '%aftosa%'
           OR lower(NEW.vacuna) LIKE '%obligatoria%'
           OR lower(NEW.vacuna) LIKE '%influenza%' THEN
            NEW.proxima_dosis := (NEW.fecha_aplicacion + INTERVAL '180 days')::date;
        ELSE
            NEW.proxima_dosis := (NEW.fecha_aplicacion + INTERVAL '1 year')::date;
        END IF;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- ---------------------------------------------------------------------
-- BEFORE UPDATE OR DELETE - SEGURIDAD DE AUTORÍA EN VACUNACIONES:
--  * Impide reasignar veterinario_id a otro profesional.
--  * Si app.current_user_id está definido en la sesión SQL, exige que
--    coincida con OLD.veterinario_id para editar o eliminar registros.
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_vacunaciones_proteger_autor()
RETURNS TRIGGER AS $$
DECLARE
    v_actor TEXT;
BEGIN
    v_actor := COALESCE(NULLIF(current_setting('app.current_user_id', true), ''), '');

    IF TG_OP = 'UPDATE' AND NEW.veterinario_id <> OLD.veterinario_id THEN
        RAISE EXCEPTION 'Seguridad RLS: No se puede transferir la autoría de una vacunación a otro veterinario';
    END IF;

    IF v_actor <> '' AND v_actor <> OLD.veterinario_id::text THEN
        RAISE EXCEPTION 'Seguridad RLS: Un veterinario solo puede editar o eliminar los registros médicos que él mismo creó';
    END IF;

    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- ---------------------------------------------------------------------
-- AFTER INSERT OR UPDATE - recalcula el estado de salud del animal
-- tomando el control activo (deleted_at IS NULL) más reciente.
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_vacunaciones_salud()
RETURNS TRIGGER AS $$
DECLARE
    v_ultimo_estado VARCHAR(15);
    v_ultimo_upd    TIMESTAMPTZ;
BEGIN
    SELECT estado_salud_resultante, updated_at
      INTO v_ultimo_estado, v_ultimo_upd
      FROM vacunaciones
     WHERE animal_id = NEW.animal_id
       AND deleted_at IS NULL
     ORDER BY fecha_aplicacion DESC, created_at DESC
     LIMIT 1;

    UPDATE animales
       SET estado_salud = COALESCE(v_ultimo_estado, 'SIN_CONTROL'),
           updated_at   = GREATEST(updated_at, COALESCE(v_ultimo_upd, NEW.updated_at))
     WHERE id = NEW.animal_id;

    RETURN NULL;   -- en triggers AFTER el valor de retorno se ignora
END;
$$ LANGUAGE plpgsql;

-- Registra los triggers de validación, autoría, actualización de salud animal y timestamp en vacunaciones.
DROP TRIGGER IF EXISTS trg_vac_validar ON vacunaciones;
CREATE TRIGGER trg_vac_validar
    BEFORE INSERT ON vacunaciones
    FOR EACH ROW EXECUTE FUNCTION fn_vacunaciones_validar();

DROP TRIGGER IF EXISTS trg_vac_proteger_autor ON vacunaciones;
CREATE TRIGGER trg_vac_proteger_autor
    BEFORE UPDATE OR DELETE ON vacunaciones
    FOR EACH ROW EXECUTE FUNCTION fn_vacunaciones_proteger_autor();

DROP TRIGGER IF EXISTS trg_vac_salud ON vacunaciones;
CREATE TRIGGER trg_vac_salud
    AFTER INSERT OR UPDATE ON vacunaciones
    FOR EACH ROW EXECUTE FUNCTION fn_vacunaciones_salud();

DROP TRIGGER IF EXISTS trg_vac_ts ON vacunaciones;
CREATE TRIGGER trg_vac_ts
    BEFORE INSERT OR UPDATE ON vacunaciones
    FOR EACH ROW EXECUTE FUNCTION fn_touch_server_ts();


-- =====================================================================
-- 5. VENTAS (cabecera del lote)
-- =====================================================================
-- Crea la tabla cabecera de ventas por lote registrando comprador, cotización del dólar al momento de la operación y usuario autor.
CREATE TABLE IF NOT EXISTS ventas (
    id                UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    usuario_id        UUID NOT NULL REFERENCES usuarios(id) ON DELETE RESTRICT,  -- puestero
    fecha             TIMESTAMPTZ  NOT NULL DEFAULT now(),
    comprador         VARCHAR(80)  NOT NULL,
    comprador_doc     VARCHAR(13)  NULL,          -- DNI o CUIT (regex en las apps)
    cotizacion_usd    NUMERIC(12,4) NULL CHECK (cotizacion_usd IS NULL OR cotizacion_usd > 0),
    estado            VARCHAR(15)  NOT NULL DEFAULT 'COMPLETADA'
                      CHECK (estado IN ('COMPLETADA','ANULADA')),
    observaciones     VARCHAR(255) NULL,
    created_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at        TIMESTAMPTZ  NOT NULL DEFAULT now(),
    server_updated_at TIMESTAMPTZ  NOT NULL DEFAULT now(),
    deleted_at        TIMESTAMPTZ  NULL           -- != NULL => venta anulada (soft delete)
);
-- NOTA: el total NO se guarda; se calcula sumando detalle_ventas
-- (vista v_ventas_resumen). Así nunca puede quedar inconsistente.

-- Indexa las ventas por fecha y cursor de sincronización, y registra sus triggers.
CREATE INDEX IF NOT EXISTS ix_ventas_fecha ON ventas (fecha);
CREATE INDEX IF NOT EXISTS ix_ventas_sync ON ventas (server_updated_at);

-- ---------------------------------------------------------------------
-- ANULACIÓN DE VENTAS (Soft Delete en cascada lógica):
--  * Sincroniza estado = 'ANULADA' y deleted_at IS NOT NULL.
--  * Marca deleted_at en detalle_ventas para que fn_detalle_estado_animal()
--    devuelva automáticamente los animales al estado DISPONIBLE.
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_ventas_anular()
RETURNS TRIGGER AS $$
BEGIN
    IF TG_WHEN = 'BEFORE' THEN
        IF (NEW.estado = 'ANULADA' AND (OLD.estado IS DISTINCT FROM 'ANULADA' OR NEW.deleted_at IS NULL))
           OR (NEW.deleted_at IS NOT NULL AND OLD.deleted_at IS NULL) THEN
            NEW.estado     := 'ANULADA';
            NEW.deleted_at := COALESCE(NEW.deleted_at, now());
        END IF;
        RETURN NEW;
    END IF;

    IF (OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL)
       OR (OLD.estado IS DISTINCT FROM 'ANULADA' AND NEW.estado = 'ANULADA') THEN
        UPDATE detalle_ventas
           SET deleted_at = COALESCE(NEW.deleted_at, now()),
               updated_at = GREATEST(updated_at, NEW.updated_at)
         WHERE venta_id = NEW.id
           AND deleted_at IS NULL;
    END IF;
    RETURN NULL;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_ventas_anular_before ON ventas;
CREATE TRIGGER trg_ventas_anular_before
    BEFORE UPDATE ON ventas
    FOR EACH ROW EXECUTE FUNCTION fn_ventas_anular();

DROP TRIGGER IF EXISTS trg_ventas_anular_after ON ventas;
CREATE TRIGGER trg_ventas_anular_after
    AFTER UPDATE ON ventas
    FOR EACH ROW EXECUTE FUNCTION fn_ventas_anular();

DROP TRIGGER IF EXISTS trg_ventas_ts ON ventas;
CREATE TRIGGER trg_ventas_ts
    BEFORE INSERT OR UPDATE ON ventas
    FOR EACH ROW EXECUTE FUNCTION fn_touch_server_ts();


-- =====================================================================
-- 6. DETALLE_VENTAS (un renglón por animal del lote)
-- =====================================================================
-- Crea la tabla de renglones de venta donde se congelan edad, peso y precio unitario ARS de cada animal vendido en el lote.
CREATE TABLE IF NOT EXISTS detalle_ventas (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    venta_id            UUID NOT NULL REFERENCES ventas(id)   ON DELETE RESTRICT,
    animal_id           UUID NOT NULL REFERENCES animales(id) ON DELETE RESTRICT,
    -- Datos CONGELADOS al momento de la venta (no cambian aunque el
    -- animal "siga cumpliendo años" en la tabla animales):
    edad_meses_venta    INTEGER       NOT NULL CHECK (edad_meses_venta >= 0),
    peso_kg_venta       NUMERIC(7,2)  NULL CHECK (peso_kg_venta IS NULL OR peso_kg_venta > 0),
    precio_unitario_ars NUMERIC(14,2) NOT NULL CHECK (precio_unitario_ars > 0),
    created_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at          TIMESTAMPTZ NOT NULL DEFAULT now(),
    server_updated_at   TIMESTAMPTZ NOT NULL DEFAULT now(),
    deleted_at          TIMESTAMPTZ NULL
);

-- Un animal sólo puede estar en UNA venta vigente (relación 1 : 0..1).
-- Este índice es el que detecta la "doble venta" offline/online.
CREATE UNIQUE INDEX IF NOT EXISTS ux_detalle_animal
    ON detalle_ventas (animal_id) WHERE deleted_at IS NULL;
CREATE INDEX IF NOT EXISTS ix_detalle_venta ON detalle_ventas (venta_id);
CREATE INDEX IF NOT EXISTS ix_detalle_sync ON detalle_ventas (server_updated_at);

-- ---------------------------------------------------------------------
-- BEFORE INSERT: valida y CONGELA los datos del momento de la venta.
--  * Rechaza animales muertos.
--  * Si la app no envió edad o peso, los calcula desde el animal.
--  * Exige peso si la especie lo requiere.
--  (La doble venta la frena el índice único ux_detalle_animal.)
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_detalle_congelar()
RETURNS TRIGGER AS $$
DECLARE
    v_animal   animales%ROWTYPE;
    v_fecha    DATE;
    v_requiere BOOLEAN;
BEGIN
    -- Guardia de UPSERT (reenvío del sync).
    IF EXISTS (SELECT 1 FROM detalle_ventas WHERE id = NEW.id) THEN
        RETURN NEW;
    END IF;

    SELECT * INTO v_animal FROM animales WHERE id = NEW.animal_id;
    SELECT fn_fecha_local(fecha) INTO v_fecha FROM ventas WHERE id = NEW.venta_id;
    SELECT requiere_peso INTO v_requiere FROM especies WHERE id = v_animal.especie_id;

    IF v_animal.estado = 'MUERTO' THEN
        RAISE EXCEPTION 'El animal % está muerto y no puede venderse', v_animal.caravana;
    END IF;

    -- Regla estricta de Bloqueo por Sanidad: el animal debe tener vacunación al día.
    IF NOT EXISTS (
        SELECT 1 FROM vacunaciones v
         WHERE v.animal_id = NEW.animal_id
           AND v.deleted_at IS NULL
           AND (v.proxima_dosis IS NULL OR v.proxima_dosis >= v_fecha)
    ) THEN
        RAISE EXCEPTION 'Bloqueo por Sanidad: No se puede procesar la venta del animal % porque no tiene su esquema de vacunación al día', v_animal.caravana;
    END IF;

    -- Edad en meses cumplidos entre el nacimiento y la fecha de la venta.
    IF NEW.edad_meses_venta IS NULL THEN
        NEW.edad_meses_venta :=
              EXTRACT(YEAR  FROM age(v_fecha, v_animal.fecha_nacimiento))::int * 12
            + EXTRACT(MONTH FROM age(v_fecha, v_animal.fecha_nacimiento))::int;
    END IF;

    NEW.peso_kg_venta := COALESCE(NEW.peso_kg_venta, v_animal.peso_kg);

    IF v_requiere AND NEW.peso_kg_venta IS NULL THEN
        RAISE EXCEPTION 'El animal % requiere peso para venderse', v_animal.caravana;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

-- ---------------------------------------------------------------------
-- AFTER INSERT / UPDATE: mantiene el estado del animal.
--  * Alta del renglón       => animal VENDIDO (sale de "disponibles").
--  * Anulación (deleted_at) => animal vuelve a DISPONIBLE.
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION fn_detalle_estado_animal()
RETURNS TRIGGER AS $$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.deleted_at IS NULL THEN
            UPDATE animales
               SET estado     = 'VENDIDO',
                   fecha_baja = (SELECT fn_fecha_local(fecha) FROM ventas WHERE id = NEW.venta_id),
                   updated_at = GREATEST(updated_at, NEW.updated_at)
             WHERE id = NEW.animal_id;
        END IF;
    ELSE  -- UPDATE (OLD sólo se usa en esta rama, donde sí tiene datos)
        IF OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL THEN
            UPDATE animales
               SET estado     = 'DISPONIBLE',
                   fecha_baja = NULL,
                   updated_at = GREATEST(updated_at, NEW.updated_at)
             WHERE id = NEW.animal_id
               AND estado = 'VENDIDO';
        END IF;
    END IF;
    RETURN NULL;
END;
$$ LANGUAGE plpgsql;

-- Registra los triggers que congelan datos de venta, cambian el estado del animal a VENDIDO/DISPONIBLE y actualizan server_updated_at.
DROP TRIGGER IF EXISTS trg_detalle_congelar ON detalle_ventas;
CREATE TRIGGER trg_detalle_congelar
    BEFORE INSERT ON detalle_ventas
    FOR EACH ROW EXECUTE FUNCTION fn_detalle_congelar();

DROP TRIGGER IF EXISTS trg_detalle_estado ON detalle_ventas;
CREATE TRIGGER trg_detalle_estado
    AFTER INSERT OR UPDATE ON detalle_ventas
    FOR EACH ROW EXECUTE FUNCTION fn_detalle_estado_animal();

DROP TRIGGER IF EXISTS trg_detalle_ts ON detalle_ventas;
CREATE TRIGGER trg_detalle_ts
    BEFORE INSERT OR UPDATE ON detalle_ventas
    FOR EACH ROW EXECUTE FUNCTION fn_touch_server_ts();


-- =====================================================================
-- 7. VISTAS (requisito: JOIN multitabla y consultas anidadas)
--    security_invoker = true: la vista respeta los permisos/RLS de
--    quien la consulta (sin esto, una vista salta el RLS).
-- =====================================================================

-- (A) JOIN de 5 tablas: detalle completo de cada venta.
CREATE OR REPLACE VIEW v_ventas_detalle WITH (security_invoker = true) AS
SELECT v.id                 AS venta_id,
       v.fecha,
       v.comprador,
       u.nombre             AS puestero,
       a.caravana,
       e.nombre             AS especie,
       d.edad_meses_venta,
       d.peso_kg_venta,
       d.precio_unitario_ars,
       ROUND(d.precio_unitario_ars / NULLIF(v.cotizacion_usd, 0), 2) AS precio_usd
FROM ventas v
JOIN usuarios       u ON u.id = v.usuario_id
JOIN detalle_ventas d ON d.venta_id = v.id AND d.deleted_at IS NULL
JOIN animales       a ON a.id = d.animal_id
JOIN especies       e ON e.id = a.especie_id
WHERE v.deleted_at IS NULL;

-- (B) ANIDADA en FROM: totales de cada venta (cantidad e importe del lote).
CREATE OR REPLACE VIEW v_ventas_resumen WITH (security_invoker = true) AS
SELECT v.id, v.fecha, v.comprador, v.comprador_doc, v.cotizacion_usd,
       u.nombre AS puestero,
       t.cant_animales,
       t.total_ars,
       ROUND(t.total_ars / NULLIF(v.cotizacion_usd, 0), 2) AS total_usd
FROM ventas v
JOIN usuarios u ON u.id = v.usuario_id
JOIN (SELECT venta_id,
             COUNT(*)                 AS cant_animales,
             SUM(precio_unitario_ars) AS total_ars
        FROM detalle_ventas
       WHERE deleted_at IS NULL
       GROUP BY venta_id) t ON t.venta_id = v.id
WHERE v.deleted_at IS NULL;

-- (C) Conteo total para el Puestero, por especie y estado.
CREATE OR REPLACE VIEW v_stock_por_especie WITH (security_invoker = true) AS
SELECT e.id   AS especie_id,
       e.nombre AS especie,
       COUNT(a.id) FILTER (WHERE a.estado = 'DISPONIBLE') AS disponibles,
       COUNT(a.id) FILTER (WHERE a.estado = 'VENDIDO')    AS vendidos,
       COUNT(a.id) FILTER (WHERE a.estado = 'MUERTO')     AS muertos,
       COUNT(a.id)                                         AS total
FROM especies e
LEFT JOIN animales a ON a.especie_id = e.id AND a.deleted_at IS NULL
WHERE e.deleted_at IS NULL
GROUP BY e.id, e.nombre;

-- (D) ANIDADA con NOT EXISTS: animales disponibles SIN vacuna vigente
--     ("los que faltan vacunar"): nunca vacunados o con la dosis vencida.
CREATE OR REPLACE VIEW v_animales_sin_vacuna WITH (security_invoker = true) AS
SELECT a.id, a.caravana, e.nombre AS especie, a.estado_salud,
       (SELECT MAX(v2.fecha_aplicacion) FROM vacunaciones v2
         WHERE v2.animal_id = a.id AND v2.deleted_at IS NULL) AS ultima_vacuna
FROM animales a
JOIN especies e ON e.id = a.especie_id
WHERE a.estado = 'DISPONIBLE'
  AND a.deleted_at IS NULL
  AND NOT EXISTS (SELECT 1 FROM vacunaciones v
                   WHERE v.animal_id = a.id
                     AND v.deleted_at IS NULL
                     AND (v.proxima_dosis IS NULL
                          OR v.proxima_dosis >= fn_fecha_local(now())));

-- (E) ANIDADA correlacionada: animales más pesados que el promedio de su especie.
CREATE OR REPLACE VIEW v_animales_sobre_promedio WITH (security_invoker = true) AS
SELECT a.id, a.caravana, a.peso_kg, e.nombre AS especie
FROM animales a
JOIN especies e ON e.id = a.especie_id
WHERE a.deleted_at IS NULL
  AND a.estado = 'DISPONIBLE'
  AND a.peso_kg > (SELECT AVG(a2.peso_kg) FROM animales a2
                    WHERE a2.especie_id = a.especie_id
                      AND a2.deleted_at IS NULL
                      AND a2.estado = 'DISPONIBLE');

-- (F) Alertas automáticas de vacunación recurrente (1 mes y 1 semana antes, o vencida).
CREATE OR REPLACE VIEW v_alertas_vacunacion WITH (security_invoker = true) AS
SELECT v.id AS vacunacion_id,
       v.animal_id,
       a.caravana,
       e.nombre AS especie,
       v.veterinario_id,
       u.nombre AS veterinario_nombre,
       v.vacuna,
       v.fecha_aplicacion,
       v.proxima_dosis,
       (v.proxima_dosis - fn_fecha_local(now()))::int AS dias_restantes,
       CASE
           WHEN (v.proxima_dosis - fn_fecha_local(now())) < 0 THEN 'VENCIDA'
           WHEN (v.proxima_dosis - fn_fecha_local(now())) <= 7 THEN 'ALERTA_1_SEMANA'
           WHEN (v.proxima_dosis - fn_fecha_local(now())) <= 30 THEN 'ALERTA_1_MES'
           ELSE 'AL_DIA'
       END AS nivel_alerta
FROM vacunaciones v
JOIN animales a ON a.id = v.animal_id
JOIN especies e ON e.id = a.especie_id
JOIN usuarios u ON u.id = v.veterinario_id
WHERE v.deleted_at IS NULL
  AND a.deleted_at IS NULL
  AND a.estado = 'DISPONIBLE'
  AND v.proxima_dosis IS NOT NULL;

-- (G) Historial histórico completo de ventas y sus estados (COMPLETADA / ANULADA).
CREATE OR REPLACE VIEW v_ventas_historial_completo WITH (security_invoker = true) AS
SELECT v.id,
       v.fecha,
       v.comprador,
       v.comprador_doc,
       v.cotizacion_usd,
       v.observaciones,
       v.deleted_at,
       CASE
           WHEN v.deleted_at IS NOT NULL OR v.estado = 'ANULADA' THEN 'ANULADA'
           ELSE 'COMPLETADA'
       END AS estado_venta,
       u.nombre AS puestero,
       COALESCE(t.cant_animales, 0) AS cant_animales,
       COALESCE(t.total_ars, 0) AS total_ars,
       ROUND(COALESCE(t.total_ars, 0) / NULLIF(v.cotizacion_usd, 0), 2) AS total_usd
FROM ventas v
JOIN usuarios u ON u.id = v.usuario_id
LEFT JOIN LATERAL (
    SELECT COUNT(*)::int              AS cant_animales,
           SUM(d.precio_unitario_ars) AS total_ars
      FROM detalle_ventas d
     WHERE d.venta_id = v.id
       AND (
           (v.deleted_at IS NULL AND d.deleted_at IS NULL)
           OR v.deleted_at IS NOT NULL
       )
) t ON TRUE;


-- =====================================================================
-- 8. SEGURIDAD
--  Supabase publica automáticamente una API REST (PostgREST) con una
--  clave pública "anon". Nuestro sistema NO la usa: todo pasa por PHP.
--  Por eso:
--   a) Activamos RLS sin políticas para anon/authenticated => denegado.
--   b) Además revocamos los privilegios (defensa en profundidad).
--  El rol propio de la app (puesto_app) se crea en roles_app.sql.
-- =====================================================================
-- Activa Row Level Security en todas las tablas y revoca privilegios a los roles públicos anon y authenticated de Supabase.
-- De esta manera la API pública PostgREST queda cerrada y sólo el rol técnico puesto_app (usado por PHP/JDBC) accede a los datos.
ALTER TABLE usuarios              ENABLE ROW LEVEL SECURITY;
ALTER TABLE especies              ENABLE ROW LEVEL SECURITY;
ALTER TABLE configuracion_precios ENABLE ROW LEVEL SECURITY;
ALTER TABLE animales              ENABLE ROW LEVEL SECURITY;
ALTER TABLE vacunaciones          ENABLE ROW LEVEL SECURITY;
ALTER TABLE ventas                ENABLE ROW LEVEL SECURITY;
ALTER TABLE detalle_ventas        ENABLE ROW LEVEL SECURITY;

REVOKE ALL ON ALL TABLES    IN SCHEMA public FROM anon, authenticated;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;

-- =====================================================================
-- FIN schema.sql
-- =====================================================================
