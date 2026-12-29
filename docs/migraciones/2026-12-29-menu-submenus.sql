-- ============================================================
-- 2026-12-29 — Submenús en el menú del sitio
--
-- Las entradas de menu_sitio con el mismo «submenu» se juntan en un desplegable
-- con ese nombre. NULL = va suelta en la barra, como hasta ahora.
--
-- Requiere 2026-11-02-menu-del-sitio.sql. Si se repite, falla sin tocar nada.
--
--   mysql.exe -uroot parroquia_nsdlp < docs/migraciones/2026-12-29-menu-submenus.sql
-- ============================================================

ALTER TABLE menu_sitio ADD COLUMN submenu VARCHAR(60) NULL AFTER etiqueta;
