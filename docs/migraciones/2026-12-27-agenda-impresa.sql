-- ============================================================
-- 2026-12-27 — Agenda impresa
-- ============================================================
-- Lo que cada evento dice en el cuadernillo que se genera desde
-- Eventos → Agenda impresa (modules/eventos/AgendaImpresa.php).
--
--   texto_impreso     sustituye al texto que se arma solo
--   resaltar_impreso  sale en negritas
--   omitir_impreso    no sale
--
-- Va ANTES que el código. No se puede repetir: la segunda vez falla en el
-- ALTER porque las columnas ya existen, sin tocar nada.

ALTER TABLE eventos
    ADD COLUMN texto_impreso    VARCHAR(400) NULL AFTER cuenta_regresiva,
    ADD COLUMN resaltar_impreso TINYINT(1)   NOT NULL DEFAULT 0 AFTER texto_impreso,
    ADD COLUMN omitir_impreso   TINYINT(1)   NOT NULL DEFAULT 0 AFTER resaltar_impreso;
