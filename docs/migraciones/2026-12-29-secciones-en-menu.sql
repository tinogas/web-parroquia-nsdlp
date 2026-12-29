-- ============================================================
-- 2026-12-29 — Un solo lugar para mostrar u ocultar secciones
--
-- Configuración → Secciones del sitio solo tenía el interruptor de Cursos
-- (cursos_activo), y Contenido → Menú del sitio ya lo hacía para las ocho
-- secciones. Desde ahora manda menu_sitio.visible. Si Cursos estaba apagado en
-- Configuración, queda apagado en el menú; después se borra la clave.
--
-- Requiere 2026-11-02-menu-del-sitio.sql. Se puede repetir sin daño.
--
--   mysql.exe -uroot parroquia_nsdlp < docs/migraciones/2026-12-29-secciones-en-menu.sql
-- ============================================================

UPDATE menu_sitio
   SET visible = 0, updated_at = NOW()
 WHERE clave = 'cursos'
   AND EXISTS (SELECT 1 FROM configuracion WHERE clave = 'cursos_activo' AND valor <> '1');

DELETE FROM configuracion WHERE clave = 'cursos_activo';
