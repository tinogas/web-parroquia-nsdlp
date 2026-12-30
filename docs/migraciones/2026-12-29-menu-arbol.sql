-- ============================================================
-- 2026-12-29 — Menús y submenús en el menú del sitio
--
-- Cada renglón de menu_sitio puede colgar de otro (padre_id). Un menú o
-- submenú es un renglón sin clave y sin pagina_id, solo con su nombre
-- (etiqueta); de él cuelgan secciones, páginas u otro submenú. NULL = va
-- directo en la barra, como hasta ahora.
--
-- Requiere 2026-11-02-menu-del-sitio.sql. Si se repite, falla sin tocar nada.
--
--   mysql.exe -uroot parroquia_nsdlp < docs/migraciones/2026-12-29-menu-arbol.sql
-- ============================================================

ALTER TABLE menu_sitio
    ADD COLUMN padre_id SMALLINT UNSIGNED NULL AFTER pagina_id,
    ADD KEY idx_menu_padre (padre_id),
    ADD CONSTRAINT fk_menu_padre FOREIGN KEY (padre_id) REFERENCES menu_sitio (id) ON DELETE SET NULL;
