-- ============================================================
-- 2026-12-29 — Álbumes de fotos y autorización del administrador
--
-- La galería pasa de ser una lista de fotos sueltas a álbumes, uno por
-- actividad y con su pastoral. El coordinador sube y publica; cada foto la
-- autoriza el administrador antes de verse en el sitio.
--
-- Las fotos que ya existen pasan a un álbum general, «Galería parroquial», y
-- las que hoy se ven (publicadas y con autorización de uso) quedan
-- autorizadas, para que no desaparezcan. La columna publicada deja de usarse.
--
-- Aplicar con:
--     C:\xampp\mysql\bin\mysql.exe -uroot --default-character-set=utf8mb4 parroquia_nsdlp < docs/migraciones/2026-12-29-galeria-albumes.sql
--
-- Va ANTES que el código. Respaldar antes. No se puede repetir: la segunda vez
-- falla en el CREATE TABLE porque la tabla ya existe, sin tocar nada.
-- ============================================================

SET NAMES utf8mb4;

CREATE TABLE galeria_albumes (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    titulo      VARCHAR(140)     NOT NULL,
    slug        VARCHAR(120)     NOT NULL,
    descripcion TEXT             NULL,
    fecha       DATE             NOT NULL,
    pastoral_id TINYINT UNSIGNED NULL,
    portada_id  INT UNSIGNED     NULL,
    publicado   TINYINT(1)       NOT NULL DEFAULT 0,
    usuario_id  INT UNSIGNED     NULL,
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_galalb_slug (slug),
    KEY idx_galalb_pastoral (pastoral_id),
    CONSTRAINT fk_galalb_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id)       ON DELETE SET NULL,
    CONSTRAINT fk_galalb_portada  FOREIGN KEY (portada_id)  REFERENCES galeria_imagenes(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE galeria_imagenes
    ADD COLUMN album_id       INT UNSIGNED NULL AFTER id,
    ADD COLUMN miniatura      VARCHAR(255) NULL AFTER archivo,
    ADD COLUMN autorizado     TINYINT(1)   NOT NULL DEFAULT 0 AFTER autorizacion_imagen,
    ADD COLUMN autorizado_por INT UNSIGNED NULL AFTER autorizado,
    ADD COLUMN autorizado_at  DATETIME     NULL AFTER autorizado_por,
    ADD COLUMN motivo_rechazo VARCHAR(300) NULL AFTER autorizado_at,
    ADD KEY idx_gal_album (album_id),
    ADD CONSTRAINT fk_gal_album FOREIGN KEY (album_id) REFERENCES galeria_albumes(id) ON DELETE CASCADE;

-- El álbum general solo se crea si hay fotos que meterle.
INSERT INTO galeria_albumes (titulo, slug, fecha, publicado)
SELECT 'Galería parroquial', 'galeria-parroquial', DATE(MIN(created_at)),
       MAX(publicada = 1 AND autorizacion_imagen = 1)
  FROM galeria_imagenes
HAVING COUNT(*) > 0;

UPDATE galeria_imagenes
   SET album_id = (SELECT id FROM galeria_albumes WHERE slug = 'galeria-parroquial')
 WHERE album_id IS NULL;

UPDATE galeria_imagenes
   SET autorizado = 1, autorizado_at = NOW()
 WHERE publicada = 1 AND autorizacion_imagen = 1;
