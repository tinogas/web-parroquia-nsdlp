-- ============================================================
-- Parroquia Nuestra Señora de la Paz
-- Script de instalación MySQL / MariaDB  (archivo único acumulativo)
-- ============================================================
--
-- INSTALACIÓN EN LOCAL (XAMPP):
--
--   1. En phpMyAdmin crea la base de datos:
--        CREATE DATABASE parroquia_nsdlp
--          CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
--   2. Importa este archivo en esa base de datos
--   3. Copia config/database.example.php como config/database.php y ajústalo
--   4. Crea un archivo vacío config/instalar.txt, que enciende el instalador
--   5. Abre http://localhost/WebParroquia/setup.php y crea el administrador;
--      al terminar, el instalador se apaga solo
--
-- INSTALACIÓN EN CPANEL: ver docs/DESPLIEGUE.md
--
-- NOTA: mientras el sitio no esté en producción no hay migraciones. Este
-- archivo se mantiene sincronizado con el esquema real y se reimporta desde
-- cero al cerrar cada etapa. Ver docs/BASE-DE-DATOS.md
--
-- ============================================================

SET NAMES utf8mb4;
SET foreign_key_checks = 0;

-- ------------------------------------------------------------
-- NÚCLEO Y SEGURIDAD
-- ------------------------------------------------------------

-- persona_id ata la cuenta a su ficha del equipo pastoral, que es el registro
-- principal: de ahí salen el organigrama y las cuentas, y de ahí vienen el
-- nombre, el teléfono y la foto (la cuenta guarda copia y PersonaModel la
-- refresca al guardar la ficha). Es NULL para las cuentas que no deben
-- aparecer en el directorio público, como la del administrador. UNIQUE: una
-- persona, una cuenta. FK a personas, creada más abajo en este script.
CREATE TABLE IF NOT EXISTS usuarios (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    persona_id    SMALLINT UNSIGNED NULL,
    nombre        VARCHAR(120) NOT NULL,
    email         VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    -- El rol dice QUÉ puede hacer; las pastorales y sedes asignadas, SOBRE QUÉ.
    -- Hubo seis roles con la pastoral en el nombre (admin_mesc, consulta_lector…)
    -- y se retiraron: no sabían distinguir a tres coordinadoras de catequesis,
    -- una por comunidad. Ver docs/ARQUITECTURA.md
    rol           ENUM('admin','editor','secretaria',
                       'coordinador','coordinador_general','consulta')
                  NOT NULL DEFAULT 'coordinador',
    foto          VARCHAR(255) NULL,
    telefono      VARCHAR(20)  NULL,
    activo        TINYINT(1)   NOT NULL DEFAULT 1,
    ultimo_acceso DATETIME     NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usr_email (email),
    UNIQUE KEY uq_usr_persona (persona_id),
    KEY idx_usr_rol (rol, activo),
    CONSTRAINT fk_usr_persona FOREIGN KEY (persona_id) REFERENCES personas(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pivote: un coordinador puede administrar más de una pastoral a la vez (es
-- lo habitual, no la excepción), así que es una tabla propia y no una columna
-- pastoral_id en usuarios. FK real a pastorales, creada más abajo en este
-- mismo script.
CREATE TABLE IF NOT EXISTS usuarios_pastorales (
    usuario_id  INT UNSIGNED     NOT NULL,
    pastoral_id TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (usuario_id, pastoral_id),
    CONSTRAINT fk_up_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)   ON DELETE CASCADE,
    CONSTRAINT fk_up_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Las sedes en las que trabaja, que acotan sus pastorales: la otra mitad del
-- alcance. NINGUNA fila = todas las sedes, al revés que usuarios_pastorales
-- (ninguna fila = nada), y así se representa una coordinación general.
--
-- Ojo con los respaldos anteriores a la revisión de alcance: entonces esta
-- tabla decía "administra el centro completo" y AÑADÍA todas las pastorales de
-- esa sede. Ver docs/ARQUITECTURA.md. FK a centros, creada más abajo.
CREATE TABLE IF NOT EXISTS usuarios_centros (
    usuario_id INT UNSIGNED      NOT NULL,
    centro_id  SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (usuario_id, centro_id),
    CONSTRAINT fk_uc_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_uc_centro  FOREIGN KEY (centro_id)  REFERENCES centros(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Perfiles adicionales de acceso: una persona con dos responsabilidades de
-- nivel distinto a la vez (coordina una pastoral, solo consulta otra) sin
-- necesitar una segunda cuenta —usuarios.persona_id es UNIQUE a propósito,
-- ver arriba—. Cada fila es "un rol distinto sobre UNA pastoral distinta"; no
-- hay pivote propio (a diferencia de usuarios_pastorales/usuarios_centros)
-- porque nadie necesita hoy que un solo perfil adicional cubra varias
-- pastorales a la vez: si fuera el mismo nivel, esa pastoral se agrega al
-- checklist normal de la cuenta. Ver Auth::intentarLogin() y
-- docs/ARQUITECTURA.md.
--
-- rol se restringe en código a ROLES_CON_ALCANCE_PASTORAL (nunca
-- admin/editor/secretaría: un perfil adicional con alcance global sería
-- indistinguible de cambiar el rol principal de la cuenta).
-- centro_id NULL = todas las sedes, misma semántica que usuarios_centros.
CREATE TABLE IF NOT EXISTS usuarios_perfiles (
    id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    usuario_id  INT UNSIGNED      NOT NULL,
    nombre      VARCHAR(80)       NOT NULL,
    rol         ENUM('coordinador','coordinador_general','consulta') NOT NULL,
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    centro_id   SMALLINT UNSIGNED NULL,
    activo      TINYINT(1)        NOT NULL DEFAULT 1,
    created_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_uperf_usuario (usuario_id, activo),
    CONSTRAINT fk_uperf_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)   ON DELETE CASCADE,
    CONSTRAINT fk_uperf_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_uperf_centro   FOREIGN KEY (centro_id)   REFERENCES centros(id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Bitácora de acciones. Registra escrituras y también CONSULTAS de datos
-- personales, que es lo que permite responder a una solicitud de acceso.
-- Ver docs/PRIVACIDAD.md
--
-- admin_real_id: si la acción ocurrió durante una impersonación ("Usar
-- como…"), aquí queda el administrador real detrás del teclado; usuario_id
-- ya guarda la identidad efectiva de la sesión en ese momento (la de la
-- cuenta impersonada). Permite distinguir "lo hizo la secretaria" de "lo
-- hizo el admin actuando como la secretaria". NULL en el uso normal, sin
-- impersonación.
CREATE TABLE IF NOT EXISTS auditoria (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id    INT UNSIGNED    NULL,
    admin_real_id INT UNSIGNED    NULL,
    accion        VARCHAR(40)     NOT NULL,
    tabla_ref     VARCHAR(60)     NULL,
    registro_id   INT UNSIGNED    NULL,
    ip            VARCHAR(45)     NULL,
    descripcion   VARCHAR(255)    NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_aud_usuario (usuario_id),
    KEY idx_aud_fecha   (created_at),
    KEY idx_aud_tabla   (tabla_ref, registro_id),
    CONSTRAINT fk_aud_admin_real FOREIGN KEY (admin_real_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial de respaldos Y restauraciones de la base de datos
-- (modules/respaldos). El archivo .sql vive en backups/, fuera del control de
-- versiones; esta tabla es lo que permite listarlos, descargarlos y
-- borrarlos desde el panel. usuario_id sin desnormalizar el nombre: se une
-- con usuarios, igual que auditoria.
--
-- tipo distingue una fila "respaldo" (generó un .sql nuevo) de una fila
-- "restauracion" (ejecutó sobre la base uno ya existente); en una fila de
-- restauración, archivo es el .sql que se restauró, y notas anota el nombre
-- del respaldo de seguridad automático tomado justo antes, por si hay que
-- revertir. num_registros se reutiliza para el número de sentencias SQL
-- ejecutadas cuando tipo='restauracion'.
CREATE TABLE IF NOT EXISTS respaldos_log (
    id            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    tipo          ENUM('respaldo','restauracion') NOT NULL DEFAULT 'respaldo',
    archivo       VARCHAR(180)    NOT NULL,
    tamano_bytes  BIGINT UNSIGNED NULL,
    num_tablas    SMALLINT UNSIGNED NULL,
    num_registros INT UNSIGNED    NULL,
    usuario_id    INT UNSIGNED    NULL,
    estado        ENUM('completado','error') NOT NULL DEFAULT 'completado',
    notas         VARCHAR(255)    NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_rlog_fecha (created_at),
    CONSTRAINT fk_rlog_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Datos globales de la parroquia, en pares clave/valor. Las claves se siembran
-- aquí y el panel solo edita el valor: son las que las vistas esperan encontrar.
CREATE TABLE IF NOT EXISTS configuracion (
    id    SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    clave VARCHAR(60)       NOT NULL,
    valor TEXT              NULL,
    grupo VARCHAR(30)       NOT NULL DEFAULT 'general',
    PRIMARY KEY (id),
    UNIQUE KEY uq_cfg_clave (clave),
    KEY idx_cfg_grupo (grupo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- CONTENIDO EDITABLE
-- ------------------------------------------------------------

-- Textos largos anclados a zonas fijas del sitio. El panel edita el título, el
-- contenido y la imagen, pero NO puede crear ni borrar claves: son las anclas
-- que las vistas esperan encontrar. Ver docs/ARQUITECTURA.md
CREATE TABLE IF NOT EXISTS bloques_contenido (
    id              SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    clave           VARCHAR(60)       NOT NULL,
    zona            VARCHAR(40)       NOT NULL DEFAULT 'general',
    titulo          VARCHAR(160)      NULL,
    descripcion     VARCHAR(255)      NULL,
    contenido       MEDIUMTEXT        NULL,
    imagen          VARCHAR(255)      NULL,
    orden           SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo          TINYINT(1)        NOT NULL DEFAULT 1,
    actualizado_por INT UNSIGNED      NULL,
    updated_at      DATETIME          NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_blq_clave (clave),
    KEY idx_blq_zona (zona, orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Páginas libres con dirección propia. Aquí vive el aviso de privacidad.
CREATE TABLE IF NOT EXISTS paginas (
    id               SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug             VARCHAR(120)      NOT NULL,
    titulo           VARCHAR(160)      NOT NULL,
    contenido        MEDIUMTEXT        NULL,
    meta_descripcion VARCHAR(200)      NULL,
    en_menu          TINYINT(1)        NOT NULL DEFAULT 0,
    orden            SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    publicada        TINYINT(1)        NOT NULL DEFAULT 0,
    actualizado_por  INT UNSIGNED      NULL,
    created_at       DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME          NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pag_slug (slug),
    KEY idx_pag_menu (en_menu, orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Menú del sitio: un renglón por entrada —sección fija (clave = módulo
-- público) o página libre (pagina_id)— con su orden, si se muestra y un
-- nombre opcional. Los menús y submenús son renglones sin clave ni página;
-- padre_id dice de cuál cuelga cada uno. Inicio y Contacto no están: son fijos. Se administra en
-- Contenido → Menú del sitio. Ver docs/migraciones/2026-11-02-menu-del-sitio.sql
CREATE TABLE IF NOT EXISTS menu_sitio (
    id         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    clave      VARCHAR(30)       NULL,
    pagina_id  SMALLINT UNSIGNED NULL,
    padre_id   SMALLINT UNSIGNED NULL,
    etiqueta   VARCHAR(60)       NULL,
    visible    TINYINT(1)        NOT NULL DEFAULT 1,
    orden      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME          NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_menu_clave (clave),
    UNIQUE KEY uq_menu_pagina (pagina_id),
    KEY idx_menu_orden (orden),
    KEY idx_menu_padre (padre_id),
    CONSTRAINT fk_menu_pagina FOREIGN KEY (pagina_id) REFERENCES paginas (id) ON DELETE CASCADE,
    CONSTRAINT fk_menu_padre FOREIGN KEY (padre_id) REFERENCES menu_sitio (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Orden y visibilidad de los bloques de la portada (Contenido → Portada).
CREATE TABLE IF NOT EXISTS portada_bloques (
    clave      VARCHAR(30)       NOT NULL,   -- ver bloques_de_portada()
    visible    TINYINT(1)        NOT NULL DEFAULT 1,
    orden      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME          NULL,
    PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO menu_sitio (clave, orden) VALUES
    ('nosotros', 10), ('horarios', 20), ('sacramentos', 30), ('pastorales', 40),
    ('cursos', 50), ('avisos', 60), ('eventos', 70), ('galeria', 80);

-- El evangelio del día y la reflexión del párroco, por separado. Una fila por
-- fecha (UNIQUE), para que "el de hoy" sea un WHERE fecha = CURDATE() trivial
-- y no puedan quedar dos capturados el mismo día por accidente.
--
-- `evangelio` es obligatorio —es lo que le da sentido a la fila—, `reflexion`
-- no: un día puede publicarse solo la lectura, sin que el párroco haya tenido
-- tiempo de escribir su reflexión, y agregarla después no obliga a despublicar
-- nada mientras tanto.
--
-- Sin `slug` ni `orden`: se identifica por `fecha`, no por una URL de detalle
-- con título libre —mismo caso que `bloques_contenido`/`configuracion` con
-- `clave`—, y el orden ya lo da la propia fecha. Un solo `publicado`, no el
-- escalón interno/público de avisos y cursos: esto no es contenido por
-- pastoral, es de toda la parroquia o no es de nadie.
CREATE TABLE IF NOT EXISTS evangelios_dia (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    fecha       DATE              NOT NULL,
    evangelio   MEDIUMTEXT        NOT NULL,
    reflexion   MEDIUMTEXT        NULL,
    publicado   TINYINT(1)        NOT NULL DEFAULT 0,
    usuario_id  INT UNSIGNED      NULL,
    created_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME          NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_evd_fecha (fecha),
    KEY idx_evd_publicado (publicado, fecha),
    CONSTRAINT fk_evd_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Diapositivas de la portada. No van a ser muchas: id pequeño a propósito.
CREATE TABLE IF NOT EXISTS carrusel (
    id       TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    imagen   VARCHAR(255)     NOT NULL,
    titulo   VARCHAR(120)     NULL,
    subtitulo VARCHAR(200)    NULL,
    enlace   VARCHAR(255)     NULL,
    orden    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo   TINYINT(1)       NOT NULL DEFAULT 1,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Galería de fotografías, por álbumes. Una foto llega al sitio solo si su álbum
-- está publicado, consta la autorización de uso de las personas
-- (autorizacion_imagen) y además la autorizó el administrador (autorizado).
-- Ver docs/PRIVACIDAD.md
--
-- album_id, evento_id y pastoral_id llevan FK real: esas tablas se crean en
-- este mismo script. MariaDB permite declarar una FK hacia una tabla que aún
-- no existe mientras foreign_key_checks esté en 0, como ocurre en todo este
-- script; se comprobó empíricamente antes de confiar en ello.
--
-- publicada ya no se usa (publicar es del álbum); se conserva para que una base
-- migrada y una recién instalada tengan el mismo esquema.
CREATE TABLE IF NOT EXISTS galeria_imagenes (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    album_id            INT UNSIGNED NULL,
    archivo             VARCHAR(255) NOT NULL,
    miniatura           VARCHAR(255) NULL,
    titulo              VARCHAR(140) NULL,
    alt_texto           VARCHAR(160) NULL,
    pastoral_id         TINYINT UNSIGNED NULL,
    evento_id           INT UNSIGNED NULL,
    autorizacion_imagen TINYINT(1)   NOT NULL DEFAULT 0,
    autorizado          TINYINT(1)   NOT NULL DEFAULT 0,
    autorizado_por      INT UNSIGNED NULL,
    autorizado_at       DATETIME     NULL,
    motivo_rechazo      VARCHAR(300) NULL,
    rechazado_at        DATETIME     NULL,
    orden               SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    publicada           TINYINT(1)   NOT NULL DEFAULT 0,
    usuario_id          INT UNSIGNED NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_gal_album (album_id),
    KEY idx_gal_pastoral (pastoral_id),
    KEY idx_gal_evento (evento_id),
    CONSTRAINT fk_gal_album    FOREIGN KEY (album_id)    REFERENCES galeria_albumes(id) ON DELETE CASCADE,
    CONSTRAINT fk_gal_evento   FOREIGN KEY (evento_id)   REFERENCES eventos(id)    ON DELETE SET NULL,
    CONSTRAINT fk_gal_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- pastoral_id NULL = álbum general de la parroquia.
CREATE TABLE IF NOT EXISTS galeria_albumes (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    titulo      VARCHAR(140)     NOT NULL,
    slug        VARCHAR(120)     NOT NULL,
    descripcion TEXT             NULL,
    fecha       DATE             NOT NULL,
    pastoral_id TINYINT UNSIGNED NULL,
    portada_id  INT UNSIGNED     NULL,
    liga_facebook VARCHAR(500)   NULL,      -- álbum completo en Facebook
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

-- Contador de visitas: un renglón por día. No guarda direcciones IP; las
-- huellas y la sal de días anteriores se borran solas. Ver docs/PRIVACIDAD.md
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

-- ------------------------------------------------------------
-- COMUNICACIÓN
-- ------------------------------------------------------------

-- Boletín semanal y noticias. publicado arranca en 0: todo entra como
-- borrador. pastoral_id NULL significa aviso parroquial global, que un
-- coordinador nunca podrá tocar. FK real a pastorales: se crea más abajo, en
-- este mismo script.
--
-- Vigencia (issue #3): fecha_publicacion ya funcionaba como "visible desde"
-- (una fecha futura no se muestra hasta llegar ese día); vigente_hasta es el
-- "visible hasta" que faltaba. Con las dos, un aviso se publica y despublica
-- solo según su ventana de vigencia, sin que nadie tenga que tocar el flag
-- publicado dos veces. NULL en vigente_hasta = sin fecha de baja.
CREATE TABLE IF NOT EXISTS avisos (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug              VARCHAR(160) NOT NULL,
    titulo            VARCHAR(200) NOT NULL,
    resumen           VARCHAR(300) NULL,
    contenido         MEDIUMTEXT   NULL,
    imagen            VARCHAR(255) NULL,
    -- Liga de un video de Facebook; el archivo no vive en el hosting.
    video_url         VARCHAR(500) NULL,
    video_vertical    TINYINT(1)   NOT NULL DEFAULT 0,
    tipo              ENUM('noticia','boletin','comunicado') NOT NULL DEFAULT 'noticia',
    archivo_pdf       VARCHAR(255) NULL,
    pastoral_id       TINYINT UNSIGNED NULL,
    fecha_publicacion DATE         NOT NULL,
    vigente_hasta     DATE         NULL,
    destacado         TINYINT(1)   NOT NULL DEFAULT 0,
    -- Dos escalones, no uno: publicado_interno lo hace visible dentro del
    -- panel a los miembros de su pastoral (y a los de sus pastorales hijas si
    -- se publica en una Comisión), y publicado lo saca al sitio web. El
    -- segundo exige el primero — eso es lo que garantiza chk_avi_escalon, y
    -- no solo el controlador, porque hay guiones sueltos que escriben
    -- publicado por SQL directo. publicado_interno_at se sella cuando el flag
    -- pasa de 0 a 1: ni created_at (un borrador puede pasar semanas sin
    -- publicarse) ni fecha_publicacion (es un "visible desde" que escribe la
    -- persona) dicen cuándo se publicó de verdad, y hace falta saberlo para
    -- ordenar las novedades del panel y marcarlas como nuevas.
    publicado_interno    TINYINT(1) NOT NULL DEFAULT 0,
    publicado_interno_at DATETIME   NULL,
    publicado         TINYINT(1)   NOT NULL DEFAULT 0,
    vistas            INT UNSIGNED NOT NULL DEFAULT 0,
    usuario_id        INT UNSIGNED NULL,
    created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME     NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_avi_slug (slug),
    KEY idx_avi_pub (publicado, fecha_publicacion),
    KEY idx_avi_interno (publicado_interno, publicado_interno_at),
    KEY idx_avi_pastoral (pastoral_id),
    CONSTRAINT fk_avi_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE SET NULL,
    CONSTRAINT chk_avi_escalon CHECK (publicado = 0 OR publicado_interno = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quién ha leído cada aviso, para el contador de la campana de la barra: baja
-- al abrir uno y no vuelve a subir. Sin esta tabla lo único que había era la
-- etiqueta «Nuevo» del panel, que se decide contra `usuario_acceso_anterior`
-- —sirve para no volver a señalar lo de siempre, pero no es una lectura—, y un
-- contador con ese criterio se quedaría encendido toda la sesión aunque la
-- persona los hubiera abierto uno por uno.
--
-- Sin `id` propio: la fila ES el par (aviso, usuario). Con la clave primaria
-- compuesta, marcar leído dos veces no duplica nada y no hay que consultar
-- antes de escribir. Ver docs/migraciones/2026-09-04-avisos-sin-leer.sql
CREATE TABLE IF NOT EXISTS aviso_lecturas (
    aviso_id   INT UNSIGNED NOT NULL,
    usuario_id INT UNSIGNED NOT NULL,
    leido_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (aviso_id, usuario_id),
    KEY idx_avl_usuario (usuario_id),
    CONSTRAINT fk_avl_aviso   FOREIGN KEY (aviso_id)   REFERENCES avisos(id)   ON DELETE CASCADE,
    CONSTRAINT fk_avl_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Fecha concreta, no recurrencia: lo que se repite cada semana vive en
-- horarios, no aquí. color alimenta el calendario del sitio público.
--
-- pastoral_id dice QUIÉN lo organiza y centro_id DÓNDE. Las dos juntas son el
-- alcance: la catequesis de Jesús el Señor y la de la sede son el mismo equipo
-- en dos comunidades, y cada coordinadora administra la suya. NULL en centro_id
-- = evento de toda la parroquia. Ver docs/ARQUITECTURA.md, "Alcance por sede".
CREATE TABLE IF NOT EXISTS eventos (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug         VARCHAR(160) NOT NULL,
    titulo       VARCHAR(200) NOT NULL,
    descripcion  MEDIUMTEXT   NULL,
    imagen       VARCHAR(255) NULL,
    lugar        VARCHAR(160) NULL,
    fecha_inicio DATETIME     NOT NULL,
    fecha_fin    DATETIME     NULL,
    todo_el_dia  TINYINT(1)   NOT NULL DEFAULT 0,
    pastoral_id  TINYINT UNSIGNED NULL,
    centro_id    SMALLINT UNSIGNED NULL,
    color        VARCHAR(7)   NULL,
    publicado    TINYINT(1)   NOT NULL DEFAULT 0,
    -- Sin autorización del administrador no se publica.
    autorizado     TINYINT(1)   NOT NULL DEFAULT 0,
    autorizado_por INT UNSIGNED NULL,
    autorizado_at  DATETIME     NULL,
    -- Los marcan solo los roles con alcance global. destacado: estrella en la
    -- agenda de la portada desde 60 días antes. cuenta_regresiva: franja con
    -- los días que faltan. Ver docs/ARQUITECTURA.md, "La portada".
    destacado        TINYINT(1) NOT NULL DEFAULT 0,
    cuenta_regresiva TINYINT(1) NOT NULL DEFAULT 0,
    -- El cuadernillo impreso. Ver modules/eventos/AgendaImpresa.php
    texto_impreso    VARCHAR(400) NULL,
    resaltar_impreso TINYINT(1)   NOT NULL DEFAULT 0,
    omitir_impreso   TINYINT(1)   NOT NULL DEFAULT 0,
    usuario_id   INT UNSIGNED NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_eve_slug (slug),
    KEY idx_eve_fecha (fecha_inicio),
    KEY idx_eve_pub (publicado, fecha_inicio),
    KEY idx_eve_pastoral (pastoral_id),
    KEY idx_eve_centro (centro_id),
    CONSTRAINT fk_eve_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE SET NULL,
    CONSTRAINT fk_eve_centro   FOREIGN KEY (centro_id)   REFERENCES centros(id)    ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avisos de la campanita sobre eventos (modules/eventos/NotificacionModel.php).
CREATE TABLE IF NOT EXISTS notificaciones (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    usuario_id  INT UNSIGNED     NOT NULL,
    tipo        ENUM('nuevo','revision','autorizado','publicado') NOT NULL,
    -- NULL cuando el aviso resume varios eventos de una sola vez.
    evento_id   INT UNSIGNED     NULL,
    pastoral_id TINYINT UNSIGNED NULL,
    titulo      VARCHAR(200)     NOT NULL,
    detalle     VARCHAR(300)     NOT NULL,
    leida_at    DATETIME         NULL,
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_not_usuario (usuario_id, leida_at),
    CONSTRAINT fk_not_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE,
    CONSTRAINT fk_not_evento  FOREIGN KEY (evento_id)  REFERENCES eventos(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Mensajes del formulario de contacto. Contienen datos personales de quien
-- escribe, así que guardan la constancia de consentimiento. Ver docs/PRIVACIDAD.md
CREATE TABLE IF NOT EXISTS mensajes_contacto (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre         VARCHAR(140) NOT NULL,
    email          VARCHAR(150) NULL,
    telefono       VARCHAR(20)  NULL,
    asunto         VARCHAR(160) NULL,
    mensaje        TEXT         NOT NULL,
    ip             VARCHAR(45)  NULL,
    leido          TINYINT(1)   NOT NULL DEFAULT 0,
    respondido     TINYINT(1)   NOT NULL DEFAULT 0,
    nota_interna   VARCHAR(255) NULL,
    atendido_por   INT UNSIGNED NULL,
    consentimiento TINYINT(1)   NOT NULL DEFAULT 0,
    aviso_version  VARCHAR(20)  NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_msg_leido (leido, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Control de frecuencia de los formularios públicos. Es la única tabla que se
-- borra de verdad: solo sirve para contar los envíos de la última hora.
CREATE TABLE IF NOT EXISTS intentos_formulario (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip         VARCHAR(45)  NOT NULL,
    formulario VARCHAR(40)  NOT NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_int_ip (ip, formulario, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- PARROQUIA
-- ------------------------------------------------------------

-- La sede parroquial y los centros que dependen de ella, en un solo catálogo:
-- "sede" y "centro" son el mismo tipo de dato, distinguidos por tipo. Sin
-- tabla aparte para la sede -hoy hay una sola, pero forzar esa cardinalidad
-- en el esquema es una regla que nadie pidió.
CREATE TABLE IF NOT EXISTS centros (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipo        ENUM('sede','centro') NOT NULL DEFAULT 'centro',
    nombre      VARCHAR(150)      NOT NULL,
    direccion   VARCHAR(255)      NULL,
    telefono    VARCHAR(20)       NULL,
    descripcion TEXT              NULL,
    imagen      VARCHAR(255)      NULL,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo      TINYINT(1)        NOT NULL DEFAULT 1,
    created_at  DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_cen_tipo (tipo, activo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO centros (tipo, nombre, orden) VALUES
    ('sede',   'Parroquia Nuestra Señora de la Paz', 10),
    ('centro', 'San Pío de Pietrelcina',             20),
    ('centro', 'Jesús el Señor',                     30);

-- Párroco, vicarios, diáconos, religiosos, laicos y personal. Borrado lógico:
-- se desactivan (dejaron el cargo), no se borran. Un delete real sí está
-- permitido para corregir un alta por error (organigrama_nodos.persona_id
-- queda en NULL automáticamente por el ON DELETE SET NULL de su FK).
CREATE TABLE IF NOT EXISTS personas (
    id         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre     VARCHAR(140)      NOT NULL,
    -- cargo: el que SE MUESTRA, calculado (PersonaModel::recalcularCargo()):
    -- cargo_general si lo hay y, si no, el más alto de sus cargos por
    -- pastoral. cargo_general: el que se escribe en la ficha, opcional. Ver
    -- docs/migraciones/2026-11-20-cargo-general-aparte.sql
    cargo      VARCHAR(100)      NULL,
    cargo_general VARCHAR(100)   NULL,
    tipo       ENUM('parroco','vicario','diacono','religioso','laico','staff')
                                 NOT NULL DEFAULT 'laico',
    semblanza  TEXT              NULL,
    foto       VARCHAR(255)      NULL,
    email      VARCHAR(150)      NULL,
    telefono   VARCHAR(20)       NULL,
    -- Solo mes y día importan (avisar cumpleaños en el panel de inicio); el
    -- año viaja igual porque DATE no permite guardar uno sin el otro, pero no
    -- se muestra ni se usa para calcular edad.
    fecha_nacimiento DATE         NULL,
    orden      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo     TINYINT(1)        NOT NULL DEFAULT 1,
    -- Quién entra al directorio telefónico impreso: una casilla aparte y no
    -- "todo activo", porque el directorio es para altos mandos y cargos
    -- importantes del organigrama, no para todo el equipo pastoral. Ver
    -- docs/migraciones/2026-09-13-directorio-telefonico.sql
    en_directorio TINYINT(1)     NOT NULL DEFAULT 0,
    created_at DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_per_tipo (tipo, orden)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pivote: una misma persona del equipo pastoral suele llevar más de una
-- pastoral a la vez (catequesis y liturgia, por ejemplo), igual que ya pasa
-- con usuarios_pastorales. FK real a pastorales, creada más abajo.
--
-- cargo es el de esa persona EN ESA pastoral (Zulema: Coordinadora General en
-- Profética, Ministro en MESC). Opcional: vacío, vale personas.cargo, el que
-- se muestra de esa persona. Es un título, no la coordinación —esa es
-- pastoral_coordinadores—. Ver docs/migraciones/2026-11-16-cargo-por-pastoral.sql
CREATE TABLE IF NOT EXISTS persona_pastorales (
    persona_id  SMALLINT UNSIGNED NOT NULL,
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    cargo       VARCHAR(100)      NULL,
    PRIMARY KEY (persona_id, pastoral_id),
    CONSTRAINT fk_pp_persona  FOREIGN KEY (persona_id)  REFERENCES personas(id)   ON DELETE CASCADE,
    CONSTRAINT fk_pp_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pivote análogo, pero por centro/sede: alguien del equipo puede estar
-- adscrito a más de un centro (igual que usuarios_centros para el rol
-- coordinador). FK real a centros, creada más abajo.
CREATE TABLE IF NOT EXISTS persona_centros (
    persona_id SMALLINT UNSIGNED NOT NULL,
    centro_id  SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (persona_id, centro_id),
    CONSTRAINT fk_pc_persona FOREIGN KEY (persona_id) REFERENCES personas(id) ON DELETE CASCADE,
    CONSTRAINT fk_pc_centro  FOREIGN KEY (centro_id)  REFERENCES centros(id)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Árbol autorreferenciado de hasta 4 niveles. Un nodo puede apuntar a una
-- persona, a una pastoral, o a ninguna de las dos y ser solo un título de
-- agrupación ("Consejo Pastoral").
CREATE TABLE IF NOT EXISTS organigrama_nodos (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    padre_id    SMALLINT UNSIGNED NULL,
    titulo      VARCHAR(140)      NOT NULL,
    persona_id  SMALLINT UNSIGNED NULL,
    pastoral_id TINYINT UNSIGNED  NULL,
    nivel       TINYINT UNSIGNED  NOT NULL DEFAULT 1,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo      TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_org_padre (padre_id),
    KEY idx_org_pastoral (pastoral_id),
    CONSTRAINT fk_org_padre    FOREIGN KEY (padre_id)    REFERENCES organigrama_nodos(id) ON DELETE SET NULL,
    CONSTRAINT fk_org_persona  FOREIGN KEY (persona_id)  REFERENCES personas(id)          ON DELETE SET NULL,
    CONSTRAINT fk_org_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id)        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Recurrencia semanal, no fechas concretas: una misa dominical no es un
-- evento, es un patrón que se repite. vigente_desde/vigente_hasta cubre los
-- horarios de temporada (Cuaresma, verano) sin duplicar la tabla. centro_id
-- (issue #3) agrupa los horarios por sede/centro en la vista pública; NULL
-- en los que no son de un lugar concreto. lugar sigue siendo texto libre
-- para el detalle dentro de ese centro ("Capilla lateral", por ejemplo).
CREATE TABLE IF NOT EXISTS horarios (
    id            TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    centro_id     SMALLINT UNSIGNED NULL,
    tipo          ENUM('misa','confesion','adoracion','oficina','otro')
                                   NOT NULL DEFAULT 'misa',
    dia_semana    TINYINT UNSIGNED NOT NULL,   -- 0=domingo … 6=sábado
    hora          TIME             NOT NULL,
    hora_fin      TIME             NULL,
    lugar         VARCHAR(120)     NULL,
    nota          VARCHAR(160)     NULL,
    vigente_desde DATE             NULL,
    vigente_hasta DATE             NULL,
    orden         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo        TINYINT(1)       NOT NULL DEFAULT 1,
    -- Qué misas llevan coro, para que el módulo de Coros pueda asignarles
    -- personal y encargado: ya no se escribe "con coro" en `nota` (texto
    -- libre, sin forma de filtrar ni de ligar gente). Ver
    -- docs/migraciones/2026-09-15-horarios-tiene-coro.sql
    tiene_coro    TINYINT(1)       NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_hor_tipo_dia (tipo, dia_semana, hora),
    KEY idx_hor_centro (centro_id),
    CONSTRAINT fk_hor_centro FOREIGN KEY (centro_id) REFERENCES centros(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Coro, catequesis, caridad, jóvenes, ministros MESC... Cada una puede tener
-- uno o más coordinadores (usuarios_pastorales) con permiso para crear
-- contenido, pero no para publicarlo directamente: eso queda para admin/editor.
-- centro_id (issue #3, "contenido propio por pastoral") liga la pastoral a su
-- sede o centro; NULL en las que ya existían antes de este campo.
CREATE TABLE IF NOT EXISTS pastorales (
    id                 TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    centro_id          SMALLINT UNSIGNED NULL,
    -- pastoral_padre_id agrupa pastorales bajo la Comisión que las coordina
    -- (Litúrgica, Profética...). Hasta 3 niveles —Comisión, dimensión y
    -- grupo, como Litúrgica → Piedad Popular → Rosario Diario—: no lo
    -- garantiza un CHECK entre filas, lo valida PastoralController::guardar()
    -- con PastoralModel::motivoPadreInvalido(). "Es Comisión" no es una
    -- columna aparte: se deriva de "primer nivel y con alguna hija".
    pastoral_padre_id  TINYINT UNSIGNED NULL,
    slug               VARCHAR(80)  NOT NULL,
    nombre             VARCHAR(120) NOT NULL,
    descripcion_corta  VARCHAR(255) NULL,
    descripcion        MEDIUMTEXT   NULL,
    imagen             VARCHAR(255) NULL,
    icono              VARCHAR(40)  NULL,
    -- Quién coordina vive en `pastoral_coordinadores` (más abajo): las personas
    -- del equipo pastoral que hagan falta. responsable_nombre es solo el nombre
    -- escrito a mano de quien coordina sin tener ficha todavía (p. ej. un
    -- voluntario sin cuenta ni ficha propia); se suma al final de los elegidos
    -- y no es una copia de ninguna ficha. Ver
    -- docs/migraciones/2026-11-16-varios-coordinadores.sql
    responsable_nombre     VARCHAR(140) NULL,
    -- contacto_email se sincroniza con el correo de acceso (usuarios.email) de
    -- la cuenta del responsable, si tiene una — UsuarioModel lo empuja aquí en
    -- cada guardado. Sin cuenta vinculada, es un campo libre normal.
    contacto_email     VARCHAR(150) NULL,
    contacto_telefono  VARCHAR(20)  NULL,
    -- Enlace de invitación al grupo de WhatsApp de la pastoral
    -- (https://chat.whatsapp.com/…). Interno: no se publica en el sitio, porque
    -- quien lo tiene puede unirse. Lo usa el botón "Copiar y abrir grupo" de
    -- shared/views/parciales/mensaje_whatsapp.php.
    whatsapp_grupo     VARCHAR(255) NULL,
    dia_reunion        VARCHAR(60)  NULL,
    hora_reunion       TIME         NULL,
    lugar_reunion      VARCHAR(140) NULL,
    acepta_voluntarios TINYINT(1)   NOT NULL DEFAULT 1,
    orden              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activa             TINYINT(1)   NOT NULL DEFAULT 1,
    -- Publicarla en el menú del panel (agrupada bajo su Comisión, con acceso
    -- a avisos/eventos/cursos/documentos) es un paso aparte y deliberado, no
    -- automático al crearla: solo Administrador puede activarlo (confirmando
    -- su contraseña), vía PastoralController::menuActivar().
    visible_en_menu    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pas_slug (slug),
    KEY idx_pas_centro (centro_id),
    KEY idx_pas_padre (pastoral_padre_id),
    CONSTRAINT fk_pas_centro      FOREIGN KEY (centro_id)              REFERENCES centros(id)  ON DELETE SET NULL,
    CONSTRAINT fk_pas_padre       FOREIGN KEY (pastoral_padre_id)      REFERENCES pastorales(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Actividades comunitarias y de apoyo social de cada pastoral.
CREATE TABLE IF NOT EXISTS pastoral_actividades (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED NOT NULL,
    titulo      VARCHAR(160) NOT NULL,
    descripcion TEXT NULL,
    tipo        ENUM('comunitaria','apoyo_social','formacion','liturgica') NOT NULL DEFAULT 'comunitaria',
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activa      TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_pta_pastoral (pastoral_id),
    CONSTRAINT fk_pta_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tablero de actividades CON fecha, que no es lo mismo que la tabla de arriba:
-- `pastoral_actividades` es la lista fija de qué hace la pastoral (con `tipo`,
-- sin fechas, la que se lee en su página pública) y esto tiene vigencia y se
-- publica o no, como un mini-evento — mismas columnas que eventos.*.
--
-- Las dos se llamaban "actividades" y esta vivía dentro de Catequesis
-- (`catequesis_actividades`). Al necesitarla Proclamadores se quedó sin
-- prefijo de módulo: la pantalla es la misma para cualquier pastoral, y así un
-- módulo nuevo no trae otra tabla igual detrás. La administra PastoralModel
-- —métodos tablero*()— y entran por ahí los dos módulos. Ver
-- docs/migraciones/2026-09-04-tablero-y-documentos-compartidos.sql
CREATE TABLE IF NOT EXISTS pastoral_tablero (
    id           SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id  TINYINT UNSIGNED  NOT NULL,
    titulo       VARCHAR(160)      NOT NULL,
    descripcion  TEXT              NULL,
    fecha_inicio DATE              NOT NULL,
    fecha_fin    DATE              NULL,
    publicado    TINYINT(1)        NOT NULL DEFAULT 0,
    orden        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    usuario_id   INT UNSIGNED      NULL,
    created_at   DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ptb_pastoral (pastoral_id),
    KEY idx_ptb_publicado (publicado, fecha_inicio),
    CONSTRAINT fk_ptb_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_ptb_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Documentación descargable de cada pastoral (issue #3): reglamentos, guías,
-- formatos. archivo guarda la ruta bajo uploads/, igual convención que
-- avisos.archivo_pdf.
--
-- Tabla compartida, igual que el tablero de arriba: la escriben el panel
-- básico de la pastoral y los módulos dedicados, y todos leen la misma lista.
CREATE TABLE IF NOT EXISTS pastoral_documentos (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED NOT NULL,
    titulo      VARCHAR(160)     NOT NULL,
    archivo     VARCHAR(255)     NOT NULL,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo      TINYINT(1)       NOT NULL DEFAULT 1,
    usuario_id  INT UNSIGNED     NULL,
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pdo_pastoral (pastoral_id),
    CONSTRAINT fk_pdo_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_pdo_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quién con quién: los matrimonios y las parejas del equipo pastoral. Es un
-- dato de la parroquia y no de una pastoral —un matrimonio es el mismo en
-- Matrimonios, en AMA y en JECSA—, así que se captura una sola vez, en la ficha
-- de la persona, y lo usan todas: el panel de cada pastoral dice con quién está
-- cada integrante, y una pastoral que coordinan los dos sale con un corazón.
--
-- Una fila es una pareja, no dos filas que se apuntan la una a la otra: con una
-- columna `pareja_persona_id` en personas habría que escribir el mismo hecho
-- dos veces y bastaría con que una quedara sin actualizar para que la base
-- dijera que él está con ella y ella con nadie.
--
-- Se guarda siempre el id menor en persona_a_id, así que "él con ella" y "ella
-- con él" no pueden ser dos filas distintas. Las dos UNIQUE impiden repetir a
-- alguien dentro de la misma columna; que además no esté en la otra columna de
-- otra fila lo comprueba PersonaModel::parejaDe() antes de guardar, porque eso
-- no lo expresa ninguna clave.
--
-- Emparejar no es obligatorio ni es lo normal: la mayoría del equipo no tiene
-- fila aquí y no le falta nada. CASCADE en las dos foráneas: si se borra una
-- ficha la pareja deja de existir —no queda media pareja—.
-- Ver docs/migraciones/2026-09-05-parejas-de-la-parroquia.sql
CREATE TABLE IF NOT EXISTS parejas (
    id           SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    persona_a_id SMALLINT UNSIGNED NOT NULL,
    persona_b_id SMALLINT UNSIGNED NOT NULL,
    created_at   DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_par_a (persona_a_id),
    UNIQUE KEY uq_par_b (persona_b_id),
    CONSTRAINT fk_par_a FOREIGN KEY (persona_a_id) REFERENCES personas(id) ON DELETE CASCADE,
    CONSTRAINT fk_par_b FOREIGN KEY (persona_b_id) REFERENCES personas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quién coordina cada pastoral: una fila por persona, sin límite, en el orden
-- en que se leen sus nombres ("Betesaida y Dante"). Antes era una persona o una
-- pareja, en dos columnas de `pastorales`, y no cabían dos personas que no
-- fueran matrimonio. Un matrimonio que coordina son sus dos fichas aquí; que
-- sean pareja se sabe por `parejas`, y de ahí sale el corazón del panel
-- (PastoralModel::conCoordinacion()).
--
-- Coordinar no es lo mismo que pertenecer (persona_pastorales) ni que
-- administrar en el panel (usuarios_pastorales): es quien figura al frente, en
-- la ficha de la pastoral y en el sitio. CASCADE en las dos foráneas: al
-- borrar una pastoral o una ficha, la fila sobra.
-- Ver docs/migraciones/2026-11-16-varios-coordinadores.sql
CREATE TABLE IF NOT EXISTS pastoral_coordinadores (
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    persona_id  SMALLINT UNSIGNED NOT NULL,
    orden       TINYINT UNSIGNED  NOT NULL DEFAULT 0,
    PRIMARY KEY (pastoral_id, persona_id),
    KEY idx_pco_persona (persona_id),
    CONSTRAINT fk_pco_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_pco_persona  FOREIGN KEY (persona_id)  REFERENCES personas(id)   ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- MESC — MINISTROS EXTRAORDINARIOS DE LA COMUNIÓN
-- ------------------------------------------------------------
-- Issue #3. Registro de visitas a enfermos para llevar la comunión, con los
-- mismos datos que tenía la extinta solicitud de unción de enfermos (folio,
-- estado y bitácora de aprobación NO se heredan: aquí no hay formulario
-- público ni flujo de revisión, es una herramienta 100% interna del panel).
-- pastoral_id es obligatoria y NUNCA null —a diferencia de avisos/eventos—
-- porque esta actividad siempre pertenece a la pastoral de MESC, jamás es
-- contenido parroquial general.
--
-- direccion (texto) es lo único obligatorio para ubicar al enfermo.
-- latitud/longitud quedan NULL si solo se capturó la dirección a mano, sin
-- fijar el pin en el mapa (issue #3: "en mapa (pin) o captura manual" son
-- alternativas, no un requisito doble).
--
-- OJO — dato sensible: el solo hecho de aparecer aquí revela que la persona
-- está enferma, lo que la LFPDPPP trata como dato sensible (Art. 3, fr. VI).
-- El consentimiento para tratarlo se obtiene en persona, al solicitar la
-- visita —no hay formulario web que lo capture—, así que no hay columnas de
-- consentimiento aquí. Ver docs/PRIVACIDAD.md.
CREATE TABLE IF NOT EXISTS mesc_visitas (
    id                     INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id            TINYINT UNSIGNED NOT NULL,
    nombre_enfermo         VARCHAR(150) NOT NULL,
    direccion              VARCHAR(255) NOT NULL,
    latitud                DECIMAL(10,7) NULL,
    longitud               DECIMAL(10,7) NULL,
    telefono               VARCHAR(20)  NULL,
    solicitante_nombre     VARCHAR(150) NULL,
    solicitante_parentesco VARCHAR(60)  NULL,
    solicitante_telefono   VARCHAR(20)  NULL,
    notas                  TEXT         NULL,
    activo                 TINYINT(1)   NOT NULL DEFAULT 1,
    usuario_id             INT UNSIGNED NULL,
    created_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             DATETIME     NULL,
    PRIMARY KEY (id),
    KEY idx_mvi_pastoral (pastoral_id, activo),
    CONSTRAINT fk_mvi_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_mvi_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Una ruta es un recorrido para un grupo de visitas activas, en el orden que
-- MescModel::ordenSugerido() calcula (vecino más cercano sobre distancia
-- Haversine, partiendo de la parroquia) y que sigue siendo editable después:
-- mesc_ruta_visitas.orden se puede reacomodar a mano antes de exportar el
-- CSV final. "Óptima" es una aproximación geométrica en línea recta, no una
-- ruta real por calles ni de tráfico —el proyecto no depende de ningún
-- servicio de mapas de pago para calcularla—.
CREATE TABLE IF NOT EXISTS mesc_rutas (
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED NOT NULL,
    nombre      VARCHAR(150) NOT NULL,
    usuario_id  INT UNSIGNED NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mru_pastoral (pastoral_id),
    CONSTRAINT fk_mru_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_mru_usuario  FOREIGN KEY (usuario_id)  REFERENCES usuarios(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mesc_ruta_visitas (
    ruta_id   INT UNSIGNED NOT NULL,
    visita_id INT UNSIGNED NOT NULL,
    orden     SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (ruta_id, visita_id),
    CONSTRAINT fk_mrv_ruta   FOREIGN KEY (ruta_id)   REFERENCES mesc_rutas(id)   ON DELETE CASCADE,
    CONSTRAINT fk_mrv_visita FOREIGN KEY (visita_id) REFERENCES mesc_visitas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catálogo de ministros MESC (issue #3, "calendario de turnos"): a diferencia
-- de mesc_visitas, esto NO es un dato sensible por sí mismo —es la lista de
-- quién sirve, no de quién recibe la visita—, así que es una tabla simple sin
-- las mismas protecciones reforzadas. Se modela aparte de personas (que es el
-- equipo pastoral PÚBLICO mostrado en "Quiénes somos" con foto y semblanza):
-- un ministro MESC es un voluntario interno, no necesariamente parte de esa
-- vitrina pública — de ahí que persona_id sea opcional: vincula con su ficha
-- cuando sí está de alta ahí (para que el teléfono salga de una sola fuente,
-- ver PersonaModel::sincronizarPersonal()), y queda NULL cuando no.
--
-- OJO con `nombre`: aquí es el nombre CORTO del ministro —«Zulema», «Tino»—,
-- el que cabe en una casilla del calendario de turnos y con el que se le
-- reconoce al capturar un calendario hecho fuera del sistema. Es un dato
-- propio: se guarda aunque haya persona vinculada y la ficha no lo pisa, a
-- diferencia de catequesis_catequistas y proclamadores.
CREATE TABLE IF NOT EXISTS mesc_ministros (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED NOT NULL,
    persona_id  SMALLINT UNSIGNED NULL,
    nombre      VARCHAR(150) NOT NULL,
    telefono    VARCHAR(20)  NULL,
    activo      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mmi_pastoral (pastoral_id, activo),
    UNIQUE KEY uq_mmi_persona (persona_id),
    CONSTRAINT fk_mmi_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_mmi_persona  FOREIGN KEY (persona_id)  REFERENCES personas(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Un turno cubre una misa o evento en una fecha concreta. Deliberadamente sin
-- FK a horarios ni a eventos: horarios es recurrencia semanal (no una fecha),
-- y atarlo a eventos obligaría a que exista un evento formal para cada misa
-- dominical, que es justo lo que horarios evita. descripcion (texto libre,
-- "Misa", "Santísimo", "Hora Santa", "Misa de Niños") es más simple y no
-- depende de que ese horario o evento exista formalmente en el sistema.
-- Colores litúrgicos de la Iglesia (issue #3, calendario de turnos): catálogo
-- de referencia —blanco, verde, morado, rojo, rosa— para etiquetar cada turno
-- según el tiempo o fiesta del día. Mantenimiento libre desde el panel: la
-- tradición reconoce estos cinco, pero nada impide que la parroquia ajuste el
-- texto o el tono exacto. significado se muestra tal cual como referencia en
-- el propio módulo, no solo como ayuda del formulario.
--
-- SIN prefijo de módulo, y creada aquí solo porque mesc_turnos la necesita
-- antes: el catálogo es de la parroquia, no de MESC. Lo administran por igual
-- MESC y Proclamadores, cada uno desde su propia pantalla y con sus permisos,
-- y los turnos de los dos módulos apuntan a estas mismas filas. Se llamó
-- `mesc_colores_liturgicos` hasta que Proclamadores pasó a administrarlo —ver
-- docs/migraciones/2026-09-04-proclamadores.sql—.
CREATE TABLE IF NOT EXISTS colores_liturgicos (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre      VARCHAR(30)  NOT NULL,
    color_hex   VARCHAR(7)   NOT NULL,
    significado VARCHAR(400) NOT NULL,
    orden       TINYINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_col_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO colores_liturgicos (nombre, color_hex, significado, orden) VALUES
('Blanco', '#f4f1ea', 'Significa pureza, alegría y luz. Se usa en fiestas grandes como la Navidad, la Pascua y en las celebraciones de la Virgen y de los santos que no fueron mártires.', 10),
('Verde',  '#2e7d46', 'Representa la esperanza y la vida de cada día. Se usa durante el Tiempo Ordinario, que son las semanas largas del año donde no se celebra una fiesta especial.', 20),
('Morado', '#6a4c93', 'Es el signo de la penitencia, la espera y la humildad. Se viste en la Cuaresma y en el Adviento, que son los tiempos de preparación antes de la Pascua y la Navidad.', 30),
('Rojo',   '#b23a2e', 'Simboliza el fuego del Espíritu Santo y la sangre de los mártires. Se usa en el día de Pentecostés, en Viernes Santo y en las fiestas de los apóstoles y mártires.', 40),
('Rosa',   '#e0a8c0', 'Muestra un poco de alegría en medio de un tiempo serio. Se puede usar solo dos veces al año: el tercer domingo de Adviento y el cuarto domingo de Cuaresma.', 50);

CREATE TABLE IF NOT EXISTS mesc_turnos (
    id                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id         TINYINT UNSIGNED NOT NULL,
    fecha               DATE         NOT NULL,
    hora                TIME         NULL,
    descripcion         VARCHAR(160) NOT NULL,
    color_liturgico_id  TINYINT UNSIGNED NULL,
    usuario_id          INT UNSIGNED NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mtu_pastoral_fecha (pastoral_id, fecha),
    CONSTRAINT fk_mtu_pastoral FOREIGN KEY (pastoral_id)        REFERENCES pastorales(id)             ON DELETE CASCADE,
    CONSTRAINT fk_mtu_usuario  FOREIGN KEY (usuario_id)         REFERENCES usuarios(id)               ON DELETE SET NULL,
    CONSTRAINT fk_mtu_color    FOREIGN KEY (color_liturgico_id) REFERENCES colores_liturgicos(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- De 1 a N ministros por turno (issue #3).
CREATE TABLE IF NOT EXISTS mesc_turno_ministros (
    turno_id    INT UNSIGNED      NOT NULL,
    ministro_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (turno_id, ministro_id),
    CONSTRAINT fk_mtm_turno    FOREIGN KEY (turno_id)    REFERENCES mesc_turnos(id)    ON DELETE CASCADE,
    CONSTRAINT fk_mtm_ministro FOREIGN KEY (ministro_id) REFERENCES mesc_ministros(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cambios de turno (permutas, coberturas y refuerzos) registrados DESPUÉS de
-- armar el rol. mesc_turno_ministros sigue siendo el rol original y nunca se
-- toca desde aquí; quién sirve realmente se calcula aplicando encima, en
-- orden, estos movimientos (core/CambiosTurno.php). Sustitución y agregado
-- tienen un movimiento; una permuta, uno por persona en cada turno —es de
-- grupo a grupo: uno por uno, dos por dos o los turnos completos—. entra_id
-- vacío es el sobrante de una permuta dispar (dos por uno); sale_id vacío, un
-- refuerzo. Ver docs/migraciones/2026-11-15-cambios-de-turno.sql.
CREATE TABLE IF NOT EXISTS mesc_cambios (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED NOT NULL,
    tipo        ENUM('permuta', 'sustitucion', 'agregado') NOT NULL,
    notas       VARCHAR(255)     NULL,
    usuario_id  INT UNSIGNED     NULL,
    persona_id  SMALLINT UNSIGNED NULL,
    estado      ENUM('pendiente', 'aprobado', 'rechazado', 'deshecho', 'retirado') NOT NULL DEFAULT 'aprobado',
    resuelto_por INT UNSIGNED    NULL,
    resuelto_at DATETIME         NULL,
    motivo_rechazo VARCHAR(255)  NULL,
    cancelado_por INT UNSIGNED   NULL,
    cancelado_at DATETIME        NULL,
    motivo_cancelacion VARCHAR(255) NULL,
    visto_solicitante TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_mca_pastoral (pastoral_id, estado),
    CONSTRAINT fk_mca_pastoral FOREIGN KEY (pastoral_id)  REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_mca_usuario  FOREIGN KEY (usuario_id)   REFERENCES usuarios(id)   ON DELETE SET NULL,
    CONSTRAINT fk_mca_persona  FOREIGN KEY (persona_id)   REFERENCES personas(id)   ON DELETE SET NULL,
    CONSTRAINT fk_mca_resolvio FOREIGN KEY (resuelto_por) REFERENCES usuarios(id)   ON DELETE SET NULL,
    CONSTRAINT fk_mca_cancelo  FOREIGN KEY (cancelado_por) REFERENCES usuarios(id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS mesc_cambio_movimientos (
    id        INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    cambio_id INT UNSIGNED      NOT NULL,
    turno_id  INT UNSIGNED      NOT NULL,
    sale_id   SMALLINT UNSIGNED NULL,
    entra_id  SMALLINT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_mcm_turno (turno_id),
    CONSTRAINT fk_mcm_cambio FOREIGN KEY (cambio_id) REFERENCES mesc_cambios(id)   ON DELETE CASCADE,
    CONSTRAINT fk_mcm_turno  FOREIGN KEY (turno_id)  REFERENCES mesc_turnos(id)    ON DELETE CASCADE,
    CONSTRAINT fk_mcm_sale   FOREIGN KEY (sale_id)   REFERENCES mesc_ministros(id) ON DELETE CASCADE,
    CONSTRAINT fk_mcm_entra  FOREIGN KEY (entra_id)  REFERENCES mesc_ministros(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- CATEQUESIS — CATEQUISTAS, PERIODOS, ACTIVIDADES Y DOCUMENTOS
-- ------------------------------------------------------------
-- Módulo dedicado exclusivamente a la pastoral de Catecismo (issue de
-- revisión de módulos: a diferencia de MESC, aquí NO hay selector de
-- pastoral — el controlador resuelve la pastoral por su slug 'catecismo' y
-- nunca muestra ni acepta otra). No hay controlador público: vive
-- enteramente en el panel.

-- Catequista: solo nombre y contacto. El grado que da NO es un dato fijo
-- suyo —vive en catequesis_periodo_catequistas—, porque normalmente no da
-- el mismo grado cada ciclo (ver esa tabla). persona_id opcional, mismo
-- criterio que mesc_ministros.persona_id: vincula con el equipo pastoral
-- cuando ya está de alta ahí, NULL cuando todavía no.
CREATE TABLE IF NOT EXISTS catequesis_catequistas (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    persona_id  SMALLINT UNSIGNED NULL,
    nombre      VARCHAR(140)      NOT NULL,
    telefono    VARCHAR(20)       NULL,
    email       VARCHAR(150)      NULL,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo      TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_ctq_pastoral (pastoral_id),
    UNIQUE KEY uq_ctq_persona (persona_id),
    CONSTRAINT fk_ctq_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_ctq_persona  FOREIGN KEY (persona_id)  REFERENCES personas(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ciclo de catecismo (ej. "2026-2027", agosto a junio). Para saber qué
-- catequistas dieron clase en cuál ciclo.
CREATE TABLE IF NOT EXISTS catequesis_periodos (
    id           SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id  TINYINT UNSIGNED  NOT NULL,
    nombre       VARCHAR(60)       NOT NULL,
    fecha_inicio DATE              NOT NULL,
    fecha_fin    DATE              NOT NULL,
    activo       TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_ctp_pastoral (pastoral_id),
    CONSTRAINT fk_ctp_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Qué catequista dio clase en qué periodo, y de qué grado — el grado vive
-- aquí, no en catequesis_catequistas, porque el mismo catequista puede dar
-- un grado distinto cada periodo (issue de revisión de módulos). Un
-- catequista no puede tener dos grados a la vez en un mismo periodo, de
-- ahí la llave primaria compuesta.
CREATE TABLE IF NOT EXISTS catequesis_periodo_catequistas (
    periodo_id    SMALLINT UNSIGNED NOT NULL,
    catequista_id SMALLINT UNSIGNED NOT NULL,
    grado         ENUM('kinder', 'primero_primaria', 'segundo_primaria', 'tercero_primaria',
                        'comunion', 'quinto_misionero', 'sexto_misionero',
                        'primero_secundaria_misionero', 'segundo_secundaria', 'confirmacion') NOT NULL,
    PRIMARY KEY (periodo_id, catequista_id),
    CONSTRAINT fk_cpc_periodo    FOREIGN KEY (periodo_id)    REFERENCES catequesis_periodos(id)    ON DELETE CASCADE,
    CONSTRAINT fk_cpc_catequista FOREIGN KEY (catequista_id) REFERENCES catequesis_catequistas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- El tablero de actividades y los documentos de esta pastoral NO viven aquí:
-- están en `pastoral_tablero` y `pastoral_documentos`, más arriba, porque son
-- pantallas de cualquier pastoral y no de este módulo. Fueron
-- `catequesis_actividades` y `catequesis_documentos` hasta
-- docs/migraciones/2026-09-04-tablero-y-documentos-compartidos.sql; la segunda
-- era además una copia exacta de la genérica, y las dos listas de documentos
-- no se veían entre sí.

-- ------------------------------------------------------------
-- PROCLAMADORES — TURNOS Y CATÁLOGO
-- ------------------------------------------------------------
-- Módulo dedicado para la pastoral de Proclamadores (se llamó "Lectores" y
-- luego "Liturgia"; su slug es 'proclamadores' y la URL vieja /pastorales/liturgia
-- redirige, ver PASTORAL_PROCLAMADORES y PASTORAL_SLUGS_ANTERIORES en config/app.php).
-- Calcado de mesc_turnos/mesc_ministros/mesc_turno_ministros pero sin rutas
-- ni visitas: quien proclama la Palabra lo hace en misa, no reparte comunión
-- a domicilio. color_liturgico_id apunta al catálogo compartido
-- `colores_liturgicos`, que este módulo también administra.
-- Las tablas se llamaron lector_* hasta el renombre, ver
-- docs/migraciones/2026-09-04-proclamadores.sql.

-- `preferencias` es lo que cada quien prefiere hacer al proclamar, y es el
-- dato con el que la coordinación arma un turno: quién va de monitor, quién
-- lee y quién canta el salmo. Columna SET y no tabla aparte porque son tres
-- valores cerrados y sin datos propios. NULL distingue "no se le ha
-- preguntado" de "no prefiere ninguna" (cadena vacía). No limita nada: es una
-- preferencia, no un permiso.
CREATE TABLE IF NOT EXISTS proclamadores (
    id           SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id  TINYINT UNSIGNED  NOT NULL,
    persona_id   SMALLINT UNSIGNED NULL,
    nombre       VARCHAR(140)      NOT NULL,
    telefono     VARCHAR(20)       NULL,
    email        VARCHAR(150)      NULL,
    preferencias SET('monitor', 'lectura', 'salmo') NULL,
    orden        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo       TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_pro_pastoral (pastoral_id),
    UNIQUE KEY uq_pro_persona (persona_id),
    CONSTRAINT fk_pro_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_pro_persona  FOREIGN KEY (persona_id)  REFERENCES personas(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- `hora` admite vacío, igual que en mesc_turnos: el formulario la ofrece como
-- opcional («Hora (opcional)») porque no todo turno cuelga de una misa con
-- hora fija. Era NOT NULL mientras las tablas se llamaban lector_*, y guardar
-- un turno sin hora reventaba con un error de integridad en vez de guardarse.
CREATE TABLE IF NOT EXISTS proclamadores_turnos (
    id                 INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    pastoral_id        TINYINT UNSIGNED NOT NULL,
    fecha              DATE             NOT NULL,
    hora               TIME             NULL,
    descripcion        VARCHAR(160)     NULL,
    color_liturgico_id TINYINT UNSIGNED NULL,
    usuario_id         INT UNSIGNED     NULL,
    created_at         DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_ptu_pastoral (pastoral_id),
    KEY idx_ptu_fecha (fecha),
    CONSTRAINT fk_ptu_pastoral FOREIGN KEY (pastoral_id)        REFERENCES pastorales(id)         ON DELETE CASCADE,
    CONSTRAINT fk_ptu_color    FOREIGN KEY (color_liturgico_id) REFERENCES colores_liturgicos(id) ON DELETE SET NULL,
    CONSTRAINT fk_ptu_usuario  FOREIGN KEY (usuario_id)         REFERENCES usuarios(id)           ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proclamadores_turno_proclamadores (
    turno_id       INT UNSIGNED      NOT NULL,
    proclamador_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (turno_id, proclamador_id),
    CONSTRAINT fk_ptp_turno       FOREIGN KEY (turno_id)       REFERENCES proclamadores_turnos(id) ON DELETE CASCADE,
    CONSTRAINT fk_ptp_proclamador FOREIGN KEY (proclamador_id) REFERENCES proclamadores(id)        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cambios de turno, calcados de mesc_cambios / mesc_cambio_movimientos.
CREATE TABLE IF NOT EXISTS proclamadores_cambios (
    id          INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED NOT NULL,
    tipo        ENUM('permuta', 'sustitucion', 'agregado') NOT NULL,
    notas       VARCHAR(255)     NULL,
    usuario_id  INT UNSIGNED     NULL,
    persona_id  SMALLINT UNSIGNED NULL,
    estado      ENUM('pendiente', 'aprobado', 'rechazado', 'deshecho', 'retirado') NOT NULL DEFAULT 'aprobado',
    resuelto_por INT UNSIGNED    NULL,
    resuelto_at DATETIME         NULL,
    motivo_rechazo VARCHAR(255)  NULL,
    cancelado_por INT UNSIGNED   NULL,
    cancelado_at DATETIME        NULL,
    motivo_cancelacion VARCHAR(255) NULL,
    visto_solicitante TINYINT(1) NOT NULL DEFAULT 1,
    created_at  DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pca_pastoral (pastoral_id, estado),
    CONSTRAINT fk_pca_pastoral FOREIGN KEY (pastoral_id)  REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_pca_usuario  FOREIGN KEY (usuario_id)   REFERENCES usuarios(id)   ON DELETE SET NULL,
    CONSTRAINT fk_pca_persona  FOREIGN KEY (persona_id)   REFERENCES personas(id)   ON DELETE SET NULL,
    CONSTRAINT fk_pca_resolvio FOREIGN KEY (resuelto_por) REFERENCES usuarios(id)   ON DELETE SET NULL,
    CONSTRAINT fk_pca_cancelo  FOREIGN KEY (cancelado_por) REFERENCES usuarios(id)  ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS proclamadores_cambio_movimientos (
    id        INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    cambio_id INT UNSIGNED      NOT NULL,
    turno_id  INT UNSIGNED      NOT NULL,
    sale_id   SMALLINT UNSIGNED NULL,
    entra_id  SMALLINT UNSIGNED NULL,
    PRIMARY KEY (id),
    KEY idx_pcm_turno (turno_id),
    CONSTRAINT fk_pcm_cambio FOREIGN KEY (cambio_id) REFERENCES proclamadores_cambios(id) ON DELETE CASCADE,
    CONSTRAINT fk_pcm_turno  FOREIGN KEY (turno_id)  REFERENCES proclamadores_turnos(id)  ON DELETE CASCADE,
    CONSTRAINT fk_pcm_sale   FOREIGN KEY (sale_id)   REFERENCES proclamadores(id)         ON DELETE CASCADE,
    CONSTRAINT fk_pcm_entra  FOREIGN KEY (entra_id)  REFERENCES proclamadores(id)         ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Enlace personal de cada integrante (/mi/<token>): con él ve sus turnos y
-- pide cambios de turno sin cuenta ni contraseña. Uno vigente por persona;
-- regenerarlo cambia el token y el anterior deja de servir. El token se guarda
-- tal cual para que la coordinación pueda reenviarlo. Ver modules/mi/ y
-- docs/migraciones/2026-11-15-enlace-personal.sql.
CREATE TABLE IF NOT EXISTS persona_enlaces (
    persona_id    SMALLINT UNSIGNED NOT NULL,
    token         CHAR(32)          NOT NULL,
    creado_por    INT UNSIGNED      NULL,
    created_at    DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_uso_at DATETIME          NULL,
    PRIMARY KEY (persona_id),
    UNIQUE KEY uq_penl_token (token),
    CONSTRAINT fk_penl_persona FOREIGN KEY (persona_id) REFERENCES personas(id) ON DELETE CASCADE,
    CONSTRAINT fk_penl_creador FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- COROS — UN CORO POR MISA DOMINICAL
-- ------------------------------------------------------------
-- Cuarto módulo de pastoral dedicada, para la pastoral "Coros" (slug 'coros',
-- hija de la Comisión Litúrgica). Es el más pequeño de los cuatro: no tiene
-- calendario de turnos, porque aquí la asignación no es un rol mensual sino
-- permanente —el coro de las 12:00 canta todos los domingos—, y por lo mismo
-- tampoco colores litúrgicos ni hoja imprimible. Actividades y documentos se
-- gestionan desde el panel básico de la pastoral, no se duplican aquí.
--
-- Por qué este módulo SÍ referencia `horarios` y los turnos no: `mesc_turnos`
-- y `proclamadores_turnos` cubren una OCURRENCIA concreta ("el domingo 3 de
-- agosto") y `horarios` es RECURRENCIA semanal, así que atarlos ahí no
-- resolvería la fecha. Un coro es justamente la recurrencia: "la misa de las
-- 12:00 del domingo" es exactamente la fila de `horarios` que ya existe. De
-- ahí que el coro no tenga nombre propio —se nombra con su misa— y que
-- uq_cor_horario impida que dos coros se disputen el mismo horario.
-- Ver docs/migraciones/2026-09-04-coros.sql.

-- Calca `proclamadores`: se elige del equipo pastoral, y los campos de texto
-- libre son el respaldo para quien todavía no tiene ficha. `persona_id` es
-- UNIQUE dentro de esta tabla y solo dentro de ella — la misma persona puede
-- ser a la vez corista y ministra de MESC, como ya ocurre entre los otros
-- catálogos.
--
-- `voz` e `instrumento` son texto libre y no una columna SET como
-- `proclamadores.preferencias`, al revés que aquella y a propósito: las
-- preferencias del proclamador son un catálogo de tres valores cerrado y que
-- no va a crecer, mientras que un coro parroquial no siempre canta a cuatro
-- voces —«barítono», «mezzo», «segunda voz»— y los instrumentos no tienen
-- lista: cada uno nuevo sería una migración para guardar una palabra. El
-- costo aceptado es que no se filtra ni se cuenta de forma fiable, y nadie lo
-- ha pedido. Ninguna es obligatoria: hay quien canta sin tocar y quien toca
-- sin cantar. No entran en PersonaModel::sincronizarPersonal(): esto no está
-- en la ficha del equipo pastoral ni tiene por qué estarlo, es un dato propio
-- del módulo. Ver docs/migraciones/2026-09-04-coros-voz-e-instrumento.sql.
CREATE TABLE IF NOT EXISTS coristas (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id TINYINT UNSIGNED  NOT NULL,
    persona_id  SMALLINT UNSIGNED NULL,
    nombre      VARCHAR(140)      NOT NULL,
    telefono    VARCHAR(20)       NULL,
    email       VARCHAR(150)      NULL,
    voz         VARCHAR(60)       NULL,
    instrumento VARCHAR(60)       NULL,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo      TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    KEY idx_cri_pastoral (pastoral_id),
    UNIQUE KEY uq_cri_persona (persona_id),
    CONSTRAINT fk_cri_pastoral FOREIGN KEY (pastoral_id) REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_cri_persona  FOREIGN KEY (persona_id)  REFERENCES personas(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- `horario_id` es NOT NULL y CASCADE, no NULL con SET NULL: el horario no es un
-- atributo del coro sino su identidad entera, y un coro sin misa no significa
-- nada. Borrar la misa de las 12:00 se lleva su coro y las asignaciones, nunca
-- a los coristas, que siguen cantando en las otras.
--
-- `encargado_id` es SET NULL: dar de baja a quien encabezaba el coro deja al
-- coro sin encargado, no lo borra.
CREATE TABLE IF NOT EXISTS coros (
    id           SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pastoral_id  TINYINT UNSIGNED  NOT NULL,
    horario_id   TINYINT UNSIGNED  NOT NULL,
    encargado_id SMALLINT UNSIGNED NULL,
    nota         VARCHAR(160)      NULL,
    activo       TINYINT(1)        NOT NULL DEFAULT 1,
    created_at   DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cor_horario (horario_id),
    KEY idx_cor_pastoral (pastoral_id),
    CONSTRAINT fk_cor_pastoral  FOREIGN KEY (pastoral_id)  REFERENCES pastorales(id) ON DELETE CASCADE,
    CONSTRAINT fk_cor_horario   FOREIGN KEY (horario_id)   REFERENCES horarios(id)   ON DELETE CASCADE,
    CONSTRAINT fk_cor_encargado FOREIGN KEY (encargado_id) REFERENCES coristas(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Calca `proclamadores_turno_proclamadores`: llave compuesta y nada más, sin id
-- propio ni columnas de la relación.
CREATE TABLE IF NOT EXISTS coro_coristas (
    coro_id    SMALLINT UNSIGNED NOT NULL,
    corista_id SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (coro_id, corista_id),
    KEY idx_cco_corista (corista_id),
    CONSTRAINT fk_cco_coro    FOREIGN KEY (coro_id)    REFERENCES coros(id)    ON DELETE CASCADE,
    CONSTRAINT fk_cco_corista FOREIGN KEY (corista_id) REFERENCES coristas(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- SACRAMENTOS
-- ------------------------------------------------------------

-- Catálogo puramente informativo (issue #3: se eliminó el formulario de
-- solicitud en línea, junto con sacramento_campos, solicitudes_sacramento y
-- solicitudes_bitacora — ver docs/ARQUITECTURA.md). Semillas: bautizo,
-- primera comunión, confirmación, matrimonio, confesión, unción de enfermos.
CREATE TABLE IF NOT EXISTS sacramentos (
    id          TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug        VARCHAR(60)  NOT NULL,
    nombre      VARCHAR(80)  NOT NULL,
    descripcion MEDIUMTEXT   NULL,
    requisitos  MEDIUMTEXT   NULL,
    documentos  MEDIUMTEXT   NULL,
    aportacion  VARCHAR(80)  NULL,
    imagen      VARCHAR(255) NULL,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    activo      TINYINT(1)   NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sac_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- CURSOS
-- ------------------------------------------------------------
-- pastoral_id y centro_id rigen igual que en eventos: quién organiza el curso
-- y en qué sede se da. Dejaron de ser etiquetas informativas cuando el
-- coordinador y los administradores de pastoral recibieron cursos.crear /
-- cursos.editar; hoy se validan en el servidor al guardar y al borrar.

CREATE TABLE IF NOT EXISTS cursos (
    id                       SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slug                     VARCHAR(120) NOT NULL,
    titulo                   VARCHAR(160) NOT NULL,
    descripcion              MEDIUMTEXT   NULL,
    objetivos                TEXT         NULL,
    dirigido_a               VARCHAR(160) NULL,
    imagen                   VARCHAR(255) NULL,
    modalidad                ENUM('presencial','en_linea','mixta') NOT NULL DEFAULT 'presencial',
    instructor_id            SMALLINT UNSIGNED NULL,
    pastoral_id              TINYINT UNSIGNED  NULL,
    centro_id                SMALLINT UNSIGNED NULL,
    cupo                     SMALLINT UNSIGNED NULL,
    aportacion               VARCHAR(60)  NULL,
    fecha_inicio             DATE         NULL,
    fecha_fin                DATE         NULL,
    horario                  VARCHAR(120) NULL,
    lugar                    VARCHAR(160) NULL,
    inscripciones_abiertas   TINYINT(1)   NOT NULL DEFAULT 1,
    fecha_cierre_inscripcion DATE         NULL,
    requiere_tutor           TINYINT(1)   NOT NULL DEFAULT 0,
    -- Mismos dos escalones que en avisos, con el mismo motivo; ver el
    -- comentario de la tabla avisos.
    publicado_interno        TINYINT(1)   NOT NULL DEFAULT 0,
    publicado_interno_at     DATETIME     NULL,
    publicado                TINYINT(1)   NOT NULL DEFAULT 0,
    orden                    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cur_slug (slug),
    KEY idx_cur_pub (publicado, fecha_inicio),
    KEY idx_cur_interno (publicado_interno, publicado_interno_at),
    KEY idx_cur_centro (centro_id),
    CONSTRAINT fk_cur_instructor FOREIGN KEY (instructor_id) REFERENCES personas(id)   ON DELETE SET NULL,
    CONSTRAINT fk_cur_pastoral   FOREIGN KEY (pastoral_id)   REFERENCES pastorales(id) ON DELETE SET NULL,
    CONSTRAINT fk_cur_centro     FOREIGN KEY (centro_id)     REFERENCES centros(id)    ON DELETE SET NULL,
    CONSTRAINT chk_cur_escalon   CHECK (publicado = 0 OR publicado_interno = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Temario. Hoy es contenido público informativo; en fase 2 es el ancla del
-- aula virtual (curso_materiales, curso_tareas, curso_entregas,
-- curso_calificaciones colgarán de aquí sin tocar nada existente).
CREATE TABLE IF NOT EXISTS curso_sesiones (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    curso_id    SMALLINT UNSIGNED NOT NULL,
    numero      SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    titulo      VARCHAR(160) NOT NULL,
    descripcion TEXT         NULL,
    fecha       DATE         NULL,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_cus_curso (curso_id),
    CONSTRAINT fk_cus_curso FOREIGN KEY (curso_id) REFERENCES cursos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- uq_ins_curso_email evita que la misma persona se inscriba dos veces al
-- mismo curso.
CREATE TABLE IF NOT EXISTS inscripciones_curso (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    folio            VARCHAR(20)  NOT NULL,
    curso_id         SMALLINT UNSIGNED NOT NULL,
    nombre           VARCHAR(150) NOT NULL,
    fecha_nacimiento DATE         NULL,
    es_menor         TINYINT(1)   NOT NULL DEFAULT 0,
    telefono         VARCHAR(20)  NULL,
    email            VARCHAR(150) NULL,
    centro           VARCHAR(140) NULL,
    tutor_nombre     VARCHAR(150) NULL,
    tutor_parentesco VARCHAR(60)  NULL,
    tutor_telefono   VARCHAR(20)  NULL,
    estado           ENUM('pendiente','confirmada','lista_espera','cancelada') NOT NULL DEFAULT 'pendiente',
    consentimiento   TINYINT(1)   NOT NULL DEFAULT 0,
    consentimiento_ip VARCHAR(45) NULL,
    aviso_version    VARCHAR(20)  NULL,
    notas            TEXT         NULL,
    created_at       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ins_folio (folio),
    UNIQUE KEY uq_ins_curso_email (curso_id, email),
    KEY idx_ins_estado (estado),
    CONSTRAINT fk_ins_curso FOREIGN KEY (curso_id) REFERENCES cursos(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- SEMILLAS DE CONFIGURACIÓN
-- ------------------------------------------------------------
-- INSERT IGNORE: al reimportar sobre una base con datos no se pisan los
-- valores ya capturados, y una clave nueva de una versión posterior aparece
-- sola sin necesidad de migrar.

INSERT IGNORE INTO configuracion (clave, valor, grupo) VALUES
    ('parroquia_nombre',         'Parroquia Nuestra Señora de la Paz', 'general'),
    ('parroquia_diocesis',       '',   'general'),
    ('logo',                     '',   'general'),
    ('favicon',                  '',   'general'),
    ('organigrama_imagen',       '',   'general'),
    ('portada_imagen',           '',   'general'),

    ('direccion',                '',   'contacto'),
    ('ciudad',                   '',   'contacto'),
    ('cp',                       '',   'contacto'),
    ('telefono',                 '',   'contacto'),
    ('whatsapp',                 '',   'contacto'),
    ('email',                    '',   'contacto'),
    ('horario_oficina',          '',   'contacto'),
    ('mapa_embed',               '',   'contacto'),
    ('latitud',                  '',   'contacto'),
    ('longitud',                 '',   'contacto'),

    ('facebook',                 '',   'redes'),
    ('instagram',                '',   'redes'),
    ('youtube',                  '',   'redes'),

    ('meta_descripcion',         '',   'seo'),
    ('og_imagen',                '',   'seo'),

    ('aviso_privacidad_version', '1.0', 'legal'),

    ('copyright_texto',          '',   'copyright'),
    ('copyright_enlace',         '',   'copyright'),

    ('construccion_activa',      '0',  'construccion');

-- ------------------------------------------------------------
-- SEMILLAS DE BLOQUES DE CONTENIDO
-- ------------------------------------------------------------
-- La descripción explica al editor dónde aparece cada bloque; sin ella, una
-- lista de claves como «mision» o «historia» no le dice nada a nadie.

INSERT IGNORE INTO bloques_contenido (clave, zona, titulo, descripcion, orden) VALUES
    ('bienvenida_parroco', 'inicio',      'Bienvenida',
     'Saludo del párroco. Ya no se muestra en el sitio: el texto de la portada es el bloque Presentación.', 10),
    ('inicio_intro',       'inicio',      'Presentación',
     'Párrafo breve de presentación de la parroquia en la portada.', 20),

    ('historia',           'nosotros',    'Nuestra historia',
     'Historia de la parroquia. Aparece en «Quiénes somos».', 10),
    ('mision',             'nosotros',    'Misión',
     'Misión de la parroquia. Aparece en «Quiénes somos».', 20),
    ('vision',             'nosotros',    'Visión',
     'Visión de la parroquia. Aparece en «Quiénes somos».', 30),
    ('valores',            'nosotros',    'Valores',
     'Valores de la comunidad. Aparece en «Quiénes somos».', 40),

    ('horarios_intro',     'horarios',    'Horarios',
     'Texto introductorio de la página de horarios de misas y celebraciones.', 10),
    ('sacramentos_intro',  'sacramentos', 'Sacramentos',
     'Texto introductorio de la página de sacramentos, antes del listado.', 10),
    ('pastorales_intro',   'pastorales',  'Pastorales',
     'Texto introductorio de la página de pastorales, antes del listado.', 10),
    ('cursos_intro',       'cursos',      'Cursos y capacitaciones',
     'Texto introductorio de la página de cursos, antes del catálogo.', 10),
    ('contacto_intro',     'contacto',    'Contacto',
     'Texto introductorio de la página de contacto, antes del formulario.', 10);

-- A diferencia de los bloques de arriba, este sí trae contenido de fábrica: el
-- enlace a la arquidiócesis tiene sentido desde el primer día, no hay que
-- esperar a que alguien lo capture. El admin puede editarlo o agregar más
-- enlaces como cualquier otro bloque de texto.
INSERT IGNORE INTO bloques_contenido (clave, zona, titulo, descripcion, contenido, orden) VALUES
    ('ligas_interes', 'inicio', 'Ligas de interés',
     'Enlaces a sitios externos de interés. Aparece al final de la portada.',
     '<ul><li><a href="https://www.arquidiocesisdehermosillo.org/" target="_blank" rel="noopener">Arquidiócesis de Hermosillo</a></li></ul>',
     90);

-- ------------------------------------------------------------
-- SEMILLAS DE SACRAMENTOS
-- ------------------------------------------------------------
-- Los seis son universales en la práctica católica; lo que varía por
-- parroquia son los requisitos y documentos, que quedan en blanco para que
-- la parroquia los capture desde el panel antes de publicar el sitio.

INSERT IGNORE INTO sacramentos (slug, nombre, orden) VALUES
    ('bautizo',          'Bautizo',                 10),
    ('primera-comunion', 'Primera Comunión',        20),
    ('confirmacion',     'Confirmación',            30),
    ('matrimonio',       'Matrimonio',               40),
    ('confesion',        'Confesión',                50),
    ('uncion-enfermos',  'Unción de los Enfermos',   60);

-- ------------------------------------------------------------
-- AVISO DE PRIVACIDAD (BORRADOR)
-- ------------------------------------------------------------
-- Se instala SIN PUBLICAR a propósito. Es una base redactada conforme a la
-- LFPDPPP, pero tiene datos por completar y debe revisarla la parroquia antes
-- de que el sitio salga al público. Un aviso legal incompleto y publicado es
-- peor que no tenerlo. Ver docs/PRIVACIDAD.md

INSERT IGNORE INTO paginas (slug, titulo, contenido, meta_descripcion, publicada, orden) VALUES
('aviso-de-privacidad', 'Aviso de Privacidad',
'<blockquote><strong>Borrador pendiente de revision.</strong> Este texto es una base conforme a la Ley Federal de Proteccion de Datos Personales en Posesion de los Particulares. Antes de publicar el sitio hay que completar los datos entre corchetes y revisarlo con la parroquia.</blockquote>
<h2>Responsable del tratamiento</h2>
<p>La [DENOMINACION LEGAL DE LA ASOCIACION RELIGIOSA], con domicilio en [DOMICILIO COMPLETO], es responsable del uso y proteccion de sus datos personales.</p>
<h2>Datos que recabamos</h2>
<p>Segun el tramite que solicite, podemos recabar: nombre completo, fecha de nacimiento, telefono, correo electronico y los datos de sus padres, madres o tutores cuando el solicitante sea menor de edad.</p>
<p>No solicitamos datos patrimoniales. La unica excepcion a que no tratemos datos personales sensibles es el estado de salud, y unicamente para coordinar la visita de los Ministros Extraordinarios de la Comunion a personas enfermas: ver mas abajo.</p>
<h2>Para que usamos sus datos</h2>
<p>Finalidades necesarias para el tramite solicitado:</p>
<ul>
<li>Registrar inscripciones a cursos y catequesis.</li>
<li>Responder los mensajes que nos envia por el formulario de contacto.</li>
<li>Coordinar la visita de un Ministro Extraordinario de la Comunion a una persona enferma.</li>
</ul>
<p>Finalidades adicionales, que no son necesarias y a las que puede oponerse:</p>
<ul>
<li>Informarle de actividades, celebraciones y avisos de la comunidad parroquial.</li>
</ul>
<h2>Datos de menores de edad</h2>
<p>Cuando el solicitante es menor de edad, el padre, la madre o el tutor debe otorgar el consentimiento y proporcionar sus propios datos de contacto. No publicamos nombres ni fotografias de menores en este sitio sin autorizacion expresa por escrito.</p>
<h2>Datos de salud: visitas de los Ministros Extraordinarios de la Comunion</h2>
<p>Cuando una persona enferma o su familia solicita la visita de un Ministro Extraordinario de la Comunion, recabamos su nombre, direccion, telefono y los datos de quien solicita la visita en su nombre. Este es un dato personal sensible por revelar un estado de salud, y por eso su tratamiento requiere su consentimiento expreso, que se otorga de viva voz o por telefono al momento de solicitar la visita, no a traves de este sitio web. Este registro nunca se publica ni se comparte fuera del equipo pastoral que coordina las visitas.</p>
<h2>Transferencias</h2>
<p>No transferimos sus datos a terceros, salvo a las autoridades competentes cuando exista una obligacion legal.</p>
<h2>Como ejercer sus derechos</h2>
<p>Usted puede acceder a sus datos, rectificarlos si son inexactos, cancelarlos u oponerse a su uso. Tambien puede revocar el consentimiento que nos otorgo.</p>
<p>Para ello, escriba a <strong>[CORREO DE CONTACTO]</strong> o acuda a la oficina parroquial en el domicilio senalado, durante el horario de atencion. Le pediremos identificarse y describir con claridad que dato desea corregir o eliminar. Responderemos en un plazo maximo de veinte dias habiles.</p>
<h2>Conservacion de los datos</h2>
<p>Conservamos los datos de sus inscripciones solo el tiempo necesario para el curso o la actividad de que se trate. Puede solicitar su cancelacion en cualquier momento por los medios indicados en la seccion "Como ejercer sus derechos".</p>
<h2>Cambios a este aviso</h2>
<p>Cualquier modificacion se publicara en esta misma pagina. Cada inscripcion o mensaje que recibimos queda asociado a la version del aviso que estaba vigente al momento de enviarlo.</p>
<p><em>Ultima actualizacion: [FECHA].</em></p>',
'Aviso de privacidad de la parroquia: que datos recabamos, para que los usamos y como ejercer sus derechos.',
0, 100);

-- ------------------------------------------------------------
-- ESCUELA CEFyCAP — ver docs/migraciones/2026-12-30-cefycap.sql
-- ------------------------------------------------------------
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

-- CÁRITAS DESAYUNADOR — ver docs/migraciones/2026-12-30-desayunador.sql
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

SET foreign_key_checks = 1;

-- Capacitación: las ligas de los videos.
CREATE TABLE IF NOT EXISTS capacitacion (
    id          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    orden       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    titulo      VARCHAR(150)      NOT NULL,
    descripcion VARCHAR(255)          NULL,
    video_url   VARCHAR(255)          NULL,
    activo      TINYINT(1)        NOT NULL DEFAULT 1,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO capacitacion (orden, titulo, descripcion)
SELECT * FROM (
    SELECT 10 AS orden, 'Introducción' AS titulo, 'Qué explica este manual, para quién es y cómo leerlo' AS descripcion
    UNION ALL SELECT 20, '1. El sitio público', 'Lo que ve cualquier visitante, página por página'
    UNION ALL SELECT 30, '2. Entrar al panel', 'Dónde está la puerta y qué hacer si no te deja pasar'
    UNION ALL SELECT 40, '3. El panel por dentro', 'Lo que se repite en todas las pantallas del panel'
    UNION ALL SELECT 50, '4. Quién puede hacer qué', 'El rol y el alcance de cada cuenta'
    UNION ALL SELECT 60, '5. Avisos', 'Cómo se escribe un aviso y a quién le llega'
    UNION ALL SELECT 70, '6. Eventos', 'Lo que pasa un día y a una hora'
    UNION ALL SELECT 80, '7. Cursos e inscripciones', 'Cursos, inscripciones y datos personales'
    UNION ALL SELECT 90, '8. Agenda', 'El calendario del equipo: todo lo que hay, publicado o no'
    UNION ALL SELECT 100, '9. Galería y carrusel', 'Álbumes, autorización del administrador y la portada'
    UNION ALL SELECT 110, '10. Mensajes de contacto', 'Lo que la gente escribe desde el sitio'
    UNION ALL SELECT 120, '11. Horarios y sedes', 'Lo que se repite cada semana, y dónde ocurre'
    UNION ALL SELECT 130, '12. Equipo pastoral y organigrama', 'El catálogo de personas y el árbol de la parroquia'
    UNION ALL SELECT 140, '13. Pastorales', 'Cada pastoral, con su ficha pública y su panel de trabajo'
    UNION ALL SELECT 150, '13b. El enlace personal', 'La página de cada integrante, sin usuario ni contraseña'
    UNION ALL SELECT 160, '14. Sacramentos', 'Lo que hace falta para cada sacramento, publicado en el sitio'
    UNION ALL SELECT 170, '15. MESC', 'Quién sirve en cada misa y a quién se le lleva la comunión'
    UNION ALL SELECT 180, '16. Catequesis', 'Catequistas y ciclos de catecismo'
    UNION ALL SELECT 190, '17. Proclamadores', 'Quién proclama la Palabra en cada misa'
    UNION ALL SELECT 200, '18. Coros', 'Un coro por cada horario que lo lleva'
    UNION ALL SELECT 210, '19. Páginas, bloques y evangelio del día', 'Textos, páginas, menú y evangelio'
    UNION ALL SELECT 220, '20. Usuarios', 'Quién entra al panel, con qué rol y sobre qué pastorales'
    UNION ALL SELECT 230, '21. Configuración', 'Los datos de la parroquia que aparecen en el sitio'
    UNION ALL SELECT 240, '22. Respaldos y bitácora', 'Copias de todo, y un registro de quién hizo qué'
    UNION ALL SELECT 250, '23. Visitas al sitio', 'Cuánta gente entra a la página'
    UNION ALL SELECT 260, '24. CEFyCAP', 'La escuela: ciclos, calificaciones y boletas'
    UNION ALL SELECT 270, '25. Cáritas Desayunador', 'Los equipos y el sábado que le toca a cada uno llevar el desayuno'
) AS inicial
WHERE NOT EXISTS (SELECT 1 FROM capacitacion LIMIT 1);
