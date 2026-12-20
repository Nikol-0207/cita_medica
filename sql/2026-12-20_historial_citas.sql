-- ============================================================
-- Permiso para el módulo "Historial de Citas".
--   * Administrador: siempre tiene todos los permisos.
--   * Recepcionista: consulta el listado de pacientes y sus citas.
-- Idempotente: se puede ejecutar varias veces sobre la misma BD.
-- ============================================================

INSERT INTO permiso (codigo, nombre, descripcion) VALUES
  ('historial.ver', 'Ver historial de citas', 'Consultar el listado de pacientes y el historial de sus citas')
ON CONFLICT (codigo) DO UPDATE
   SET nombre = EXCLUDED.nombre,
       descripcion = EXCLUDED.descripcion;

INSERT INTO rol_permiso (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso
FROM rol r
JOIN permiso p ON p.codigo = 'historial.ver'
WHERE r.nombre = 'Recepcionista'
ON CONFLICT DO NOTHING;
