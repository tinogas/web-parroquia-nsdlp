# Videos del manual

Un video por capítulo del [manual de usuario](../manual/README.md), narrado y
con subtítulos. Cada uno abre con una cortinilla, muestra la pantalla **en vivo**
—el cursor entra por el menú, se desplaza, señala, escribe y da clic, sin
acercamientos de cámara— y cierra con el nombre de la parroquia.

Lo que se versiona aquí son los **guiones** (`guiones/*.json`); los videos se
rehacen y no se suben al repositorio.

## Cómo se arman

El panel se graba sobre una **copia** del sitio, con los datos personales
cambiados en la base. Con MySQL arriba:

```sh
python herramientas/copia_pruebas.py C:/temp/copia
php -S 127.0.0.1:8091 C:/temp/copia/router_copia.php      # en otra ventana

python herramientas/videos_manual.py                 # todos
python herramientas/videos_manual.py 05 13           # solo esos capítulos
python herramientas/videos_manual.py --lista         # qué guiones hay
```

`VIDEOS_PUBLICO=https://…` toma las pantallas del sitio público de la dirección
real. `VIDEOS_SERVIDOR` acepta varias copias separadas por coma, para ir más
rápido.

Cada video deja tres archivos en esta carpeta:

| Archivo | Qué es |
|---|---|
| `NN-capitulo.mp4` | El video, 1920×1080, con los subtítulos ya puestos en la imagen. |
| `NN-capitulo.srt` | Los mismos subtítulos aparte, para subirlos a YouTube o Facebook. |
| `NN-capitulo.vtt` | Igual, en el formato que usan las páginas web. |

Al terminar deja también `index.html`, una página con todos los videos armados,
para verlos desde la carpeta —una memoria USB, la computadora de la oficina—
sin subirlos a ningún lado.

Los subtítulos quemados en la imagen se ven en cualquier reproductor, también
en el teléfono y en un grupo de WhatsApp; los `.srt` y `.vtt` son para cuando
el video se publica en una plataforma que deja encenderlos y apagarlos.

Necesita internet para la voz y estas librerías:

```sh
pip install Pillow edge-tts imageio-ffmpeg opencv-python-headless numpy
npm install        # puppeteer-core, que maneja el Chrome instalado
```

La voz es **es-MX-DaliaNeural**. Solo se le manda el texto de la narración, que
es el mismo del manual. Cada frase se pide una vez y se guarda en `.voz/`, así
que corregir una escena y volver a armar el video solo pide esa escena.

## Los capítulos

Los guiones llevan el mismo nombre que el capítulo que cuentan:

| Video | Capítulo |
|---|---|
| `00-introduccion` | Presentación del manual |
| `01-el-sitio-publico` | El sitio público |
| `02-entrar-al-panel` | Entrar al panel |
| `03-el-panel-por-dentro` | El panel por dentro |
| `04-quien-puede-hacer-que` | Quién puede hacer qué |
| `05-avisos` | Avisos |
| `06-eventos` | Eventos |
| `07-cursos-e-inscripciones` | Cursos e inscripciones |
| `08-agenda` | Agenda |
| `09-galeria-y-carrusel` | Galería y carrusel |
| `10-mensajes-de-contacto` | Mensajes de contacto |
| `11-horarios-y-sedes` | Horarios y sedes |
| `12-equipo-pastoral-y-organigrama` | Equipo pastoral y organigrama |
| `13-pastorales` | Pastorales |
| `14-sacramentos` | Sacramentos |
| `15-mesc` | MESC |
| `16-catequesis` | Catequesis |
| `17-proclamadores` | Proclamadores |
| `18-coros` | Coros |
| `19-paginas-bloques-y-evangelio` | Páginas, bloques y evangelio |
| `20-usuarios` | Usuarios |
| `21-configuracion` | Configuración |
| `22-respaldos-y-bitacora` | Respaldos y bitácora |
| `23-visitas-al-sitio` | Visitas al sitio |
| `24-cefycap` | CEFyCAP |
| `25-desayunador` | Cáritas Desayunador |

## Cómo se escribe o se corrige un guion

Un guion es una lista de escenas. Cada una dice qué pantalla se ve y qué dice la voz:

```json
{ "imagen": "avisos-form",
  "texto": "A la derecha, lo que decide dónde aparece.",
  "foco": [0.72, 0.13, 0.98, 0.45] }
```

- **imagen** es una pantalla de `herramientas/capturas_manual_pantallas.js`; de ahí
  salen su dirección y sus clics previos. Dos escenas seguidas con la misma
  imagen continúan en la misma pantalla.
- **texto** es la narración y el subtítulo: oraciones cortas, cada una con punto.
- **foco**, opcional, es la zona por donde pasea el cursor, en fracciones de la
  captura (`--cuadricula avisos-form` ayuda a leerlas).
- **acciones**, opcional, son pasos concretos en vez del paseo:
  `["clic", "selector"]`, `["escribir", "selector", "texto"]`, `["mover", …]`,
  `["archivo", …]`, `["esperar", 1.5]`, `["ir", "/admin/…"]`.

Si una palabra suena mal, se corrige en el diccionario `DICCION` del generador.
