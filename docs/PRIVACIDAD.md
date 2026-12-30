# Datos personales y privacidad

## Por qué este documento existe

Un sitio parroquial parece inofensivo hasta que se mira lo que realmente maneja: nombres,
fechas de nacimiento, teléfonos y correos de niños inscritos a catequesis o a un curso, y
de sus padres. Son datos personales de **menores de edad**, la categoría que la Ley
Federal de Protección de Datos Personales en Posesión de los Particulares (LFPDPPP) trata
con más cuidado.

Las reglas de este documento **no son recomendaciones**. Son requisitos del sistema, y
están implementadas en el código. Cualquiera que agregue una vista pública que toque
inscripciones, mensajes o fotografías debe leer esto antes.

## Aviso de privacidad

Vive en la tabla `paginas` con el slug `aviso-de-privacidad`, y está enlazado desde el
footer de todas las páginas y desde cada formulario.

Debe ser un **aviso integral**, es decir, contener:

- Identidad y domicilio del responsable, que es la parroquia.
- Finalidades del tratamiento, con las **primarias separadas de las secundarias**.
- Qué datos se recaban.
- Transferencias a terceros, si las hubiera. Idealmente ninguna.
- Los medios para ejercer los **derechos ARCO** —acceso, rectificación, cancelación y
  oposición—: un correo electrónico y el domicilio de la oficina parroquial.
- Mención expresa del tratamiento de datos de menores y del consentimiento del padre,
  madre o tutor.
- El procedimiento para revocar el consentimiento.

## Consentimiento

### Versionado

El aviso de privacidad cambiará con el tiempo. Sin registrar qué versión aceptó cada
persona, no hay forma de demostrar a qué dio su consentimiento.

Por eso existe la constante `AVISO_VERSION` en `config/app.php`, espejada en la clave
`aviso_privacidad_version` de la tabla `configuracion`. Cada registro de
`inscripciones_curso` y `mensajes_contacto` guarda tres columnas:

| Columna | Qué guarda |
|---|---|
| `consentimiento` | Que la persona marcó la casilla |
| `consentimiento_ip` | Desde dónde |
| `aviso_version` | Qué texto exacto aceptó |

Al publicar una versión nueva del aviso se incrementa la constante. Los consentimientos
anteriores quedan asociados a su versión.

### La casilla

Está en el parcial reutilizable `shared/views/parciales/consentimiento_privacidad.php`:

- **Nunca premarcada.** Un consentimiento premarcado no es consentimiento.
- Texto: *"He leído y acepto el Aviso de Privacidad"*, con enlace que abre en una pestaña
  nueva para no perder lo que la persona ya escribió.
- **Validada en el servidor.** Si no viene marcada, no se inserta el registro. La
  validación en JavaScript es cortesía para el usuario, no un control.

## Menores de edad

Si la fecha de nacimiento capturada implica menos de 18 años:

1. El servidor pone `es_menor = 1`. **Se calcula en el servidor**, nunca se confía en lo
   que mande el formulario.
2. Los campos `tutor_nombre`, `tutor_parentesco` y `tutor_telefono` pasan a ser
   obligatorios, validados en el servidor y no solo en el navegador.
3. El texto del consentimiento cambia a *"Como padre, madre o tutor, autorizo el
   tratamiento de los datos personales del menor…"*.

## Minimización

Solo se pide lo que hace falta para el trámite.

**No se pide** CURP, RFC, número de seguridad social, ni datos sensibles en el sentido de
la ley —origen étnico, creencias religiosas, preferencias sexuales, opiniones políticas—,
con una única excepción documentada abajo: el estado de salud en el registro de MESC.

## Dato sensible: MESC (issue #3)

El módulo de Ministros Extraordinarios de la Comunión (`mesc_visitas`) registra visitas a
enfermos para llevarles la comunión. El solo hecho de que alguien aparezca ahí revela que
está enfermo, que la LFPDPPP clasifica como **dato personal sensible** (Art. 3, fr. VI),
con un estándar de protección más alto que el de cualquier otro dato que maneja este
sitio, empezando por el consentimiento: debe ser **expreso**, no basta uno tácito o
implícito como el de una casilla web.

Por diseño, este módulo **no tiene ningún formulario público**: nadie llena su propio
registro de MESC en el sitio. El alta la hace el equipo pastoral desde el panel, después
de que la familia solicita la visita **en persona o por teléfono**, momento en el que se
obtiene ese consentimiento expreso fuera del sistema — igual que ya ocurre hoy en la
práctica pastoral real, sin necesidad de digitalizarlo. Por eso `mesc_visitas` no tiene
columnas de `consentimiento`/`consentimiento_ip`/`aviso_version` como sí las tiene
`inscripciones_curso`: ese patrón asume un formulario web que aquí no existe.

Protecciones en el código:

- **Nunca se expone públicamente.** `MescModel` no tiene un solo método de lectura sin
  autenticación; a diferencia de avisos, eventos o galería, no hay `MescPublicoController`.
- **Alcance más estrecho que el resto del contenido pastoral.** Se rige por
  `requireAlcancePastoral()`, igual que avisos o eventos, pero el permiso `mesc.*` **no**
  se concede a secretaría (que sí ve inscripciones y mensajes): es una actividad de la
  propia pastoral de MESC, no un trámite administrativo general, y cuantas menos cuentas
  puedan verlo, mejor.
- **El aviso de privacidad** (`paginas.aviso-de-privacidad`) menciona esta finalidad y su
  base de consentimiento por separado del resto. Ver la plantilla sembrada en
  `install.sql`.

## Qué nunca se publica

Esta es la lista corta, y se aplica en el código, no solo en el criterio de quien
administre:

**Nombres, fotografías ni datos de menores en el sitio público.** Para que una foto de la
galería se vea, quien la sube declara que tiene permiso de las personas o de sus tutores
(`autorizacion_imagen`), el administrador la autoriza (`autorizado`) y su álbum está
publicado. Las dos columnas arrancan en 0. Cada álbum lleva la liga «Pedir que se quite una
foto». El archivo de una foto pendiente existe en el servidor: no aparece en ninguna página,
pero quien tenga su dirección exacta podría abrirlo.

**Listas de inscritos o folios.** Viven exclusivamente en el panel autenticado. No hay ni
habrá una vista pública de "quiénes se inscribieron".

**Domicilios y teléfonos particulares** de feligreses o del equipo pastoral **en el sitio
público**. De la tabla `personas` se publica únicamente el correo institucional. Dentro del
panel es otra cosa: el teléfono del equipo pastoral es dato de trabajo y sirve para
contactarlos —ver el permiso `personas.contactar` en la tabla de abajo—.

## Contador de visitas

El sitio cuenta personas y páginas por día (`visitas_dia`) **sin cookies y sin guardar
direcciones IP**. Para no contar dos veces a alguien el mismo día se anota en
`visitas_huellas` un SHA-256 de una sal aleatoria del día, la IP y el navegador. Al empezar
el día siguiente se borran las huellas y la sal (con la primera visita), así que de días
pasados solo quedan dos números.

## Control de acceso

| Rol | Ve datos personales |
|---|---|
| Administrador | Sí |
| Secretaría | Sí |
| Editor | No |
| Coordinador | **No** los de terceros. Sí el contacto de su propia pastoral |

Lo que esta tabla gobierna son los datos de **terceros**: las inscripciones a cursos y los
mensajes de contacto, que traen datos de menores. Ahí un coordinador no entra, ni siquiera
tratándose de su pastoral.

Distinto es el contacto de su propia gente. Del equipo pastoral, un coordinador ve el
nombre, el cargo y el teléfono de los integrantes de su pastoral, y con el permiso
`personas.contactar` puede escribirles por WhatsApp desde el panel. No ve el domicilio, la
fecha de nacimiento ni el resto de la ficha: eso sigue tras `personas.ver`, que ninguna
coordinación tiene. La versión anterior de esta tabla decía "**No**, ni siquiera de su
propia pastoral", y era falsa desde antes de que existiera ese permiso: los listados de
ministros, catequistas, proclamadores y coristas muestran el teléfono en texto plano a
quien coordina.

Al abrir WhatsApp, el número pasa al celular de quien escribe y la conversación ocurre
fuera de este sistema: es contacto entre personas del equipo, no una base de datos que el
panel exporte.

El rol de secretaría existe precisamente para esto: separar a quien administra trámites de
quien edita la web. Un coordinador de pastoral juvenil publica avisos y sube fotos de sus
actividades, pero no tiene por qué ver las actas de nacimiento de los niños de catequesis.

Esta tabla no aplica a MESC: ahí la regla es distinta (ver la sección "Dato sensible:
MESC" arriba). Un coordinador **sí** ve las visitas, pero únicamente de la pastoral de
MESC que tenga asignada; secretaría **no** las ve, aunque sí vea el resto de datos
personales del sitio.

### El enlace personal de los integrantes

Cada integrante del equipo pastoral puede tener un enlace personal (`/mi/<token>`) sin
cuenta ni contraseña. Con él ve, de **sus** pastorales, lo mismo que vería con una cuenta de
Consulta: quién coordina y cuándo se reúnen, los avisos internos, los eventos (también los que
no salen en el sitio), el tablero y los documentos. En MESC y Proclamadores ve además **sus**
turnos, el rol del mes —los nombres de quién sirve en cada misa, lo mismo que el rol impreso
que ya se reparte— y **sus** solicitudes de cambio. No ve teléfonos, domicilios, fichas, la
lista de integrantes ni las visitas a enfermos, y no administra nada.

El enlace funciona como una llave: quien lo tenga entra como esa persona. Por eso:

- Se le manda solo a ella, y la página le recuerda que no lo comparta.
- La coordinación puede generar uno nuevo en cualquier momento; el anterior deja de servir
  en el acto.
- Se apaga solo al desactivar la ficha de la persona; cada pastoral desaparece de su página
  al sacarla de esa pastoral en su ficha, y los turnos al sacarla de la lista.
- Lo más que puede hacer alguien con un enlace ajeno es pedir un cambio de turno, que la
  coordinación igual tiene que aprobar, y queda en la bitácora a nombre de esa persona.
- La página no se indexa (`noindex`, `robots.txt`), no se guarda en caché y no deja el token
  en la barra de direcciones después de abrirlo.

Crear o regenerar un enlace queda en la auditoría (`crear_enlace`, `regenerar_enlace`), lo
mismo que cada solicitud pedida o retirada desde él.

## Trazabilidad

La función `auditoria()` se llama **también en la lectura** de datos personales, no solo
al escribirlos:

- Al abrir el listado o el detalle de una inscripción a un curso: `accion = 'consultar'`.
- En **cada exportación a CSV**, que es el punto por donde los datos salen del sistema.

Es lo que permite responder con hechos si alguien pregunta quién consultó su información.

**Impersonación ("Usar como…").** El administrador puede operar el panel con la sesión de
otra cuenta, incluida secretaría. Sin más, eso podría volver ambigua la pregunta "¿quién
consultó este dato?": la fila de auditoría mostraría a secretaría, aunque quien realmente
haya abierto el registro fuera el administrador actuando como ella. La columna
`admin_real_id` de `auditoria` resuelve esto: queda el administrador real detrás de
cualquier consulta o exportación hecha durante una impersonación. Ver
[`ARQUITECTURA.md`](ARQUITECTURA.md), sección "Impersonación".

## Retención

**Pendiente, no implementado.** La fase 1 original tenía un mecanismo de retención
—`configuracion.retencion_meses_solicitudes` y la acción `solicitudes.purgar`, que
anonimizaba (nunca borraba) las solicitudes de sacramento ya cerradas— pero se eliminó por
completo junto con el formulario de solicitud en línea (issue #3, ver
[`ARQUITECTURA.md`](ARQUITECTURA.md)).

Hoy **no existe ningún mecanismo automático de retención o anonimización** para los datos
que el sitio sigue recolectando (`inscripciones_curso`, `mensajes_contacto`). Si la
parroquia decide que hace falta uno, hay que construirlo de nuevo — el patrón ya probado
(anonimizar campos personales, conservar folio/estado/fechas para estadística, dejar
constancia en la auditoría) sigue siendo válido como referencia, pero el código que lo
implementaba ya no existe.

## Transporte

En producción, HTTPS obligatorio: redirección forzada y cabecera HSTS en `.htaccess`. La
clase `Session` ya marca la cookie como `secure` cuando detecta HTTPS.

Un formulario con datos de menores viajando en texto plano no es aceptable, y hoy no hay
excusa: los certificados son gratuitos y cPanel los emite en dos clics.

## Checklist antes de publicar el sitio

- [ ] El aviso de privacidad está redactado, revisado y publicado.
- [ ] `AVISO_VERSION` y la clave en `configuracion` coinciden.
- [ ] Todos los formularios públicos muestran la casilla de consentimiento sin premarcar.
- [ ] Un envío sin consentimiento se rechaza del lado del servidor.
- [ ] Una fecha de nacimiento de menor exige los datos del tutor.
- [ ] La galería pública no muestra imágenes sin `autorizacion_imagen` y sin `autorizado`.
- [ ] Ninguna URL pública devuelve datos de inscripciones.
- [ ] Un usuario con rol coordinador no puede abrir el módulo de inscripciones.
- [ ] La auditoría registra la consulta y la exportación de datos personales.
- [ ] Ningún rol distinto de administrador o coordinador de la pastoral de MESC puede ver `mesc_visitas`.
- [ ] HTTPS está activo y forzado.
