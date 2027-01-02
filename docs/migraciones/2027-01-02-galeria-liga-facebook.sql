-- ============================================================
-- 2027-01-02 — Galería: liga al álbum completo en Facebook
--
-- Cada álbum puede llevar la liga de su álbum de Facebook: en el sitio se sube
-- una selección de fotos y un botón lleva a ver todas allá.
--
-- Aplicar con:
--     C:\xampp\mysql\bin\mysql.exe -uroot --default-character-set=utf8mb4 parroquia_nsdlp < docs/migraciones/2027-01-02-galeria-liga-facebook.sql
--
-- No se puede repetir: la segunda vez avisa que la columna ya existe (no daña nada).
-- ============================================================

SET NAMES utf8mb4;

ALTER TABLE galeria_albumes
    ADD COLUMN liga_facebook VARCHAR(500) NULL AFTER portada_id;
