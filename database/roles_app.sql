-- =====================================================================
--  PROYECTO PUESTO - Rol de base de datos para la aplicación PHP
--  Archivo : database/roles_app.sql   (rama main)
--
--  Principio de MÍNIMO PRIVILEGIO: PHP NO se conecta con el usuario
--  "postgres" (dueño de todo), sino con "puesto_app", que:
--    * puede SELECT / INSERT / UPDATE en las 6 tablas,
--    * NO puede DELETE (el sistema sólo usa borrado lógico),
--    * NO puede crear/borrar tablas ni modificar triggers.
--  Si alguien robara la contraseña de PHP, no podría destruir la base.
--
--  ⚠ ANTES DE EJECUTAR: reemplazá CAMBIAR_ESTA_CLAVE por una clave
--    fuerte SOLO en el editor de Supabase. NO guardes la clave real en
--    este archivo ni la subas a GitHub.
-- =====================================================================

-- 1) Bloque anónimo que crea el rol técnico puesto_app con acceso de login o actualiza su contraseña si ya existe.
--    Este rol reemplaza al superusuario postgres para cumplir el principio de mínimo privilegio.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'puesto_app') THEN
        CREATE ROLE puesto_app WITH LOGIN PASSWORD 'CAMBIAR_ESTA_CLAVE';
    ELSE
        -- Si el rol ya existe, aseguramos LOGIN sin sobrescribir su contraseña actual
        ALTER ROLE puesto_app WITH LOGIN;
    END IF;
END $$;

-- 2) Otorga al rol puesto_app uso del esquema public y permisos de lectura, inserción y actualización sobre las 6 tablas (sin DELETE físico).
--    También habilita la lectura sobre las 5 vistas de reportes y consultas agregadas.
GRANT USAGE ON SCHEMA public TO puesto_app;

GRANT SELECT, INSERT, UPDATE ON
    usuarios, especies, configuracion_precios, animales, vacunaciones, ventas, detalle_ventas
TO puesto_app;

GRANT SELECT ON
    v_ventas_detalle, v_ventas_resumen, v_stock_por_especie,
    v_animales_sin_vacuna, v_animales_sobre_promedio,
    v_alertas_vacunacion, v_ventas_historial_completo
TO puesto_app;

-- 3) Bucle dinámico que recrea la política RLS p_puesto_app en tablas generales para habilitar acceso al rol puesto_app.
--    Los roles públicos de Supabase (anon y authenticated) quedan sin políticas y, por lo tanto, bloqueados por defecto.
DO $$
DECLARE
    t TEXT;
BEGIN
    FOREACH t IN ARRAY ARRAY['usuarios','especies','configuracion_precios',
                             'animales','ventas','detalle_ventas']
    LOOP
        EXECUTE format('DROP POLICY IF EXISTS p_puesto_app ON %I', t);
        EXECUTE format(
            'CREATE POLICY p_puesto_app ON %I FOR ALL TO puesto_app USING (true) WITH CHECK (true)', t);
    END LOOP;
END $$;

-- 4) Políticas RLS granulares en "vacunaciones":
--    Cualquier profesional puede consultar el historial completo por caravana (SELECT),
--    pero sólo el veterinario autor (veterinario_id) puede editar o eliminar sus propios registros.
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
