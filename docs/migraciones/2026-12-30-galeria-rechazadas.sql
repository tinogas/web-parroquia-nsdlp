-- ============================================================
-- 2026-12-30 — Fecha de rechazo de las fotos
--
-- Las fotos rechazadas se borran solas, con sus archivos, 30 días después del
-- rechazo. Para contar el plazo hace falta saber cuándo se rechazaron. Las que
-- ya estaban rechazadas empiezan a contar el día en que se aplica esto.
--
-- Aplicar con:
--     C:\xampp\mysql\bin\mysql.exe -uroot --default-character-set=utf8mb4 parroquia_nsdlp < docs/migraciones/2026-12-30-galeria-rechazadas.sql
--
-- Va ANTES que el código. No se puede repetir: la segunda vez falla porque la
-- columna ya existe, sin tocar nada.
-- ============================================================

ALTER TABLE galeria_imagenes ADD COLUMN rechazado_at DATETIME NULL AFTER motivo_rechazo;

UPDATE galeria_imagenes SET rechazado_at = NOW() WHERE motivo_rechazo IS NOT NULL;
