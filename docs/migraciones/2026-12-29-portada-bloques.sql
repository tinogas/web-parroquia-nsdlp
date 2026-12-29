-- ============================================================
-- 2026-12-29 — Orden y visibilidad de los bloques de la portada
--
-- Contenido → Portada. Sin renglones: un bloque que no está en la tabla se
-- muestra en su lugar de siempre. Sin la tabla, la portada sale como antes y
-- solo la pantalla del panel da error. Se puede repetir sin daño.
--
--   mysql.exe -uroot parroquia_nsdlp < docs/migraciones/2026-12-29-portada-bloques.sql
-- ============================================================

CREATE TABLE IF NOT EXISTS portada_bloques (
    clave      VARCHAR(30)       NOT NULL,   -- ver bloques_de_portada()
    visible    TINYINT(1)        NOT NULL DEFAULT 1,
    orden      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME          NULL,
    PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
