-- ============================================================
-- 2026-12-30 — Cáritas Desayunador
--
-- Equipos de personas del equipo pastoral que llevan el desayuno a los niños
-- del catecismo de San Pío, y el calendario de qué sábado le toca a cada uno.
-- Usa la pastoral «Cáritas Desayunador» (slug `desayunador`), que ya existe.
--
-- Aplicar con:
--     C:\xampp\mysql\bin\mysql.exe -uroot --default-character-set=utf8mb4 parroquia_nsdlp < docs/migraciones/2026-12-30-desayunador.sql
--
-- Se puede repetir sin daño.
-- ============================================================

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS desayunador_equipos (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    nombre      VARCHAR(100)      NOT NULL,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo      TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_dse_pastoral (pastoral_id, orden),
    CONSTRAINT fk_dse_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS desayunador_integrantes (
    equipo_id  SMALLINT UNSIGNED NOT NULL,
    persona_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (equipo_id, persona_id),
    CONSTRAINT fk_dsi_equipo  FOREIGN KEY (equipo_id)  REFERENCES desayunador_equipos(id) ON DELETE CASCADE,
    CONSTRAINT fk_dsi_persona FOREIGN KEY (persona_id) REFERENCES personas(id)            ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un renglón por sábado. equipo_id NULL = ese sábado no hay desayuno.
CREATE TABLE IF NOT EXISTS desayunador_turnos (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    fecha       DATE              NOT NULL,
    equipo_id   SMALLINT UNSIGNED NULL,
    nota        VARCHAR(160)      NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dst_fecha (pastoral_id, fecha),
    CONSTRAINT fk_dst_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_dst_equipo   FOREIGN KEY (equipo_id)   REFERENCES desayunador_equipos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
