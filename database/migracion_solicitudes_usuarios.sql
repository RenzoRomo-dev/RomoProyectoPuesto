-- =====================================================================
--  PROYECTO PUESTO - Migración: Solicitudes de registro con aprobación
--  Archivo : database/migracion_solicitudes_usuarios.sql   (rama main)
--
--  Ejecutar en el SQL Editor de Supabase (NO borra tus datos actuales):
--   1. Amplía el CHECK de usuarios.estado para permitir 'PENDIENTE'.
--   2. Actualiza el trigger fn_usuarios_alta() para que:
--       - El 1° usuario siga siendo ADMIN + ACTIVO automáticamente.
--       - Los siguientes usuarios se registren con su propia contraseña
--         privada pero queden en estado 'PENDIENTE' (y nunca como ADMIN)
--         hasta que el Administrador los apruebe, les cambie el rol o
--         los rechace/elimine.
-- =====================================================================

-- Modifica la restricción CHECK de usuarios.estado para incorporar 'PENDIENTE' como valor por defecto en nuevos registros.
-- Esto permite mantener los datos existentes en producción sin recrear la tabla.
ALTER TABLE usuarios DROP CONSTRAINT IF EXISTS usuarios_estado_check;
ALTER TABLE usuarios
    ALTER COLUMN estado SET DEFAULT 'PENDIENTE',
    ADD CONSTRAINT usuarios_estado_check
        CHECK (estado IN ('PENDIENTE', 'ACTIVO', 'INACTIVO'));

-- Actualiza la función trigger fn_usuarios_alta() para gestionar la cola de aprobación de cuentas nuevas.
-- Serializa concurrencia con advisory lock, promueve automáticamente al primer usuario a ADMIN activo y deja al resto en estado PENDIENTE salvo aprobación directa.
CREATE OR REPLACE FUNCTION fn_usuarios_alta()
RETURNS TRIGGER AS $$
BEGIN
    PERFORM pg_advisory_xact_lock(hashtext('puesto_registro_usuarios'));

    -- Guardia de UPSERT: si el ID ya existe es una actualización y no se reevalúan reglas de alta.
    IF EXISTS (SELECT 1 FROM usuarios WHERE id = NEW.id) THEN
        RETURN NEW;
    END IF;

    -- Si no hay usuarios activos ni borrados lógicos, el primer usuario en registrarse pasa a ADMIN y ACTIVO automáticamente.
    IF NOT EXISTS (SELECT 1 FROM usuarios WHERE deleted_at IS NULL) THEN
        NEW.rol        := 'ADMIN';
        NEW.estado     := 'ACTIVO';
        NEW.creado_por := NULL;
    -- Si fue dado de alta por un Administrador activo mediante creado_por, se respetan el rol y estado enviados.
    ELSIF NEW.creado_por IS NOT NULL AND EXISTS (
        SELECT 1 FROM usuarios
         WHERE id = NEW.creado_por
           AND rol = 'ADMIN'
           AND estado = 'ACTIVO'
           AND deleted_at IS NULL
    ) THEN
        RETURN NEW;
    -- En cualquier otro caso es un auto-registro público: degrada un eventual rol ADMIN a PUESTERO y fuerza estado PENDIENTE.
    ELSE
        IF NEW.rol = 'ADMIN' THEN
            NEW.rol := 'PUESTERO';
        END IF;
        NEW.estado     := 'PENDIENTE';
        NEW.creado_por := NULL;
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
