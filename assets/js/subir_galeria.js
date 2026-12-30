/* ============================================================
   Subida de fotos a un álbum — sin dependencias
   Cada foto se reduce a 1600 px en el propio aparato y se manda de una en una.
   Así una tanda de fotos de celular no choca con los límites del servidor (4 MB
   por archivo, 20 por envío), y al redibujarla se van los datos de la cámara,
   ubicación GPS incluida. Sin JavaScript el formulario se envía como siempre.
   ============================================================ */

(function () {
    'use strict';

    var formulario = document.getElementById('formSubirFotos');
    if (!formulario || !window.fetch || !window.FormData || !HTMLCanvasElement.prototype.toBlob) {
        return;
    }

    var LADO   = 1600;
    var campo  = formulario.querySelector('input[type=file]');
    var boton  = formulario.querySelector('button[type=submit]');
    var avance = formulario.querySelector('.avance-subida');
    var barra  = avance.querySelector('.progress-bar');
    var estado = avance.querySelector('.estado-subida');
    var fallos = formulario.querySelector('.fallos-subida');
    var subiendo = false;

    function leer(archivo) {
        var conImg = function () {
            return new Promise(function (bien, mal) {
                var url = URL.createObjectURL(archivo);
                var img = new Image();
                img.onload = function () { URL.revokeObjectURL(url); bien(img); };
                img.onerror = function () { URL.revokeObjectURL(url); mal(new Error('No se pudo leer la imagen.')); };
                img.src = url;
            });
        };
        if (!window.createImageBitmap) { return conImg(); }
        return createImageBitmap(archivo, { imageOrientation: 'from-image' }).catch(conImg);
    }

    function reducir(archivo) {
        // Un GIF puede estar animado: redibujarlo lo dejaría quieto.
        if (archivo.type === 'image/gif') {
            return Promise.resolve({ blob: archivo, nombre: archivo.name });
        }
        return leer(archivo).then(function (img) {
            var escala = Math.min(1, LADO / Math.max(img.width, img.height));
            var lienzo = document.createElement('canvas');
            lienzo.width = Math.max(1, Math.round(img.width * escala));
            lienzo.height = Math.max(1, Math.round(img.height * escala));
            var ctx = lienzo.getContext('2d');
            ctx.fillStyle = '#fff';
            ctx.fillRect(0, 0, lienzo.width, lienzo.height);
            ctx.drawImage(img, 0, 0, lienzo.width, lienzo.height);
            if (img.close) { img.close(); }

            return new Promise(function (bien, mal) {
                lienzo.toBlob(function (blob) {
                    if (!blob) { mal(new Error('No se pudo reducir la imagen.')); return; }
                    bien({ blob: blob, nombre: archivo.name.replace(/\.[^.]*$/, '') + '.jpg' });
                }, 'image/jpeg', 0.92);
            });
        });
    }

    function enviar(foto) {
        var datos = new FormData();
        datos.append('_csrf', formulario.elements._csrf.value);
        datos.append('album_id', formulario.elements.album_id.value);
        datos.append('autorizacion_imagen', '1');
        datos.append('fotos[]', foto.blob, foto.nombre);

        return fetch(formulario.action, {
            method: 'POST',
            body: datos,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (respuesta) {
            return respuesta.json().catch(function () {
                throw new Error('El servidor no aceptó la foto. Recarga la página e inténtalo de nuevo.');
            });
        }).then(function (json) {
            if (!json.ok) { throw new Error(json.error || 'No se pudo subir.'); }
        });
    }

    window.addEventListener('beforeunload', function (evento) {
        if (subiendo) {
            evento.preventDefault();
            evento.returnValue = '';
        }
    });

    formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        var archivos = Array.prototype.slice.call(campo.files);
        if (!archivos.length || subiendo) { return; }

        subiendo = true;
        boton.disabled = true;
        avance.hidden = false;
        fallos.innerHTML = '';
        barra.style.width = '0';

        var bien = 0;
        var mal = 0;

        var cadena = archivos.reduce(function (anterior, archivo, i) {
            return anterior.then(function () {
                estado.textContent = 'Subiendo ' + (i + 1) + ' de ' + archivos.length + '…';
                return reducir(archivo).then(enviar).then(function () {
                    bien++;
                }).catch(function (error) {
                    mal++;
                    var linea = document.createElement('li');
                    linea.textContent = archivo.name + ': ' + error.message;
                    fallos.appendChild(linea);
                }).then(function () {
                    barra.style.width = Math.round((i + 1) * 100 / archivos.length) + '%';
                });
            });
        }, Promise.resolve());

        cadena.then(function () {
            subiendo = false;
            var destino = formulario.getAttribute('data-destino');
            destino += (destino.indexOf('?') === -1 ? '?' : '&') + 'subidas=' + bien;

            if (!mal) {
                window.location.href = destino;
                return;
            }
            estado.textContent = 'Subidas ' + bien + ' de ' + archivos.length + '.';
            boton.disabled = false;
            campo.value = '';
            if (bien) {
                var liga = document.createElement('a');
                liga.href = destino;
                liga.textContent = 'Ver las que sí se subieron';
                fallos.appendChild(document.createElement('li')).appendChild(liga);
            }
        });
    });
})();
