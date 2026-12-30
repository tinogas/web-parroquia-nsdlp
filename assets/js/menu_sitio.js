/**
 * Contenido → Menú del sitio y Contenido → Portada: las flechas suben o bajan
 * el renglón dentro de la tabla. Solo se mueven los renglones [data-movible];
 * Inicio y Contacto quedan fijos arriba y abajo. El orden se guarda tal como
 * quedan los campos ocultos orden[] al enviar el formulario.
 *
 * El menú es un árbol: un renglón se mueve junto con lo que cuelga de él (los
 * que le siguen con data-nivel mayor) y solo entre sus hermanos. La portada no
 * trae data-nivel, así que ahí cada renglón es su propio bloque.
 */
(function () {
    'use strict';

    const tabla = document.getElementById('tablaMenu');
    if (!tabla) { return; }

    const nivel = (fila) => Number(fila.dataset.nivel || 0);
    const esMovible = (fila) => Boolean(fila) && fila.hasAttribute('data-movible');

    /** El renglón y todo lo que cuelga de él. */
    function bloque(fila) {
        const filas = [fila];
        let sig = fila.nextElementSibling;
        while (esMovible(sig) && nivel(sig) > nivel(fila)) {
            filas.push(sig);
            sig = sig.nextElementSibling;
        }
        return filas;
    }

    function hermanoAnterior(fila) {
        let ant = fila.previousElementSibling;
        while (esMovible(ant) && nivel(ant) > nivel(fila)) { ant = ant.previousElementSibling; }
        return esMovible(ant) && nivel(ant) === nivel(fila) ? ant : null;
    }

    function hermanoSiguiente(fila) {
        const filas = bloque(fila);
        const sig = filas[filas.length - 1].nextElementSibling;
        return esMovible(sig) && nivel(sig) === nivel(fila) ? sig : null;
    }

    function actualizarFlechas() {
        tabla.querySelectorAll('tr[data-movible]').forEach(function (fila) {
            const subir = fila.querySelector('[data-subir]');
            const bajar = fila.querySelector('[data-bajar]');
            if (subir) { subir.disabled = !hermanoAnterior(fila); }
            if (bajar) { bajar.disabled = !hermanoSiguiente(fila); }
        });
    }

    function resaltar(filas) {
        filas.forEach(function (f) { f.classList.add('table-warning'); });
        setTimeout(function () {
            filas.forEach(function (f) { f.classList.remove('table-warning'); });
        }, 600);
    }

    /** Sangría, etiqueta «Menú/Submenú» y «↳ de dónde cuelga» tras un cambio. */
    function redibujar() {
        const ruta = [];
        tabla.querySelectorAll('tr[data-llave]').forEach(function (fila) {
            const n = nivel(fila);
            ruta.length = n;
            fila.querySelector('[data-sangria]').style.paddingLeft = (0.5 + 1.75 * n) + 'rem';
            fila.querySelector('[data-ruta]').textContent = ruta.length ? '↳ ' + ruta.join(' › ') : '';
            const clase = fila.querySelector('[data-clase]');
            if (clase) { clase.textContent = n === 0 ? 'Menú' : 'Submenú'; }
            ruta[n] = fila.dataset.nombre;

            // Las listas «Cuelga de» nombran cada menú con su ruta nueva.
            if (clase) {
                const nombre = ruta.slice(0, n + 1).join(' › ');
                tabla.querySelectorAll('[data-cuelga] option[value="' + fila.dataset.llave + '"]')
                    .forEach(function (o) { o.textContent = nombre; });
            }
        });
    }

    tabla.addEventListener('click', function (evento) {
        const boton = evento.target.closest('[data-subir], [data-bajar]');
        if (!boton || boton.disabled) { return; }

        const fila = boton.closest('tr[data-movible]');
        const filas = bloque(fila);
        if (boton.hasAttribute('data-subir')) {
            const anterior = hermanoAnterior(fila);
            if (anterior) {
                filas.forEach(function (f) { anterior.parentNode.insertBefore(f, anterior); });
            }
        } else {
            const siguiente = hermanoSiguiente(fila);
            if (siguiente) {
                bloque(siguiente).forEach(function (f) { fila.parentNode.insertBefore(f, fila); });
            }
        }

        resaltar(filas);
        actualizarFlechas();
        boton.focus();
    });

    // «Cuelga de»: el bloque pasa al final de su nuevo menú.
    tabla.addEventListener('change', function (evento) {
        const lista = evento.target.closest('[data-cuelga]');
        if (!lista) { return; }

        const fila = lista.closest('tr[data-movible]');
        const filas = bloque(fila);
        const padre = lista.value
            ? tabla.querySelector('tr[data-llave="' + lista.value + '"]')
            : null;
        if (padre && filas.indexOf(padre) !== -1) {
            lista.value = fila.dataset.padre;
            return;
        }

        const movibles = Array.from(tabla.querySelectorAll('tr[data-movible]'))
            .filter(function (f) { return filas.indexOf(f) === -1; });
        const tras = padre
            ? bloque(padre).filter(function (f) { return filas.indexOf(f) === -1; }).pop()
            : movibles[movibles.length - 1];
        const diferencia = (padre ? nivel(padre) + 1 : 0) - nivel(fila);

        if (tras) {
            const antesDe = tras.nextElementSibling;
            filas.forEach(function (f) { tras.parentNode.insertBefore(f, antesDe); });
        }
        filas.forEach(function (f) { f.dataset.nivel = nivel(f) + diferencia; });
        fila.dataset.padre = lista.value;

        redibujar();
        resaltar(filas);
        actualizarFlechas();
        lista.focus();
    });

    tabla.addEventListener('click', function (evento) {
        const boton = evento.target.closest('[data-confirmar]');
        if (boton && !window.confirm(boton.dataset.confirmar)) { evento.preventDefault(); }
    });

    // Sin permiso de edición los botones ya vienen deshabilitados del
    // servidor y se quedan así.
    if (!tabla.querySelector('[data-subir]:not([disabled])') && !tabla.querySelector('[data-bajar]:not([disabled])')) {
        return;
    }
    actualizarFlechas();
}());
