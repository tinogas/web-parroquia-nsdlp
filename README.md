# Parroquia Nuestra Señora de la Paz — Sitio web y CMS

Sitio web público y sistema de administración de contenido a la medida para la Parroquia
Nuestra Señora de la Paz. Permite al equipo parroquial publicar avisos, eventos, horarios
de misas, información de sacramentos y actividades de las pastorales, y recibir
inscripciones a cursos, todo desde un panel de administración con usuarios y roles.

## Estado

Las diez etapas del plan original están implementadas y probadas en local, y sobre ellas se
ha trabajado un segundo bloque de cambios pedidos por la parroquia:

- **Sedes, centros y pastorales con módulo propio**
  ([issue #3](https://github.com/tinogas/web-parroquia-nsdlp/issues/3)): catálogo de centros,
  pastorales ligadas a su sede, contenido y documentos propios de
  cada pastoral, y cuatro módulos dedicados —MESC (visitas a enfermos, rutas y calendario de
  turnos), Catequesis (catequistas, periodos y grado), Proclamadores (turnos) y Coros (un coro
  por misa dominical, con su encargado y sus integrantes)—. La escuela CEFyCAP tiene además su
  propio módulo: maestros, alumnos, grados y materias, cursos de seis meses, calificaciones
  (E, MB, B, R, NA) y boleta por grado, visibles solo para su coordinación y el administrador. El formulario de
  solicitud de sacramentos en línea se retiró por decisión del administrador: esa sección
  queda como información de requisitos.
- **Respaldos con restauración desde el panel** e **impersonación** ("Usar como…"), los dos a
  petición del administrador.
- **Revisión de módulos**: roles de administrador y consulta por pastoral, botones que no se
  dibujan cuando falta el permiso, horarios públicos agrupados por tipo con filtro de sede,
  eventos de varios días marcados en todos sus días, organigrama responsivo con vista de
  impresión en árbol, y datos de tutor en las inscripciones a cursos.
- **Agenda parroquial 2026 cargada**: 467 eventos y 22 actividades semanales, con el
  calendario público en vistas de día, semana, mes y año, y filtros de fecha en el panel.
- **Agenda interna y filtrado por pastoral**: un calendario propio del equipo en el panel
  (`/admin/agenda`) que reúne eventos y cursos, publicados y en borrador, en las mismas
  cuatro vistas. Ahí todas las pastorales ven la agenda completa; en los listados de
  eventos y cursos, en cambio, cada una trabaja sobre lo suyo y sobre lo general de la
  parroquia. Los cursos pasaron a administrarse por pastoral, igual que los eventos, y una
  y otros los publica la propia pastoral que los organiza. El calendario del sitio público
  no cambió.
- **Eventos en calendario y propuestas del año siguiente**: el módulo de Eventos tiene
  ahora tres pestañas. **Calendario** los enseña como el sitio, pero con los borradores
  (borde punteado) y un filtro para quedarse solo con ellos. **Propuestas** pone en una
  tabla de pastorales por mes lo que cada una tiene en borrador para el año que viene, dice
  cuáles todavía no proponen nada y se imprime para la reunión de planeación. Proponer es
  capturar el evento sin publicarlo, como antes. La **lista** se descarga a Excel o se
  imprime / guarda como PDF con los filtros puestos, y los calendarios internos saltan a
  cualquier mes y año y se imprimen. Cada evento se **duplica** a otra fecha con un botón,
  como en cualquier calendario.
- **Los roles se simplificaron y las cuentas salen del equipo pastoral**: se retiraron los
  seis roles con la pastoral en el nombre (Administrador MESC, Consulta Catequesis…) y
  quedan Administrador, Editor, Coordinador, Coordinador general, Consulta y Secretaría —el
  rol dice qué puede hacer y la asignación sobre qué pastoral y sede—. Y cada cuenta se
  crea eligiendo a alguien del equipo pastoral, de donde vienen su nombre, su teléfono y su
  foto: antes la misma coordinadora estaba escrita de tres formas distintas entre las dos
  listas. Coordinador general, además, ya puede dar de alta y editar las cuentas de
  Coordinador y Consulta de su propia pastoral, sin depender del administrador para eso.
- **Quien coordina cada pastoral se elige del equipo pastoral**, no se escribe a mano: su
  nombre viene de su ficha, y pueden ser **una persona o varias** —en Matrimonios coordina
  un matrimonio; en Raíces, Betesaida y Dante, que no lo son—. Quién está con quién se
  marca en la ficha de cada persona y vale en toda la parroquia: de ahí sabe el panel
  cuándo dos que coordinan juntos son pareja y los marca con un corazón. El correo, en
  cambio, es de la pastoral y se escribe a mano: sobrevive a los relevos, en vez de
  publicar el correo personal de quien esté al frente hoy.
- **Cada quien puede tener un cargo distinto en cada pastoral**: Zulema es Coordinadora
  General en Profética, Coordinadora en Catequesis, Misionera en Misión y OMPE, Ministro
  en MESC y Coordinadora de Equipos en Cáritas Desayunador. El de la ficha, el cargo
  general, es opcional: sin él, junto a su nombre se muestra el más alto de sus cargos por
  pastoral. Se escribe en la ficha, debajo de cada pastoral,
  o lo pone quien coordina desde el panel de su pastoral, sin abrir la ficha. En «Quiénes
  somos» cada tarjeta lleva todos sus cargos, cada uno con su pastoral: primero los de
  coordinación general, luego los de coordinación y al final el resto.
- **La portada muestra lo último publicado en Facebook**, con el Page Plugin oficial
  (un iframe, sin token ni API propia) sobre la misma URL que ya se usaba para el icono
  del pie.
- **El alcance pasó a tener dos mitades, la pastoral y la sede**: eventos y cursos guardan
  ahora en qué sede ocurren, y una cuenta administra *sus pastorales* × *sus sedes*. Así se
  distinguen las tres coordinadoras de catequesis —la de la parroquia, la de San Pío y la
  de Jesús el Señor— sin duplicar el catálogo de pastorales; sin sedes marcadas, la
  coordinación es general. De paso se retiró la herencia por centro, que le entregaba a
  quien administraba un centro todas las pastorales ligadas a él: la administradora de
  MESC, marcada en las tres sedes, había acabado pudiendo editar los cursos de catequesis.
- **El panel ya no muestra módulos ajenos**: las tarjetas de acceso rápido del dashboard
  (`/admin/panel`) filtraban solo por permiso, y
  `mesc.ver`/`catequesis.ver`/`proclamadores.ver`
  los llevan todos los coordinadores a propósito —lo mismo que ya resolvía el menú
  lateral, pero le faltaba a esta pantalla—. La pastoral de Lectores, además, pasó a
  llamarse **Liturgia** en todo el panel (el slug ya lo decía el usuario real, el código
  seguía diciendo el nombre viejo).
- **Ministro de MESC, catequista y proclamador también se eligen del equipo pastoral**, mismo
  patrón que el responsable de pastoral y las cuentas: se encontró el mismo problema de
  fondo por tercera vez —una coordinadora estaba escrita como "Zulema" en un catálogo,
  "Zulema Alvarez" en otro y con su nombre completo en su ficha—. Con persona elegida,
  nombre y teléfono se toman de su ficha y se mantienen al día solos; sin persona, sigue
  funcionando el nombre libre de siempre.
- **Las pastorales se organizan en Comisiones** (Litúrgica, Profética, Pastoral de la
  Salud, De la Familia, De la Comunicación) que agrupan a las demás —MESC, Proclamadores y
  Coros bajo Litúrgica; Catequesis y Misión bajo Profética, etc.—, tanto en el listado del
  panel como en el sitio público. Dar de alta una pastoral nueva le da automáticamente,
  desde su propio panel básico (`Pastorales → Panel básico`), acceso a sus avisos, sus
  eventos, sus cursos y sus documentos, sin escribir código; que aparezca además en el
  menú del panel es un paso aparte que solo el Administrador puede activar, confirmando su
  contraseña.
- **Avisos y cursos se publican en dos escalones, no en uno.** Antes de salir al sitio web,
  una pastoral puede publicar hacia dentro, para sus propios miembros —y, si es una
  Comisión, también para los de las pastorales que agrupa—, sin que eso lo saque a la
  portada. El panel de inicio muestra lo publicado a cada quien ese mes, marcado como
  nuevo hasta que lo revisa. Con esto, Coordinador y Coordinador general ya publican
  también sus avisos, igual que ya publicaban sus eventos y sus cursos.
- **La pastoral de Lectores se llama ahora Proclamadores**, que es como se nombra a sí
  misma, y su módulo dejó de ser el hermano pobre de MESC: son ya cinco pantallas, y la
  primera —la que abre el módulo— es el catálogo de quién proclama, con lo que cada quien
  prefiere hacer, monitor, lectura o salmo cantado, porque es el dato con el que la
  coordinación arma un turno y por tanto lo que se consulta antes que nada; el calendario,
  que era la portada, pasó a ser la segunda. Detrás vienen su tablero de actividades, sus
  documentos descargables y sus colores litúrgicos, más la hoja imprimible del mes. Le
  falta solo lo que no le aplica: las visitas a enfermos y sus rutas. Las dos pantallas
  nuevas, actividades y documentos, **no trajeron tablas propias**: escriben en las que
  puede usar cualquier pastoral, así que un documento se captura una sola vez y se ve
  igual desde el módulo que desde el panel básico de la pastoral —Catequesis, que sí las
  tenía propias, dejó con eso de llevar dos listas de documentos ciegas la una a la otra—.
  Y MESC, Catequesis y Proclamadores salieron de la sección "Parroquia" del menú del panel
  a una propia, **"Pastorales"**, porque no administran la parroquia entera sino una
  pastoral concreta y van a ser varios. El nombre visible cambió en todo el panel, pero la
  URL pública `/pastorales/liturgia` se conservó tal cual, porque ya estaba en uso
  (después pasó a `/pastorales/proclamadores`, y la vieja redirige con 301; ver
  `PASTORAL_SLUGS_ANTERIORES` en `config/app.php`). Y se cargaron al equipo pastoral las 26 personas de la
  lista que levantó la propia pastoral —22 fichas nuevas; de las cuatro que ya estaban
  ahí, tres sirven también en MESC y la cuarta es la coordinadora—, con sus cumpleaños, que
  el panel de inicio ya avisa.
- **El tipo de un aviso dejó de ser una etiqueta, y lo que está sin leer se avisa.** Un
  **comunicado** es un aviso de una pastoral dirigido a toda la parroquia, así que lo leen
  también las demás —la coordinadora de Coros ve el comunicado de MESC, con el nombre de
  quien lo publica—, sin que eso se confunda con dejar la pastoral vacía, que sigue
  significando un aviso de la parroquia, sin dueño. Los avisos publicados a cada quien
  aparecen en la pantalla de inicio con el icono de su tipo y su resumen, y la campana de
  la barra —que antes solo contaba los mensajes del formulario de contacto— suma ahora los
  avisos sin leer y al pulsarla despliega la lista, con un enlace a cada uno; el menú
  lateral repite la cuenta en las insignias de Mensajes y de Avisos. "Sin leer" es lectura
  real de cada persona, no "publicado desde tu último ingreso": abrir el aviso baja el
  contador y no vuelve a subir.
- **El párroco ya publica el evangelio del día y su reflexión desde el panel**, como dos
  campos de texto largo separados —la lectura es obligatoria, la reflexión no, porque un
  día puede salir sin que le haya dado tiempo de escribirla—, con un solo estado de
  borrador o publicado. Solo pueden hacerlo Administrador y Editor, así que el párroco
  necesita una cuenta con alguno de esos dos roles para publicarlo él mismo. Por ahora vive
  solo en la portada, justo después de su bienvenida, y solo mientras es el día de hoy.

- **Quién con quién, y quién lleva cada pastoral.** El equipo pastoral guarda las parejas
  —un matrimonio es el mismo en Matrimonios, en AMA y en JECSA, así que se marca una sola
  vez, en la ficha de cada persona—. Una pastoral la coordinan las personas que haga falta,
  matrimonio o no, cada una en su renglón del formulario; si las dos que coordinan son
  pareja, el panel lo marca con un corazón. Emparejar es opcional: quien participa por su
  cuenta se queda como está. El nombre de quien coordina se lee sin abrir la ficha: en el
  listado y en el panel de cada pastoral, y en el sitio público bajo cada Comisión y en
  cada tarjeta.
- **Cada pastoral tiene su propio correo.** Antes se copiaba del correo de acceso de quien la
  coordinaba, lo que publicaba en el sitio una dirección personal y la cambiaba en cada
  relevo; ahora es un campo suyo, que se escribe a mano y se queda.
- **La ficha de la pastoral la editan administración y coordinación general**, no quien
  coordina una sola sede: esa ficha es de la pastoral entera. Y el panel explica qué hace
  cada rol —debajo del selector al dar de alta una cuenta, y al pasar el ratón sobre el rol
  en el listado—, para no tener que recordarlo de memoria.
- **Avisarle por WhatsApp a la gente de una pastoral.** Junto a cada integrante hay un botón
  que abre la conversación con el mensaje ya escrito —el texto se teclea una vez arriba del
  listado y lo llevan todos, con `{nombre}` donde vaya el nombre de pila—. Funciona igual
  con quien tiene ficha en el equipo y con quien está anotado solo con su nombre y su
  teléfono, que era la mitad del problema. Son enlaces `wa.me`: abren WhatsApp, no mandan
  nada por su cuenta, así que no hay costo, ni trámite con Meta, ni una sola llamada
  saliente desde el servidor.
- **Los teléfonos se validan al capturarlos.** No se validaban en ninguna parte: en el
  formulario de contacto bastaba con que el campo no estuviera vacío, y una extensión
  pegada al número se guardaba tal cual y luego no llevaba a nadie. Ahora los trece campos
  de teléfono del panel y del sitio piden diez dígitos —escritos como se quiera— o el
  número de otro país con su `+` delante, y lo explican debajo del campo. Ninguno de los
  teléfonos ya guardados quedó fuera de la regla.
- **El sitio y el panel cambiaron de diseño.** Se probó primero como propuesta aparte, en
  React, y se trasladó a las plantillas PHP sin tocar el panel ni la base. El sitio
  conserva la paleta —azul, dorado y azul noche— sobre fondo marfil, con títulos en
  Fraunces y texto en Inter, servidas desde `assets/fonts`. La portada pasó a franjas:
  cabecera con ilustración y las próximas misas, evangelio y reflexión en dos columnas
  plegables, la semana de horarios en pestañas con filtro por sede —la misma sección que
  la página de Horarios—, la fiesta patronal con cuenta regresiva cuando se publica,
  sacramentos en acordeón, pastorales por comisión, agenda, quiénes somos y contacto. El
  panel tomó la misma identidad sin mover un solo botón: barras en azul noche, tarjetas
  con filete, iconos discretos en las tablas y filtros segmentados. De paso, las hojas de
  estilo se versionan por la fecha del archivo (`url_activo_versionado()`), porque con
  solo `APP_VERSION` el navegador se quedaba con estilos viejos sobre páginas nuevas.
- **La portada, pulida.** Sin cambiar paleta, fuentes ni ilustración, se quitó lo que
  delataba una plantilla: los antetítulos sobre cada título, las sombras en reposo, los
  filetes y las tarjetas con icono. La tipografía quedó en seis tamaños; las pastorales de
  la portada pasaron a una lista a dos columnas con un solo **Quiero participar**; en las
  próximas misas la hora va primero, y los siete días de Horarios caben en un teléfono. En
  el panel, la campana y el menú del usuario se despliegan con una transición breve que
  respeta la preferencia de reducir el movimiento.
- **El manual tiene videos.** Uno por capítulo, narrados con voz neuronal y con
  subtítulos, armados por `herramientas/videos_manual.py` con las mismas capturas del
  manual —ya con los datos personales tapados—. Se versionan los guiones, no los videos;
  ver [`docs/videos/`](docs/videos/README.md).

Falta el resto del contenido real y el despliegue a producción — ver
[`docs/DESPLIEGUE.md`](docs/DESPLIEGUE.md). La fase 2 (aula virtual con tareas y
calificaciones sobre el catálogo de cursos) sigue fuera de este alcance. Ver
[`docs/PLAN.md`](docs/PLAN.md) para el detalle de cada etapa y del trabajo posterior.

## Stack

| Componente | Elección |
|---|---|
| Lenguaje | PHP 8.1 o superior, orientado a objetos |
| Base de datos | MySQL 5.7+ / MariaDB 10.3+ |
| Acceso a datos | PDO con sentencias preparadas |
| Framework | Ninguno — arquitectura MVC propia |
| Dependencias PHP | Ninguna. Sin Composer, sin `vendor/` |
| Frontend | Bootstrap 5.3.3 y Bootstrap Icons 1.11.3 por CDN, JavaScript vanilla. Fuentes Fraunces e Inter servidas desde `assets/fonts` (SIL OFL). Leaflet 1.9.4 y OpenStreetMap solo en el mapa de MESC |
| Servidor | Apache con `mod_rewrite` (XAMPP en local, cPanel en producción) |

La decisión de no usar framework ni dependencias es deliberada: el sitio debe poder
instalarse en un hosting compartido de cPanel sin acceso SSH, copiando archivos e
importando un `.sql`. Ver [`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md).

El repositorio versiona un `package.json` que declara `bootstrap-icons`, pero **el sitio no
sirve esa copia**: las plantillas cargan los iconos del CDN, `node_modules/` está ignorado y
`npm` no hace falta ni para instalar ni para desplegar. Es constancia de la dependencia, no
un paso de compilación. El detalle —y la discrepancia de versiones que arrastra— está en
[`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md#dependencias-lo-que-se-sirve-y-lo-que-solo-está-declarado).

## Requisitos

- PHP 8.1 o superior con las extensiones `pdo_mysql`, `fileinfo`, `dom` y `mbstring`.
  `gd` es opcional (habilita el redimensionado de imágenes).
- MySQL 5.7 o superior, o MariaDB 10.3 o superior.
- Apache con `mod_rewrite` activo. Sin él, el sitio funciona igual con URLs de tipo
  `?area=publico&modulo=avisos` (ver la constante `URLS_AMIGABLES`).

## Instalación en local (XAMPP)

1. Clonar el repositorio dentro de `C:\xampp\htdocs\`:

   ```
   git clone https://github.com/tinogas/web-parroquia-nsdlp.git WebParroquia
   ```

2. Crear la base de datos en phpMyAdmin con cotejamiento `utf8mb4_unicode_ci`:

   ```sql
   CREATE DATABASE parroquia_nsdlp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Importar `install.sql` en esa base de datos.

4. Copiar la configuración de conexión y editarla con las credenciales locales:

   ```
   copy config\database.example.php config\database.php
   ```

5. Para ver los errores de PHP en pantalla, copiar también los ajustes de desarrollo. Sin
   este archivo el sitio se comporta como en producción y no muestra ninguno:

   ```
   copy config\entorno.example.php config\entorno.php
   ```

6. Encender el instalador con un archivo vacío, abrir
   `http://localhost/WebParroquia/setup.php` y crear la cuenta de administrador. Al terminar
   se apaga solo:

   ```
   type nul > config\instalar.txt
   ```

7. El sitio queda en `http://localhost/WebParroquia/` y el panel en
   `http://localhost/WebParroquia/admin/`.

No hace falta tocar `APP_URL`: se deduce de dónde está `index.php`, así que funciona
igual en una subcarpeta de XAMPP que en la raíz de un dominio. Tampoco `.htaccess` ni
`APP_DEBUG`, que viene apagado y solo se enciende en `config/entorno.php`.

`config/database.php`, `config/entorno.php` y el contenido de `uploads/` están excluidos del
control de versiones a propósito.

### Levantarlo sin Apache

Para probar sin montar XAMPP, el proyecto trae un router para el servidor integrado de
PHP que reproduce las reglas de reescritura del `.htaccess`:

```
php -S localhost:8080 router.php
```

`router.php` es solo una herramienta de desarrollo; en Apache y en cPanel no interviene.

En Windows, `herramientas/servidor_local.ps1` hace lo mismo sin dejar una terminal ocupada:
arranca el MySQL de XAMPP si no estaba y el servidor de PHP en `http://localhost:8080`,
los dos ocultos, y comprueba que la página abra y llegue a la base. Lo que ya estaba arriba
lo deja como está.

```
.\herramientas\servidor_local.ps1
```

### Compartirlo para que otros lo revisen

`herramientas/tunel.ps1` abre un túnel de Microsoft Dev Tunnels hacia ese servidor y deja
la liga en el portapapeles; correrlo otra vez lo cierra. La liga es siempre la misma porque
el túnel es fijo: se crea una vez con la cuenta Microsoft de quien desarrolla y su ID se
anota en `herramientas/.env` (`TUNEL_ID`), fuera del repositorio. Los pasos para crearlo
están en la ayuda del script:

```
.\herramientas\tunel.ps1                    # lo abre; otra vez, lo cierra
Get-Help .\herramientas\tunel.ps1 -Full     # cómo preparar el túnel la primera vez
```

Quien tenga la liga entra al sitio con la base de esta computadora: lo que cambie en el
panel se queda. Para que revisen el panel sin tocar los datos de trabajo, conviene apuntar
el servidor a una copia de la base.

## Estructura del proyecto

```
WebParroquia/
├── index.php            Front controller único
├── router.php           Reglas de reescritura para `php -S` (solo desarrollo)
├── setup.php            Instalador; apagado mientras no exista config/instalar.txt
├── install.sql          Esquema completo y datos semilla
├── .htaccess            Seguridad, cabeceras y URLs amigables
├── docs/                Documentación del proyecto
├── config/              Configuración de la aplicación y de la base de datos
├── core/                Núcleo: Router, Controller, Model, Auth, Session, Config…
├── shared/views/        Los dos layouts y sus parciales
├── modules/             Un directorio por sección (admin + público + modelo)
├── assets/              CSS y JavaScript propios
├── uploads/             Archivos subidos desde el panel
├── backups/             Respaldos .sql generados desde el panel (su contenido no se versiona)
└── herramientas/        Carga masiva y scripts de desarrollo; no se despliega
```

Cada módulo agrupa su controlador de administración, su controlador público, su modelo
y sus vistas. Ver [`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md).

## Herramientas de línea de órdenes

`herramientas/` no forma parte del sitio: nada de lo que hay ahí se ejecuta durante una
petición HTTP, y no se sube al servidor. Hoy contiene dos pares de scripts con la misma
forma —un `.py` que abre el `.xlsx` y un `.php` que escribe en la base—: el que cargó la
agenda parroquial de 2026 —467 eventos y 22 actividades semanales— desde el `.xlsx` en el
que se transcribió la agenda impresa, y el que metió al equipo pastoral la lista de
Proclamadores (`extraer_proclamadores.py` e `importar_proclamadores.php`). El primero, paso
a paso:

```
python herramientas/extraer_agenda.py                        # saca la hoja revisable
…se revisa y corrige agenda-2026-extraida.xlsx en Excel…
python herramientas/extraer_agenda.py --a-json agenda-2026.json
php herramientas/importar_agenda.php --dry-run               # dice qué haría
php herramientas/importar_agenda.php                         # lo hace
```

`extraer_agenda.py` necesita Python 3 con `openpyxl`, que es una dependencia **de la máquina
de desarrollo, no del proyecto**: el sitio no la usa. El importador es PHP puro y solo corre
desde la línea de órdenes; por HTTP responde 403.

Dos cosas que conviene saber antes de usarlos: la extracción marca en una hoja `Revisar` todo
lo que no pudo resolver sola, y ese repaso en Excel es parte del proceso, no un extra
opcional; y la importación es idempotente pero **no queda registrada en la auditoría**, así
que lo que da constancia de la carga es el respaldo previo. Las hojas de cálculo de origen y
el JSON intermedio están excluidos del control de versiones; los scripts, no. El porqué de
cada decisión está en
[`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md#carga-de-la-agenda-parroquial-2026-herramientas).

## Documentación

| Documento | Contenido |
|---|---|
| [`docs/manual/`](docs/manual/README.md) | **Manual de usuario** para el equipo parroquial: cómo se usa el sitio y el panel, con capturas. Se entrega en Word, armado con `herramientas/manual_a_word.py` |
| [`docs/PLAN.md`](docs/PLAN.md) | Alcance de la fase 1, lo excluido y por qué, etapas de implementación |
| [`docs/ARQUITECTURA.md`](docs/ARQUITECTURA.md) | Patrón MVC, routing de dos áreas, layouts, contenido editable, decisiones y sus trade-offs |
| [`docs/BASE-DE-DATOS.md`](docs/BASE-DE-DATOS.md) | Diccionario de datos completo y convenciones SQL |
| [`docs/PRIVACIDAD.md`](docs/PRIVACIDAD.md) | Obligaciones legales, qué nunca se publica, retención de datos |
| [`docs/DESPLIEGUE.md`](docs/DESPLIEGUE.md) | Puesta en producción en cPanel |

## Antes de tocar el código

Cuatro reglas que el proyecto no negocia:

1. **Cero dependencias en el servidor.** Nada de Composer, nada de `vendor/`, ninguna
   librería de PHP descargada: si algo hace falta, se escribe con las funciones nativas. Lo
   que el navegador carga de un CDN —Bootstrap, sus iconos, y Leaflet solo en el mapa de
   MESC— está autorizado explícitamente en la CSP del `.htaccess`; sumar un origen nuevo ahí
   es una decisión que se justifica, no un trámite.
2. **Nada se imprime sin escapar.** Todo eco de una vista usa `e()`, el atajo de
   `htmlspecialchars()` definido en `core/helpers.php`. La única excepción son los
   campos de contenido enriquecido, que pasan por `core/SanitizadorHtml.php` al
   guardarse; están señalados con un comentario en el código.
3. **Ninguna URL se escribe a mano.** Se construyen con `url_publica()`, `url_admin()`
   y `url_post()`. Es lo que permite que el sitio funcione con o sin `mod_rewrite`, y
   en subcarpeta o en la raíz de un dominio.
4. **Los datos personales de menores no se publican nunca.** Ver
   [`docs/PRIVACIDAD.md`](docs/PRIVACIDAD.md) antes de agregar cualquier vista pública
   que toque inscripciones, mensajes o fotografías.

## Licencia

Uso interno de la Parroquia Nuestra Señora de la Paz.
