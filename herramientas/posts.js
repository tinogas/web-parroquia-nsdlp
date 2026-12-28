// Genera las imágenes de las publicaciones de redes a partir de sus HTML.
//     node herramientas/posts.js
const path = require('path');
const { pathToFileURL } = require('url');
const puppeteer = require('puppeteer-core');

const carpeta = path.join(__dirname, '..', 'docs', 'promocion');

(async () => {
    const navegador = await puppeteer.launch({
        executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe',
        headless: true,
        args: ['--allow-file-access-from-files'],
    });
    const pagina = await navegador.newPage();
    for (const [nombre, width, height] of [['post-instagram', 1080, 1350], ['post-facebook', 1200, 1200]]) {
        await pagina.setViewport({ width, height });
        await pagina.goto(pathToFileURL(path.join(carpeta, nombre + '.html')).href, { waitUntil: 'networkidle0' });
        await pagina.evaluate(() => document.fonts.ready);
        // Si algo no cabe, la imagen saldría cortada sin avisar.
        const sobra = await pagina.evaluate(() => {
            const cuerpo = document.querySelector('.cuerpo');
            return cuerpo.scrollHeight - cuerpo.clientHeight;
        });
        await pagina.screenshot({ path: path.join(carpeta, nombre + '.png') });
        console.log(nombre, sobra > 0 ? 'NO CABE por ' + sobra + ' px' : 'bien');
    }
    await navegador.close();
})();
