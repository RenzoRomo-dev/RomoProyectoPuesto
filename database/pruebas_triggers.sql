-- =====================================================================
--  PROYECTO PUESTO - Pruebas automáticas de reglas y triggers
--  Archivo : database/pruebas_triggers.sql   (rama main)
--
--  Cómo funciona:
--   * Todo corre dentro de UN bloque DO (una sola transacción).
--   * Cada prueba muestra "Tn OK" como NOTICE.
--   * Al final se lanza un error A PROPÓSITO para que PostgreSQL haga
--     ROLLBACK y no quede ningún dato de prueba en la base.
--   => Resultado esperado: un error que dice
--      "TODAS LAS PRUEBAS PASARON (rollback intencional)".
--   => Si aparece cualquier otro error, esa prueba falló.
--
--  ⚠ Requiere la tabla usuarios VACÍA (para probar la regla del primer
--    Administrador). Ejecutalo ANTES de crear el admin real.
-- =====================================================================
-- Bloque transaccional único de pruebas unitarias sobre triggers y restricciones de PostgreSQL.
-- Declara UUIDs y variables auxiliares, exige que la tabla usuarios esté vacía y termina con un ROLLBACK intencional.
DO $$
DECLARE
    c_vaca     CONSTANT UUID := '00000000-0000-0000-0000-000000000001';
    c_caballo  CONSTANT UUID := '00000000-0000-0000-0000-000000000003';
    v_hoy      DATE := fn_fecha_local(now());
    v_admin    UUID;
    v_pue      UUID;
    v_vet      UUID;
    v_vet2     UUID;
    v_vaca1    UUID;
    v_vaca2    UUID;
    v_caballo  UUID;
    v_muerta   UUID;
    v_vac1     UUID;
    v_venta    UUID;
    v_venta2   UUID;
    v_det1     UUID;
    v_ok       BOOLEAN;
BEGIN
    -- Verifica la precondición de tabla usuarios vacía antes de probar la regla del primer administrador.
    IF EXISTS (SELECT 1 FROM usuarios) THEN
        RAISE EXCEPTION 'Las pruebas requieren la tabla usuarios vacía';
    END IF;

    -- T1: el primer usuario es ADMIN aunque pida otro rol ----------------
    INSERT INTO usuarios (nombre, email, password_hash, rol)
    VALUES ('Admin Test', 'admin@test.com', 'hash', 'PUESTERO')
    RETURNING id INTO v_admin;
    ASSERT (SELECT rol FROM usuarios WHERE id = v_admin) = 'ADMIN', 'T1 falló';
    RAISE NOTICE 'T1 OK: primer usuario => ADMIN automático';

    -- T2: el segundo usuario que se registra solo queda PENDIENTE y sin rol ADMIN
    INSERT INTO usuarios (nombre, email, password_hash, rol, estado)
    VALUES ('Solicitante', 'solicitante@test.com', 'hash', 'ADMIN', 'ACTIVO');
    ASSERT (SELECT estado FROM usuarios WHERE email = 'solicitante@test.com') = 'PENDIENTE',
        'T2 falló: un auto-registro quedó ACTIVO sin aprobación del Admin';
    ASSERT (SELECT rol FROM usuarios WHERE email = 'solicitante@test.com') = 'PUESTERO',
        'T2 falló: un auto-registro pudo auto-asignarse ADMIN';
    DELETE FROM usuarios WHERE email = 'solicitante@test.com';
    RAISE NOTICE 'T2 OK: auto-registro queda PENDIENTE y no puede auto-asignarse ADMIN';

    -- T3: el ADMIN da de alta un puestero y dos veterinarios ----------
    INSERT INTO usuarios (nombre, email, password_hash, rol, creado_por)
    VALUES ('Puestero Test', 'pue@test.com', 'hash', 'PUESTERO', v_admin)
    RETURNING id INTO v_pue;
    INSERT INTO usuarios (nombre, email, password_hash, rol, creado_por)
    VALUES ('Vet Test', 'vet@test.com', 'hash', 'VETERINARIO', v_admin)
    RETURNING id INTO v_vet;
    INSERT INTO usuarios (nombre, email, password_hash, rol, creado_por)
    VALUES ('Vet Dos Test', 'vet2@test.com', 'hash', 'VETERINARIO', v_admin)
    RETURNING id INTO v_vet2;
    RAISE NOTICE 'T3 OK: ADMIN crea PUESTERO y VETERINARIOS';

    -- T4: email duplicado (sin distinguir mayúsculas) -------------------
    v_ok := FALSE;
    BEGIN
        INSERT INTO usuarios (nombre, email, password_hash, rol, creado_por)
        VALUES ('Dup', 'PUE@test.com', 'hash', 'PUESTERO', v_admin);
    EXCEPTION WHEN unique_violation THEN v_ok := TRUE;
    END;
    ASSERT v_ok, 'T4 falló: email duplicado aceptado';
    RAISE NOTICE 'T4 OK: email duplicado rechazado';

    -- T5: peso obligatorio para vaca, opcional para caballo -------------
    v_ok := FALSE;
    BEGIN
        INSERT INTO animales (caravana, especie_id, usuario_id, sexo, fecha_nacimiento)
        VALUES ('V-000', c_vaca, v_pue, 'H', v_hoy - 400);
    EXCEPTION WHEN raise_exception THEN v_ok := TRUE;
    END;
    ASSERT v_ok, 'T5 falló: vaca sin peso aceptada';

    INSERT INTO animales (caravana, especie_id, usuario_id, sexo, fecha_nacimiento)
    VALUES ('C-001', c_caballo, v_pue, 'M', v_hoy - 1000)
    RETURNING id INTO v_caballo;
    RAISE NOTICE 'T5 OK: vaca sin peso rechazada / caballo sin peso aceptado';

    -- Animales para las pruebas siguientes
    INSERT INTO animales (caravana, especie_id, usuario_id, sexo, fecha_nacimiento, peso_kg)
    VALUES ('V-001', c_vaca, v_pue, 'H', (v_hoy - INTERVAL '14 months')::date, 320)
    RETURNING id INTO v_vaca1;
    INSERT INTO animales (caravana, especie_id, usuario_id, sexo, fecha_nacimiento, peso_kg)
    VALUES ('V-002', c_vaca, v_pue, 'M', v_hoy - 500, 410)
    RETURNING id INTO v_vaca2;
    INSERT INTO animales (caravana, especie_id, usuario_id, sexo, fecha_nacimiento, peso_kg, estado, fecha_baja)
    VALUES ('V-003', c_vaca, v_pue, 'H', v_hoy - 300, 200, 'MUERTO', v_hoy)
    RETURNING id INTO v_muerta;

    -- T6: caravana duplicada --------------------------------------------
    v_ok := FALSE;
    BEGIN
        INSERT INTO animales (caravana, especie_id, usuario_id, sexo, fecha_nacimiento, peso_kg)
        VALUES ('v-001', c_vaca, v_pue, 'H', v_hoy - 10, 30);
    EXCEPTION WHEN unique_violation THEN v_ok := TRUE;
    END;
    ASSERT v_ok, 'T6 falló: caravana duplicada aceptada';
    RAISE NOTICE 'T6 OK: caravana duplicada rechazada';

    -- T7: un PUESTERO no puede registrar vacunaciones -------------------
    v_ok := FALSE;
    BEGIN
        INSERT INTO vacunaciones (animal_id, veterinario_id, vacuna, fecha_aplicacion, estado_salud_resultante)
        VALUES (v_vaca1, v_pue, 'Aftosa', v_hoy, 'SANO');
    EXCEPTION WHEN raise_exception THEN v_ok := TRUE;
    END;
    ASSERT v_ok, 'T7 falló: un puestero registró una vacuna';
    RAISE NOTICE 'T7 OK: puestero no puede vacunar';

    -- T8: el VETERINARIO vacuna y cambia el estado de salud -------------
    INSERT INTO vacunaciones (animal_id, veterinario_id, vacuna, fecha_aplicacion, proxima_dosis, estado_salud_resultante)
    VALUES (v_vaca1, v_vet, 'Aftosa', v_hoy, v_hoy + 180, 'SANO')
    RETURNING id INTO v_vac1;
    ASSERT (SELECT estado_salud FROM animales WHERE id = v_vaca1) = 'SANO', 'T8 falló';
    -- Una vacuna VIEJA que llega tarde (sync) no pisa el diagnóstico nuevo
    INSERT INTO vacunaciones (animal_id, veterinario_id, vacuna, fecha_aplicacion, estado_salud_resultante)
    VALUES (v_vaca1, v_vet, 'Carbunclo', v_hoy - 30, 'ENFERMO');
    ASSERT (SELECT estado_salud FROM animales WHERE id = v_vaca1) = 'SANO', 'T8b falló';

    -- T8c: otro veterinario no puede editar ni eliminar la vacuna ajena
    PERFORM set_config('app.current_user_id', v_vet2::text, true);
    v_ok := FALSE;
    BEGIN
        UPDATE vacunaciones SET observaciones = 'Intento ajeno' WHERE id = v_vac1;
    EXCEPTION WHEN raise_exception THEN v_ok := TRUE;
    END;
    ASSERT v_ok, 'T8c falló: otro veterinario pudo editar una vacunación ajena';
    PERFORM set_config('app.current_user_id', '', true);
    RAISE NOTICE 'T8 OK: veterinario actualiza salud, respeta fecha reciente y protege autoría RLS';

    -- T9: vista "faltan vacunar" ----------------------------------------
    ASSERT NOT EXISTS (SELECT 1 FROM v_animales_sin_vacuna WHERE id = v_vaca1), 'T9 falló (vaca1)';
    ASSERT EXISTS     (SELECT 1 FROM v_animales_sin_vacuna WHERE id = v_vaca2), 'T9 falló (vaca2)';
    RAISE NOTICE 'T9 OK: v_animales_sin_vacuna lista sólo a los que faltan';

    -- T10: venta por lote => VENDIDO + datos congelados -----------------
    -- Primero vacunamos al caballo para cumplir el Bloqueo por Sanidad
    INSERT INTO vacunaciones (animal_id, veterinario_id, vacuna, fecha_aplicacion, estado_salud_resultante)
    VALUES (v_caballo, v_vet, 'Encefalomielitis equina', v_hoy, 'SANO');

    INSERT INTO ventas (usuario_id, comprador, comprador_doc, cotizacion_usd)
    VALUES (v_pue, 'Juan Pérez', '20123456789', 1000)
    RETURNING id INTO v_venta;
    INSERT INTO detalle_ventas (venta_id, animal_id, precio_unitario_ars)
    VALUES (v_venta, v_vaca1, 900000) RETURNING id INTO v_det1;
    INSERT INTO detalle_ventas (venta_id, animal_id, precio_unitario_ars)
    VALUES (v_venta, v_caballo, 2500000);

    ASSERT (SELECT estado FROM animales WHERE id = v_vaca1)   = 'VENDIDO', 'T10 falló (estado)';
    ASSERT (SELECT estado FROM animales WHERE id = v_caballo) = 'VENDIDO', 'T10 falló (estado caballo)';
    ASSERT (SELECT edad_meses_venta FROM detalle_ventas WHERE id = v_det1) = 14, 'T10 falló (edad)';
    ASSERT (SELECT peso_kg_venta    FROM detalle_ventas WHERE id = v_det1) = 320, 'T10 falló (peso)';
    ASSERT (SELECT total_ars FROM v_ventas_resumen WHERE id = v_venta) = 3400000, 'T10 falló (total)';
    ASSERT (SELECT cant_animales FROM v_ventas_resumen WHERE id = v_venta) = 2, 'T10 falló (cantidad)';
    RAISE NOTICE 'T10 OK: lote vendido, animales VENDIDO, edad/peso congelados, total 3.400.000';

    -- T10b: Bloqueo por Sanidad impide vender animal sin vacuna al día --
    INSERT INTO ventas (usuario_id, comprador) VALUES (v_pue, 'Comprador Bloqueado')
    RETURNING id INTO v_venta2;
    v_ok := FALSE;
    BEGIN
        INSERT INTO detalle_ventas (venta_id, animal_id, precio_unitario_ars)
        VALUES (v_venta2, v_vaca2, 500000);
    EXCEPTION WHEN raise_exception THEN v_ok := TRUE;
    END;
    ASSERT v_ok, 'T10b falló: se permitió vender un animal sin esquema de vacunación al día';
    RAISE NOTICE 'T10b OK: Bloqueo por Sanidad rechazó la venta de animal sin vacuna al día';

    -- T11: doble venta del mismo animal ---------------------------------
    v_ok := FALSE;
    BEGIN
        INSERT INTO detalle_ventas (venta_id, animal_id, precio_unitario_ars)
        VALUES (v_venta2, v_vaca1, 100);
    EXCEPTION WHEN unique_violation THEN v_ok := TRUE;
    END;
    ASSERT v_ok, 'T11 falló: se vendió dos veces el mismo animal';
    RAISE NOTICE 'T11 OK: doble venta rechazada';

    -- T12: un animal muerto no se vende ---------------------------------
    v_ok := FALSE;
    BEGIN
        INSERT INTO detalle_ventas (venta_id, animal_id, precio_unitario_ars)
        VALUES (v_venta2, v_muerta, 100);
    EXCEPTION WHEN raise_exception THEN v_ok := TRUE;
    END;
    ASSERT v_ok, 'T12 falló: se vendió un animal muerto';
    RAISE NOTICE 'T12 OK: animal muerto no vendible';

    -- T13: anular una venta (soft delete) devuelve los animales a DISPONIBLE
    UPDATE ventas SET estado = 'ANULADA' WHERE id = v_venta;
    ASSERT (SELECT deleted_at IS NOT NULL FROM ventas WHERE id = v_venta), 'T13 falló (deleted_at venta)';
    ASSERT (SELECT estado FROM animales WHERE id = v_vaca1) = 'DISPONIBLE', 'T13 falló (vaca1)';
    ASSERT (SELECT estado FROM animales WHERE id = v_caballo) = 'DISPONIBLE', 'T13 falló (caballo)';
    ASSERT (SELECT fecha_baja FROM animales WHERE id = v_vaca1) IS NULL, 'T13 falló (fecha_baja)';
    ASSERT (SELECT estado_venta FROM v_ventas_historial_completo WHERE id = v_venta) = 'ANULADA', 'T13 falló (vista historial)';
    RAISE NOTICE 'T13 OK: anulación (soft delete) => venta ANULADA y animales DISPONIBLE';

    -- T14: UPSERT idempotente (reenvío del sync) no duplica ni falla ----
    INSERT INTO usuarios (id, nombre, email, password_hash, rol, creado_por)
    SELECT id, nombre, email, password_hash, rol, creado_por FROM usuarios WHERE id = v_admin
    ON CONFLICT (id) DO UPDATE SET nombre = EXCLUDED.nombre;
    ASSERT (SELECT COUNT(*) FROM usuarios) = 4, 'T14 falló';
    RAISE NOTICE 'T14 OK: reenvío idempotente del primer admin no falla';

    -- T15: server_updated_at lo pone el servidor ------------------------
    ASSERT (SELECT server_updated_at > now() - INTERVAL '1 minute' FROM animales WHERE id = v_vaca1), 'T15 falló';
    RAISE NOTICE 'T15 OK: server_updated_at automático';

    RAISE EXCEPTION 'TODAS LAS PRUEBAS PASARON (rollback intencional: no quedan datos de prueba)';
END $$;
