-- =====================================================================
--  ⚠⚠⚠  PELIGRO: BORRA TODAS LAS TABLAS Y DATOS DEL PROYECTO  ⚠⚠⚠
--  Archivo : database/reset.sql   (rama main)
--  Uso     : sólo en desarrollo, para volver a ejecutar schema.sql
--            desde cero. NUNCA en producción con datos reales.
-- =====================================================================
-- Elimina todas las vistas, tablas y funciones/triggers del esquema en orden inverso a sus dependencias para reiniciar desarrollo desde cero.
DROP VIEW  IF EXISTS v_ventas_historial_completo, v_alertas_vacunacion,
                     v_animales_sobre_promedio, v_animales_sin_vacuna,
                     v_stock_por_especie, v_ventas_resumen, v_ventas_detalle;
DROP TABLE IF EXISTS detalle_ventas, ventas, vacunaciones, animales, configuracion_precios, especies, usuarios CASCADE;
DROP FUNCTION IF EXISTS fn_ventas_anular(), fn_detalle_estado_animal(), fn_detalle_congelar(),
                        fn_vacunaciones_salud(), fn_vacunaciones_proteger_autor(), fn_vacunaciones_validar(),
                        fn_animales_validar(), fn_usuarios_alta(),
                        fn_touch_server_ts(), fn_fecha_local(TIMESTAMPTZ);
