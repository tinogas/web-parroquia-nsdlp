# -*- coding: utf-8 -*-
"""
agenda_revisada_a_csv.py — Saca el CSV de la hoja que se revisa a mano.

    py herramientas/agenda_revisada_a_csv.py        todos los meses revisados
    py herramientas/agenda_revisada_a_csv.py 2 3    solo febrero y marzo

Revisado es lo pintado de amarillo: de un mes con amarillo salen solo esos
renglones (y avisa de los que quedaron sin pintar); un mes sin amarillo no sale.

Lee la hoja «agenda-2027» de agenda-2027-extraida.xlsx y escribe el CSV que
importa el panel. Añade la columna «resaltar»: lo que en la agenda dibujada
(AGENDA 2027 FINAL.xlsx) va con la letra de títulos (Berlin Sans), o está
todo en mayúsculas. Si ya
había un CSV, la primera vez se guarda como «.anterior.csv». Los .xlsx no se tocan.
"""
import csv
import datetime as dt
import os
import re
import shutil
import sys
import unicodedata
import zipfile
import xml.etree.ElementTree as ET

import openpyxl

CARPETA = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'Agenda 2027')
REVISADO = os.path.join(CARPETA, 'agenda-2027-extraida.xlsx')
DIBUJADA = os.path.join(CARPETA, 'AGENDA 2027 FINAL.xlsx')
SALIDA = os.path.join(CARPETA, 'agenda-2027.csv')
HOJA = 'agenda-2027'
XDR = '{http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing}'
DML = '{http://schemas.openxmlformats.org/drawingml/2006/main}'
# Nombre en la hoja => nombre en la tabla `pastorales`. Lo «general» de la
# parroquia no es una pastoral: va sin ninguna.
PASTORALES = {
    'General de la parroquia': '',
    'Liturgia': 'Litúrgica',
    'MESC': 'Ministro Extraordinario de la Sagrada Comunión',
    'Catecismo': 'Catequesis',
    'Grupo JECSA': 'JECSA',
}


def comparable(texto):
    t = unicodedata.normalize('NFKD', str(texto).lower())
    t = ''.join(c for c in t if not unicodedata.combining(c))
    return re.sub(r'[^a-z0-9]+', '', t)


def negritas():
    """El texto destacado (Berlin Sans) de cada cuadro de la agenda dibujada, pegado."""
    cuadros = []
    with zipfile.ZipFile(DIBUJADA) as z:
        for nombre in z.namelist():
            if not re.match(r'xl/drawings/drawing\d+\.xml$', nombre):
                continue
            for cuerpo in ET.fromstring(z.read(nombre)).iter(XDR + 'txBody'):
                trozos = []
                for r in cuerpo.iter(DML + 'r'):
                    letra = r.find(DML + 'rPr/' + DML + 'latin')
                    if letra is not None and letra.get('typeface', '').startswith('Berlin'):
                        trozos.append(r.findtext(DML + 't') or '')
                if trozos:
                    cuadros.append(comparable(''.join(trozos)))
    return cuadros


def texto(valor, columna):
    if valor is None:
        return ''
    if isinstance(valor, (dt.datetime, dt.date)) and columna.startswith('fecha'):
        return valor.strftime('%d/%m/%Y')
    if isinstance(valor, (dt.datetime, dt.time)):
        return valor.strftime('%H:%M')
    return str(valor).strip()


def sin_titulo_repetido(descripcion, titulo):
    """Lo que la descripción añade al título, cuando empieza repitiéndolo."""
    clave = comparable(titulo)
    for i in range(1, len(descripcion) + 1):
        if comparable(descripcion[:i]) == clave:
            return descripcion[i:].lstrip(' ).,:-').strip()
    return descripcion.strip()


def agregar_lineas(cabeza, d):
    """Suma al impreso del primer renglón lo que dicen él y los que le siguen."""
    lineas = cabeza.setdefault('lineas', [])
    for renglon in (cabeza, d):
        linea = sin_titulo_repetido(renglon.get('descripcion', ''), cabeza['titulo'])
        if linea and comparable(linea) not in map(comparable, lineas):
            lineas.append(linea)
    cabeza['texto_impreso'] = '\n'.join([cabeza['titulo']] + lineas)


def amarillo(celdas):
    return any(c.fill.fill_type == 'solid' and str(c.fill.fgColor.rgb).endswith('FFFF00') for c in celdas)


def main():
    meses = {int(a) for a in sys.argv[1:] if a.isdigit()}
    hoja = openpyxl.load_workbook(REVISADO, data_only=True)[HOJA]
    filas = hoja.iter_rows()
    cabecera = [str(c.value).strip().lower() for c in next(filas) if c.value is not None]
    gruesas = negritas()

    salida = []
    sin_pintar = {}
    anterior = False  # si el renglón de arriba entró
    for celdas in filas:
        d = {c: texto(x.value, c) for c, x in zip(cabecera, celdas)}
        if not any(d.values()):
            continue
        if d.get('fecha'):
            mes = int(d['fecha'].split('/')[1]) if d['fecha'].count('/') == 2 else 0
            anterior = amarillo(celdas) and (not meses or mes in meses)
            if not anterior:
                sin_pintar.setdefault(mes, []).append(f'{d["fecha"]} {d.get("titulo", "")}')
        if not anterior:
            continue
        # Un renglón sin fecha es la segunda línea del de arriba: sale debajo
        # de él en el impreso.
        if not d.get('fecha') and d.get('titulo') and salida:
            salida[-1]['texto_impreso'] = salida[-1].get('texto_impreso') or salida[-1]['titulo']
            salida[-1]['texto_impreso'] += '\n' + d['titulo']
            print(f'Sin fecha: «{d["titulo"]}» queda como segunda línea de «{salida[-1]["titulo"]}» ({salida[-1]["fecha"]}).')
            continue
        # Un renglón con fecha y sin título es otro horario o centro de la
        # actividad de arriba: hereda su título (cada uno queda en el calendario
        # con su hora y lugar) y el impreso dice lo de todos en un solo cuadro.
        if d.get('fecha') and not d.get('titulo') and salida:
            cabeza = next((x for x in reversed(salida) if not x.get('heredado')), None)
            if cabeza and cabeza['fecha'] == d['fecha']:
                agregar_lineas(cabeza, d)
                d['titulo'] = cabeza['titulo']
                d['heredado'] = True
            else:
                print(f'OJO: renglón sin título y sin actividad arriba ({d["fecha"]}).')

        d['pastoral'] = PASTORALES.get(d.get('pastoral', ''), d.get('pastoral', ''))
        titulo = d.get('titulo', '')
        clave = comparable(titulo)
        d['resaltar'] = 'sí' if (
            (titulo.isupper() and len(clave) > 3)
            or (len(clave) >= 10 and any(clave in g for g in gruesas))
        ) else ''
        salida.append(d)

    if not salida:
        sys.exit('No hay renglones pintados de amarillo para exportar.')
    revisados = sorted({int(d['fecha'].split('/')[1]) for d in salida if d['fecha'].count('/') == 2})
    print('Meses en el CSV:', ', '.join(map(str, revisados)))
    for mes in revisados:
        for renglon in sin_pintar.get(mes, []):
            print('  Sin pintar, no va:', renglon)

    # La copia se hace una sola vez: al repetir, no pisa el CSV original.
    if os.path.exists(SALIDA) and not os.path.exists(SALIDA[:-4] + '.anterior.csv'):
        shutil.copy2(SALIDA, SALIDA[:-4] + '.anterior.csv')
    columnas = [c for c in cabecera if c not in ('resaltar', 'texto_impreso')] + ['resaltar', 'texto_impreso']
    with open(SALIDA, 'w', encoding='utf-8-sig', newline='') as f:
        w = csv.DictWriter(f, columnas, extrasaction='ignore')
        w.writeheader()
        w.writerows(salida)

    print(f'{len(salida)} actividades, {sum(1 for d in salida if d["resaltar"])} en negritas -> {SALIDA}')


main()
