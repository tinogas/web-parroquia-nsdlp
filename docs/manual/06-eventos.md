# 6. Eventos

Un evento es algo que pasa un día y a una hora: la posada, el retiro de
Adviento, la reunión mensual de una pastoral. Van al calendario del sitio y,
publicados o no, a la agenda interna del equipo.

**Menú:** Comunicación → Eventos.

Arriba hay tres pestañas, que son tres maneras de ver los mismos eventos:
**Lista**, **Calendario** y **Propuestas** del año que viene. Las dos últimas
se explican más abajo.

## El listado

![El listado de eventos](img/eventos-lista.webp)

Como el de avisos, pero con **más filtros, y todos se combinan**:

- **El estado**, en la fila de botones: *Todos*, *Publicados*, *Borradores*.
- **La pastoral** y **la sede**, cada una en su selector.
- **Día, mes y año**, en tres selectores sueltos. Son los que más se usan: la
  agenda de la parroquia tiene cientos de eventos cargados, y casi siempre se
  busca «lo de este mes». Se eligen y se pulsa **Filtrar**.

Cada renglón dice el título —con la pastoral y la sede en dos etiquetas
debajo—, la fecha con su hora, el lugar y el estado. A la derecha, el lápiz
para editar, las dos hojas para **duplicar** y el bote para borrar. Con el botón azul **Nuevo evento** se crea
uno.

### Sacar la lista: Excel, PDF o papel

Encima del listado, a la derecha, hay tres botones. Los tres llevan **los
eventos del filtro que tienes puesto, todos**, no solo los quince de la página
que estás viendo; y en orden de fecha, del primero al último.

- **Excel** descarga una hoja (`eventos-2026-03.xlsx`, por ejemplo: el nombre
  dice el filtro). Trae fecha, hora, cuándo termina, el evento, la pastoral, la
  sede, el lugar, si está publicado y quién lo capturó. Las fechas son fechas de
  verdad: en Excel se pueden ordenar y filtrar por mes, y la primera fila ya
  viene con los filtros puestos.
- **PDF** abre en otra pestaña una hoja lista para imprimir, partida por meses,
  y enseguida la ventana de impresión. Ahí, en **Destino**, se elige
  **«Guardar como PDF»** y se pulsa **Guardar**. El PDF lo hace el propio
  navegador; no hay que instalar nada.
- **Imprimir** abre esa misma hoja y la manda a la impresora.

Arriba de la hoja va el logo de la parroquia, en negro, y se dice cuántos eventos son, qué filtros se usaron y la fecha
en que se imprimió, para que el papel se entienda solo. Quien no tiene alcance
sobre toda la parroquia saca lo mismo que ve en su lista: lo de sus pastorales y
lo general.

## El calendario

![Los eventos en calendario](img/eventos-calendario.webp)

La pestaña **Calendario** enseña los eventos **igual que el calendario del
sitio** —con sus vistas de *Día*, *Semana*, *Mes* y *Año*, y las flechas para
ir al periodo anterior o al siguiente—, pero con una diferencia que es la razón
de que exista: **aquí también salen los borradores**. Se distinguen por el
**borde punteado**; lo publicado va lleno.

Encima están los filtros:

- **Todos / Publicados / Borradores.** Con *Borradores* queda solo lo que
  todavía no se anuncia: lo que las pastorales tienen propuesto.
- **Pastoral** y **Sede**, para quedarse con lo de una comunidad.

Para ir lejos sin dar clic mes por mes, junto a las flechas están los
selectores de **mes** y **año**: se elige, por ejemplo, *Marzo* y *2027*, y el
calendario salta ahí sin perder la vista ni los filtros. (En la vista *Año* solo
aparece el del año.)

El botón **Imprimir** imprime —o guarda como PDF, eligiendo «Guardar como PDF»
en Destino— el periodo que estás viendo, en hoja horizontal y sin el menú ni los
botones. Los filtros que tenías puestos salen escritos junto al título, para que
en el papel se sepa si es «solo borradores» o «solo Catequesis».

Al pasar el ratón por una casilla se ve de qué pastoral es, y con un clic se
abre su formulario. **Solo es enlace lo que puedes editar**: lo de las demás
pastorales se ve, pero no lleva a ninguna parte. Es la misma regla de la
agenda interna (capítulo 8): aquí se mira todo, y se toca lo tuyo.

> La diferencia con la **Agenda** es que aquí solo hay eventos —la agenda
> junta también los cursos— y que el filtro de borradores es de verdad: la
> agenda los atenúa, este calendario puede quedarse solo con ellos.

**Borrador, autorizado, publicado.** Todo evento nace en borrador. El
administrador lo **autoriza** (el párroco revisa y él lo marca) y hasta entonces
no se puede publicar. En la lista se autoriza o publica de uno en uno con los
botones de cada fila, o varios a la vez marcando las casillas; **Todos los de
este filtro** incluye las demás páginas. Si alguien que no es administrador
cambia título, fecha, hora o lugar, el evento vuelve a borrador.

**Horario ocupado.** No se puede guardar un evento si a esa hora ya hay otro en
el mismo lugar, sea borrador o publicado; el panel dice cuál es y conserva lo
que habías escrito. Los de todo el día solo se rechazan si además tienen el
mismo título.

## Las propuestas del año que viene

![Las propuestas de las pastorales para el año que viene](img/eventos-propuestas.webp)

Cada pastoral captura sus fechas del año siguiente **como borrador**, con
**Publicado** apagado. La pestaña **Propuestas** las junta todas en una sola
pantalla para revisarlas antes de publicarlas.

**Arriba, tres números:** cuántas fechas hay propuestas, cuántas pastorales ya
propusieron algo y **cuántas no tienen ninguna fecha todavía**; con **Ver
cuáles** sale la lista, que es la de a quién hay que recordarle. Las Comisiones
no cuentan en esa lista, porque casi nunca programan a su nombre: lo hacen sus
dimensiones.

**Los filtros:**

- **Año.** Salen los años que tienen eventos, el actual y el siguiente. El
  botón **+** abre uno más; en cuanto le capturas una fecha, se queda en la
  lista y aparece el botón del que sigue.
- **Año.** Por omisión, el que viene. Se puede ver también el actual, el
  anterior o los siguientes.
- **Mostrar.** Por omisión *Solo borradores*, que son las propuestas. Con
  *Borradores y publicados* se ve el año completo, y con *Solo publicados*,
  lo que ya se anunció.
- **Sede**, si la parroquia tiene más de una.
- **Imprimir**, para llevar la tabla a la reunión de planeación.

![La tabla de pastorales por mes](img/eventos-propuestas-tabla.webp)

**La tabla** tiene una fila por pastoral, agrupadas bajo su Comisión como en el
sitio, y una columna por mes. En cada casilla van las fechas de esa pastoral
ese mes: el número es el día, y luego el título. **«12–14»** es un evento que
dura del 12 al 14; **«28+»**, uno que sigue en el mes siguiente. Los borradores
van con borde punteado, igual que en el calendario. Al pasar el ratón se ve el
detalle —fecha completa, hora, lugar y sede—, y con un clic se abre para
editarlo o publicarlo. La primera fila, **General de la parroquia**, es lo que
no tiene pastoral.

El interruptor **Ocultar las pastorales sin fechas** deja solo las filas con
algo; la Comisión se queda como encabezado si alguna de sus dimensiones tiene
fechas. El navegador recuerda cómo lo dejaste.

> **Quién ve qué.** El administrador y el editor ven todas las pastorales y la
> lista de las que faltan. Una coordinación ve la misma tabla, pero solo con
> sus pastorales y sin esa lista: le sirve para revisar su propio año.

Para **publicar** una fecha ya aprobada no hace falta salir de aquí: se le da
clic, se enciende **Publicado** y se guarda.

## El formulario

![El formulario de un evento](img/eventos-form.webp)

### Cuándo y dónde

- **Título.** Obligatorio.
- **Inicio.** Fecha **y hora**. Es el único dato de tiempo obligatorio.
- **Fin.** Opcional. Se deja en blanco si el evento es de un solo momento; se
  llena cuando dura un rato, o varios días.
- **Todo el día.** Para lo que no tiene hora —una jornada, un día de campo—.
  Con esta palomita el calendario deja de mostrar la hora.
- **Lugar.** Texto libre: «Salón parroquial», «Templo», «Casa de retiros». Es
  distinto de la sede: la sede dice a qué comunidad pertenece el evento, el
  lugar dice dónde se junta la gente.
- **Descripción.** Con el editor de texto, para los detalles.

> **Un evento de varios días se marca en todos sus días.** Si pones inicio el
> viernes y fin el domingo, aparece el viernes, el sábado y el domingo, no solo
> el primer día. Es lo que se espera de un retiro o de un triduo.

### De quién es

- **Pastoral.** Igual que en avisos: si administras una sola, va fija; si
  varias, se elige; y quien puede publicar de toda la parroquia tiene además
  **«Contenido parroquial general»**.
- **Sede o centro.** En qué comunidad ocurre. Se puede dejar en **«Toda la
  parroquia»** cuando no es de una sede en particular. Este dato es el que
  permite que el calendario del sitio se pueda filtrar por comunidad.
- **Imagen.** La foto de la tarjeta en el sitio.
- **Color en el calendario.** El color con el que se dibuja su casilla, tanto
  en el calendario del sitio como en la agenda interna. Sirve para distinguir
  de un vistazo lo de una pastoral, o para separar lo ordinario de lo
  extraordinario. Si no lo tocas, va el azul de la casa.

### Publicar

Los eventos **no tienen los tres escalones de los avisos**: llevan un solo
interruptor, **Publicado**, con dos posiciones. Apagado es borrador —lo ve el
equipo en la agenda interna y en el calendario y las propuestas de Eventos,
nadie más—; encendido sale en el calendario del
sitio. **En un evento nuevo viene encendido**: si todavía no quieres que se vea,
apágalo antes de guardar.

Si tu cuenta no puede publicar, el interruptor no aparece: lo que captures
queda en borrador hasta que alguien con permiso lo publique.

### En la portada

Debajo de **Publicado**, quien administra el sitio o es editor ve el bloque
**En la portada**, con dos interruptores más:

- **Destacado.** El evento va en dorado y con estrella en **Lo que viene en la
  parroquia**, y aparece ahí desde dos meses antes, aunque todavía no esté
  entre los próximos.
- **Cuenta regresiva.** El evento tiene en la portada una franja propia con los
  días que faltan, como la de la fiesta patronal. La más cercana sale desde dos
  meses antes; si hay otras, aparecen debajo cuando les falta un mes o menos.
  También lleva la estrella en **Lo que viene en la parroquia**.

La fiesta patronal no hace falta marcarla: tiene su franja sola (ver abajo).
Las cuentas de coordinación no ven este bloque: lo que sale en la portada de
toda la parroquia lo deciden la administración y los editores. Al duplicar un
evento, la copia lleva los dos interruptores como el original.

## Dónde acaba

- **En el sitio**, en la sección Eventos, con sus cuatro vistas —día, semana,
  mes y año— y en la portada, en la franja **Lo que viene en la parroquia**.
- **La fiesta patronal tiene franja propia.** Cuando se publica el evento cuyo
  título dice «fiesta patronal» —el de la sede, no el de un centro— y faltan
  menos de dos meses, la portada muestra una franja con la cuenta regresiva.
  Si además están publicadas la novena y la kermés, con esas palabras en el
  título, salen ahí mismo —la novena, hasta que termina— y en dorado en **Lo
  que viene en la parroquia**.
  Mientras sigan en borrador, la portada no dice nada de la fiesta.
- **Los destacados y los de cuenta regresiva**, también en la portada, como se
  explica en «En la portada», más arriba. En el listado de Eventos llevan una
  estrella o un reloj de arena junto al título.
- **En la agenda interna** del panel, publicado o no, junto a los cursos y
  junto a lo de las demás pastorales. Eso es el capítulo 8.

## Cambiar o quitar un evento

El lápiz abre el formulario; apagar **Publicado** lo retira del sitio sin
borrarlo, y el bote de basura lo elimina, preguntando antes.

### Duplicar: el mismo evento en otra fecha

Como en cualquier calendario. Cuando un evento se repite con otra fecha —el
retiro de cada trimestre, la junta mensual, la fiesta del año que viene— no
hace falta capturarlo de nuevo: el botón de las **dos hojas** en el renglón
de la lista, o **Duplicar** arriba del formulario de un evento, abre un
evento **nuevo** ya lleno con todo lo del original: título, horario, lugar,
descripción, pastoral, sede, color, imagen, si va publicado y, si quien duplica
administra el sitio o es editor, si va destacado o con cuenta regresiva.

- Solo hay que **poner la nueva fecha de inicio**. El cursor ya está ahí, y
  **el fin se mueve solo**, guardando la duración: si el original iba del
  viernes 8:00 al domingo 19:00 y lo pasas a otro viernes, el fin queda en
  el domingo siguiente a las 19:00.
- Se puede cambiar cualquier otra cosa antes de guardar; el botón dice
  **Guardar la copia**. Hasta entonces no se ha creado nada: si te
  arrepientes, basta con **Cancelar**.
- **El original no se toca.** La copia lleva su propio archivo de la imagen,
  así que borrar o cambiar la foto de uno no afecta al otro.
- Si tu cuenta no puede publicar, la copia queda en borrador, como todo lo
  que capturas. Solo se pueden duplicar eventos de tu pastoral y tu sede.

Para algo que se repite todas las semanas —la misa, la hora santa, el ensayo
del coro— **no se capturan eventos uno por uno**: eso son horarios, y viven en
Parroquia → Horarios, que es el capítulo 11.

## Avisos en la campanita

- Al **administrador** le llega un aviso por cada evento que se sube, con su pastoral y quién lo subió; y otro si un evento ya autorizado vuelve a borrador porque lo cambiaron.
- A **quien lo subió** y a **quien coordina esa pastoral** les llega uno cuando se autoriza y otro cuando se publica.
- Nadie recibe aviso de lo que hizo él mismo. Lo que se autoriza, publica o importa de un golpe llega resumido: un aviso por pastoral.
- Al abrir un aviso se marca como leído. En «Ver todos» está el botón para marcarlos todos.

## Agenda impresa

El botón **«Agenda impresa»** arma el cuadernillo con los eventos, en hojas
tabloide (11 × 17) de dos páginas carta. Arriba se elige el año, qué ver y si se
incluyen los borradores, para revisar antes de autorizar:

- **Un mes**: se ve abierto (domingo a miércoles a la izquierda, jueves a sábado
  a la derecha). Sirve para revisar.
- **Libro completo (para imprimir)**: las páginas salen cruzadas, como van al
  doblar y engrapar (junio al centro, Mayo con Julio, Abril con Agosto…), frente
  y vuelta de cada papel, con la página de la Misión y la de «Anunciar, Celebrar
  y Servir», la portada y la contraportada.

En **«Papel»** se elige **tabloide** (para la imprenta) o **carta**, que reduce la
misma hoja para hacer una prueba del libro antes de mandarlo.

Para el PDF: **«Imprimir o guardar PDF»**, el mismo tamaño de papel, horizontal y
sin márgenes. El libro se imprime a doble cara, **volteando por el lado corto**.

El texto de cada cuadro se arma con el título, el lugar y la hora, y los eventos
con el mismo título el mismo día salen juntos. En cada evento, **«En la agenda
impresa»** permite:

- escribir un **texto distinto**;
- ponerlo **en negritas** (el administrador también puede hacerlo desde la
  vista del cuadernillo, con un clic sobre la actividad; otro clic las quita);
- **no incluirlo** en el impreso.

Lo que dura varios días sale como una barra, igual que «Oficina Cerrada». Si
algo no cabe en su cuadro, se marca en rojo en la pantalla.

La columna de actividades semanales todavía no se llena.

### Actividades semanales, portada y demás páginas

El administrador las captura, por año, en **«Actividades semanales y portada»**
(arriba en la vista del cuadernillo):

- la columna de **actividades semanales**, igual en todos los meses: las líneas
  en MAYÚSCULAS salen como encabezado y un renglón en blanco separa cada día;
- **portada**, **contraportada**, **Misión** y **Anunciar, Celebrar y Servir**:
  una imagen o un texto para cada una.

Un año sin captura toma la del año anterior.
