#!/usr/bin/env python
# -*- coding: utf-8 -*-
"""
copia_pruebas.py — Copia del sitio para capturas y videos: otra base
(parroquia_nsdlp_pruebas), otros archivos y otro servidor, con los datos
personales cambiados EN LA BASE. Así se puede grabar haciendo clics y
escribiendo sin tocar lo real ni sacar datos de nadie.

    python herramientas/copia_pruebas.py CARPETA     # crea o rehace la copia

La cuenta para entrar en la copia es video@parroquiansdlp.org / Video-123456.
Los servidores se levantan aparte:  php -S 127.0.0.1:8091 CARPETA/router_copia.php
"""
import random
import re
import shutil
import subprocess
import sys
from pathlib import Path

from PIL import Image, ImageDraw

RAIZ = Path(__file__).resolve().parent.parent
XAMPP = Path('C:/xampp')
MYSQL = [str(XAMPP / 'mysql/bin/mysql.exe'), '-uroot', '--default-character-set=utf8mb4']
ORIGEN, COPIA = 'parroquia_nsdlp', 'parroquia_nsdlp_pruebas'
PUBLICOS = {'6622207214', '6621487589'}   # los teléfonos que el sitio ya publica


def sql(consulta: str, base: str = COPIA) -> str:
    return subprocess.run(MYSQL + ['-N', '-B', base], input=consulta, capture_output=True,
                          text=True, encoding='utf-8', check=True).stdout.strip()


def copiar_base(destino: Path):
    volcado = destino / 'copia.sql'
    subprocess.run([str(XAMPP / 'mysql/bin/mysqldump.exe'), '-uroot', '--single-transaction',
                    '--default-character-set=utf8mb4', f'--result-file={volcado}', ORIGEN], check=True)
    sql(f'DROP DATABASE IF EXISTS {COPIA}; CREATE DATABASE {COPIA} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci', 'mysql')
    with volcado.open('rb') as f:
        subprocess.run(MYSQL + [COPIA], stdin=f, check=True)
    volcado.unlink()


def anonimizar():
    r = random.Random(7)
    consultas = []
    columnas = sql(f"SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE FROM information_schema.COLUMNS "
                   f"WHERE TABLE_SCHEMA='{COPIA}'").splitlines()
    columnas = [c.split('\t') for c in columnas]
    for tabla, col, tipo in columnas:
        if tabla in ('configuracion', 'centros'):
            continue                                  # datos de la parroquia, ya públicos
        if 'telefono' in col:
            consultas.append(f"UPDATE `{tabla}` SET `{col}`='662 000 0000' WHERE `{col}`<>'' "
                             f"AND RIGHT(REGEXP_REPLACE(`{col}`,'[^0-9]',''),10) NOT IN ('6622207214','6621487589')")
        elif col in ('email', 'contacto_email'):
            consultas.append(f"UPDATE `{tabla}` SET `{col}`=CONCAT('persona', CRC32(`{col}`) % 1000, '@ejemplo.com') "
                             f"WHERE `{col}`<>'' AND `{col}` NOT LIKE '%@parroquiansdlp.org'")
        elif col in ('ip', 'consentimiento_ip'):
            consultas.append(f"UPDATE IGNORE `{tabla}` SET `{col}`='127.0.0.1' WHERE `{col}` IS NOT NULL")
        elif col == 'fecha_nacimiento':
            consultas.append(f"UPDATE `{tabla}` SET `{col}`=DATE('1970-01-01') + INTERVAL (id*97) % 9000 DAY WHERE `{col}` IS NOT NULL")

    nombres = ['María Elena Ruiz Bernal', 'Guadalupe Soto Ramírez', 'Javier Navarro Peña',
               'Ana Rivas Domínguez', 'Rosa María Gil Ochoa', 'Carlos Medina Vázquez']
    for tabla, cols in (('mesc_visitas', ['nombre_enfermo', 'solicitante_nombre']),
                        ('mensajes_contacto', ['nombre']),
                        ('inscripciones_curso', ['nombre', 'tutor_nombre']),
                        ('cefycap_alumnos', ['nombre'])):
        if not any(t == tabla for t, _, _ in columnas):
            continue                                  # base sin esa migración
        for i, col in enumerate(cols):
            consultas.append(f"UPDATE {tabla} SET {col}=ELT(1 + (id+{i*3}) % 6, "
                             + ','.join(f"'{n}'" for n in nombres) + f") WHERE {col}<>''")
    consultas += [
        "UPDATE mesc_visitas SET direccion=CONCAT('Calle Ejemplo ', 100+id, ', Col. Centro'), latitud=NULL, longitud=NULL, notas=NULL",
        "UPDATE mensajes_contacto SET asunto='Información de horarios', mensaje='Buenas tardes, quisiera saber el horario de la oficina parroquial. Gracias.', nota_interna=NULL",
        "UPDATE inscripciones_curso SET notas=NULL",
        "UPDATE mesc_cambios SET notas='Lo acordaron entre ellos.' WHERE notas<>''",
        "UPDATE auditoria SET descripcion=NULL WHERE descripcion REGEXP '@|[0-9]{7}'",
        "UPDATE pastorales SET whatsapp_grupo='https://chat.whatsapp.com/ejemplo' WHERE whatsapp_grupo<>''",
        "DELETE FROM persona_enlaces",
        "UPDATE configuracion SET valor='0' WHERE clave='construccion_activa'",
    ]
    sql(';\n'.join(consultas) + ';')

    # Teléfonos y correos escritos dentro de textos libres.
    telefono = re.compile(r'\b[2-9]\d{2}[\s.-]?\d{3}[\s.-]?\d{4}\b')
    for tabla, col, tipo in columnas:
        if tipo not in ('text', 'mediumtext', 'longtext') or tabla in ('configuracion', 'auditoria'):
            continue
        if not any(t == tabla and c == 'id' for t, c, _ in columnas):
            continue
        filas = sql(f"SELECT id, HEX(`{col}`) FROM `{tabla}` WHERE `{col}` REGEXP '[0-9]{{3}}[ .-]?[0-9]{{4}}'")
        for fila in filas.splitlines():
            i, hexa = fila.split('\t')
            texto = bytes.fromhex(hexa).decode('utf-8')
            nuevo = telefono.sub(lambda m: m[0] if re.sub(r'\D', '', m[0]) in PUBLICOS else '662 000 0000', texto)
            if nuevo != texto:
                sql(f"UPDATE `{tabla}` SET `{col}`=UNHEX('{nuevo.encode().hex()}') WHERE id={int(i)}")

    # Inscripciones de ejemplo, si no hay ninguna que enseñar.
    if sql('SELECT COUNT(*) FROM inscripciones_curso') == '0':
        curso = sql('SELECT MIN(id) FROM cursos')
        for i, nombre in enumerate(nombres[:3], 1):
            sql("INSERT INTO inscripciones_curso (id,folio,curso_id,nombre,fecha_nacimiento,es_menor,telefono,email,centro,estado,consentimiento,aviso_version) "
                f"VALUES ({i},'CUR-2026-{i:05}',{curso},'{nombre}','198{i}-03-0{i}',0,'662 000 0000','persona{i}@ejemplo.com','Villa Bonita',"
                f"'{['pendiente', 'confirmada', 'pendiente'][i - 1]}',1,'1.0')")

    turnos_de_ejemplo()
    cefycap_de_ejemplo()

    # Cuentas para grabar.
    clave = subprocess.run([str(XAMPP / 'php/php.exe'), '-r', 'echo password_hash("Video-123456", PASSWORD_DEFAULT);'],
                           capture_output=True, text=True, check=True).stdout
    sql("INSERT INTO usuarios (nombre,email,password_hash,rol) VALUES "
        f"('Administración parroquial','video@parroquiansdlp.org','{clave}','admin');"
        f"UPDATE usuarios SET password_hash='{clave}' WHERE email LIKE 'zulema%';")

    # Historia de visitas de ejemplo, para que el panel tenga qué enseñar.
    sql('TRUNCATE visitas_dia; TRUNCATE visitas_huellas;' + ''.join(
        f"INSERT INTO visitas_dia (fecha,personas,vistas) VALUES (CURDATE() - INTERVAL {n} DAY, {p}, {p * 3 + r.randint(0, 20)});"
        for n in range(120) for p in [r.randint(14, 48) + (35 if n % 7 == 2 else 0)]))


def turnos_de_ejemplo():
    """
    Un rol de Proclamadores para la copia: los tres meses que terminan en este,
    con los días y horas de las misas de MESC, y cuatro domingos por venir (lo
    que ya pasó no se puede cambiar). Con un par de cambios y una solicitud.
    """
    pastoral = sql('SELECT pastoral_id FROM proclamadores LIMIT 1')
    if not pastoral:
        return
    gente = sql('SELECT id FROM proclamadores WHERE activo=1 AND persona_id IS NOT NULL ORDER BY nombre').split()
    primero = sql("SELECT MIN(id) FROM proclamadores WHERE nombre LIKE 'Andrés%'")
    if primero != 'NULL':
        gente.remove(primero)
        gente.insert(0, primero)
    color = sql('SELECT MIN(id) FROM colores_liturgicos')
    sql('DELETE FROM proclamadores_cambios; DELETE FROM proclamadores_turnos')

    pasados = [f.split('\t') for f in sql(
        "SELECT fecha, hora, MIN(COALESCE(color_liturgico_id, " + color + ")) FROM mesc_turnos "
        "WHERE fecha >= DATE_FORMAT(CURDATE() - INTERVAL 2 MONTH, '%Y-%m-01') AND fecha <= CURDATE() "
        "AND DAYOFWEEK(fecha) IN (1, 7) AND hora IS NOT NULL GROUP BY fecha, hora ORDER BY fecha, hora").splitlines()]
    domingo = sql('SELECT CURDATE() + INTERVAL (8 - DAYOFWEEK(CURDATE())) DAY')
    from datetime import date, timedelta
    porvenir = [[str(date.fromisoformat(domingo) + timedelta(weeks=s)), h, color]
                for s in range(4) for h in ('10:30:00', '12:00:00')]

    ids = {}
    for n, (fecha, hora, tono) in enumerate(pasados + porvenir, 1):
        sql(f"INSERT INTO proclamadores_turnos (id,pastoral_id,fecha,hora,descripcion,color_liturgico_id) "
            f"VALUES ({n},{pastoral},'{fecha}','{hora}','Misa {hora[:5]}',{tono})")
        rol = [gente[(n * 2 + k) % len(gente)] for k in range(2)]
        if n == len(pasados) + 3:
            rol = gente[:2]          # el del ejemplo del enlace personal, con turno por venir
        for p in rol:
            sql(f'INSERT INTO proclamadores_turno_proclamadores VALUES ({n},{p})')
        ids[n] = (fecha, rol)

    def cambio(numero, turno, estado, persona='NULL', notas=''):
        rol = ids[turno][1]
        entra = next(p for p in gente[turno * 2 + 7:] + gente if p not in rol)
        sql(f"INSERT INTO proclamadores_cambios (id,pastoral_id,tipo,notas,persona_id,estado) "
            f"VALUES ({numero},{pastoral},'sustitucion','{notas}',{persona},'{estado}');"
            f"INSERT INTO proclamadores_cambio_movimientos (cambio_id,turno_id,sale_id,entra_id) "
            f"VALUES ({numero},{turno},{rol[0]},{entra})")

    noviembre = [n for n, (fecha, _) in ids.items() if fecha[5:7] == '11']
    for numero, turno in enumerate(noviembre[1:6:4], 1):
        cambio(numero, turno, 'aprobado')
    pendiente = len(pasados) + 5
    persona = sql(f'SELECT persona_id FROM proclamadores WHERE id={ids[pendiente][1][0]}')
    cambio(9, pendiente, 'pendiente', persona, 'Ese día estaré fuera.')


def cefycap_de_ejemplo():
    """
    La escuela CEFyCAP de la copia lleva solo datos inventados: se vacía lo que
    traiga la base y se cargan los de ejemplos_cefycap.py, con ids desde 1 para
    que las capturas y los videos tengan direcciones fijas.
    """
    if sql("SHOW TABLES LIKE 'cefycap_grados'") == '':
        return                                        # base sin esa migración
    pastoral = sql("SELECT id FROM pastorales WHERE slug='cefycap'")
    sql('SET FOREIGN_KEY_CHECKS=0;' + ''.join(
        f'TRUNCATE cefycap_{t};' for t in ('calificaciones', 'inscripciones', 'periodo_materias',
                                           'periodos', 'materias', 'grados', 'alumnos', 'maestros')))
    sql(f'DELETE FROM pastoral_tablero WHERE pastoral_id={pastoral};'
        f'DELETE FROM pastoral_documentos WHERE pastoral_id={pastoral}')
    subprocess.run([sys.executable, str(RAIZ / 'herramientas/ejemplos_cefycap.py'), f'--base={COPIA}'],
                   check=True, capture_output=True)
    sql("UPDATE cefycap_grados SET nombre=REPLACE(nombre,' (ejemplo)','');"
        "UPDATE cefycap_periodos SET nombre=REPLACE(nombre,' (ejemplo)','');"
        "UPDATE cefycap_maestros SET telefono='662 000 0000';"
        "UPDATE cefycap_alumnos SET telefono='662 000 0000';"
        # La primera materia del curso vigente ya va calificada.
        "UPDATE cefycap_calificaciones c JOIN cefycap_inscripciones i ON i.id=c.inscripcion_id "
        "SET c.calificacion=ELT(1 + i.id % 3, 'E', 'MB', 'B') WHERE i.periodo_id=2 AND c.materia_id=1;"
        "UPDATE cefycap_inscripciones SET observaciones='Participa con gusto en clase.' WHERE id=1;"
        "INSERT INTO pastoral_tablero (pastoral_id,titulo,fecha_inicio,publicado) "
        f"VALUES ({pastoral},'Inicio de cursos','2027-01-11',1)")
    # Dos maestros del equipo pastoral: son los que tienen enlace personal.
    for fila in sql('SELECT id, nombre FROM cefycap_maestros ORDER BY nombre LIMIT 2').splitlines():
        maestro, nombre = fila.split('\t')
        persona = sql("INSERT INTO personas (nombre,telefono) "
                      f"VALUES ('{nombre}','662 000 0000'); SELECT LAST_INSERT_ID()")
        sql(f'UPDATE cefycap_maestros SET persona_id={persona} WHERE id={maestro};'
            f'INSERT INTO persona_pastorales (persona_id,pastoral_id) VALUES ({persona},{pastoral})')


def copiar_sitio(destino: Path):
    app = destino / 'app'
    shutil.rmtree(app, ignore_errors=True)
    shutil.copytree(RAIZ, app, ignore=shutil.ignore_patterns(
        '.git', 'node_modules', 'backups', 'herramientas', 'docs', '.env'))
    (app / 'backups').mkdir(exist_ok=True)

    # Las fotos de la galería pueden retratar a menores: en la copia son dibujos.
    colores = ['#1e4d8b', '#c9a227', '#2f8a68', '#b23a48', '#6d4a9e', '#d97b29']
    for i, f in enumerate(sorted((app / 'uploads/galeria').rglob('*.*'))):
        if f.suffix.lower() not in ('.jpg', '.jpeg', '.png', '.webp'):
            continue
        n = sum(map(ord, f.stem.removesuffix('_min')))
        img = Image.new('RGB', (1200, 800), colores[n % len(colores)])
        d = ImageDraw.Draw(img)
        d.ellipse((850, 90, 1010, 250), fill='#f7f1e1')
        d.polygon([(0, 800), (380, 380), (760, 800)], fill='#16233a')
        d.polygon([(420, 800), (840, 460), (1200, 800)], fill='#24365a')
        d.rectangle((352, 250, 408, 420), fill='#f1ece0')
        d.rectangle((320, 290, 440, 322), fill='#f1ece0')
        img.save(f)

    (destino / 'router_copia.php').write_text(
        "<?php\ndefine('DB_NAME', 'parroquia_nsdlp_pruebas');\n"
        "set_error_handler(static fn ($n, $m) => str_contains($m, 'DB_NAME already defined'), E_WARNING);\n"
        f"return require '{(app / 'router.php').as_posix()}';\n", encoding='utf-8')


if __name__ == '__main__':
    destino = Path(sys.argv[1]).resolve()
    destino.mkdir(parents=True, exist_ok=True)
    copiar_base(destino)
    anonimizar()
    copiar_sitio(destino)
    print('Copia lista en', destino)
