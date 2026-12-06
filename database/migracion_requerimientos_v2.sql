-- =====================================================================
--  PROYECTO PUESTO - Migración v2 (Veterinaria, Precios, Ventas y RLS)
--  Archivo : database/migracion_requerimientos_v2.sql   (rama main)
--
--  Script idempotente para ejecutar en el SQL Editor de Supabase
--  sobre una base existente SIN borrar datos actuales:
--   1. Crea la tabla configuracion_precios con valores base iniciales.
--   2. Agrega vacunaciones.es_recurrente y actualiza triggers de
--      recurrencia automática, recálculo de salud y protección de autoría.
--   3. Agrega ventas.estado ('COMPLETADA' | 'ANULADA'), bloqueo estricto
--      por sanidad al vender y cascada de anulación lógica (soft delete).
--   4. Crea las vistas v_alertas_vacunacion y v_ventas_historial_completo.
--   5. Configura RLS granular sobre vacunaciones y permisos para puesto_app.
-- =====================================================================

-- 1. Tabla de configuración de precios base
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

-- 2. Vacunaciones: recurrencia automática y protección de autoría (RLS + Trigger)
ALTER TABLE vacunaciones
    ADD COLUMN IF NOT EXISTS es_recurrente BOOLEAN NOT NULL DEFAULT TRUE;

CREATE OR REPLACE FUNCTION fn_vacunaciones_validar()
RETURNS TRIGGER AS $$
BEGIN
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

    RETURN NULL;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS trg_vac_proteger_autor ON vacunaciones;
CREATE TRIGGER trg_vac_proteger_autor
    BEFORE UPDATE OR DELETE ON vacunaciones
    FOR EACH ROW EXECUTE FUNCTION fn_vacunaciones_proteger_autor();

DROP TRIGGER IF EXISTS trg_vac_salud ON vacunaciones;
CREATE TRIGGER trg_vac_salud
    AFTER INSERT OR UPDATE ON vacunaciones
    FOR EACH ROW EXECUTE FUNCTION fn_vacunaciones_salud();

-- 3. Ventas: estado COMPLETADA/ANULADA, anulación soft-delete y bloqueo por sanidad
ALTER TABLE ventas
    ADD COLUMN IF NOT EXISTS estado VARCHAR(15) NOT NULL DEFAULT 'COMPLETADA';

ALTER TABLE ventas DROP CONSTRAINT IF EXISTS ventas_estado_check;
ALTER TABLE ventas
    ADD CONSTRAINT ventas_estado_check CHECK (estado IN ('COMPLETADA', 'ANULADA'));

UPDATE ventas
   SET estado = 'ANULADA'
 WHERE deleted_at IS NOT NULL
   AND estado <> 'ANULADA';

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

CREATE OR REPLACE FUNCTION fn_detalle_congelar()
RETURNS TRIGGER AS $$
DECLARE
    v_animal   animales%ROWTYPE;
    v_fecha    DATE;
    v_requiere BOOLEAN;
BEGIN
    IF EXISTS (SELECT 1 FROM detalle_ventas WHERE id = NEW.id) THEN
        RETURN NEW;
    END IF;

    SELECT * INTO v_animal FROM animales WHERE id = NEW.animal_id;
    SELECT fn_fecha_local(fecha) INTO v_fecha FROM ventas WHERE id = NEW.venta_id;
    SELECT requiere_peso INTO v_requiere FROM especies WHERE id = v_animal.especie_id;

    IF v_animal.estado = 'MUERTO' THEN
        RAISE EXCEPTION 'El animal % está muerto y no puede venderse', v_animal.caravana;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM vacunaciones v
         WHERE v.animal_id = NEW.animal_id
           AND v.deleted_at IS NULL
           AND (v.proxima_dosis IS NULL OR v.proxima_dosis >= v_fecha)
    ) THEN
        RAISE EXCEPTION 'Bloqueo por Sanidad: No se puede procesar la venta del animal % porque no tiene su esquema de vacunación al día', v_animal.caravana;
    END IF;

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

-- 4. Vistas de alertas de vacunación y de historial completo de ventas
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

-- 5. Seguridad RLS y permisos de puesto_app
ALTER TABLE configuracion_precios ENABLE ROW LEVEL SECURITY;

REVOKE ALL ON ALL TABLES    IN SCHEMA public FROM anon, authenticated;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM anon, authenticated;

DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'puesto_app') THEN
        GRANT SELECT, INSERT, UPDATE ON configuracion_precios TO puesto_app;
        GRANT SELECT ON v_alertas_vacunacion, v_ventas_historial_completo TO puesto_app;

        DROP POLICY IF EXISTS p_puesto_app ON configuracion_precios;
        CREATE POLICY p_puesto_app ON configuracion_precios
            FOR ALL TO puesto_app USING (true) WITH CHECK (true);

        DROP POLICY IF EXISTS p_puesto_app              ON vacunaciones;
        DROP POLICY IF EXISTS p_vacunaciones_select_all ON vacunaciones;
        DROP POLICY IF EXISTS p_vacunaciones_insert_vet ON vacunaciones;
        DROP POLICY IF EXISTS p_vacunaciones_update_own ON vacunaciones;
        DROP POLICY IF EXISTS p_vacunaciones_delete_own ON vacunaciones;

        CREATE POLICY p_vacunaciones_select_all
            ON vacunaciones FOR SELECT TO puesto_app
            USING (true);

        CREATE POLICY p_vacunaciones_insert_vet
            ON vacunaciones FOR INSERT TO puesto_app
            WITH CHECK (
                COALESCE(NULLIF(current_setting('app.current_user_id', true), ''), veterinario_id::text) = veterinario_id::text
            );

        CREATE POLICY p_vacunaciones_update_own
            ON vacunaciones FOR UPDATE TO puesto_app
            USING (
                COALESCE(NULLIF(current_setting('app.current_user_id', true), ''), veterinario_id::text) = veterinario_id::text
            )
            WITH CHECK (
                COALESCE(NULLIF(current_setting('app.current_user_id', true), ''), veterinario_id::text) = veterinario_id::text
            );

        CREATE POLICY p_vacunaciones_delete_own
            ON vacunaciones FOR DELETE TO puesto_app
            USING (
                COALESCE(NULLIF(current_setting('app.current_user_id', true), ''), veterinario_id::text) = veterinario_id::text
            );
    END IF;
END $$;
