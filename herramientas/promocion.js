/**
 * promocion.js — Dibuja el flyer y los cuadros del reel con Chrome.
 * Lo llama promocion.py; no hace falta correrlo suelto.
 *
 *     node herramientas/promocion.js flyer
 *     node herramientas/promocion.js reel <escenas.json> <ffmpeg> <audio.wav> <salida.mp4>
 */
const fs = require('fs');
const path = require('path');
const { spawn } = require('child_process');
const { pathToFileURL } = require('url');
const puppeteer = require('puppeteer-core');

const PROMO = path.join(__dirname, '..', 'docs', 'promocion');
const FPS = 30;
const NAVEGADORES = [
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
];

async function abrir(archivo, ancho, alto, escala) {
    const navegador = await puppeteer.launch({
        executablePath: NAVEGADORES.find(fs.existsSync),
        args: ['--allow-file-access-from-files'],
    });
    const pagina = await navegador.newPage();
    await pagina.setViewport({ width: ancho, height: alto, deviceScaleFactor: escala });
    await pagina.goto(pathToFileURL(path.join(PROMO, archivo)).href, { waitUntil: 'load' });
    await pagina.evaluate(() => Promise.all([
        document.fonts.load('600 40px Fraunces'), document.fonts.load('400 20px Inter'),
    ]));
    return { navegador, pagina };
}

async function flyer() {
    const { navegador, pagina } = await abrir('flyer.html', 816, 1056, 2.5);
    await pagina.screenshot({ path: path.join(PROMO, 'flyer.png') });
    await pagina.pdf({ path: path.join(PROMO, 'flyer.pdf'), width: '816px', height: '1056px', printBackground: true, pageRanges: '1' });
    await navegador.close();
}

async function reel(archivoEscenas, ffmpeg, audio, salida) {
    const escenas = JSON.parse(fs.readFileSync(archivoEscenas, 'utf8'));
    const { navegador, pagina } = await abrir('reel.html', 1080, 1920, 1);
    const codificador = spawn(ffmpeg, [
        '-v', 'error', '-y', '-f', 'image2pipe', '-framerate', String(FPS), '-i', '-', '-i', audio,
        '-vf', 'scale=in_range=full:out_range=limited,format=yuv420p',
        '-c:v', 'libx264', '-preset', 'medium', '-crf', '20',
        '-c:a', 'aac', '-b:a', '160k', '-shortest', '-movflags', '+faststart', salida,
    ], { stdio: ['pipe', 'inherit', 'inherit'] });
    const fin = new Promise((ok, mal) => codificador.on('close', (c) => (c === 0 ? ok() : mal(new Error('ffmpeg ' + c)))));

    const total = escenas.reduce((s, e) => s + e.dura, 0);
    for (let n = 0; n < Math.round(total * FPS); n++) {
        const T = n / FPS;
        let inicio = 0;
        let i = 0;
        while (i < escenas.length - 1 && T >= inicio + escenas[i].dura) { inicio += escenas[i++].dura; }
        await pagina.evaluate((id, t, tt) => window.cuadro(id, t, tt), escenas[i].id, T - inicio, T);
        const imagen = await pagina.screenshot({ type: 'jpeg', quality: 95 });
        if (!codificador.stdin.write(imagen)) {
            await new Promise((ok) => codificador.stdin.once('drain', ok));
        }
    }
    codificador.stdin.end();
    await fin;
    await navegador.close();
}

const [que, ...resto] = process.argv.slice(2);
(que === 'flyer' ? flyer() : reel(...resto)).catch((e) => { console.error(e); process.exit(1); });
