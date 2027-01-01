/**
 * capturas_manual_pantallas.js — Qué pantallas fotografía el manual.
 *
 * La lista que recorre herramientas/capturas_manual.js. Cada entrada es una
 * imagen de docs/manual/img/, y el `id` es el nombre del archivo sin .png:
 * así, desde el capítulo del manual, se sabe de un vistazo qué guion rehace
 * esa imagen y con qué nombre pedirla.
 *
 *     {
 *       id:       'panel-inicio',        // -> docs/manual/img/panel-inicio.png
 *       titulo:   'Panel de inicio',     // solo para el mensaje de la consola
 *       url:      '/admin/panel',        // colgando de MANUAL_BASE
 *       sesion:   'publico',             // 'publico' = sin entrar al panel
 *       espera:   '.sidebar-link',       // selector que confirma que ya cargó
 *       recorte:  '#contenido',          // captura solo ese elemento
 *       completa: true,                  // la página entera, no lo que cabe
 *       marcar:   ['#buscador'],         // recuadro sobre lo que se explica
 *       tapar:    [['td.correo', 'persona@ejemplo.com']],
 *       antes:    async (page) => {},    // clics previos al disparo
 *     }
 *
 * `tapar` es el cierre de lo que enmascarar() no puede adivinar sola: los
 * teléfonos y los correos los encuentra por su forma, pero el nombre de quien
 * escribió un mensaje o la fecha de un cumpleaños solo se distinguen por dónde
 * están. Ver el encabezado de capturas_manual.js.
 *
 * El orden de la lista es el del manual, no el del menú: primero el sitio que
 * ve cualquiera, luego la puerta de entrada al panel y después los módulos.
 */

const fs   = require('fs');
const path = require('path');

/**
 * Nombres de relleno para las pantallas que listan personas. Se turnan, así
 * que una lista de seis renglones sale con seis nombres distintos y se sigue
 * leyendo como lo que es.
 */
const EJEMPLOS_NOMBRES = [
    'María Elena Ruiz Bernal',
    'Guadalupe Soto Ramírez',
    'Javier Navarro Peña',
    'Ana Rivas Domínguez',
    'Rosa María Gil Ochoa',
    'Carlos Medina Vázquez',
];

/** El nombre de cada quien dentro de la tarjeta «Cumpleaños de …» del panel. */
const NOMBRES_CUMPLEANEROS = '.card .d-flex.flex-wrap.gap-3 > div > div.small > div:first-child';

/**
 * Lo que hay que tapar en CUALQUIER captura de la pantalla de inicio: la
 * tarjeta de cumpleaños ata cada nombre a su día de nacimiento, que es un dato
 * de la ficha y no algo que la parroquia publique. Los días se quedan —un día
 * suelto, sin nombre, no es de nadie— y las fotos se cambian por una silueta,
 * porque el avatar que dibuja el sistema cuando no hay foto lleva las
 * iniciales de verdad.
 */
const TAPAR_INICIO = [[NOMBRES_CUMPLEANEROS, EJEMPLOS_NOMBRES]];
const FOTOS_INICIO = ['.card .d-flex.flex-wrap.gap-3 img'];

/** El nombre de quien tiene la sesión abierta, arriba a la derecha. */
const NOMBRE_EN_LA_BARRA = '.navbar .boton-usuario span';

/** El «Hola, Fulano» con el que abre la pantalla de inicio. */
const SALUDO_DEL_PANEL = 'h1.h4.fw-bold';

/**
 * Credenciales de una cuenta CON perfiles adicionales, para las dos capturas
 * que documentan ese caso —ver más abajo, "Cuando tienes más de un perfil"—.
 * Hoy es la única cuenta así en la base; el correo institucional no es un
 * dato a proteger (el sitio ya publica quién coordina cada pastoral, igual
 * que con MANUAL_EMAIL), pero la contraseña sí, y por eso sigue el mismo
 * mecanismo que esa otra: herramientas/.env o variables de entorno.
 *
 *     # herramientas/.env
 *     MANUAL_EMAIL_PERFILES=zulema.alvarez@parroquiansdlp.org
 *     MANUAL_PASSWORD_PERFILES=la-que-sea
 *
 * Este archivo no tiene acceso al `env` que ya leyó capturas_manual.js —son
 * dos módulos separados a propósito, ver la cabecera de este archivo—, así
 * que lee el suyo propio, con el mismo formato.
 */
function leerEnv() {
    const archivo = path.join(__dirname, '.env');
    if (!fs.existsSync(archivo)) { return {}; }
    const datos = {};
    for (const linea of fs.readFileSync(archivo, 'utf8').split(/\r?\n/)) {
        const m = linea.match(/^\s*([A-Z_][A-Z0-9_]*)\s*=\s*(.*)$/i);
        if (m) { datos[m[1]] = m[2].trim().replace(/^["']|["']$/g, ''); }
    }
    return datos;
}
const envPerfiles = leerEnv();
const EMAIL_PERFILES    = process.env.MANUAL_EMAIL_PERFILES
    || envPerfiles.MANUAL_EMAIL_PERFILES    || 'zulema.alvarez@parroquiansdlp.org';
const PASSWORD_PERFILES = process.env.MANUAL_PASSWORD_PERFILES
    || envPerfiles.MANUAL_PASSWORD_PERFILES || '';

/**
 * Entra al panel como otra cuenta, por «Usar como…», para fotografiar lo que
 * esa persona ve —un menú corto, una campana con avisos sin leer— sin conocer
 * su contraseña. `despues` deshace la impersonación, para que las capturas
 * siguientes no salgan con la sesión prestada.
 */
const usarComo = (usuarioId) => async (page) => {
    await page.click('.navbar .boton-usuario.dropdown-toggle');
    await page.waitForSelector('.dropdown-menu.show');
    await page.click('[data-bs-target="#modalUsarComo"]');
    await page.waitForSelector('#modalUsarComo.show');
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle2' }),
        page.evaluate((id) => {
            const campo = document.querySelector(
                'form.fila-usar-como input[name="usuario_id"][value="' + id + '"]');
            campo.closest('form').querySelector('button[type="submit"]').click();
        }, usuarioId),
    ]);
};

const volverAAdmin = async (page) => {
    await Promise.all([
        page.waitForNavigation({ waitUntil: 'networkidle2' }),
        page.evaluate(() => {
            const form = document.querySelector('form[action*="terminar_impersonacion"]');
            if (form) { form.querySelector('button[type="submit"]').click(); }
        }),
    ]);
};

/**
 * De quién se fotografía el enlace personal y su página: la coordinadora de
 * MESC, cuyo nombre el sitio ya publica, que además tiene turnos en el rol y
 * está en otra pastoral, así que su página enseña las pestañas y los turnos.
 * Va su nombre corto porque es el que lleva el botón en la lista de Ministros.
 */
const PERSONA_DEL_ENLACE = 'Aimeé';

/** Las cookies de la sesión del panel mientras se fotografía la página personal. */
let cookiesDelPanel = [];

/** La dirección que se pone en el cuadro en lugar de la de verdad. */
const TOKEN_DE_EJEMPLO = 'https://www.parroquia-ejemplo.org/mi/a1b2c3d4e5f6a7b8c9d0e1f2a3b4c5d6';

/**
 * Abre el cuadro del enlace personal de esa persona desde una lista de módulo
 * (Ministros, Proclamadores…) y espera a que traiga su dirección. La primera
 * vez le crea el enlace: el guion no escribe en la base salvo aquí, y por eso
 * las capturas se toman sobre una copia de la base, no sobre la de uso diario.
 */
const abrirEnlaceDe = (nombre) => async (page) => {
    await page.evaluate((n) => {
        const boton = [...document.querySelectorAll('[data-enlace-personal]')]
            // NFC en los dos lados: un acento capturado como «e» + tilde
            // combinada no se parece a «é» aunque se vean igual.
            .find((b) => (b.dataset.nombre || '').normalize('NFC').startsWith(n.normalize('NFC')));
        if (!boton) { throw new Error('No hay botón de enlace personal para ' + n); }
        boton.click();
    }, nombre);
    await page.waitForSelector('#modalEnlacePersonal.show');
    await page.waitForFunction(() => {
        const ver = document.querySelector('#modalEnlacePersonal [data-ep="ver"]');
        return ver && ver.href.includes('/mi/');
    }, { timeout: 15000 });
    await new Promise((r) => setTimeout(r, 400));
};

module.exports = [

    // ------------------------------------------------------------
    // El sitio público
    // ------------------------------------------------------------

    {
        id: 'publico-inicio',
        titulo: 'Portada del sitio',
        url: '/',
        sesion: 'publico',
        espera: '.barra-sitio',
    },
    {
        id: 'publico-inicio-completa',
        titulo: 'Portada del sitio, de arriba abajo',
        url: '/',
        sesion: 'publico',
        espera: '.barra-sitio',
        completa: true,
        // Facebook solo dibuja su Page Plugin sobre el dominio de la parroquia;
        // en localhost el iframe queda en blanco.
        sustituir: [['iframe[title="Publicaciones recientes en Facebook"]',
            'Aquí aparecen las últimas publicaciones de la página de Facebook de la parroquia.']],
    },
    {
        id: 'publico-inicio-horarios',
        titulo: 'Los horarios de la semana en la portada',
        url: '/',
        sesion: 'publico',
        espera: '#horarios',
        recorte: '#horarios',
    },
    {
        // Las franjas con cuenta regresiva: la de la fiesta patronal cuando se
        // acerca y las de los eventos marcados con «Cuenta regresiva». Solo
        // existen si hay alguna en los próximos dos meses: para que la captura
        // enseñe más de una, se marca antes algún evento en la copia de la base.
        id: 'publico-inicio-franjas',
        titulo: 'Las franjas con cuenta regresiva en la portada',
        url: '/',
        sesion: 'publico',
        espera: '.franjas-cuenta',
        recorte: '.franjas-cuenta',
    },
    {
        // La agenda de la portada; los destacados van en dorado y con estrella
        // (lo mismo: se marcan antes en la copia para que se vean).
        id: 'publico-inicio-agenda',
        titulo: 'Lo que viene en la parroquia, con los destacados en dorado',
        url: '/',
        sesion: 'publico',
        espera: '#agenda',
        recorte: '#agenda',
    },
    {
        // La cabecera con el recuadro de avisos (lema, presentación y avisos
        // con su miniatura). Las columnas entran con una animación de
        // aparición: se dejan ya en su sitio antes de disparar.
        id: 'publico-inicio-avisos',
        titulo: 'El recuadro de avisos en la cabecera de la portada',
        url: '/',
        sesion: 'publico',
        espera: '.portada-texto',
        recorte: '.portada-texto',
        antes: async (page) => {
            await page.evaluate(() => document.querySelectorAll('.aparece').forEach((e) => {
                e.style.animation = 'none';
                e.style.opacity = '1';
                e.style.transform = 'none';
                e.style.filter = 'none';
            }));
        },
    },
    {
        id: 'publico-menu',
        titulo: 'Menú del sitio',
        url: '/',
        sesion: 'publico',
        espera: '.barra-sitio',
        recorte: '.barra-sitio',
    },
    {
        id: 'publico-nosotros-cargos',
        titulo: 'Quiénes somos: una tarjeta con todos sus cargos',
        url: '/quienes-somos',
        sesion: 'publico',
        espera: '.barra-sitio',
        // La fila de la tarjeta de alguien con cargos en varias pastorales: un
        // coordinador, cuyo nombre y cargos ya publica esta misma página.
        antes: async (page) => {
            await page.evaluate(() => {
                const nombre = [...document.querySelectorAll('h4')]
                    .find((h) => h.textContent.trim().startsWith('Sergio'));
                if (!nombre) { throw new Error('No se encontró la tarjeta'); }
                // instant: el sitio baja con animación y la foto saldría a medio camino.
                window.scrollTo({ top: nombre.closest('.card').getBoundingClientRect().top + window.scrollY - 120, behavior: 'instant' });
            });
        },
    },
    {
        id: 'publico-nosotros',
        titulo: 'Quiénes somos',
        url: '/quienes-somos',
        sesion: 'publico',
        espera: '.barra-sitio',
    },
    {
        id: 'publico-horarios',
        titulo: 'Horarios de misas',
        url: '/horarios',
        sesion: 'publico',
        espera: '.barra-sitio',
    },
    {
        id: 'publico-pastorales',
        titulo: 'Pastorales, agrupadas por comisión',
        url: '/pastorales',
        sesion: 'publico',
        espera: '.barra-sitio',
    },
    {
        id: 'publico-sacramentos',
        titulo: 'Sacramentos',
        url: '/sacramentos',
        sesion: 'publico',
        espera: '.barra-sitio',
    },
    {
        id: 'publico-avisos',
        titulo: 'Avisos',
        url: '/avisos',
        sesion: 'publico',
        espera: '.barra-sitio',
    },
    {
        id: 'publico-eventos',
        titulo: 'Calendario de eventos',
        url: '/eventos',
        sesion: 'publico',
        espera: '.barra-sitio',
    },
    {
        id: 'publico-cursos',
        titulo: 'Cursos abiertos',
        url: '/cursos',
        sesion: 'publico',
        espera: '.barra-sitio',
    },
    {
        id: 'publico-galeria',
        titulo: 'Galería',
        url: '/galeria',
        sesion: 'publico',
        espera: '.barra-sitio',
    },
    {
        id: 'publico-contacto',
        titulo: 'Formulario de contacto',
        url: '/contacto',
        sesion: 'publico',
        espera: '.barra-sitio',
    },

    // ------------------------------------------------------------
    // Entrar al panel
    // ------------------------------------------------------------

    {
        id: 'acceso-login',
        titulo: 'Pantalla de acceso',
        url: '/admin/auth/login',
        sesion: 'publico',
        espera: '#email',
    },
    {
        id: 'acceso-error',
        titulo: 'El aviso cuando los datos no coinciden',
        url: '/admin/auth/login',
        sesion: 'publico',
        espera: '#email',
        // Un correo que no existe: el mensaje que sale es el mismo que con la
        // contraseña equivocada, que es justo lo que el capítulo explica.
        antes: async (page) => {
            await page.type('#email', 'quien.sea@ejemplo.com');
            await page.type('#password', 'no-es-la-buena');
            await Promise.all([
                page.waitForNavigation({ waitUntil: 'networkidle2' }),
                page.click('button[type="submit"]'),
            ]);
            await page.waitForSelector('.alert-danger');
        },
    },

    // ------------------------------------------------------------
    // Cuando tienes más de un perfil
    // ------------------------------------------------------------
    // Estas dos necesitan una cuenta CON perfiles adicionales —ver
    // EMAIL_PERFILES/PASSWORD_PERFILES arriba—, que no es la de
    // MANUAL_EMAIL/MANUAL_PASSWORD (el administrador, que no tiene
    // ninguno). Van marcadas sesion:'publico' aunque la segunda ya esté
    // "adentro": es la forma de que el motor las corra ANTES de entrar()
    // —ver capturas_manual.js—, encadenadas entre sí con la MISMA sesión, sin
    // volver a escribir la contraseña ni dejarla abierta para las capturas
    // que siguen, que sí esperan la sesión del administrador.
    {
        id: 'acceso-elegir-perfil',
        titulo: 'La pantalla que pregunta con cuál perfil entras',
        url: '/admin/auth/login',
        sesion: 'publico',
        espera: '#email',
        antes: async (page) => {
            if (!PASSWORD_PERFILES) {
                throw new Error(
                    'Falta MANUAL_PASSWORD_PERFILES en herramientas/.env: la contraseña de '
                    + 'una cuenta con perfiles adicionales, para esta captura y la siguiente.'
                );
            }
            await page.type('#email', EMAIL_PERFILES);
            await page.type('#password', PASSWORD_PERFILES);
            await Promise.all([
                page.waitForNavigation({ waitUntil: 'networkidle2' }),
                page.click('button[type="submit"]'),
            ]);
            await page.waitForSelector('input[name="perfil_id"]');
        },
        // El único dato personal de esta pantalla es su nombre, arriba del todo.
        tapar: [['.caja-acceso h1', EJEMPLOS_NOMBRES[0]]],
        despues: async (page) => {
            // Sigue con el perfil marcado por defecto —el principal—, para
            // que la siguiente captura, ya adentro, ofrezca el cambio AL
            // perfil adicional en vez de mostrar la vuelta.
            await Promise.all([
                page.waitForNavigation({ waitUntil: 'networkidle2' }),
                page.click('button[type="submit"]'),
            ]);
        },
    },
    {
        id: 'acceso-cambiar-perfil',
        titulo: 'El modal para cambiar de perfil sin cerrar sesión',
        url: '/admin/panel',
        sesion: 'publico',
        espera: '.navbar .boton-usuario',
        tapar: TAPAR_INICIO.concat([
            [NOMBRE_EN_LA_BARRA, EJEMPLOS_NOMBRES[0]],
            [SALUDO_DEL_PANEL,   'Hola, ' + EJEMPLOS_NOMBRES[0]],
        ]),
        fotos: FOTOS_INICIO.concat(['.navbar img']),
        // El modal se dibuja fuera de la barra, así que la captura es de la
        // ventana entera y no un recorte —igual que acceso-menu-usuario—.
        antes: async (page) => {
            await page.click('.navbar .boton-usuario.dropdown-toggle');
            await page.waitForSelector('.dropdown-menu.show');
            await page.click('[data-bs-target="#modalCambiarPerfil"]');
            await page.waitForSelector('#modalCambiarPerfil.show');
        },
        despues: async (page) => {
            // Cierra esta sesión antes de que el resto del catálogo entre
            // como el administrador —ver entrar() en capturas_manual.js—.
            await Promise.all([
                page.waitForNavigation({ waitUntil: 'networkidle2' }),
                page.evaluate(() => {
                    document.querySelector('form[action*="logout"] button[type="submit"]').click();
                }),
            ]);
        },
    },

    // ------------------------------------------------------------
    // El panel por dentro
    // ------------------------------------------------------------

    {
        id: 'panel-inicio',
        titulo: 'Panel de inicio',
        url: '/admin/panel',
        espera: '.sidebar-link',
        // La tarjeta de cumpleaños ata cada nombre a su día de nacimiento, que
        // es un dato de la ficha y no algo que la parroquia publique. Los
        // nombres se cambian por ejemplos; los días se quedan, porque un día
        // suelto, sin nombre, no es de nadie.
        tapar: TAPAR_INICIO,
        fotos: FOTOS_INICIO,
    },
    {
        id: 'panel-menu',
        titulo: 'Menú lateral del panel',
        url: '/admin/panel',
        espera: '.sidebar-link',
        recorte: '#sidebar',
    },
    {
        id: 'acceso-barra-superior',
        titulo: 'La barra de arriba',
        url: '/admin/panel',
        espera: '.navbar',
        recorte: '.navbar',
    },
    {
        id: 'acceso-menu-usuario',
        titulo: 'El menú de tu nombre, desplegado',
        url: '/admin/panel',
        espera: '.navbar .boton-usuario',
        tapar: TAPAR_INICIO,
        fotos: FOTOS_INICIO,
        // El desplegable se dibuja fuera de la barra, así que la captura es de
        // la ventana entera y no un recorte.
        antes: async (page) => {
            await page.click('.navbar .boton-usuario.dropdown-toggle');
            await page.waitForSelector('.dropdown-menu.show');
        },
    },
    {
        id: 'panel-campana',
        titulo: 'La campana, desplegada',
        url: '/admin/panel',
        espera: '.navbar .bi-bell, .navbar .bi-bell-fill',
        // Desde la sesión de una coordinación general, no desde la del
        // administrador: lo que hay que enseñar es la campana CON avisos sin
        // leer, y la cuenta del administrador ya los leyó todos. Es la misma
        // pantalla que esa persona ve al entrar con su contraseña, así que la
        // franja de «Actuando como…» se quita —ver disimularImpersonacion()— y
        // su nombre se cambia por uno de ejemplo.
        antes: async (page) => {
            await usarComo(6)(page);
            await page.click('.navbar .bi-bell, .navbar .bi-bell-fill');
            await page.waitForSelector('.dropdown-menu.show');
        },
        despues: volverAAdmin,
        disimularImpersonacion: true,
        // Su nombre sale en dos sitios —la barra y el saludo— y los dos se
        // cambian por el mismo ejemplo, para que la captura se lea como la de
        // una sola persona.
        tapar: TAPAR_INICIO.concat([
            [NOMBRE_EN_LA_BARRA, EJEMPLOS_NOMBRES[0]],
            [SALUDO_DEL_PANEL,   'Hola, ' + EJEMPLOS_NOMBRES[0]],
        ]),
        fotos: FOTOS_INICIO.concat(['.navbar img']),
    },
    {
        id: 'panel-menu-coordinador',
        titulo: 'El mismo menú, visto por una coordinación de pastoral',
        url: '/admin/panel',
        espera: '.sidebar-link',
        antes: usarComo(6),
        despues: volverAAdmin,
        disimularImpersonacion: true,
        recorte: '#sidebar',
    },
    {
        id: 'panel-accesos',
        titulo: 'Los accesos rápidos',
        url: '/admin/panel',
        espera: '.sidebar-link',
        // La rejilla de accesos rápidos no tiene id propio; es la primera de
        // las tres filas de tarjetas de esa forma en la pantalla de inicio.
        recorte: 'div.row.row-cols-2.row-cols-sm-3.row-cols-lg-4',
    },
    {
        id: 'panel-listado',
        titulo: 'Un listado del panel, con sus filtros y sus botones',
        url: '/admin/avisos',
        espera: 'table',
    },

    // ------------------------------------------------------------
    // Avisos
    // ------------------------------------------------------------

    {
        id: 'avisos-form',
        titulo: 'El formulario de un aviso',
        url: '/admin/avisos/nuevo',
        espera: '#titulo',
        completa: true,
    },
    {
        id: 'avisos-escalon',
        titulo: 'Los tres escalones de publicación',
        url: '/admin/avisos/nuevo',
        espera: 'fieldset legend',
        recorte: 'fieldset',
    },

    // ------------------------------------------------------------
    // Eventos
    // ------------------------------------------------------------

    {
        id: 'eventos-lista',
        titulo: 'El listado de eventos',
        url: '/admin/eventos',
        espera: 'table',
    },
    {
        id: 'eventos-calendario',
        titulo: 'Los eventos en calendario',
        url: '/admin/eventos/calendario',
        espera: '.calendario-tabla',
    },
    {
        // Sin ?anio=: así siempre enseña el año que viene, que es para lo que
        // existe esta pantalla.
        id: 'eventos-propuestas',
        titulo: 'Las propuestas de las pastorales para el año que viene',
        url: '/admin/eventos/propuestas',
        espera: '.propuestas-tabla',
        antes: async (page) => {
            await page.$eval('details', (d) => { d.open = true; }).catch(() => {});
        },
    },
    {
        // La tabla con contenido: 2026 es el año que la parroquia ya tiene
        // capturado completo. Para el año que viene todavía hay muy poco, y
        // la tabla saldría casi en blanco.
        id: 'eventos-propuestas-tabla',
        titulo: 'La tabla de pastorales por mes',
        url: '/admin/eventos/propuestas?anio=2026&estado=todos',
        espera: '.propuestas-tabla',
        antes: async (page) => {
            // Lo general de la parroquia ocupa sola la primera pantalla: se
            // ocultan las filas vacías y se baja hasta la primera Comisión,
            // que es donde se ve la idea de la tabla.
            await page.$eval('.propuestas-tabla', (t) => {
                const casilla = document.getElementById('soloConFechas');
                if (casilla && !casilla.checked) { casilla.click(); }
                t.closest('.card').scrollIntoView();
                const marco = t.closest('.table-responsive');
                const fila  = [...t.tBodies[0].rows].slice(1).find((r) => r.offsetParent !== null);
                if (marco && fila) { marco.scrollTop = fila.offsetTop - t.tHead.offsetHeight; }
            });
        },
    },
    {
        id: 'eventos-form',
        titulo: 'El formulario de un evento',
        url: '/admin/eventos/nuevo',
        espera: '#titulo',
        completa: true,
    },

    // ------------------------------------------------------------
    // Cursos e inscripciones
    // ------------------------------------------------------------

    {
        id: 'cursos-lista',
        titulo: 'El listado de cursos',
        url: '/admin/cursos',
        espera: 'table',
    },
    {
        id: 'cursos-form',
        titulo: 'El formulario de un curso',
        url: '/admin/cursos/nuevo',
        espera: '#titulo',
        completa: true,
    },
    {
        id: 'inscripciones-lista',
        titulo: 'Las inscripciones que llegan por el sitio',
        url: '/admin/inscripciones',
        espera: 'table',
        // La segunda columna es el nombre de quien se inscribió. El teléfono y
        // el correo los tapa ya la regla general.
        tapar: [['table tbody td:nth-child(2)', EJEMPLOS_NOMBRES]],
    },
    {
        id: 'inscripciones-ver',
        titulo: 'Una inscripción por dentro',
        url: '/admin/inscripciones/ver?id=1',
        espera: 'dl.row',
        // De esta pantalla no puede salir nada: es el expediente de una
        // persona real, con su fecha de nacimiento, y a veces la de un menor.
        tapar: [
            ['dl.row dd:nth-of-type(1)', EJEMPLOS_NOMBRES[0]],
            ['dl.row dd:nth-of-type(2)', '3 de marzo de 1998'],
        ],
    },

    // ------------------------------------------------------------
    // Agenda
    // ------------------------------------------------------------

    {
        id: 'agenda-mes',
        titulo: 'La agenda interna, vista de mes',
        url: '/admin/agenda',
        espera: '.sidebar-link',
    },
    {
        id: 'agenda-semana',
        titulo: 'La agenda interna, vista de semana',
        url: '/admin/agenda?vista=semana',
        espera: '.sidebar-link',
    },

    // ------------------------------------------------------------
    // Galería y carrusel
    // ------------------------------------------------------------

    {
        id: 'galeria-lista',
        titulo: 'La galería en el panel: un álbum por actividad',
        url: '/admin/galeria',
        espera: '.sidebar-link',
        // Puede haber fotos sin autorizar, con menores reconocibles: lo que se
        // explica son las tarjetas, no las fotos.
        fotos: ['.card-img-top'],
    },
    {
        id: 'galeria-nuevo',
        titulo: 'Crear un álbum',
        url: '/admin/galeria/crear',
        espera: '#titulo',
    },
    {
        id: 'galeria-album',
        titulo: 'Dentro de un álbum: subir, autorizar y publicar',
        url: '/admin/galeria/album?id=3',
        espera: '#formSubirFotos',
        completa: true,
        fotos: ['.card-img-top'],
    },
    {
        id: 'galeria-espacio',
        titulo: 'Espacio de la galería y limpieza',
        url: '/admin/galeria/espacio',
        espera: '.table',
        completa: true,
    },
    {
        id: 'eventos-importar',
        titulo: 'Importar la agenda desde una hoja de cálculo',
        url: '/admin/eventos/importar',
        espera: 'input[type=file]',
    },
    {
        id: 'eventos-agenda-impresa',
        titulo: 'La agenda impresa',
        url: '/admin/eventos/agenda_impresa',
        espera: 'body',
    },
    {
        id: 'mesc-importar',
        titulo: 'MESC — Importar turnos',
        url: '/admin/mesc/turnos_importar',
        espera: 'input[type=file]',
    },
    {
        id: 'portada-panel',
        titulo: 'Las franjas de la portada',
        url: '/admin/portada',
        espera: '.sidebar-link',
        completa: true,
    },
    {
        id: 'visitas-panel',
        titulo: 'Visitas al sitio',
        url: '/admin/visitas',
        espera: '.grafica-barras',
        completa: true,
    },
    {
        id: 'publico-galeria-album',
        titulo: 'Un álbum en el sitio',
        url: '/galeria',
        sesion: 'publico',
        espera: '.barra-sitio',
        antes: async (page) => {
            const enlace = await page.$('main a[href*="galeria/"]');
            if (enlace) {
                await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), enlace.click()]);
            }
        },
    },
    {
        id: 'publico-pie',
        titulo: 'El pie del sitio, con el contador de visitas',
        url: '/',
        sesion: 'publico',
        espera: '.pie-legal',
        antes: async (page) => {
            await page.evaluate(() => window.scrollTo({ top: document.body.scrollHeight, behavior: 'instant' }));
        },
    },
    {
        id: 'carrusel-lista',
        titulo: 'Las diapositivas de la portada',
        url: '/admin/carrusel',
        espera: '.sidebar-link',
    },

    // ------------------------------------------------------------
    // Mensajes de contacto
    // ------------------------------------------------------------

    {
        id: 'mensajes-lista',
        titulo: 'Los mensajes que llegan por el formulario',
        url: '/admin/mensajes',
        espera: 'table',
        // Quien escribe por el formulario es alguien de fuera de la parroquia:
        // su nombre no se publica en ninguna parte, tampoco aquí.
        tapar: [['table tbody td:first-child span', EJEMPLOS_NOMBRES]],
    },
    {
        id: 'mensajes-ver',
        titulo: 'Un mensaje por dentro',
        url: '/admin/mensajes/ver?id=2',
        espera: '.lista-contacto',
        // Su nombre sale dos veces: en la tarjeta de contacto y en la miga de
        // pan de arriba.
        tapar: [
            ['.lista-contacto li:first-child', EJEMPLOS_NOMBRES[1]],
            ['.breadcrumb li:last-child',      'De ' + EJEMPLOS_NOMBRES[1]],
        ],
    },

    // ------------------------------------------------------------
    // La parroquia: horarios, sedes, equipo, organigrama, pastorales
    // ------------------------------------------------------------

    {
        id: 'horarios-lista',
        titulo: 'Los horarios en el panel',
        url: '/admin/horarios',
        espera: '.sidebar-link',
    },
    {
        id: 'horarios-form',
        titulo: 'El formulario de un horario',
        url: '/admin/horarios/nuevo',
        espera: '#tipo',
        completa: true,
    },
    {
        id: 'horarios-imprimir',
        titulo: 'El horario para imprimir, agrupado por sede',
        url: '/admin/horarios/horarios_imprimir',
        // Página aparte, sin el menú lateral del panel: no hay '.sidebar-link'
        // que esperar, se espera su propio encabezado.
        espera: '.hi-encabezado',
        completa: true,
    },
    {
        id: 'centros-lista',
        titulo: 'Las sedes y los centros',
        url: '/admin/centros',
        espera: '.sidebar-link',
    },
    {
        id: 'personas-lista',
        titulo: 'El equipo pastoral',
        url: '/admin/personas',
        espera: 'table',
        // Aquí no hace falta tapar nada: el listado enseña nombre, cargo y
        // pastorales, que es justo lo que la página «Quiénes somos» ya publica
        // de cada persona, fotos incluidas. El teléfono y el correo, que sí
        // son suyos, los tapa la regla general.
    },
    {
        id: 'personas-form',
        titulo: 'La ficha de una persona del equipo',
        url: '/admin/personas/nueva',
        espera: '#nombre',
        completa: true,
        // Dos pastorales marcadas, para que se vea el campo «Cargo aquí» que
        // aparece debajo de cada una. Es una ficha nueva: no hay datos de nadie.
        // Van en el orden del formulario: la sede (cen1), luego las Comisiones
        // (Profética 25, Litúrgica 30), que son las que dejan ver sus
        // dimensiones, y al final las dimensiones (Catequesis 18, MESC 16).
        antes: async (page) => {
            await page.evaluate(() => {
                for (const id of ['cen1', 'pas25', 'pas30', 'pas18', 'pas16']) {
                    document.getElementById(id).click(); // el clic dispara lo que muestra lo siguiente
                }
                for (const [id, cargo] of [[18, 'Catequista'], [16, 'Ministro']]) {
                    const campo = document.querySelector(`input[name="cargos[${id}]"]`);
                    if (campo) { campo.value = cargo; }
                }
            });
        },
    },
    {
        id: 'personas-directorio-imprimir',
        titulo: 'El directorio telefónico para imprimir',
        url: '/admin/personas/directorio_imprimir',
        espera: '.di-encabezado',
        completa: true,
        // El teléfono de cada quien lo tapa ya la regla general (encuentra
        // cualquier número de diez dígitos por su forma); el nombre no tiene
        // una forma reconocible, así que aquí sí hace falta decir dónde está.
        tapar: [['.di-nombre', EJEMPLOS_NOMBRES]],
    },
    {
        id: 'organigrama-lista',
        titulo: 'El organigrama en el panel',
        url: '/admin/organigrama',
        espera: '.sidebar-link',
    },
    {
        id: 'pastorales-lista',
        titulo: 'Las pastorales, agrupadas por comisión',
        url: '/admin/pastorales',
        espera: '.sidebar-link',
    },
    {
        id: 'pastorales-lista-grupos',
        titulo: 'El listado de pastorales, con los grupos de una dimensión',
        url: '/admin/pastorales',
        espera: '.sidebar-link',
        // El tercer nivel (Piedad Popular y sus grupos, dentro de Litúrgica)
        // queda muy abajo del listado: se baja hasta ahí antes del disparo.
        antes: async (page) => {
            await page.evaluate(() => {
                const titulo = [...document.querySelectorAll('.card h2, .card h3, .card .fw-semibold, .card a')]
                    .find((el) => el.textContent.trim() === 'Piedad Popular');
                if (!titulo) { throw new Error('No se encontró la tarjeta de Piedad Popular'); }
                window.scrollTo({ top: titulo.closest('.card').getBoundingClientRect().top + window.scrollY - 140, behavior: 'instant' });
            });
        },
    },
    {
        id: 'pastorales-form',
        titulo: 'La ficha de una pastoral',
        url: '/admin/pastorales/editar?id=23',
        espera: '.sidebar-link',
        completa: true,
        // Raíces: la coordinan dos personas que no son matrimonio, el caso que
        // enseña los renglones de «Quién la coordina». Sus nombres ya los
        // publica el sitio, en la página de la pastoral.
    },
    {
        id: 'pastorales-panel',
        titulo: 'El panel básico de una pastoral',
        url: '/admin/pastorales/panel?id=18',
        espera: '.sidebar-link',
        // Completa: lo que el capítulo explica de «Quiénes están» —el cargo y
        // los botones de WhatsApp, cadena y etiqueta— queda debajo del pliegue.
        completa: true,
    },
    {
        id: 'pastorales-mapa-imprimir',
        titulo: 'El mapa de pastorales para imprimir',
        url: '/admin/pastorales/mapa_imprimir',
        espera: '.mp-arbol, .mp-vacio',
        completa: true,
        // Quién coordina cada pastoral ya lo publica el sitio; no hace falta
        // tapar ningún nombre aquí.
    },
    {
        id: 'enlace-personal',
        titulo: 'El cuadro del enlace personal',
        url: '/admin/mesc/ministros',
        espera: 'table',
        // La dirección lleva el token de verdad, y quien lo tenga abre la
        // página de esa persona: se cambia por uno de ejemplo antes del disparo.
        antes: async (page) => {
            await abrirEnlaceDe(PERSONA_DEL_ENLACE)(page);
            await page.evaluate((url) => {
                const campo = document.querySelector('#modalEnlacePersonal [data-ep="url"]');
                if (campo) { campo.value = url; }
            }, TOKEN_DE_EJEMPLO);
        },
    },
    {
        id: 'mi-pagina',
        titulo: 'La página personal de un integrante',
        url: '/admin/mesc/ministros',
        espera: 'table',
        recorte: '.mx-auto[style*="46rem"]',
        // Se llega por «Ver su página» del mismo cuadro, pero sin la sesión del
        // panel: con ella sería una vista previa, que no enseña el formulario
        // para pedir un cambio. Las cookies se guardan antes y se devuelven
        // después, para que las capturas siguientes sigan dentro del panel.
        // Abrirla así cuenta como que la persona la abrió: otra razón para
        // tomar las capturas sobre una copia de la base.
        antes: async (page) => {
            await abrirEnlaceDe(PERSONA_DEL_ENLACE)(page);
            const ver = await page.$eval('#modalEnlacePersonal [data-ep="ver"]', (a) => a.href);
            cookiesDelPanel = await page.cookies();
            await page.deleteCookie(...cookiesDelPanel);
            await page.goto(ver, { waitUntil: 'networkidle2' });
        },
        despues: async (page) => {
            await page.deleteCookie(...(await page.cookies()));
            await page.setCookie(...cookiesDelPanel);
        },
    },
    {
        id: 'sacramentos-lista',
        titulo: 'Los sacramentos en el panel',
        url: '/admin/sacramentos',
        espera: '.sidebar-link',
    },

    // ------------------------------------------------------------
    // Las pastorales con módulo propio
    // ------------------------------------------------------------

    {
        id: 'mesc-visitas',
        titulo: 'MESC — Visitas a enfermos',
        url: '/admin/mesc',
        espera: 'table',
        // Lo más delicado que guarda el sistema: quién está enfermo y dónde
        // vive. Ni el nombre ni el domicilio pueden salir de esta pantalla.
        tapar: [
            ['table tbody td:first-child .fw-semibold', EJEMPLOS_NOMBRES],
            ['table tbody td:nth-child(2)', 'Calle Ejemplo 123, Col. Centro'],
        ],
    },
    {
        id: 'mesc-ministros',
        titulo: 'MESC — Ministros',
        url: '/admin/mesc/ministros',
        espera: 'table',
    },
    {
        id: 'mesc-turnos',
        titulo: 'MESC — Calendario de turnos',
        url: '/admin/mesc/turnos',
        espera: '.sidebar-link',
    },
    {
        id: 'mesc-cambios',
        titulo: 'MESC — Cambios de turno',
        url: '/admin/mesc/cambios?anio=2026&mes=11',
        espera: '#form-cambio',
        completa: true,
        // Los nombres de los ministros salen como en su lista; las notas, no:
        // son lo que se dijeron entre ellos, y a veces explican el porqué.
        tapar: [['.text-muted.fst-italic', 'Lo acordaron entre ellos por WhatsApp.']],
    },
    {
        id: 'mesc-turno-cambios',
        titulo: 'MESC — Un turno con cambios',
        url: '/admin/mesc/turno_editar?id=209',
        espera: '.sidebar-link',
        completa: true,
        tapar: [['.text-muted.fst-italic', '— Lo acordaron entre ellos por WhatsApp.']],
    },
    {
        id: 'mesc-rutas',
        titulo: 'MESC — Rutas de visita',
        url: '/admin/mesc/rutas',
        espera: '.sidebar-link',
        tapar: [['table tbody td:first-child .fw-semibold', EJEMPLOS_NOMBRES]],
    },
    {
        id: 'catequesis-catequistas',
        titulo: 'Catequesis — Catequistas',
        url: '/admin/catequesis',
        espera: '.sidebar-link',
    },
    {
        id: 'catequesis-periodos',
        titulo: 'Catequesis — Periodos',
        url: '/admin/catequesis/periodos',
        espera: '.sidebar-link',
    },
    {
        id: 'proclamadores-lista',
        titulo: 'Proclamadores — Quiénes proclaman',
        url: '/admin/proclamadores',
        espera: '.sidebar-link',
    },
    {
        id: 'proclamadores-cambios',
        titulo: 'Proclamadores — Cambios de turno',
        url: '/admin/proclamadores/cambios?anio=2027&mes=1',
        espera: '#form-cambio',
        completa: true,
    },
    {
        id: 'proclamadores-turnos-enero',
        titulo: 'Proclamadores — Turnos con cambios',
        url: '/admin/proclamadores/turnos?anio=2027&mes=1',
        espera: '.sidebar-link',
    },
    {
        id: 'proclamadores-enlace',
        titulo: 'Proclamadores — El enlace personal',
        url: '/admin/proclamadores',
        espera: 'table',
        antes: async (page) => {
            await abrirEnlaceDe('Andrés')(page);
            await page.evaluate((url) => {
                const campo = document.querySelector('#modalEnlacePersonal [data-ep="url"]');
                if (campo) { campo.value = url; }
            }, TOKEN_DE_EJEMPLO);
        },
    },
    {
        id: 'proclamadores-mi-pagina',
        titulo: 'La página personal de un proclamador',
        url: '/admin/proclamadores',
        espera: 'table',
        recorte: '.mx-auto[style*="46rem"]',
        antes: async (page) => {
            await abrirEnlaceDe('Andrés')(page);
            const ver = await page.$eval('#modalEnlacePersonal [data-ep="ver"]', (a) => a.href);
            cookiesDelPanel = await page.cookies();
            await page.deleteCookie(...cookiesDelPanel);
            await page.goto(ver, { waitUntil: 'networkidle2' });
        },
        despues: async (page) => {
            await page.deleteCookie(...(await page.cookies()));
            await page.setCookie(...cookiesDelPanel);
        },
    },
    {
        id: 'proclamadores-turnos',
        titulo: 'Proclamadores — Calendario de turnos',
        url: '/admin/proclamadores/turnos?anio=2026&mes=11',
        espera: '.sidebar-link',
    },
    {
        id: 'cefycap-maestros',
        titulo: 'CEFyCAP — Maestros',
        url: '/admin/cefycap',
        espera: '.sidebar-link',
    },
    {
        id: 'cefycap-enlace',
        titulo: 'CEFyCAP — El enlace personal de un maestro',
        url: '/admin/cefycap',
        espera: 'table',
        antes: async (page) => {
            // Oculto hasta poner el de ejemplo: en video se alcanzaba a ver el real.
            const velo = await page.addStyleTag({ content: '#modalEnlacePersonal [data-ep="url"] { color: transparent !important; }' });
            await abrirEnlaceDe('Laura')(page);
            await page.evaluate((url) => {
                const campo = document.querySelector('#modalEnlacePersonal [data-ep="url"]');
                if (campo) { campo.value = url; }
            }, TOKEN_DE_EJEMPLO);
            await velo.evaluate((e) => e.remove());
        },
    },
    {
        id: 'cefycap-alumnos',
        titulo: 'CEFyCAP — Alumnos',
        url: '/admin/cefycap/alumnos',
        espera: '.sidebar-link',
    },
    {
        id: 'cefycap-plan',
        titulo: 'CEFyCAP — Grados y materias',
        url: '/admin/cefycap/plan',
        espera: '.sidebar-link',
    },
    {
        id: 'cefycap-periodos',
        titulo: 'CEFyCAP — Ciclos',
        url: '/admin/cefycap/periodos',
        espera: '.sidebar-link',
    },
    {
        id: 'cefycap-ciclo',
        titulo: 'CEFyCAP — Un ciclo por dentro',
        url: '/admin/cefycap/periodo_ver?id=2',
        espera: '.sidebar-link',
    },
    {
        id: 'cefycap-calificar',
        titulo: 'CEFyCAP — Calificar una materia',
        url: '/admin/cefycap/calificar_materia?periodo=2&materia=1',
        espera: '.sidebar-link',
    },
    {
        id: 'cefycap-boleta',
        titulo: 'CEFyCAP — La boleta de un alumno',
        url: '/admin/cefycap/boleta?id=1',
        espera: '.sidebar-link',
        completa: true,
    },
    {
        id: 'cefycap-boleta-imprimir',
        titulo: 'CEFyCAP — La hoja que se imprime',
        url: '/admin/cefycap/boleta_imprimir?id=1',
        espera: 'section.boleta',
    },
    {
        id: 'desayunador-equipos',
        titulo: 'Cáritas Desayunador — Equipos',
        url: '/admin/desayunador/equipos',
        espera: '.sidebar-link',
    },
    {
        id: 'desayunador-equipo-nuevo',
        titulo: 'Cáritas Desayunador — Un equipo nuevo',
        url: '/admin/desayunador/equipos',
        espera: '.sidebar-link',
        antes: async (page) => {
            await page.click('[data-bs-target="#equipo0"]');
            await page.waitForSelector('#equipo0.show', { visible: true });
            await new Promise((listo) => setTimeout(listo, 500));
        },
    },
    {
        id: 'desayunador-calendario',
        titulo: 'Cáritas Desayunador — El calendario del mes',
        url: '/admin/desayunador?vista=mes&fecha=2027-01-02',
        espera: '.sidebar-link',
    },
    {
        id: 'desayunador-repartir',
        titulo: 'Cáritas Desayunador — Repartir los sábados',
        url: '/admin/desayunador?vista=mes&fecha=2027-01-02',
        espera: '.sidebar-link',
        antes: async (page) => {
            await page.click('[data-bs-target="#repartir"]');
            await page.waitForSelector('#repartir.show', { visible: true });
            await new Promise((listo) => setTimeout(listo, 500));
        },
    },
    {
        id: 'desayunador-lista',
        titulo: 'Cáritas Desayunador — El calendario como lista',
        url: '/admin/desayunador?vista=lista',
        espera: '.sidebar-link',
    },
    {
        id: 'desayunador-sabado',
        titulo: 'Cáritas Desayunador — Cambiar un sábado',
        url: '/admin/desayunador?vista=lista',
        espera: '.sidebar-link',
        antes: async (page) => {
            await page.click('.ds-turno button[data-bs-toggle="modal"]');
            await page.waitForSelector('.modal.show', { visible: true });
            await new Promise((listo) => setTimeout(listo, 500));
        },
    },
    {
        id: 'desayunador-anio',
        titulo: 'Cáritas Desayunador — El año completo',
        url: '/admin/desayunador?vista=anio&fecha=2027-01-02',
        espera: '.sidebar-link',
    },
    {
        id: 'desayunador-imprimir',
        titulo: 'Cáritas Desayunador — La hoja que se imprime',
        url: '/admin/desayunador/imprimir?desde=2027-01-01&hasta=2027-03-31',
        espera: 'table',
    },
    {
        id: 'coros-lista',
        titulo: 'Coros — Horarios con coro',
        url: '/admin/coros',
        espera: '.sidebar-link',
    },
    {
        id: 'coros-integrantes',
        titulo: 'Coros — Integrantes',
        url: '/admin/coros/coristas',
        espera: '.sidebar-link',
    },

    // ------------------------------------------------------------
    // Contenido del sitio
    // ------------------------------------------------------------

    {
        id: 'bloques-lista',
        titulo: 'Los textos del sitio',
        url: '/admin/bloques',
        espera: 'table',
    },
    {
        id: 'paginas-lista',
        titulo: 'Las páginas libres',
        url: '/admin/paginas',
        espera: '.sidebar-link',
    },
    {
        // El editor de una página nueva con un ejemplo armado solo en el DOM:
        // un título, un párrafo y una imagen ya insertada, como queda después
        // de usar «Insertar imagen». No se guarda ni se sube nada; la imagen
        // es la ilustración de la portada, que vive en el repositorio.
        id: 'editor-imagen',
        titulo: 'El editor de texto con una imagen insertada',
        url: '/admin/paginas/nueva',
        espera: '.editor-area',
        antes: async (page) => {
            await page.evaluate(() => {
                // La raíz del sitio, con o sin subcarpeta: lo que va antes de /admin/.
                const base = location.href.split('/admin/')[0];
                document.querySelector('#titulo').value = 'Kermés parroquial 2026';
                document.querySelector('.editor-area').innerHTML =
                    '<p>Te esperamos el sábado en el atrio, después de la misa de 7.</p>'
                    + '<figure><img src="' + base + '/assets/img/portada.svg" alt="Ilustración del templo"></figure>'
                    + '<p>Habrá antojitos, juegos y la rifa de fin de año.</p>';
                const boton = document.querySelector('[data-comando="insertImage"]');
                if (boton) { boton.classList.add('activo'); }
            });
            await page.waitForFunction(() => {
                const img = document.querySelector('.editor-area img');
                return img && img.complete && img.naturalWidth > 0;
            }, { timeout: 10000 });
        },
    },
    {
        id: 'menu-sitio',
        titulo: 'Menú del sitio: qué va, en qué orden y con qué nombre',
        url: '/admin/menu',
        espera: '#tablaMenu',
    },
    {
        id: 'evangelio-lista',
        titulo: 'El evangelio del día',
        url: '/admin/evangelio',
        espera: '.sidebar-link',
    },

    // ------------------------------------------------------------
    // Administración
    // ------------------------------------------------------------

    {
        id: 'usuarios-lista',
        titulo: 'Las cuentas del panel',
        url: '/admin/usuarios',
        espera: 'table',
    },
    {
        id: 'configuracion-form',
        titulo: 'La configuración del sitio',
        url: '/admin/configuracion',
        espera: '.sidebar-link',
        completa: true,
    },
    {
        id: 'auditoria-lista',
        titulo: 'La bitácora',
        url: '/admin/auditoria',
        espera: '.sidebar-link',
    },
    {
        id: 'respaldos-lista',
        titulo: 'Los respaldos de la base',
        url: '/admin/respaldos',
        espera: '.sidebar-link',
        // A 1280 la tabla se corta justo antes de Estado y de los botones
        // Descargar, Restaurar y Eliminar, que es de lo que habla el capítulo:
        // esta se toma más ancha, y la ventana vuelve a su tamaño al terminar.
        antes: async (page) => {
            await page.setViewport({ width: 1600, height: 900, deviceScaleFactor: 2 });
            await new Promise((listo) => setTimeout(listo, 300));
        },
        despues: async (page) => {
            await page.setViewport({ width: 1280, height: 800, deviceScaleFactor: 2 });
        },
    },

    // ------------------------------------------------------------
    // Quién puede hacer qué
    // ------------------------------------------------------------

    {
        id: 'roles-usuario-form',
        titulo: 'El formulario de una cuenta: rol, pastorales y sedes',
        url: '/admin/usuarios/nuevo',
        espera: 'select[name="rol"]',
        completa: true,
    },
    {
        id: 'roles-usar-como',
        titulo: 'Usar como…',
        url: '/admin/panel',
        espera: '.navbar .boton-usuario',
        // La tarjeta de cumpleaños se ve de fondo, tras el modal.
        tapar: TAPAR_INICIO,
        fotos: FOTOS_INICIO,
        antes: async (page) => {
            await page.click('.navbar .boton-usuario.dropdown-toggle');
            await page.waitForSelector('.dropdown-menu.show');
            await page.click('[data-bs-target="#modalUsarComo"]');
            await page.waitForSelector('#modalUsarComo.show');
        },
    },
];
