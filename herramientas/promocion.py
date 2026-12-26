#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
promocion.py — Arma el flyer y el reel de promoción del sitio.

    py -3.14 herramientas/promocion.py

Deja en docs/promocion/ flyer.png, flyer.pdf y reel.mp4 (1080×1920). La voz es
la de los videos del manual (videos_manual.py): mismo narrador y velocidad.
A Microsoft solo viaja el texto de GUION. Necesita además Node con
puppeteer-core y Chrome.
"""
import json
import subprocess
import sys
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from videos_manual import FFMPEG, MUESTREO, RAIZ, voz, _escribir_wav   # noqa: E402

PROMO = RAIZ / 'docs' / 'promocion'

# (escena de reel.html, duración mínima, lo que dice la voz)
GUION = [
    ('inicio', 2.4, 'Tu parroquia, en tu celular. Ya está en línea la página de Nuestra Señora de la Paz.'),
    ('horarios', 2.4, '¿A qué hora es misa? Consulta los horarios de misas y confesiones.'),
    ('eventos', 2.4, 'Que no se te pase nada: el calendario, los avisos y los eventos.'),
    ('servir', 4.8, '¿Vas a pedir un sacramento? Revisa qué necesitas para bautizo, primera comunión, '
                    'confirmación, matrimonio, confesión y unción de los enfermos.'),
    ('pastorales', 2.4, 'Hay una pastoral para ti. Descubre dónde participar.'),
    ('entra', 4.8, 'Entra hoy, sin cuenta ni contraseña. La dirección está en tu pantalla: '
                   'guárdala en tu celular.'),
]
ANTES, DESPUES, COLA = 0.25, 0.35, 1.2


def main():
    escenas, tramos = [], []
    for n, (escena, minima, texto) in enumerate(GUION):
        pcm, _ = voz(texto)
        habla = len(pcm) / 2 / MUESTREO
        dura = max(minima, ANTES + habla + DESPUES + (COLA if n == len(GUION) - 1 else 0))
        escenas.append({'id': escena, 'dura': round(dura, 3)})
        tramos.append(pcm)

    pista = bytearray()
    inicio = 0.0
    for escena, pcm in zip(escenas, tramos):
        desde = int((inicio + ANTES) * MUESTREO) * 2
        pista.extend(bytes(max(0, desde - len(pista))))
        pista.extend(pcm)
        inicio += escena['dura']
    pista.extend(bytes(max(0, int(inicio * MUESTREO) * 2 - len(pista))))

    wav, lista = PROMO / 'voz.wav', PROMO / 'escenas.json'
    _escribir_wav(wav, bytes(pista))
    lista.write_text(json.dumps(escenas), encoding='utf-8')

    js = str(RAIZ / 'herramientas' / 'promocion.js')
    subprocess.run(['node', js, 'flyer'], check=True)
    subprocess.run(['node', js, 'reel', str(lista), FFMPEG, str(wav), str(PROMO / 'reel.mp4')], check=True)
    wav.unlink()
    lista.unlink()
    print(f'Listo: {PROMO} ({inicio:.1f} s de video)')


if __name__ == '__main__':
    main()
