-- ============================================================
-- 2026-12-30 — Escuela CEFyCAP
--
-- Maestros, alumnos, grados con sus materias, ciclos, inscripciones y
-- calificaciones (E, MB, B, R, NA) para la boleta de cada grado. Crea además
-- la pastoral «CEFyCAP» dentro de Profética, si todavía no existe.
--
-- Aplicar con:
--     C:\xampp\mysql\bin\mysql.exe -uroot --default-character-set=utf8mb4 parroquia_nsdlp < docs/migraciones/2026-12-30-cefycap.sql
--
-- Se puede repetir sin daño.
-- ============================================================

SET NAMES utf8mb4;

INSERT INTO pastorales (pastoral_padre_id, slug, nombre, descripcion_corta, icono, orden, activa, visible_en_menu)
SELECT (SELECT p.id FROM pastorales p WHERE p.slug = 'profetica'),
       'cefycap', 'CEFyCAP', 'Escuela de formación de la parroquia.', 'bi-mortarboard', 20, 1, 0
  FROM DUAL
 WHERE NOT EXISTS (SELECT 1 FROM pastorales x WHERE x.slug = 'cefycap');

CREATE TABLE IF NOT EXISTS cefycap_maestros (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    persona_id  SMALLINT UNSIGNED NULL,
    nombre      VARCHAR(140)      NOT NULL,
    telefono    VARCHAR(20)       NULL,
    email       VARCHAR(150)      NULL,
    activo      TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_cfm_pastoral (pastoral_id),
    UNIQUE KEY uq_cfm_persona (persona_id),
    CONSTRAINT fk_cfm_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_cfm_persona  FOREIGN KEY (persona_id)  REFERENCES personas(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cefycap_alumnos (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    nombre      VARCHAR(140)      NOT NULL,
    telefono    VARCHAR(20)       NULL,
    email       VARCHAR(150)      NULL,
    activo      TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_cfa_pastoral (pastoral_id),
    CONSTRAINT fk_cfa_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cefycap_grados (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    nombre      VARCHAR(80)       NOT NULL,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_cfg_pastoral (pastoral_id),
    CONSTRAINT fk_cfg_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cefycap_materias (
    id       SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    grado_id SMALLINT UNSIGNED NOT NULL,
    nombre   VARCHAR(120)      NOT NULL,
    orden    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo   TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_cfmat_grado (grado_id),
    CONSTRAINT fk_cfmat_grado FOREIGN KEY (grado_id) REFERENCES cefycap_grados(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cefycap_periodos (
    id           SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id  TINYINT UNSIGNED  NOT NULL,
    nombre       VARCHAR(60)       NOT NULL,
    fecha_inicio DATE              NOT NULL,
    fecha_fin    DATE              NOT NULL,
    activo       TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_cfp_pastoral (pastoral_id),
    CONSTRAINT fk_cfp_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quién da cada materia en cada ciclo. Un maestro puede tener varias.
CREATE TABLE IF NOT EXISTS cefycap_periodo_materias (
    periodo_id SMALLINT UNSIGNED NOT NULL,
    materia_id SMALLINT UNSIGNED NOT NULL,
    maestro_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (periodo_id, materia_id),
    CONSTRAINT fk_cfpm_periodo FOREIGN KEY (periodo_id) REFERENCES cefycap_periodos(id) ON DELETE CASCADE,
    CONSTRAINT fk_cfpm_materia FOREIGN KEY (materia_id) REFERENCES cefycap_materias(id) ON DELETE CASCADE,
    CONSTRAINT fk_cfpm_maestro FOREIGN KEY (maestro_id) REFERENCES cefycap_maestros(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un alumno en un grado durante un ciclo: es lo que produce una boleta.
CREATE TABLE IF NOT EXISTS cefycap_inscripciones (
    id            INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    periodo_id    SMALLINT UNSIGNED NOT NULL,
    alumno_id     SMALLINT UNSIGNED NOT NULL,
    grado_id      SMALLINT UNSIGNED NOT NULL,
    observaciones VARCHAR(500)      NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cfi (periodo_id, alumno_id, grado_id),
    CONSTRAINT fk_cfi_periodo FOREIGN KEY (periodo_id) REFERENCES cefycap_periodos(id) ON DELETE CASCADE,
    CONSTRAINT fk_cfi_alumno  FOREIGN KEY (alumno_id)  REFERENCES cefycap_alumnos(id)  ON DELETE CASCADE,
    CONSTRAINT fk_cfi_grado   FOREIGN KEY (grado_id)   REFERENCES cefycap_grados(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Las materias que lleva el alumno en esa inscripción. calificacion NULL =
-- todavía sin calificar.
CREATE TABLE IF NOT EXISTS cefycap_calificaciones (
    inscripcion_id INT UNSIGNED      NOT NULL,
    materia_id     SMALLINT UNSIGNED NOT NULL,
    calificacion   ENUM('E', 'MB', 'B', 'R', 'NA') NULL,
    PRIMARY KEY (inscripcion_id, materia_id),
    CONSTRAINT fk_cfc_inscripcion FOREIGN KEY (inscripcion_id) REFERENCES cefycap_inscripciones(id) ON DELETE CASCADE,
    CONSTRAINT fk_cfc_materia     FOREIGN KEY (materia_id)     REFERENCES cefycap_materias(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
