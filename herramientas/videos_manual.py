#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
videos_manual.py — Arma los videos del manual de usuario: uno por capítulo,
narrados y con subtítulos, a partir de los guiones de docs/videos/guiones/.

    python herramientas/videos_manual.py                 # todos
    python herramientas/videos_manual.py 05 13           # los que empiezan así
    python herramientas/videos_manual.py --lista         # qué guiones hay
    python herramientas/videos_manual.py --procesos 4    # cuántos a la vez

Deja en docs/videos/ un .mp4 (1920×1080, subtítulos quemados) y, al lado, los
mismos subtítulos en .srt y .vtt, para subirlos aparte a YouTube o a donde se
publique el video y que el espectador pueda apagarlos o traducirlos.

QUÉ SE VERSIONA Y QUÉ NO: igual que con el Word del manual, la fuente son los
guiones —JSON, que se revisan en un diff— y el video es lo que se entrega. Los
.mp4 no se versionan: pesan decenas de megas cada uno y se rehacen con este
comando. Las correcciones van al guion, nunca al video.

DE DÓNDE SALEN LAS IMÁGENES: de una grabación en vivo que hace
grabar_videos.js —cursor, clics, desplazamiento y tecleo, sin acercamientos de
cámara— sobre una COPIA del sitio con los datos personales ya cambiados:

    python herramientas/copia_pruebas.py CARPETA
    php -S 127.0.0.1:8091 CARPETA/router_copia.php

No se graba nunca sobre la base de uso diario: se llevaría a internet los
teléfonos y correos de la gente. VIDEOS_PUBLICO permite tomar las pantallas del
sitio público de la dirección real; VIDEOS_SERVIDOR cambia la de la copia.

LA VOZ: es la voz neuronal es-MX-DaliaNeural de Microsoft, por medio del
paquete edge-tts, que necesita internet. Solo se le manda el texto de la
narración, que es el mismo del manual público. Cada frase se pide una sola vez
y se guarda en docs/videos/.voz/ (no versionado) bajo la huella de su texto:
volver a armar un video después de corregir una escena solo pide esa escena.

Los subtítulos salen de los tiempos que la propia voz reporta por oración, así
que van sincronizados sin ajustar nada a mano.

Formato de un guion (docs/videos/guiones/05-avisos.json):

    {
      "capitulo": 5,
      "titulo": "Avisos",
      "subtitulo": "Publicar no es una sola cosa",
      "intro": "Capítulo cinco: avisos. ...",          (opcional)
      "escenas": [
        {"imagen": "avisos-form",
         "texto": "Lo que dice la voz y el subtítulo.",
         "foco": [0.05, 0.10, 0.60, 0.55]}              (opcional)
      ]
    }

«imagen» es el nombre de una pantalla de capturas_manual_pantallas.js; de ahí
salen su dirección y sus clics previos. «foco» es la zona, en fracciones de la
captura [izquierda, arriba, derecha, abajo], por donde pasea el cursor, y
«acciones» son pasos concretos (ver grabar_videos.js).

Necesita Pillow, edge-tts, imageio-ffmpeg (que trae su propio ffmpeg) y, para
mover la cámara a buena velocidad, OpenCV y NumPy —con Pillow solo, cada cuadro
tardaba veinte veces más—:

    pip install Pillow edge-tts imageio-ffmpeg opencv-python-headless numpy
"""

import asyncio
import hashlib
import json
import os
import math
import shutil
import subprocess
import sys
from concurrent.futures import ProcessPoolExecutor
from pathlib import Path

try:
    import cv2
    import edge_tts
    import imageio_ffmpeg
    import numpy as np
    from PIL import Image, ImageDraw, ImageFilter, ImageFont
except ImportError as falta:
    sys.exit(f'Falta una librería: {falta.name}. Instálala con:\n'
             f'    pip install Pillow edge-tts imageio-ffmpeg opencv-python-headless numpy')

RAIZ     = Path(__file__).resolve().parent.parent
CAPTURAS = RAIZ / 'docs' / 'manual' / 'img'
VIDEOS   = RAIZ / 'docs' / 'videos'
GUIONES  = VIDEOS / 'guiones'
VOZ_DIR  = VIDEOS / '.voz'
FUENTES  = RAIZ / 'assets' / 'fonts'
FFMPEG   = imageio_ffmpeg.get_ffmpeg_exe()

# El panel se graba sobre una copia (copia_pruebas.py), nunca sobre lo real; el
# sitio público, donde se diga.
# Varias direcciones, separadas por coma, reparten la carga: php -S atiende de una en una.
SERVIDORES = (os.environ.get('VIDEOS_SERVIDOR') or 'http://127.0.0.1:8091').split(',')
PUBLICO    = os.environ.get('VIDEOS_PUBLICO') or SERVIDORES[0]

# Otra voz para probar, sin tocar esta línea:
#     VIDEOS_VOZ=es-MX-JorgeNeural python herramientas/videos_manual.py 05
# El video sale con el nombre de la voz al final (05-avisos-jorge.mp4) y no
# pisa el de la voz de siempre. Va por variable de entorno, no por argumento,
# porque los procesos que arman cada video la heredan solos.
VOZ_DE_SIEMPRE = 'es-MX-DaliaNeural'
VOZ       = os.environ.get('VIDEOS_VOZ') or VOZ_DE_SIEMPRE
VELOCIDAD = '-4%'
MUESTREO  = 24000          # Hz: lo que entrega la voz, mono

ANCHO, ALTO = 1920, 1080
FPS         = 25

# Pausas, en segundos.
ANTES_DE_HABLAR   = 0.35
DESPUES_DE_HABLAR = 0.55
FUNDIDO           = 0.45   # entre una escena y la siguiente
CIERRE            = 3.5

# Los colores del sitio (assets/css/publico.css).
AZUL_NOCHE = (0x16, 0x23, 0x3A)
AZUL       = (0x1E, 0x4D, 0x8B)
DORADO     = (0xC9, 0xA2, 0x27)
MARFIL     = (0xF1, 0xEC, 0xE0)
BLANCO     = (0xFF, 0xFF, 0xFF)

# Palabras que la voz lee mal tal como se escriben. Solo cambian lo que se
# dice; el subtítulo conserva la ortografía del manual.
DICCION = {
    'MESC':     'Mesc',
    'CEFyCAP':  'Cefi Cap',
    'WebP':     'web pe',
    'JECSA':    'Jecsa',
    'AMA':      'Ama',
    'OMPE':     'ompe',
    'Coord.':   'coordinación',
}


# ---------------------------------------------------------------- fuentes ---

def fuente(familia: str, tamano: int, peso: int) -> ImageFont.FreeTypeFont:
    archivo = {'inter': 'inter-latin-wght-normal.woff2',
               'fraunces': 'fraunces-latin-wght-normal.woff2'}[familia]
    f = ImageFont.truetype(str(FUENTES / archivo), tamano)
    try:
        f.set_variation_by_axes([peso])
    except Exception:
        pass   # sin soporte de fuentes variables: queda el peso por omisión
    return f


# -------------------------------------------------------------------- voz ---

def para_la_voz(texto: str) -> str:
    for escrito, dicho in DICCION.items():
        texto = texto.replace(escrito, dicho)
    return texto


async def _sintetizar(texto: str, destino_mp3: Path) -> list:
    comunicar = edge_tts.Communicate(para_la_voz(texto), VOZ, rate=VELOCIDAD,
                                     boundary='SentenceBoundary')
    audio, oraciones = bytearray(), []
    async for trozo in comunicar.stream():
        if trozo['type'] == 'audio':
            audio += trozo['data']
        elif trozo['type'] == 'SentenceBoundary':
            oraciones.append([trozo['offset'] / 1e7, trozo['duration'] / 1e7])
    destino_mp3.write_bytes(bytes(audio))
    return oraciones


def voz(texto: str) -> tuple[bytes, list]:
    """
    PCM de 16 bits mono y los tiempos de cada oración [inicio, duración].
    Se piden a la voz una sola vez por texto; después salen del caché.
    """
    VOZ_DIR.mkdir(parents=True, exist_ok=True)
    huella = hashlib.sha1(f'{VOZ}|{VELOCIDAD}|{para_la_voz(texto)}'.encode()).hexdigest()[:16]
    mp3, tiempos = VOZ_DIR / f'{huella}.mp3', VOZ_DIR / f'{huella}.json'

    if not (mp3.exists() and tiempos.exists()):
        for intento in range(4):
            try:
                oraciones = asyncio.run(_sintetizar(texto, mp3))
                break
            except Exception as error:
                if intento == 3:
                    raise RuntimeError(f'La voz no respondió: {error}') from error
        tiempos.write_text(json.dumps(oraciones), encoding='utf-8')

    pcm = subprocess.run([FFMPEG, '-v', 'error', '-i', str(mp3), '-f', 's16le',
                          '-ac', '1', '-ar', str(MUESTREO), '-'],
                         capture_output=True, check=True).stdout
    return pcm, json.loads(tiempos.read_text(encoding='utf-8'))


# ------------------------------------------------------------ subtítulos ---

def oraciones_de(texto: str) -> list[str]:
    """Parte el texto como lo parte la voz: por punto, signo de cierre o dos puntos al final."""
    partes, actual = [], ''
    for i, c in enumerate(texto):
        actual += c
        siguiente = texto[i + 1] if i + 1 < len(texto) else ' '
        if c in '.?!…' and siguiente == ' ':
            partes.append(actual.strip())
            actual = ''
    if actual.strip():
        partes.append(actual.strip())
    return partes


def renglones(texto: str, letra, ancho_max: int) -> list[str]:
    palabras, lineas, actual = texto.split(), [], ''
    for p in palabras:
        prueba = f'{actual} {p}'.strip()
        if letra.getlength(prueba) <= ancho_max or not actual:
            actual = prueba
        else:
            lineas.append(actual)
            actual = p
    if actual:
        lineas.append(actual)
    return lineas


def trocear(oracion: str, letra, ancho_max: int) -> list[str]:
    """Una oración larga se reparte en tarjetas de dos renglones, cortando de preferencia en una coma."""
    lineas = renglones(oracion, letra, ancho_max)
    if len(lineas) <= 2:
        return [oracion]
    # Cortar en la coma más cercana a la mitad, si la hay; si no, en la mitad.
    palabras = oracion.split()
    mitad = len(palabras) // 2
    cortes = [i for i, p in enumerate(palabras[:-1], 1) if p[-1] in ',;:—)']
    corte = min(cortes, key=lambda i: abs(i - mitad)) if cortes else mitad
    if not 2 <= corte <= len(palabras) - 2:
        corte = mitad
    return (trocear(' '.join(palabras[:corte]), letra, ancho_max)
            + trocear(' '.join(palabras[corte:]), letra, ancho_max))


def subtitulos_de(texto: str, tiempos: list, inicio: float, duracion_audio: float,
                  letra, ancho_max: int) -> list[tuple[float, float, str]]:
    oraciones = oraciones_de(texto)
    # Si la voz partió distinto que nosotros, se reparte el tiempo por longitud.
    if len(tiempos) != len(oraciones):
        total = sum(len(o) for o in oraciones)
        t, tiempos = 0.0, []
        for o in oraciones:
            d = duracion_audio * len(o) / total
            tiempos.append([t, d])
            t += d

    cues = []
    for (desde, dura), oracion in zip(tiempos, oraciones):
        trozos = trocear(oracion, letra, ancho_max)
        total = sum(len(x) for x in trozos)
        t = desde
        for trozo in trozos:
            d = dura * len(trozo) / total
            cues.append((inicio + t, inicio + t + d, trozo))
            t += d
    # Cada tarjeta se queda hasta que llega la siguiente (sin parpadeos entre frases).
    for i in range(len(cues) - 1):
        a, _, txt = cues[i]
        siguiente = cues[i + 1][0]
        if siguiente - cues[i][1] < 0.6:
            cues[i] = (a, siguiente, txt)
    return cues


def marca_srt(s: float, separador: str = ',') -> str:
    ms = int(round(s * 1000))
    h, ms = divmod(ms, 3600000)
    m, ms = divmod(ms, 60000)
    seg, ms = divmod(ms, 1000)
    return f'{h:02}:{m:02}:{seg:02}{separador}{ms:03}'


def escribir_subtitulos(cues, base: Path):
    srt = []
    for n, (a, b, t) in enumerate(cues, 1):
        srt.append(f'{n}\n{marca_srt(a)} --> {marca_srt(b)}\n{t}\n')
    base.with_suffix('.srt').write_text('\n'.join(srt), encoding='utf-8')
    vtt = ['WEBVTT\n']
    for a, b, t in cues:
        vtt.append(f'{marca_srt(a, ".")} --> {marca_srt(b, ".")}\n{t}\n')
    base.with_suffix('.vtt').write_text('\n'.join(vtt), encoding='utf-8')


# --------------------------------------------------------------- imágenes ---

def escudo() -> Image.Image | None:
    """El logo cargado en Configuración (blanco, para fondo oscuro). Puede no estar."""
    mysql = Path('C:/xampp/mysql/bin/mysql.exe')
    if not mysql.exists():
        return None
    try:
        salida = subprocess.run([str(mysql), '-u', 'root', '-N', '-B', 'parroquia_nsdlp', '-e',
                                 "SELECT valor FROM configuracion WHERE clave = 'logo'"],
                                capture_output=True, text=True, timeout=15).stdout.strip()
    except Exception:
        return None
    ruta = RAIZ / salida
    if not salida or not ruta.exists():
        return None
    return Image.open(ruta).convert('RGBA')


def fondo_cortinilla() -> Image.Image:
    """
    La foto de portada del sitio (docs/videos/cortinilla.jpg), completa y sin
    velo en la parte de arriba: trae su propio letrero, así que el texto va
    debajo, en una banda azul, y no encima.
    """
    lienzo = Image.new('RGB', (ANCHO, ALTO), AZUL_NOCHE)
    with Image.open(VIDEOS / 'cortinilla.jpg') as imagen:
        alto = round(imagen.height * ANCHO / imagen.width)
        lienzo.paste(imagen.convert('RGB').resize((ANCHO, alto), Image.LANCZOS), (0, 0))
    ImageDraw.Draw(lienzo).rectangle((0, alto, ANCHO, alto + 5), fill=DORADO)
    return lienzo


def cortinilla(capitulo: int, titulo: str, subtitulo: str, logo, final: bool = False) -> Image.Image:
    # La foto ocupa de 0 a 853 y ya lleva el escudo; abajo caben un rótulo y
    # el título, y el renglón de subtítulos queda al pie, sin taparlos.
    lienzo = fondo_cortinilla()
    d = ImageDraw.Draw(lienzo)
    if final:
        rotulo, titulo = 'MANUAL DE USUARIO', 'Parroquia Nuestra Señora de la Paz'
    else:
        parte = f'CAPÍTULO {capitulo}' if capitulo else 'PRESENTACIÓN'
        rotulo = f'MANUAL DE USUARIO  ·  {parte}'
    letra = fuente('inter', 28, 600)
    d.text(((ANCHO - letra.getlength(rotulo)) / 2, 868), rotulo, font=letra, fill=DORADO)
    grande = fuente('fraunces', 62, 500)
    d.text(((ANCHO - grande.getlength(titulo)) / 2, 902), titulo, font=grande, fill=BLANCO)
    if subtitulo and not final:
        chica = fuente('inter', 30, 400)
        d.text(((ANCHO - chica.getlength(subtitulo)) / 2, 996), subtitulo, font=chica, fill=MARFIL)
    return lienzo


def tarjeta_subtitulo(texto: str, letra) -> Image.Image:
    lineas = renglones(texto, letra, ANCHO_SUBTITULO)
    alto_linea = 62
    ancho = int(max(letra.getlength(l) for l in lineas)) + 72
    alto = alto_linea * len(lineas) + 34
    tarjeta = Image.new('RGBA', (ancho, alto), (0, 0, 0, 0))
    d = ImageDraw.Draw(tarjeta)
    d.rounded_rectangle((0, 0, ancho - 1, alto - 1), radius=18, fill=AZUL_NOCHE + (228,))
    y = 14
    for l in lineas:
        w = letra.getlength(l)
        d.text(((ancho - w) / 2, y), l, font=letra, fill=BLANCO)
        y += alto_linea
    return tarjeta


ANCHO_SUBTITULO = 1480


# --------------------------------------------------------------- grabación ---

def suave(t: float) -> float:
    return 0.5 - 0.5 * math.cos(math.pi * max(0.0, min(1.0, t)))


def grabar_pantalla(nombre: str, escenas: list, carpeta: Path, servidor: str) -> list:
    """Le pide a grabar_videos.js los cuadros de cada escena, hechos en vivo."""
    shutil.rmtree(carpeta, ignore_errors=True)
    carpeta.mkdir(parents=True)
    plan = carpeta / 'plan.json'
    plan.write_text(json.dumps({'base': servidor, 'publico': PUBLICO, 'escenas': escenas}), encoding='utf-8')
    hecho = subprocess.run(['node', str(RAIZ / 'herramientas' / 'grabar_videos.js'), str(plan)],
                           cwd=RAIZ, capture_output=True, text=True, encoding='utf-8')
    if hecho.stdout.strip():
        print(f'  {nombre}:\n{hecho.stdout.rstrip()}', flush=True)
    if hecho.returncode != 0:
        raise RuntimeError(f'la grabación falló: {hecho.stderr.strip()[-400:]}')
    return json.loads((carpeta / 'clips.json').read_text(encoding='utf-8'))


# ------------------------------------------------------------------ video ---

def armar(guion_ruta: Path) -> str:
    guion = json.loads(guion_ruta.read_text(encoding='utf-8'))
    base = VIDEOS / guion_ruta.stem
    if VOZ != VOZ_DE_SIEMPRE:
        base = VIDEOS / f'{guion_ruta.stem}-{VOZ.split("-")[2].removesuffix("Neural").lower()}'
    letra_sub = fuente('inter', 46, 550)
    logo = escudo()

    # 1. La voz de cada tramo, la grabación a su ritmo, y la línea de tiempo.
    intro = guion.get('intro') or f'Capítulo {guion["capitulo"]}: {guion["titulo"]}.'
    partes = [('cortinilla', None, intro)] + [('escena', e, e['texto']) for e in guion['escenas']]
    voces = [voz(texto) for _, _, texto in partes]
    minimos = [ANTES_DE_HABLAR + len(pcm) / 2 / MUESTREO + DESPUES_DE_HABLAR for pcm, _ in voces]
    carpeta = VIDEOS / '.grabacion' / guion_ruta.stem
    clips = grabar_pantalla(guion_ruta.stem,
                            [{**e, 'dura': d} for e, d in zip(guion['escenas'], minimos[1:])], carpeta,
                            SERVIDORES[guion['capitulo'] % len(SERVIDORES)])

    tramos = []   # (tipo, clip, inicio, duración, pcm, tiempos, texto, habla)
    t = 0.0
    for n, ((tipo, _, texto), (pcm, tiempos)) in enumerate(zip(partes, voces)):
        clip = clips[n - 1] if tipo == 'escena' else None
        dura = max(minimos[n], clip['dura']) if clip else minimos[n]
        tramos.append((tipo, clip, t, dura, pcm, tiempos, texto, len(pcm) / 2 / MUESTREO))
        t += dura
    tramos.append(('cierre', None, t, CIERRE, b'', [], '', 0.0))
    total = t + CIERRE

    # 2. El audio completo, con cada tramo en su lugar.
    pista = bytearray(int(total * MUESTREO) * 2 + MUESTREO * 2)
    cues = []
    for tipo, escena, inicio, dura, pcm, tiempos, texto, habla in tramos:
        if not pcm:
            continue
        pos = int((inicio + ANTES_DE_HABLAR) * MUESTREO) * 2
        pista[pos:pos + len(pcm)] = pcm
        cues += subtitulos_de(texto, tiempos, inicio + ANTES_DE_HABLAR, habla, letra_sub, ANCHO_SUBTITULO - 72)
    wav = base.with_suffix('.wav')
    _escribir_wav(wav, bytes(pista))
    escribir_subtitulos(cues, base)
    tarjetas = [(a, b, *_capa(tarjeta_subtitulo(txt, letra_sub))) for a, b, txt in cues]

    # 3. Los cuadros, directo a ffmpeg.
    mp4 = base.with_suffix('.mp4')
    ffmpeg = subprocess.Popen(
        [FFMPEG, '-v', 'error', '-y',
         '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-s', f'{ANCHO}x{ALTO}', '-r', str(FPS), '-i', '-',
         '-i', str(wav),
         '-c:v', 'libx264', '-preset', 'medium', '-crf', '21', '-pix_fmt', 'yuv420p',
         '-c:a', 'aac', '-b:a', '128k', '-shortest', '-movflags', '+faststart',
         '-metadata', f'title=Manual de usuario — {guion["capitulo"]}. {guion["titulo"]}',
         str(mp4)],
        stdin=subprocess.PIPE)

    portada = np.asarray(cortinilla(guion['capitulo'], guion['titulo'], guion.get('subtitulo', ''), logo))
    cierre = np.asarray(cortinilla(0, '', '', logo, final=True))
    anterior = None
    leido, imagen = None, None
    n_total = int(total * FPS)
    for n in range(n_total):
        ahora = n / FPS
        i = next(i for i, tr in enumerate(tramos) if ahora < tr[2] + tr[3] or i == len(tramos) - 1)
        tipo, clip, inicio, dura = tramos[i][:4]

        if tipo == 'cortinilla':
            cuadro = portada.copy()
        elif tipo == 'cierre':
            cuadro = cierre.copy()
        else:
            # El último cuadro grabado hasta este momento.
            archivo = clip['cuadros'][0][1]
            for momento, nombre in clip['cuadros']:
                if momento > ahora - inicio:
                    break
                archivo = nombre
            if archivo != leido:
                leido = archivo
                imagen = cv2.cvtColor(cv2.imread(str(carpeta / archivo)), cv2.COLOR_BGR2RGB)
                if imagen.shape[:2] != (ALTO, ANCHO):
                    imagen = cv2.resize(imagen, (ANCHO, ALTO), interpolation=cv2.INTER_AREA)
            cuadro = imagen.copy()

        # Fundido con el final del tramo anterior.
        desde_inicio = ahora - inicio
        # Solo hacia y desde las cortinillas: entre escenas la pantalla sigue en vivo.
        entre_escenas = tipo == 'escena' and i > 1
        if i > 0 and desde_inicio < FUNDIDO and anterior is not None and not entre_escenas:
            k = suave(desde_inicio / FUNDIDO)
            cuadro = cv2.addWeighted(anterior, 1 - k, cuadro, k, 0)
        if i + 1 < len(tramos) and ahora + 1 / FPS >= inicio + dura:
            anterior = cuadro.copy()

        # El subtítulo vigente. En la portadilla no: taparía el título, que ya
        # dice lo mismo (en el .srt sí queda).
        for a, b, color, alfa in tarjetas if tipo != 'cortinilla' else []:
            if a <= ahora < b:
                h, w = alfa.shape[:2]
                x, y = (ANCHO - w) // 2, ALTO - 70 - h
                zona = cuadro[y:y + h, x:x + w].astype(np.float32)
                cuadro[y:y + h, x:x + w] = (zona * (1 - alfa) + color * alfa).astype(np.uint8)
                break

        # Una línea dorada al pie que dice cuánto lleva el video.
        cuadro[ALTO - 6:, :int(ANCHO * ahora / total)] = DORADO
        ffmpeg.stdin.write(cuadro.tobytes())

    ffmpeg.stdin.close()
    if ffmpeg.wait() != 0:
        raise RuntimeError(f'ffmpeg falló con {mp4.name}')
    wav.unlink(missing_ok=True)
    shutil.rmtree(carpeta, ignore_errors=True)
    minutos, segundos = divmod(int(total), 60)
    return f'  [ok] {mp4.name} ({minutos}:{segundos:02}, {mp4.stat().st_size // 1048576} MB)'


def _capa(imagen: Image.Image) -> tuple[np.ndarray, np.ndarray]:
    """Una imagen RGBA, partida en color y transparencia, lista para mezclar."""
    rgba = np.asarray(imagen).astype(np.float32)
    return rgba[..., :3], rgba[..., 3:] / 255.0


def _escribir_wav(ruta: Path, pcm: bytes):
    import wave
    with wave.open(str(ruta), 'wb') as w:
        w.setnchannels(1)
        w.setsampwidth(2)
        w.setframerate(MUESTREO)
        w.writeframes(pcm)


def _armar_seguro(ruta: Path) -> str:
    try:
        return armar(ruta)
    except Exception as error:
        return f'  [falló] {ruta.stem}: {error}'


def indice():
    """
    docs/videos/index.html: todos los videos armados en una sola página, para
    verlos desde la carpeta —una memoria USB, la computadora de la oficina—
    sin subirlos a ningún lado. No se versiona: se rehace con los videos.
    """
    from html import escape
    piezas = []
    for g in sorted(GUIONES.glob('*.json')):
        mp4 = VIDEOS / f'{g.stem}.mp4'
        if not mp4.exists():
            continue
        datos = json.loads(g.read_text(encoding='utf-8'))
        rotulo = f'Capítulo {datos["capitulo"]}' if datos['capitulo'] else 'Presentación'
        piezas.append(f'''
  <article>
    <p class="rotulo">{rotulo}</p>
    <h2>{escape(datos["titulo"])}</h2>
    <p>{escape(datos.get("subtitulo", ""))}</p>
    <video controls preload="metadata" src="{g.stem}.mp4"></video>
  </article>''')
    (VIDEOS / 'index.html').write_text(f'''<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Videos del manual</title>
<style>
  body {{ margin: 0; background: #f1ece0; color: #16233a; font: 17px/1.5 system-ui, sans-serif; }}
  header {{ background: #16233a; color: #fff; padding: 40px 16px; }}
  header h1 {{ margin: 0 auto; max-width: 960px; font: 500 40px/1.15 Georgia, serif; }}
  header p {{ margin: 8px auto 0; max-width: 960px; color: #f1ece0; }}
  main {{ max-width: 960px; margin: 0 auto; padding: 24px 16px 64px; }}
  article {{ margin: 0 0 48px; }}
  .rotulo {{ margin: 0; color: #9a7a14; font-weight: 600; }}
  h2 {{ margin: 0; font: 500 28px/1.2 Georgia, serif; }}
  video {{ width: 100%; margin-top: 12px; border-radius: 10px; background: #000; }}
</style>
</head>
<body>
<header>
  <h1>Videos del manual de usuario</h1>
  <p>Parroquia Nuestra Señora de la Paz · un video por capítulo, narrado y con subtítulos.</p>
</header>
<main>{"".join(piezas)}
</main>
</body>
</html>
''', encoding='utf-8')


def cuadricula(nombres: list[str]):
    """
    Para escribir un guion: copia de cada captura con una rejilla roja cada
    décimo del ancho y del alto, rotulada, de donde se leen las fracciones del
    «foco». Van a docs/videos/.cuadricula/, que no se versiona.
    """
    destino = VIDEOS / '.cuadricula'
    destino.mkdir(parents=True, exist_ok=True)
    for nombre in nombres:
        with Image.open(CAPTURAS / f'{nombre}.webp') as original:
            img = original.convert('RGB')
        img.thumbnail((1000, 1600))
        d = ImageDraw.Draw(img)
        for k in range(1, 10):
            x, y = img.width * k / 10, img.height * k / 10
            d.line((x, 0, x, img.height), fill=(230, 0, 0))
            d.line((0, y, img.width, y), fill=(230, 0, 0))
            d.text((x + 3, 3), f'{k / 10:.1f}', fill=(230, 0, 0))
            d.text((3, y + 3), f'{k / 10:.1f}', fill=(230, 0, 0))
        img.save(destino / f'{nombre}.jpg', quality=82)
        print(f'  {destino / nombre}.jpg')


def main():
    args = sys.argv[1:]
    procesos = 3
    if '--procesos' in args:
        i = args.index('--procesos')
        procesos = int(args[i + 1])
        del args[i:i + 2]

    if args[:1] == ['--cuadricula']:
        cuadricula(args[1:])
        return

    guiones = sorted(GUIONES.glob('*.json'))
    if '--lista' in args:
        # De paso revisa cada guion: que sea JSON válido, que sus capturas
        # existan y que los focos estén dentro de la imagen.
        for g in guiones:
            try:
                datos = json.loads(g.read_text(encoding='utf-8'))
                problemas = []
                for n, e in enumerate(datos['escenas'], 1):
                    if not (CAPTURAS / f'{e["imagen"]}.webp').exists():
                        problemas.append(f'escena {n}: no existe la captura {e["imagen"]}')
                    f = e.get('foco')
                    if f and not (len(f) == 4 and 0 <= f[0] < f[2] <= 1 and 0 <= f[1] < f[3] <= 1):
                        problemas.append(f'escena {n}: foco fuera de [0, 1] o al revés')
                palabras = sum(len(e['texto'].split()) for e in datos['escenas'])
                print(f'  {g.stem:40} {len(datos["escenas"]):2} escenas, ~{palabras / 150:.1f} min  {datos["titulo"]}')
                for p in problemas:
                    print(f'      ¡{p}!')
            except Exception as error:
                print(f'  {g.stem:40} ¡no se puede leer: {error}!')
        return
    if args:
        guiones = [g for g in guiones if any(g.stem.startswith(a) for a in args)]
    if not guiones:
        sys.exit('No hay guiones que coincidan.')

    VIDEOS.mkdir(parents=True, exist_ok=True)
    print(f'Armando {len(guiones)} video(s) en docs/videos/ ({procesos} a la vez)…')
    with ProcessPoolExecutor(max_workers=procesos) as grupo:
        for linea in grupo.map(_armar_seguro, guiones):
            print(linea, flush=True)
    indice()
    print('Índice: docs/videos/index.html')


if __name__ == '__main__':
    main()
