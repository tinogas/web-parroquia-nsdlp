-- ============================================================
-- 2026-12-25 — Video de Facebook en los avisos
-- ============================================================
-- Un aviso puede llevar la liga de un video de Facebook. Si además está
-- destacado y es general (sin pastoral), sale en la portada como «Mensaje del
-- párroco» mientras esté vigente. El video no se guarda en el hosting.
--
-- Aplicar con:
--     C:\xampp\mysql\bin\mysql.exe -uroot parroquia_nsdlp < docs/migraciones/2026-12-25-avisos-video.sql
--
-- Va ANTES que el código. Solo agrega columnas. No se puede repetir: la segunda
-- vez falla en el ALTER porque ya existen, sin tocar nada.

ALTER TABLE avisos
    ADD COLUMN video_url      VARCHAR(500) NULL AFTER imagen,
    ADD COLUMN video_vertical TINYINT(1)   NOT NULL DEFAULT 0 AFTER video_url;
