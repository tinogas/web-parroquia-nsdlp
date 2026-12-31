"""Datos de ejemplo de la escuela CEFyCAP, SOLO para la base local.

    py -3 herramientas/ejemplos_cefycap.py            carga los ejemplos
    py -3 herramientas/ejemplos_cefycap.py --borrar   los quita

Se reconocen porque grados y ciclos llevan «(ejemplo)» en el nombre, y maestros
y alumnos un correo @ejemplo.com. Las migraciones no los llevan, así que al
servidor solo llega la estructura; si algún día se sube la base local completa,
hay que correr antes --borrar.
"""
import datetime as dt
import random
import subprocess
import sys

MARCA = '(ejemplo)'
BASE = next((a.split('=', 1)[1] for a in sys.argv if a.startswith('--base=')), 'parroquia_nsdlp')
MYSQL = ['C:/xampp/mysql/bin/mysql.exe', '-uroot', '--default-character-set=utf8mb4', '-N', '-B', BASE]

MAESTROS = ['Laura Ríos Campos', 'Manuel Ochoa Lara', 'Teresa Villa Moreno', 'Ricardo Peña Salas']
GRADOS = {
    'Primer grado':  ['Introducción a la Biblia', 'Doctrina I', 'Liturgia I', 'Oración y espiritualidad'],
    'Segundo grado': ['Antiguo Testamento', 'Doctrina II', 'Sacramentos', 'Moral cristiana'],
    'Tercer grado':  ['Nuevo Testamento', 'Eclesiología', 'Doctrina social', 'Pastoral parroquial'],
}
ALUMNOS = [
    'Alejandra Cota Ruiz', 'Bruno Márquez Soto', 'Claudia Ibarra Nieto', 'Daniel Fierro Luna',
    'Elena Paredes Gil', 'Fabián Quiroz Vega', 'Gabriela Montes Rey', 'Héctor Salcido Mora',
    'Irma Bustamante Cruz', 'Jorge Lizárraga Paz', 'Karina Duarte Solís', 'Luis Armenta Ríos',
    'Mónica Galindo Ponce', 'Néstor Valdez Rubio', 'Olivia Carrasco Meza', 'Pablo Encinas Toro',
    'Raquel Zamora Ortiz', 'Sergio Noriega Lugo',
]


def sql(consulta):
    r = subprocess.run(MYSQL, input=consulta.encode(), capture_output=True)
    if r.returncode:
        sys.exit(r.stderr.decode(errors='replace'))
    return r.stdout.decode().strip()


def borrar():
    ajenos = sql(f"""SELECT COUNT(*) FROM cefycap_inscripciones i
        JOIN cefycap_alumnos a ON a.id = i.alumno_id
        JOIN cefycap_periodos p ON p.id = i.periodo_id
        JOIN cefycap_grados g ON g.id = i.grado_id
        WHERE (p.nombre LIKE '%{MARCA}' OR g.nombre LIKE '%{MARCA}') AND IFNULL(a.email,'') NOT LIKE '%@ejemplo.com'""")
    if ajenos != '0':
        sys.exit('No se borró nada: hay alumnos que no son de ejemplo inscritos en un ciclo o grado de ejemplo.')
    sql(f"""START TRANSACTION;
        DELETE FROM cefycap_periodos WHERE nombre LIKE '%{MARCA}';
        DELETE FROM cefycap_alumnos WHERE email LIKE '%@ejemplo.com';
        DELETE m FROM cefycap_materias m JOIN cefycap_grados g ON g.id = m.grado_id WHERE g.nombre LIKE '%{MARCA}';
        DELETE FROM cefycap_grados WHERE nombre LIKE '%{MARCA}';
        DELETE FROM cefycap_maestros WHERE email LIKE '%@ejemplo.com';
        COMMIT;""")
    print('Ejemplos borrados de', BASE)


def cargar():
    pastoral = sql("SELECT id FROM pastorales WHERE slug='cefycap'")
    if not pastoral:
        sys.exit('Falta la pastoral CEFyCAP: aplica docs/migraciones/2026-12-30-cefycap.sql')
    if sql(f"SELECT COUNT(*) FROM cefycap_grados WHERE nombre LIKE '%{MARCA}'") != '0':
        sys.exit('Los ejemplos ya estaban cargados.')

    azar = random.Random(7)

    def nuevo(consulta):
        return int(sql(consulta + '; SELECT LAST_INSERT_ID();'))

    maestros = [nuevo("INSERT INTO cefycap_maestros (pastoral_id, nombre, email) "
                      f"VALUES ({pastoral}, '{n}', 'maestro{i}@ejemplo.com')")
                for i, n in enumerate(MAESTROS, 1)]
    alumnos = [nuevo("INSERT INTO cefycap_alumnos (pastoral_id, nombre, email) "
                     f"VALUES ({pastoral}, '{n}', 'alumno{i}@ejemplo.com')")
               for i, n in enumerate(ALUMNOS, 1)]
    grados = []
    for orden, (nombre, materias) in enumerate(GRADOS.items(), 1):
        grado = nuevo(f"INSERT INTO cefycap_grados (pastoral_id, nombre, orden) VALUES ({pastoral}, '{nombre} {MARCA}', {orden})")
        grados.append((grado, [nuevo(f"INSERT INTO cefycap_materias (grado_id, nombre, orden) VALUES ({grado}, '{m}', {i})")
                               for i, m in enumerate(materias, 1)]))

    # Un curso ya terminado, con boletas completas, y el vigente apenas inscrito.
    ciclos = [
        (f'Julio – diciembre 2026 {MARCA}', dt.date(2026, 7, 6), dt.date(2026, 12, 14), 0),
        (f'Enero – junio 2027 {MARCA}', dt.date(2027, 1, 11), dt.date(2027, 6, 7), 1),
    ]
    for nombre, inicio, fin, vigente in ciclos:
        ciclo = nuevo("INSERT INTO cefycap_periodos (pastoral_id, nombre, fecha_inicio, fecha_fin, activo) "
                      f"VALUES ({pastoral}, '{nombre}', '{inicio}', '{fin}', {vigente})")
        for g, (grado, materias) in enumerate(grados):
            for i, materia in enumerate(materias):
                sql("INSERT INTO cefycap_periodo_materias (periodo_id, materia_id, maestro_id) "
                    f"VALUES ({ciclo}, {materia}, {maestros[(g + i) % len(maestros)]})")
            for alumno in alumnos[g * 6:(g + 1) * 6]:
                insc = nuevo(f"INSERT INTO cefycap_inscripciones (periodo_id, alumno_id, grado_id) VALUES ({ciclo}, {alumno}, {grado})")
                for materia in materias:
                    nota = 'NULL' if vigente else "'%s'" % azar.choices(['E', 'MB', 'B', 'R', 'NA'], [30, 35, 22, 10, 3])[0]
                    sql(f"INSERT INTO cefycap_calificaciones VALUES ({insc}, {materia}, {nota})")
    print(f'Cargados en {BASE}: {len(maestros)} maestros, {len(alumnos)} alumnos, '
          f'{len(grados)} grados y {len(ciclos)} ciclos.')


if __name__ == '__main__':
    borrar() if '--borrar' in sys.argv else cargar()
