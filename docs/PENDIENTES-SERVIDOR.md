# Pendientes para el servidor

Lo que hay que hacer en el servidor en línea para que funcione lo que ya está en `main`.
Este archivo se actualiza junto con el código: **cada migración nueva se agrega aquí**, en la
tabla del paso 2 y en la consulta del paso 1. Lo que ya se aplicó se anota al final, en el
registro.

> **Revisado el 21 de noviembre de 2026**, con `main` en `cfdace2`. Se comprobó así: el
> `install.sql` de agosto más las 16 migraciones de entonces, aplicadas en este orden sobre
> una base desechable, dan exactamente el mismo esquema que la base local (tablas, columnas,
> índices y llaves foráneas). La 17 se agregó ese mismo día después: solo suma dos columnas
> a `eventos`.

## Antes de empezar

- [ ] **Respaldo de la base del servidor**, descargado a tu equipo: desde el panel
      (Administración → Respaldos) o desde phpMyAdmin (Exportar).
- [ ] **Copia de los archivos que en el servidor pueden ser distintos**: `config/app.php`,
      `config/database.php` y `.htaccess`.
- [ ] Hacerlo a una hora sin uso: mientras la base ya está al día y el código todavía no (o
      al revés), algunas pantallas fallan.

## 1. Qué le falta a la base del servidor

En phpMyAdmin, elige la base del sitio en la columna izquierda y pega esto en la pestaña
**SQL**. Solo lee: no cambia nada.

```sql
SELECT m.orden AS `#`, m.archivo AS `Migración`,
       IF(COUNT(c.column_name) > 0, 'ya está', 'FALTA') AS `En esta base`
  FROM (
                  SELECT  1 AS orden, '2026-09-04-proclamadores.sql' AS archivo, 'proclamadores' AS tabla, 'id' AS columna
        UNION ALL SELECT  2, '2026-09-04-tablero-y-documentos-compartidos.sql', 'pastoral_tablero', 'id'
        UNION ALL SELECT  3, '2026-09-04-avisos-sin-leer.sql',                  'aviso_lecturas',   'aviso_id'
        UNION ALL SELECT  4, '2026-09-04-evangelio-del-dia.sql',                'evangelios_dia',   'id'
        UNION ALL SELECT  5, '2026-09-04-coros.sql',                            'coros',            'id'
        UNION ALL SELECT  6, '2026-09-04-coros-voz-e-instrumento.sql',          'coristas',         'voz'
        UNION ALL SELECT  7, '2026-09-05-parejas-de-la-parroquia.sql',          'parejas',          'persona_b_id'
        UNION ALL SELECT  8, '2026-09-13-directorio-telefonico.sql',            'personas',         'en_directorio'
        UNION ALL SELECT  9, '2026-09-15-horarios-tiene-coro.sql',              'horarios',         'tiene_coro'
        UNION ALL SELECT 10, '2026-11-02-menu-del-sitio.sql',                   'menu_sitio',       'id'
        UNION ALL SELECT 11, '2026-11-02-pastorales-grupo-whatsapp.sql',        'pastorales',       'whatsapp_grupo'
        UNION ALL SELECT 12, '2026-11-15-cambios-de-turno.sql',                 'mesc_cambios',     'visto_solicitante'
        UNION ALL SELECT 13, '2026-11-15-enlace-personal.sql',                  'persona_enlaces',  'token'
        UNION ALL SELECT 14, '2026-11-16-varios-coordinadores.sql',             'pastoral_coordinadores', 'persona_id'
        UNION ALL SELECT 15, '2026-11-16-cargo-por-pastoral.sql',               'persona_pastorales', 'cargo'
        UNION ALL SELECT 16, '2026-11-20-cargo-general-aparte.sql',             'personas',         'cargo_general'
        UNION ALL SELECT 17, '2026-11-21-eventos-destacado-y-cuenta-regresiva.sql', 'eventos',      'cuenta_regresiva'
        UNION ALL SELECT 18, '2026-12-25-avisos-video.sql',                     'avisos',           'video_url'
        UNION ALL SELECT 19, '2026-12-26-eventos-autorizacion.sql',             'eventos',          'autorizado'
        UNION ALL SELECT 20, '2026-12-26-notificaciones-eventos.sql',           'notificaciones',   'leida_at'
        UNION ALL SELECT 21, '2026-12-27-agenda-impresa.sql',                   'eventos',          'texto_impreso'
        UNION ALL SELECT 23, '2026-12-29-portada-bloques.sql',                  'portada_bloques',  'clave'
        UNION ALL SELECT 24, '2026-12-29-menu-arbol.sql',                       'menu_sitio',       'padre_id'
        UNION ALL SELECT 25, '2026-12-29-galeria-albumes.sql',                  'galeria_albumes',  'id'
        UNION ALL SELECT 26, '2026-12-29-visitas.sql',                          'visitas_dia',      'fecha'
        UNION ALL SELECT 27, '2026-12-30-galeria-rechazadas.sql',               'galeria_imagenes', 'rechazado_at'
        UNION ALL SELECT 28, '2026-12-30-cefycap.sql',                          'cefycap_calificaciones', 'calificacion'
        UNION ALL SELECT 29, '2026-12-30-desayunador.sql',                      'desayunador_turnos', 'fecha'
        UNION ALL SELECT 31, '2026-12-31-capacitacion.sql',                     'capacitacion',     'video_url'
        UNION ALL SELECT 32, '2027-01-02-galeria-liga-facebook.sql',             'galeria_albumes',  'liga_facebook'
       ) m
  LEFT JOIN information_schema.columns c
         ON c.table_schema = DATABASE() AND c.table_name = m.tabla AND c.column_name = m.columna
 GROUP BY m.orden, m.archivo
 UNION ALL
-- La 22 no cambia el esquema, solo datos: se reconoce porque borra una clave.
SELECT 22, '2026-12-29-secciones-en-menu.sql',
       IF(EXISTS(SELECT 1 FROM configuracion WHERE clave = 'cursos_activo'), 'FALTA', 'ya está')
-- La 30 tampoco: se reconoce porque ya no quedan eventos con el azul anterior.
UNION ALL
SELECT 30, '2026-12-31-tono-azul.sql',
       IF(EXISTS(SELECT 1 FROM eventos WHERE color = '#1e4d8b'), 'FALTA', 'ya está')
 ORDER BY `#`;
```

- **Todas dicen «ya está»:** la base está al día; sigue con el paso 3.
- **Algunas dicen «FALTA»:** aplica solo esas, en el orden del paso 2.
- **Las 28 dicen «FALTA»:** la base del servidor es de antes de septiembre, cuando todavía
  no había migraciones, y estas no alcanzan para ponerla al día. No la toques; hay que
  revisarla antes.

## 2. Las migraciones, en este orden

Cada una se aplica en phpMyAdmin: la base del sitio → **Importar** → el archivo de
`docs/migraciones/` → Continuar. Los archivos no nombran ninguna base: entran en la que esté
seleccionada. El comando `mysql.exe -uroot parroquia_nsdlp` que traen en su encabezado es el
de la base local; en el servidor no sirve.

| # | Archivo | Qué agrega | Ojo |
|---|---|---|---|
| 1 | `2026-09-04-proclamadores.sql` | Lectores pasa a Proclamadores, con sus datos | No se puede repetir: renombra y borra tablas. Si falla a medias, restaura el respaldo |
| 2 | `2026-09-04-tablero-y-documentos-compartidos.sql` | Tablero y documentos de cada pastoral | Tampoco se repite: pasa los de Catequesis y borra sus tablas viejas |
| 3 | `2026-09-04-avisos-sin-leer.sql` | Quién ya leyó cada aviso | |
| 4 | `2026-09-04-evangelio-del-dia.sql` | Evangelio del día y reflexión del párroco | |
| 5 | `2026-09-04-coros.sql` | Coros y sus integrantes | |
| 6 | `2026-09-04-coros-voz-e-instrumento.sql` | Voz e instrumento de cada integrante | **Después de la 5**, aunque en la carpeta aparezca antes |
| 7 | `2026-09-05-parejas-de-la-parroquia.sql` | Parejas, y la pareja que coordina | |
| 8 | `2026-09-13-directorio-telefonico.sql` | Quién sale en el directorio | |
| 9 | `2026-09-15-horarios-tiene-coro.sql` | Qué misas llevan coro | |
| 10 | `2026-11-02-menu-del-sitio.sql` | Menú del sitio administrable | Sin ella, Contenido → Menú del sitio da error |
| 11 | `2026-11-02-pastorales-grupo-whatsapp.sql` | Enlace al grupo de WhatsApp de cada pastoral | Obligatoria: la página del enlace personal (`/mi`) lee esa columna y sin ella da error |
| 12 | `2026-11-15-cambios-de-turno.sql` | Cambios de turno y solicitudes | Va la versión actual del archivo: se corrigió varias veces el 15 y 16 de noviembre |
| 13 | `2026-11-15-enlace-personal.sql` | Enlace personal de los integrantes | **Después de la 12**: modifica sus tablas |
| 14 | `2026-11-16-varios-coordinadores.sql` | Una pastoral la coordinan una o varias personas | **Borra dos columnas**: sin el respaldo no hay vuelta atrás. Con el código en seguida: ver abajo |
| 15 | `2026-11-16-cargo-por-pastoral.sql` | Un cargo distinto en cada pastoral | Solo agrega una columna: el código anterior la ignora. En la carpeta aparece antes que la 14; el orden entre las dos no importa |
| 16 | `2026-11-20-cargo-general-aparte.sql` | El cargo general, aparte; el que se muestra sale solo | **Con el código en seguida**, y después la mudanza de cargos: ver abajo |
| 17 | `2026-11-21-eventos-destacado-y-cuenta-regresiva.sql` | Eventos destacados y con cuenta regresiva en la portada | **Antes que el código**: la portada nueva lee esas columnas y sin ellas da error. Solo agrega columnas, así que el código anterior las ignora |
| 18 | `2026-12-25-avisos-video.sql` | Video de Facebook en los avisos y en la portada | **Antes que el código**: sin las columnas, la portada y guardar un aviso dan error. Solo agrega columnas |
| 19 | `2026-12-26-eventos-autorizacion.sql` | Autorizar eventos antes de publicarlos | **Antes que el código**. Agrega columnas y marca como autorizado lo ya publicado |
| 20 | `2026-12-26-notificaciones-eventos.sql` | Avisos de eventos en la campanita | **Antes que el código**. Solo crea una tabla; **después de la 19** |
| 21 | `2026-12-27-agenda-impresa.sql` | Texto, negritas y omisión de cada evento en la agenda impresa | **Antes que el código**: sin las columnas no se puede guardar un evento. Solo agrega columnas |
| 22 | `2026-12-29-secciones-en-menu.sql` | El interruptor de Cursos pasa a Menú del sitio | **Junto con el código** y **después de la 10**. Si Cursos estaba apagado, sigue apagado |
| 23 | `2026-12-29-portada-bloques.sql` | Contenido → Portada: orden de los bloques | Sin ella la portada sale como siempre y esa pantalla da error. Solo crea una tabla |
| 24 | `2026-12-29-menu-arbol.sql` | Menús y submenús en el menú del sitio | **Antes que el código** y **después de la 10**: sin la columna no se puede guardar una página ni el menú |
| 25 | `2026-12-29-galeria-albumes.sql` | Álbumes de fotos y autorización del administrador | **Antes que el código**: sin ella fallan la galería y la página de cada pastoral. Pasa las fotos a «Galería parroquial» y deja autorizadas las que ya se veían |
| 26 | `2026-12-29-visitas.sql` | Contador de visitas | Antes del 1 de enero. Sin ella el sitio sigue igual, sin contador. Se puede repetir |
| 27 | `2026-12-30-galeria-rechazadas.sql` | Fecha de rechazo de las fotos, para borrar las rechazadas a los 30 días | **Antes** que el código: sin ella, rechazar una foto da error. No se puede repetir |
| 28 | `2026-12-30-cefycap.sql` | Escuela CEFyCAP: maestros, alumnos, materias, ciclos y boletas; crea su pastoral | **Antes** que el código: sin ella, guardar una ficha del equipo pastoral da error. Se puede repetir |
| 29 | `2026-12-30-desayunador.sql` | Cáritas Desayunador: equipos y calendario de sábados | **Antes** que el código: sin ella, el módulo da error. Se puede repetir |
| 30 | `2026-12-31-tono-azul.sql` | Los eventos con el azul anterior pasan al nuevo `#002A80` | Solo cambia colores, después o junto con el código. Se puede repetir |
| 31 | `2026-12-31-capacitacion.sql` | Capacitación: el manual en PDF y las ligas de los videos | **Antes** que el código: sin ella, Capacitación da error. Se puede repetir. El `.htaccess` nuevo permite incrustar YouTube: si el del servidor es distinto, agregar `https://www.youtube-nocookie.com` en `frame-src` |
| 32 | `2027-01-02-galeria-liga-facebook.sql` | Liga de cada álbum al álbum completo en Facebook | **Antes** que el código: sin ella, crear o guardar un álbum da error. No se puede repetir |

**De la 11, `main` tiene la columna pero no su pantalla.** El campo para capturar el enlace
del grupo y el botón «Copiar y abrir grupo» siguen en la rama `whatsapp-check`, sin unir.
Mientras tanto la columna queda vacía y `/mi` no muestra ningún grupo.

**Sin la 12 y la 13 fallan** las listas de integrantes de MESC, Proclamadores, Coros y
Catequesis, el panel de cada pastoral y la pantalla de Cambios de turno, porque el código
nuevo las consulta siempre. Por eso la base va antes que el código.

**La 14 deja al código viejo sin dos columnas.** Pasa a una tabla nueva a quien coordina
cada pastoral —la pareja de antes, como sus dos personas— y borra `responsable_persona_id` y
`responsable_pareja_id`. Entre aplicarla y subir el código, el sitio deja de decir quién
coordina cada pastoral y guardar una pastoral da error; con el código nuevo sin ella falla
todo lo que muestra pastorales. Por eso va justo antes de subir el código, sin pausa entre
las dos cosas. Si se aplica dos veces, la segunda falla sin tocar nada.

**La 16 va con el código, y después la mudanza de cargos.** Aparta el cargo que se escribe
en la ficha (`cargo_general`) del que se muestra (`cargo`, que desde ahí calcula el código).
El código anterior seguiría escribiendo el de la ficha en `cargo`, así que una ficha guardada
entre la migración y el código nuevo quedaría con el general viejo: van juntas.

Después, en la base local se pasó el cargo general de cada persona a la pastoral donde lo
ejerce, con `herramientas/mover_cargo_general.php` (21 de noviembre de 2026: 64 personas,
cada una con su renglón en la bitácora). Si la base del servidor se va a reemplazar con la
local, ya viene hecho. Si no, hay que correrla allá: primero sin `--aplicar`, para ver qué
haría, y luego con `--aplicar` y las mismas decisiones a mano que se tomaron aquí (entre
comillas las que llevan espacio, o la terminal las parte en dos):

    "--asignar=9:30=Coordinadora General" --asignar=9:16=Coordinadora --asignar=9:21=Proclamadora
    --asignar=11:34 --asignar=73:36 --asignar=73:24 "--asignar=106:38=Coordinadora General"

La última corrige de paso «Cordinadora General». Aparte, en la ficha del diácono se
corrigió «Diacono» por «Diácono»; allá se hace igual, desde su ficha.

- [ ] Al terminar, vuelve a correr la consulta del paso 1: las 28 deben decir «ya está».

**De la galería, además de la 25:** en cPanel → «Seleccionar versión de PHP» comprobar que
las extensiones `gd` y `exif` estén marcadas. Sin `gd` no hay miniaturas. Los respaldos del
panel no incluyen `uploads/`: conviene respaldar esa carpeta desde cPanel y vigilar el
espacio del hosting.

## 3. El código

- [ ] Subir los archivos de `main`, sin lo que excluye el paso 3 de
      [`DESPLIEGUE.md`](DESPLIEGUE.md#pasos-previstos).
- [ ] **`config/app.php` sí cambió**: trae los permisos del menú del sitio, de las
      solicitudes de cambio de turno, del enlace personal y del cargo por pastoral
      (`personas.cargo`). Súbelo tal cual: `APP_DEBUG` ya viene apagado. Si el del servidor
      tenía `URLS_AMIGABLES` en `false`, eso va ahora en `config/entorno.php` (ver
      `config/entorno.example.php`).
- [ ] `config/database.php` no se sube: no está en git y el del servidor tiene sus propias
      credenciales.
- [ ] **`.htaccess` sí cambió**: ya no lleva `RewriteBase` y bloquea `.git/`, `herramientas/`
      y otros archivos internos. Súbelo. Si el del servidor tiene al final un bloque
      `cPanel-generated handler`, cópialo al nuevo: es el que elige la versión de PHP.
- [ ] `setup.php` ya puede quedarse: está apagado mientras no exista `config/instalar.txt`.

## 4. Comprobar en el sitio

- [ ] Contenido → Menú del sitio abre.
- [ ] En esa pantalla, crear un menú de prueba, colgarle una página, verlo en el sitio y
      quitarlo.
- [ ] Contenido → Portada abre y la portada del sitio se ve como siempre.
- [ ] MESC → Ministros y Proclamadores abren, y cada quien tiene su botón de enlace.
- [ ] Coros → Integrantes, Catequesis → Catequistas y el panel de cualquier pastoral abren.
- [ ] MESC → Cambios de turno y Proclamadores → Cambios de turno abren.
- [ ] En el cuadro del enlace personal, el enlace empieza con `https://` y el dominio del
      sitio.
- [ ] Ese enlace, abierto en un celular, saluda por su nombre y muestra sus turnos.
- [ ] Parroquia → Pastorales: cada tarjeta dice quién coordina, y Matrimonios lleva su
      corazón. Al editar cualquiera, «Quién la coordina» tiene sus renglones y el botón
      «Agregar a alguien más».
- [ ] La portada abre, y al editar un evento como administrador aparece el bloque «En la
      portada» con «Destacado» y «Cuenta regresiva».

## Si el servidor no tiene base todavía

O si la del servidor se va a reemplazar con la de tu equipo: no hace falta ninguna
migración, porque la base local ya las tiene. Genera un respaldo en local
(Administración → Respaldos), impórtalo en el servidor con phpMyAdmin y copia también la
carpeta `uploads/`: el respaldo no lleva las imágenes ni los documentos subidos. Después
sigue con los pasos 3 y 4.

## Avisos

- **Los enlaces personales se mandan desde el panel del servidor.** El enlace toma la
  dirección del sitio desde donde se genera: uno copiado en tu equipo lleva `localhost` y no
  le abre a nadie más.
- **Correcciones de datos del 2 de noviembre, hechas solo en la base local:** los nombres
  de tres pastorales («Fiananzas», «Visitadores de Enermos», «Sabado Comunitario»),
  «Miercoles» en el día de reunión de tres pastorales, «SAlon San Judas», «Sabados» en el
  horario de oficina, la nota de un coro y un apellido mal escrito en cinco registros. Si la
  base del servidor tiene datos propios, capturados allá, esas faltas siguen ahí. Si es una
  copia de la local hecha después del 2 de noviembre, ya van corregidas.

## Registro de lo aplicado en el servidor

| Fecha | Qué se aplicó | Quién | Notas |
|---|---|---|---|
| 29-dic-2026 | Migraciones 22, 23 y 24, y los archivos de `main` (`60fbd9a`): menús y submenús, portada configurable y copyright del pie | Administrador del sitio | Primero la base y enseguida el código |
| 29-dic-2026 | Migraciones 25 y 26, y los archivos de `main` (`fcb0c02`): álbumes de fotos con autorización del administrador y contador de visitas | Administrador del sitio | El contador se ve con sesión iniciada; la página en construcción seguía encendida |
| 30-dic-2026 | Migraciones 27 y 28, y los archivos cambiados de `main` (`874743a`): limpieza de la galería y escuela CEFyCAP | Administrador del sitio | Primero la base y enseguida el código. Sin los datos de ejemplo. Falta crear allá la cuenta del coordinador de CEFyCAP |
