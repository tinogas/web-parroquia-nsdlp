# Despliegue en cPanel

> **Estado del documento.** Completo en lo que no depende del hosting real: los pasos, la
> checklist y el respaldo ya están pensados para un cPanel genérico y no deberían cambiar.
> Lo que falta —marcado en "Pendiente de resolver"— es información que solo se conoce
> cuando el hosting esté contratado: dominio, límites reales del plan y quién tendrá cada
> acceso.

## Supuestos de partida

Hasta conocer el hosting real, el desarrollo asume el escenario más restrictivo:

- PHP 8.1 o superior, seleccionable desde el gestor de cPanel.
- MySQL 5.7 o MariaDB 10.3 o superior.
- **Sin acceso SSH.** Todo se hace por el gestor de archivos y phpMyAdmin.
- **Sin Composer.** Por eso el proyecto no tiene dependencias.
- Apache con `mod_rewrite`, aunque el sitio funciona igual si no lo tuviera.

Si el hosting resulta más generoso, mejor. Nada de lo construido lo impide.

## Diferencias entre el entorno local y producción

| Aspecto | XAMPP local | cPanel |
|---|---|---|
| `APP_URL` | `/WebParroquia` | `''` (raíz del dominio) — **se deduce sola** |
| `APP_DEBUG` | `true`, puesto en `config/entorno.php` | `false` — **es el valor de fábrica** |
| Raíz web | `htdocs/WebParroquia/` | `public_html/` |
| HTTPS | No | Obligatorio, forzado |
| `.htaccess` | El mismo archivo | El mismo archivo |

**Ningún archivo versionado se edita en el servidor**: la siguiente publicación desde `main`
borraría el cambio. Lo que de verdad cambia de una máquina a otra vive en dos archivos que
no están en git:

- `config/database.php`, obligatorio: las credenciales. Se copia de `database.example.php`.
- `config/entorno.php`, opcional: `APP_DEBUG` y `URLS_AMIGABLES`. Se copia de
  `entorno.example.php`. En cPanel no hace falta mientras `mod_rewrite` responda.

El `.htaccess` ya no lleva `RewriteBase`: Apache deduce la carpeta de dónde está el archivo,
así que las reglas valen igual en `/WebParroquia/` y en la raíz de un dominio.

`APP_URL` se calcula a partir de la ubicación de `index.php`, así que el cambio de
subcarpeta a raíz de dominio no requiere editar nada. Ninguna ruta se escribe a mano en
el código: todas salen de los helpers `url_publica()`, `url_admin()`, `url_post()` y
`url_activo()`. Aun así conviene probar el sitio **en una subcarpeta y en la raíz de un
vhost** antes de publicar, porque ahí es donde aparecen las rutas olvidadas.

## Pasos previstos

1. **Crear la base de datos** en cPanel, con cotejamiento `utf8mb4_unicode_ci`, y un
   usuario con todos los privilegios sobre ella. Anotar el nombre real: cPanel antepone un
   prefijo de cuenta.

2. **Seleccionar la versión de PHP** en *MultiPHP Manager* y verificar en *Select PHP
   Version* que estén activas las extensiones `pdo_mysql`, `fileinfo`, `dom` y `mbstring`.
   Activar `gd` si está disponible.

3. **Subir los archivos** a `public_html/`. Excluir del paquete: `.git/`, `docs/`,
   `config/database.php`, `herramientas/` (scripts de carga masiva que solo corren en la
   máquina de desarrollo), `node_modules/`, `package.json`, `package-lock.json`, los
   respaldos `.sql` de `backups/` y las hojas de cálculo de trabajo de la agenda. De todo
   eso, lo único que el servidor necesita es lo que no está en esta lista. Si algo de eso
   llega de todos modos, el `.htaccess` lo niega con 403, pero es la segunda barrera, no la
   primera.

4. **Importar `install.sql`** desde phpMyAdmin.

5. **Crear `config/database.php`** a partir del ejemplo, con las credenciales reales.

6. **Nada que ajustar en `config/app.php`.** `APP_DEBUG` ya viene apagado y `APP_URL` se
   deduce sola. Solo si `mod_rewrite` no responde, crear `config/entorno.php` con
   `define('URLS_AMIGABLES', false);`.

7. **Nada que ajustar en `.htaccess`.** Ojo, en cambio, con lo que escribe cPanel: *MultiPHP
   Manager* suele agregarle al final un bloque marcado `cPanel-generated handler`, que es el
   que elige la versión de PHP. Al volver a subir el `.htaccess` ese bloque se pierde y el
   sitio puede quedar en otra versión: hay que conservarlo.

8. **Permisos de escritura** en `uploads/` y sus subcarpetas: 755 para directorios y 644
   para archivos. Nunca 777. `backups/` la crea sola el módulo de respaldos en el primer
   uso, con los mismos permisos.

9. **Crear la cuenta de administrador.** Si la base se importó desde la local, ya trae sus
   cuentas y este paso sobra. Si es nueva: crear en el gestor de archivos un archivo vacío
   `config/instalar.txt`, abrir `https://dominio/setup.php` enseguida y llenar el formulario.
   Al terminar, el instalador borra ese archivo y queda apagado.

   `setup.php` no se borra: está en el repositorio y volvería con la siguiente publicación.
   Lo que lo enciende es `config/instalar.txt`, que no está en git; sin él responde 403.

10. **Instalar el certificado SSL** —cPanel ofrece Let's Encrypt gratuito— y activar la
    redirección forzada a HTTPS.

11. **Sustituir el dominio de ejemplo** en `robots.txt` (la línea `Sitemap:`) por el
    dominio real: es un archivo estático, no se genera solo como `sitemap.xml`. Se cambia
    **en el repositorio**, no en el servidor, o la siguiente publicación lo regresa.

12. **Cargar el contenido real** desde el panel: datos de la parroquia, horarios, equipo
    pastoral, pastorales, y los textos de los bloques. Los datos de contacto y redes
    sociales alimentan también los datos estructurados `Church` de la portada.

> **Nota:** el `cli/purgar_solicitudes.php` que mencionaban versiones anteriores de esta
> guía ya no existe — se eliminó junto con el formulario de solicitud de sacramentos
> (issue #3), y con él la carpeta `cli/` entera. **No hay ninguna tarea que programar en
> *Cron Jobs***: el sistema no tiene hoy mecanismo automático de retención ni de
> anonimización. Ver [`PRIVACIDAD.md`](PRIVACIDAD.md), sección "Retención".
>
> El `.htaccess` sigue bloqueando `cli/` (inofensivo, la carpeta ya no existe).

## Verificación posterior al despliegue

- [ ] La portada carga en el dominio, sin errores y sin avisos de PHP visibles.
- [ ] `config/entorno.php` no existe, o no enciende `APP_DEBUG`: ningún error se muestra al
      visitante.
- [ ] Las once rutas públicas del sitio responden sin exigir sesión (las doce del Router,
      menos `sitemap`, que se comprueba aparte más abajo).
- [ ] El panel exige contraseña y la sesión se mantiene.
- [ ] Una imagen subida desde el panel se ve en el sitio.
- [ ] `https://dominio/uploads/prueba.php` devuelve 403 y no ejecuta nada.
- [ ] `https://dominio/backups/algo.sql` devuelve 403, aunque no se conozca el nombre real.
- [ ] Generar un respaldo desde el panel funciona y el archivo se puede descargar.
- [ ] Restaurar ese mismo respaldo funciona y deja además un respaldo de seguridad nuevo
      (probar esto en un momento sin visitas reales al sitio, no en horas pico).
- [ ] `https://dominio/setup.php` devuelve 403 («El instalador está apagado»).
- [ ] `https://dominio/.git/HEAD` devuelve 403 o 404.
- [ ] `config/database.php` no es accesible por HTTP.
- [ ] `sitemap.xml` se genera, incluye el contenido publicado y usa el dominio real.
- [ ] `robots.txt` referencia el sitemap con el dominio real.
- [ ] El certificado SSL es válido y HTTP redirige a HTTPS.
- [ ] El formulario de contacto envía y el mensaje aparece en el panel.
- [ ] Los enlaces del footer, incluido el aviso de privacidad, funcionan.
- [ ] El calendario de eventos responde en sus cuatro vistas (`/eventos?vista=dia|semana|mes|anio`)
      y sigue navegando con JavaScript desactivado.
- [ ] `https://dominio/herramientas/importar_agenda.php` devuelve 403. Lo correcto, además, es
      que la carpeta no se haya subido (paso 3).

## Checklist de seguridad

Repaso final antes de anunciar el sitio. La mayoría de estos puntos ya están resueltos por
diseño desde etapas anteriores (ver `docs/ARQUITECTURA.md`); esta lista es para
**verificarlos en el entorno real**, no para construirlos de nuevo.

**Configuración del entorno**
- [ ] `APP_DEBUG` en `false`, que es como viene. Con `true`, un error de PHP muestra rutas del servidor y,
      alguna vez, datos de la consulta que falló.
- [ ] `config/instalar.txt` no existe. Mientras exista, y si todavía no hay administrador,
      cualquiera que encuentre `setup.php` puede crear uno.
- [ ] `config/database.php` fuera de `.git` (revisar `.gitignore`) y no accesible por HTTP.
- [ ] `backups/` no accesible por HTTP (403), y los `.sql` que contenga no terminan nunca
      en un repositorio público ni en un correo sin cifrar.
- [ ] HTTPS forzado y certificado válido; `session.cookie_samesite=Strict` y
      `cookie_httponly` activos (ya vienen en `.htaccess`, confirmar que el hosting no los
      sobrescribe).

**Superficie de ataque**
- [ ] `uploads/archivo.php` (o cualquier `.php*` dentro de `uploads/`) devuelve 403: el
      `.htaccess` de esa carpeta desactiva la ejecución de PHP por completo.
- [ ] Subir un archivo renombrado a `.jpg` que en realidad es un script falla por MIME real
      (`finfo`), no por extensión.
- [ ] Guardar `<script>alert(1)</script>` en un campo de contenido enriquecido (bloques,
      avisos, eventos, pastorales, sacramentos, cursos, páginas) se guarda sin la etiqueta:
      `core/SanitizadorHtml.php` la retira al guardar, no al mostrar.
- [ ] Un POST sin `_csrf` válido responde 403 en cualquier formulario del panel y en los
      formularios públicos con envío (contacto, inscripciones).
- [ ] Las cabeceras `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy` y
      `Content-Security-Policy` llegan en la respuesta (`curl -I` a cualquier página).

**Datos personales (LFPDPPP) — ver `docs/PRIVACIDAD.md`**
- [ ] El aviso de privacidad (`/aviso-de-privacidad`) está publicado y con los datos reales
      de la parroquia, no el texto de plantilla con corchetes.
- [ ] Ninguna foto de la galería con menores está marcada `autorizacion_imagen` sin el
      permiso firmado correspondiente.
- [ ] Queda claro para quien administra que **no hay purga ni anonimización automática**: las
      inscripciones a cursos y los mensajes de contacto se conservan hasta que alguien los
      borre a mano. Si eso no es aceptable, hay que construir el mecanismo antes de anunciar
      el sitio, no después. Ver [`PRIVACIDAD.md`](PRIVACIDAD.md).

**Cuentas y accesos**
- [ ] Cada persona con acceso al panel tiene su propia cuenta; nadie comparte la de
      administrador.
- [ ] Los roles asignados corresponden a la función real de cada quien: `secretaria` para
      quien atiende trámites, `coordinador` solo con sus pastorales, `editor` sin acceso a
      usuarios ni configuración.
- [ ] La contraseña de la cuenta de administrador no es la que trae este documento como
      ejemplo en ningún paso previo.

## Respaldos

Sin acceso SSH no hay `cron` con `mysqldump` cómodo, pero cPanel tiene su propio
programador de tareas y su asistente de respaldos. El panel además trae su propio módulo
de respaldos (**Administración → Respaldos**, solo administrador): genera un `.sql` con
estructura y datos vía PDO —sin `mysqldump`, por la misma razón de siempre—, se descarga en
un clic, y **también se puede restaurar directamente desde ahí** (antes de reemplazar nada,
genera solo un respaldo de seguridad del estado actual, por si hay que volver atrás). Es
cómodo para un respaldo o una reversión puntual antes de un cambio grande, pero no sustituye
lo de abajo: no cubre `uploads/` ni corre solo.

Como mínimo:

- Respaldo completo semanal de la cuenta desde el asistente de cPanel.
- Exportación mensual de la base de datos desde phpMyAdmin, guardada fuera del hosting (o
  un respaldo generado desde **Administración → Respaldos** y descargado a un lugar seguro).
- Copia de `uploads/` junto con la base de datos: un respaldo del contenido sin las
  imágenes no sirve de nada.

## Actualizaciones posteriores

Publicar otra vez desde `main` reemplaza los archivos versionados y **nunca debe tocar** lo
que solo existe en el servidor: `config/database.php`, `config/entorno.php`, `uploads/` y
`backups/`. Un método que borre en el destino lo que no está en el repositorio se los
llevaría.

Mientras no haya datos reales, `install.sql` se reimporta desde cero. **En cuanto el sitio
esté en producción eso deja de ser una opción**: a partir de ahí, cada cambio de esquema
necesita su propio script `ALTER TABLE`, guardado en `docs/migraciones/` con la fecha en
el nombre y aplicado por phpMyAdmin. Cuáles faltan en el servidor, en qué orden y cómo
saber cuáles tiene ya está en [`PENDIENTES-SERVIDOR.md`](PENDIENTES-SERVIDOR.md), que se
actualiza con cada migración nueva.

Conviene marcar ese momento con claridad. Es el punto en el que el proyecto deja de ser
desechable.

**En local ese momento se adelantó de hecho.** La base de desarrollo ya tiene contenido que
`install.sql` no siembra —la agenda de 2026 completa, los centros, las pastorales con sus
ministros y catequistas, el equipo pastoral, los horarios—, así que reimportar desde cero
sigue siendo válido para comprobar el esquema, pero borra ese trabajo. Antes de hacerlo, hay
que generar un respaldo desde **Administración → Respaldos** y restaurarlo después;
`backups/antes-agenda-2026.sql` quedó como precedente de esa costumbre. En producción la
regla es la de arriba, sin excepciones: migraciones, nunca reimportación.

## Pendiente de resolver

- Nombre del dominio definitivo.
- Proveedor de hosting y sus límites reales: espacio, versión de PHP, correo saliente.
- Si se usará correo del dominio y con qué cuenta.
- Quién tendrá la cuenta de administrador y quién los accesos de cPanel.
