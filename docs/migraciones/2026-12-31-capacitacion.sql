-- ============================================================
-- 2026-12-31 — Capacitación: el manual y los videos dentro del panel
--
-- La lista de videos, con la liga de cada video. Los videos no se guardan
-- en el hosting: se suben a YouTube y aquí se pega su liga desde el panel.
--
-- Aplicar con:
--     C:\xampp\mysql\bin\mysql.exe -uroot --default-character-set=utf8mb4 parroquia_nsdlp < docs/migraciones/2026-12-31-capacitacion.sql
--
-- Se puede repetir sin daño: la lista solo se llena si está vacía, así que no
-- pisa lo que se haya cambiado desde el panel.
-- ============================================================

SET NAMES utf8mb4;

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
