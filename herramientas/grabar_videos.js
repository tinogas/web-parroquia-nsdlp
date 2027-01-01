/**
 * grabar_videos.js — Graba la pantalla «en vivo» para los videos del manual:
 * un navegador de verdad, con cursor, que entra por el menú, se desplaza,
 * señala y escribe mientras dura la narración. Sin acercamientos de cámara.
 *
 * Lo llama videos_manual.py con un plan (JSON) y una carpeta; deja ahí los
 * cuadros y un clips.json con el momento de cada uno. No se usa a mano.
 *
 * Cada escena del guion nombra una captura («imagen»), y de su entrada en
 * capturas_manual_pantallas.js salen la dirección y los clics previos. «foco»
 * dice por qué zona pasear el cursor. «acciones» manda pasos concretos:
 *
 *     ["ir", "/admin/galeria"]         ["clic", "selector"]
 *     ["mover", "selector"]            ["escribir", "selector", "texto"]
 *     ["archivo", "selector"]          ["esperar", 1.5]
 *     ["valor", "selector", "2027-01-03"]   ["elegir", "selector", 1]
 *
 * Un selector puede llevar «texto=…» para buscar un botón o enlace por lo que dice.
 */
const fs = require('fs');
const path = require('path');
const puppeteer = require('puppeteer-core');

const plan = JSON.parse(fs.readFileSync(process.argv[2], 'utf8'));
const DESTINO = path.dirname(process.argv[2]);
process.env.MANUAL_EMAIL_PERFILES = process.env.MANUAL_EMAIL_PERFILES || 'zulema.alvarez@parroquiansdlp.org';
process.env.MANUAL_PASSWORD_PERFILES = 'Video-123456';
const CATALOGO = Object.fromEntries(require('./capturas_manual_pantallas.js').map((p) => [p.id, p]));

const ANCHO = 1280, ALTO = 720;
const pausa = (ms) => new Promise((r) => setTimeout(r, ms));
const suave = (t) => 0.5 - 0.5 * Math.cos(Math.PI * t);

/** El cursor dibujado en la página: el de verdad no sale en la grabación. */
function ponerCursor() {
    const crear = () => {
        if (document.getElementById('cursor-video') || !document.body) { return; }
        const c = document.createElement('div');
        c.id = 'cursor-video';
        c.innerHTML = '<svg width="26" height="26" viewBox="0 0 24 24"><path d="M4 2l15 11.5-6.6.9 3.9 7-3 1.6-3.8-7.1L4 20.5z" fill="#fff" stroke="#111" stroke-width="1.6" stroke-linejoin="round"/></svg>';
        c.style.cssText = 'position:fixed;left:0;top:0;z-index:2147483647;pointer-events:none;';
        document.documentElement.appendChild(c);
        const poner = (x, y) => { c.style.transform = `translate(${x - 5}px, ${y - 2}px)`; };
        const [x, y] = (sessionStorage.getItem('cursor') || '640,400').split(',').map(Number);
        poner(x, y);
        addEventListener('mousemove', (e) => { poner(e.clientX, e.clientY); sessionStorage.setItem('cursor', `${e.clientX},${e.clientY}`); }, true);
        addEventListener('mousedown', (e) => {
            const o = document.createElement('div');
            o.style.cssText = `position:fixed;left:${e.clientX - 18}px;top:${e.clientY - 18}px;width:36px;height:36px;border-radius:50%;border:3px solid #c9a227;z-index:2147483646;pointer-events:none;transition:all .45s ease-out;`;
            document.documentElement.appendChild(o);
            requestAnimationFrame(() => requestAnimationFrame(() => { o.style.transform = 'scale(1.8)'; o.style.opacity = '0'; }));
            setTimeout(() => o.remove(), 500);
        }, true);
    };
    document.addEventListener('DOMContentLoaded', crear);
    addEventListener('load', crear);
}

async function nuevaPagina(navegador) {
    const contexto = await navegador.createBrowserContext();
    const page = await contexto.newPage();
    await page.setViewport({ width: ANCHO, height: ALTO, deviceScaleFactor: 1.5 });
    await page.evaluateOnNewDocument(ponerCursor);
    page.raton = { x: 640, y: 400 };
    // Los clics del catálogo también deben verse: el cursor viaja antes de cada uno.
    const clicDirecto = page.click.bind(page);
    page.click = async (sel, op) => {
        const el = await page.$(sel);
        if (el) { await moverA(page, el); }
        return clicDirecto(sel, op);
    };
    page.on('dialog', (d) => d.accept());
    return page;
}

/** El cursor va hasta las coordenadas de la ventana, a la velocidad de una mano. */
async function deslizar(page, x, y) {
    const de = page.raton;
    const pasos = Math.max(8, Math.min(30, Math.round(Math.hypot(x - de.x, y - de.y) / 28)));
    for (let i = 1; i <= pasos; i++) {
        const k = suave(i / pasos);
        await page.mouse.move(de.x + (x - de.x) * k, de.y + (y - de.y) * k);
        await pausa(22);
    }
    page.raton = { x, y };
}

/** Desplaza la página poco a poco hasta esa altura. */
async function desplazar(page, destino, ms) {
    await page.evaluate((hasta, dura) => new Promise((listo) => {
        const desde = scrollY;
        const fin = Math.max(0, Math.min(hasta, document.documentElement.scrollHeight - innerHeight));
        if (Math.abs(fin - desde) < 4) { listo(); return; }
        const t0 = performance.now();
        const paso = (t) => {
            const k = Math.min(1, (t - t0) / dura);
            scrollTo({ top: desde + (fin - desde) * (0.5 - 0.5 * Math.cos(Math.PI * k)), behavior: 'instant' });
            if (k < 1) { requestAnimationFrame(paso); } else { listo(); }
        };
        requestAnimationFrame(paso);
    }), destino, ms);
}

/** Lleva el elemento a la vista, si hace falta, y pone el cursor encima. */
async function moverA(page, el) {
    const caja = async () => el.evaluate((e) => {
        const r = e.getBoundingClientRect();
        return { x: r.left + Math.min(r.width / 2, 140), y: r.top + r.height / 2, abajo: r.bottom, arriba: r.top };
    });
    let c = await caja();
    if (c.arriba < 70 || c.abajo > ALTO - 150) {
        await el.evaluate((e) => e.scrollIntoView({ block: 'center', behavior: 'smooth' }));
        await pausa(650);
        c = await caja();
    }
    await deslizar(page, c.x, c.y);
}

async function buscar(page, selector) {
    if (selector.startsWith('texto=')) {
        const h = await page.evaluateHandle((t) => [...document.querySelectorAll('a, button, summary, label')]
            .find((e) => e.offsetParent !== null && e.textContent.trim().includes(t)) || null, selector.slice(6));
        return h.asElement();
    }
    return page.$(selector);
}

/** Entra a una dirección como lo haría una persona: por el enlace, si está a la vista. */
async function ir(page, base, url) {
    const destino = new URL(base + url);
    const actual = new URL(page.url() === 'about:blank' ? base + '/__nada' : page.url());
    const igual = (a, b) => a.pathname.replace(/\/$/, '') === b.pathname.replace(/\/$/, '') && a.search === b.search;
    if (igual(actual, destino)) { return false; }
    const enlace = (await page.evaluateHandle((href) => [...document.querySelectorAll('a.sidebar-link, .barra-sitio a, main a.btn, .contenido-admin a.btn')]
        .find((a) => a.offsetParent !== null && a.target !== '_blank' && a.href.replace(/\/$/, '') === href) || null, destino.href.replace(/\/$/, ''))).asElement();
    if (enlace) {
        await moverA(page, enlace);
        await pausa(200);
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 20000 }).catch(() => {}),
            enlace.click(),
        ]);
        if (igual(new URL(page.url()), destino)) { return true; }
    }
    await page.goto(destino.href, { waitUntil: 'networkidle2', timeout: 45000 });
    return true;
}

const EJEMPLOS = {
    titulo: 'Kermés parroquial', nombre: 'María Elena Ruiz Bernal', lugar: 'Atrio del templo',
    descripcion: 'Te esperamos después de la misa de 7.', resumen: 'Antojitos, juegos y rifa.',
};

/** Una foto que no es de nadie, para enseñar a subir: la ilustración de la portada. */
async function fotoDeEjemplo(navegador) {
    const destino = path.join(DESTINO, 'ilustracion-del-templo.jpg');
    if (!fs.existsSync(destino)) {
        const hoja = await navegador.newPage();
        await hoja.setViewport({ width: 1200, height: 800 });
        const svg = fs.readFileSync(path.resolve(__dirname, '..', 'assets', 'img', 'portada.svg'), 'utf8');
        await hoja.setContent(`<body style="margin:0;background:#002A80"><img style="width:100%;height:800px;object-fit:cover" src="data:image/svg+xml;base64,${Buffer.from(svg).toString('base64')}">`, { waitUntil: 'load' });
        await hoja.screenshot({ path: destino, type: 'jpeg', quality: 90 });
        await hoja.close();
    }
    return destino;
}

async function accion(page, base, [tipo, a, b]) {
    if (tipo === 'ir') { await ir(page, base, a); return; }
    if (tipo === 'esperar') { await pausa(a * 1000); return; }
    const el = await buscar(page, a);
    if (!el) { console.log(`      (no encontré ${a})`); return; }
    await moverA(page, el);
    if (tipo === 'clic') {
        const navega = page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 6000 }).catch(() => {});
        await el.click();
        await navega;
    } else if (tipo === 'escribir') {
        await el.click();
        await el.type(b, { delay: 55 });
    } else if (tipo === 'valor' || tipo === 'elegir') {
        // Una fecha no se puede teclear igual en todos los idiomas, y una lista
        // desplegada no sale en la grabación: se pone el valor y se avisa.
        await el.click();
        await el.evaluate((e, t, v) => {
            e.value = t === 'elegir' ? e.options[Math.min(v, e.options.length - 1)].value : v;
            e.dispatchEvent(new Event('change', { bubbles: true }));
            e.blur();
        }, tipo, b);
        await pausa(700);
    } else if (tipo === 'archivo') {
        await el.uploadFile(await fotoDeEjemplo(page.browser()));
    }
    await pausa(350);
}

/** Sin pasos escritos: el cursor recorre la zona de la que habla la voz. */
async function pasear(page, escena, entrada, hasta) {
    const queda = () => hasta - Date.now();
    const alto = await page.evaluate(() => document.documentElement.scrollHeight);
    const foco = escena.foco;

    if (!foco) {
        // Si sus clics previos ya dejaron la página donde se habla, ahí se queda.
        if (alto > ALTO * 1.4 && await page.evaluate(() => scrollY) < 200) {
            await deslizar(page, 900, 430);
            await desplazar(page, Math.min(alto - ALTO, 1900), Math.max(2500, queda() - 500));
            return;
        }
    }

    const bajado = await page.evaluate(() => scrollY);
    const base = entrada.completa ? { x: 0, y: 0, w: ANCHO, h: alto }
        : entrada.recorte ? await page.$eval(entrada.recorte, (e) => {
            const r = e.getBoundingClientRect(); return { x: r.left, y: r.top + scrollY, w: r.width, h: r.height };
        }).catch(() => null) || { x: 0, y: 0, w: ANCHO, h: 800 }
            : { x: 0, y: bajado, w: ANCHO, h: 800 };
    const f = foco || [0.2, 0.08, 0.99, 0.95];
    const zona = { x0: base.x + f[0] * base.w, y0: base.y + f[1] * base.h, x1: base.x + f[2] * base.w, y1: base.y + f[3] * base.h };

    if (foco || bajado < 200) { await desplazar(page, zona.y0 - 130, 900); }
    const todos = await page.evaluateHandle((z, sinFoco) => {
        const vistos = [];
        for (const e of document.querySelectorAll('h1,h2,h3,h4,legend,label,th,.btn,.badge,input:not([type=hidden]),select,textarea,.sidebar-link,.nav-link,.card,td:first-child')) {
            const r = e.getBoundingClientRect();
            const cx = r.left + Math.min(r.width / 2, 140), cy = r.top + scrollY + r.height / 2;
            if (!r.width || !r.height || r.height > 420 || e.offsetParent === null) { continue; }
            if (cx < z.x0 || cx > z.x1 || cy < z.y0 || cy > z.y1) { continue; }
            if (sinFoco && e.closest('#sidebar')) { continue; }
            if (vistos.some((v) => Math.abs(v.cx - cx) < 60 && Math.abs(v.cy - cy) < 40)) { continue; }
            vistos.push({ e, cx, cy });
        }
        return vistos.sort((a, b) => a.cy - b.cy || a.cx - b.cx).map((v) => v.e);
    }, zona, !foco);
    const elementos = [...(await todos.getProperties()).values()].map((h) => h.asElement()).filter(Boolean);

    const cuantos = Math.min(elementos.length, Math.max(2, Math.min(6, Math.floor(queda() / 1900))));
    let escribio = false;
    for (let i = 0; i < cuantos && queda() > 900; i++) {
        const el = elementos[Math.floor(i * elementos.length / cuantos)];
        await moverA(page, el).catch(() => {});
        // En un formulario nuevo, un ejemplo tecleado (nunca se guarda).
        const campo = await el.evaluate((e) => ((e.tagName === 'INPUT' && e.type === 'text') || e.tagName === 'TEXTAREA') && !e.value ? (e.name || e.id) : '').catch(() => '');
        if (!escribio && EJEMPLOS[campo] && /\/(nuev[oa]|crear)/.test(page.url())) {
            await el.click();
            await el.type(EJEMPLOS[campo], { delay: 55 });
            escribio = true;
        }
        await pausa(Math.max(250, queda() / (cuantos - i) - 800));
    }
}

/** Graba lo que pasa en la página mientras corre la función. */
async function grabar(page, n, trabajo) {
    const cuadros = [];
    const cliente = await page.createCDPSession();
    const inicio = Date.now();
    let k = 0;
    const guardar = (datos) => {
        const archivo = `e${String(n).padStart(2, '0')}_${String(k++).padStart(4, '0')}.jpg`;
        fs.writeFileSync(path.join(DESTINO, archivo), Buffer.from(datos, 'base64'));
        cuadros.push([(Date.now() - inicio) / 1000, archivo]);
    };
    guardar(await page.screenshot({ encoding: 'base64', type: 'jpeg', quality: 92 }));
    cliente.on('Page.screencastFrame', async (f) => {
        guardar(f.data);
        await cliente.send('Page.screencastFrameAck', { sessionId: f.sessionId }).catch(() => {});
    });
    await cliente.send('Page.startScreencast', { format: 'jpeg', quality: 92, maxWidth: 1920, maxHeight: 1080 });
    await trabajo();
    await pausa(150);
    await cliente.send('Page.stopScreencast').catch(() => {});
    guardar(await page.screenshot({ encoding: 'base64', type: 'jpeg', quality: 92 }));
    await cliente.detach();
    return { dura: (Date.now() - inicio) / 1000, cuadros };
}

(async () => {
    const navegador = await puppeteer.launch({
        executablePath: ['C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe', 'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe', 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe'].find(fs.existsSync),
        headless: true,
        args: ['--force-device-scale-factor=1.5', `--window-size=${ANCHO},${ALTO}`, '--hide-scrollbars'],
    });
    const paginas = {};
    const abrir = async (cual) => {
        if (paginas[cual]) { return paginas[cual]; }
        const page = await nuevaPagina(navegador);
        if (cual === 'panel') {
            await page.goto(plan.base + '/admin/auth/login', { waitUntil: 'networkidle2' });
            await page.type('#email', 'video@parroquiansdlp.org');
            await page.type('#password', 'Video-123456');
            await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), page.$eval('#password', (e) => e.form.requestSubmit())]);
            await page.goto(plan.base + '/admin/panel', { waitUntil: 'networkidle2' });
        }
        paginas[cual] = page;
        return page;
    };

    const salida = [];
    let anterior = null;
    for (const [n, escena] of plan.escenas.entries()) {
        const entrada = CATALOGO[escena.imagen];
        if (!entrada) { throw new Error(`No hay pantalla «${escena.imagen}» en el catálogo`); }
        const publico = escena.imagen.startsWith('publico-');
        const cual = publico ? 'publico' : escena.imagen === 'acceso-cambiar-perfil' ? 'perfiles'
            : entrada.sesion === 'publico' ? (escena.imagen === 'acceso-elegir-perfil' ? 'perfiles' : 'anonimo') : 'panel';
        const base = publico ? plan.publico : plan.base;
        const page = await abrir(cual);
        // Una ventana recién abierta carga antes de grabar, para no filmar el blanco.
        if (n === 0 || page.url() === 'about:blank') { await page.goto(base + entrada.url, { waitUntil: 'networkidle2', timeout: 45000 }); }
        if (anterior && anterior.page !== page && anterior.despues) { await anterior.despues(anterior.page).catch(() => {}); anterior = null; }
        const repite = anterior && anterior.imagen === escena.imagen;

        const clip = await grabar(page, n, async () => {
            const hasta = Date.now() + escena.dura * 1000;
            try {
                if (!repite) {
                    if (anterior && anterior.despues) { await anterior.despues(anterior.page); }
                    const cambio = await ir(page, base, entrada.url);
                    // Sus clics previos parten de la pantalla limpia: con un menú o
                    // un cuadro todavía abierto, el mismo clic lo cerraría.
                    if (entrada.antes) {
                        if (!cambio) { await page.goto(base + entrada.url, { waitUntil: 'networkidle2' }); }
                        await entrada.antes(page);
                    }
                }
                if (escena.acciones) {
                    for (const paso of escena.acciones) { await accion(page, base, paso); }
                } else {
                    await pasear(page, escena, entrada, hasta);
                }
            } catch (e) {
                console.log(`    escena ${n + 1} (${escena.imagen}): ${e.message}`);
            }
            await pausa(Math.max(0, hasta - Date.now()));
        });
        salida.push(clip);
        anterior = { imagen: escena.imagen, page, despues: entrada.despues };
    }
    fs.writeFileSync(path.join(DESTINO, 'clips.json'), JSON.stringify(salida));
    await navegador.close();
})().catch((e) => { console.error(e.message); process.exit(1); });
