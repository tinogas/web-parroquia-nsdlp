-- ============================================================
-- 2026-12-26 — Autorización de eventos antes de publicar
-- ============================================================
-- Un evento pasa por tres estados: borrador, autorizado y publicado. Solo el
-- administrador autoriza, y sin autorización no se publica. Lo que ya estaba
-- publicado queda como autorizado.
--
-- Aplicar con:
--     C:\xampp\mysql\bin\mysql.exe -uroot parroquia_nsdlp < docs/migraciones/2026-12-26-eventos-autorizacion.sql
--
-- Va ANTES que el código. Respaldar antes. No se puede repetir: la segunda vez
-- falla en el ALTER porque las columnas ya existen, sin tocar nada.

ALTER TABLE eventos
    ADD COLUMN autorizado     TINYINT(1)   NOT NULL DEFAULT 0 AFTER publicado,
    ADD COLUMN autorizado_por INT UNSIGNED NULL AFTER autorizado,
    ADD COLUMN autorizado_at  DATETIME     NULL AFTER autorizado_por;

UPDATE eventos SET autorizado = 1 WHERE publicado = 1;
