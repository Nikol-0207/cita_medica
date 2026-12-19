-- ============================================================
-- Flujo de citas por rol:
--   * Recepcionista (y administrador): programa, confirma, reprograma y cancela.
--   * Paciente: programa/cancela sus propias citas, pero NO confirma ni reprograma.
--   * Médico: atiende las citas Confirmadas de su agenda.
-- Idempotente: se puede ejecutar varias veces sobre la misma BD.
-- ============================================================

INSERT INTO permiso (codigo, nombre, descripcion) VALUES
  ('citas.ver',       'Ver citas médicas',   'Consultar el listado de citas según el rol'),
  ('citas.reservar',  'Programar citas',     'Programar y cancelar sus propias citas'),
  ('citas.gestionar', 'Gestionar citas',     'Confirmar, reprogramar y cancelar citas de cualquier paciente')
ON CONFLICT (codigo) DO UPDATE SET descripcion = EXCLUDED.descripcion;

INSERT INTO rol_permiso (id_rol, id_permiso)
SELECT r.id_rol, p.id_permiso
FROM (VALUES
  ('Recepcionista', 'citas.ver'),
  ('Recepcionista', 'citas.reservar'),
  ('Recepcionista', 'citas.gestionar'),
  ('Paciente',      'citas.ver'),
  ('Paciente',      'citas.reservar'),
  ('Medico',        'citas.ver')
) AS v(rol, permiso)
JOIN rol r     ON r.nombre = v.rol
JOIN permiso p ON p.codigo = v.permiso
ON CONFLICT DO NOTHING;

-- El paciente no puede confirmar citas.
DELETE FROM rol_permiso rp
 USING rol r, permiso p
 WHERE rp.id_rol = r.id_rol
   AND rp.id_permiso = p.id_permiso
   AND r.nombre = 'Paciente'
   AND p.codigo = 'citas.gestionar';
