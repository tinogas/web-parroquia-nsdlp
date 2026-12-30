-- ============================================================
-- 2026-12-29 — Contador de visitas
--
-- Un renglón por día con dos cuentas: personas distintas y páginas vistas. No
-- se guardan direcciones IP: para no contar dos veces a la misma persona en un
-- día se anota una huella con una sal que cambia cada día, y las huellas y la
-- sal de días anteriores se borran solas.
--
-- Lo de antes del 1 de enero de 2027 son pruebas: desde ese día el sitio y el
-- panel lo ignoran (VISITAS_INICIO en config/app.php). No hay que borrar nada;
-- si aun así se quiere vaciar:
--     TRUNCATE TABLE visitas_dia; TRUNCATE TABLE visitas_huellas;
--
-- Aplicar con:
--     C:\xampp\mysql\bin\mysql.exe -uroot parroquia_nsdlp < docs/migraciones/2026-12-29-visitas.sql
--
-- Se puede repetir sin daño.
-- ============================================================

CREATE TABLE IF NOT EXISTS visitas_dia (
    fecha    DATE         NOT NULL,
    personas INT UNSIGNED NOT NULL DEFAULT 0,
    vistas   INT UNSIGNED NOT NULL DEFAULT 0,
    sal      CHAR(32)     NULL,
    PRIMARY KEY (fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS visitas_huellas (
    fecha  DATE     NOT NULL,
    huella CHAR(64) NOT NULL,
    PRIMARY KEY (fecha, huella)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
