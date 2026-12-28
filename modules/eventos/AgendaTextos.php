<?php
/**
 * Lo del cuadernillo que no sale de los eventos: la columna de actividades
 * semanales y las cuatro páginas sin calendario. Se captura por año en la
 * tabla configuracion (`agenda_2028_…`); un año sin captura toma la del año
 * anterior más cercano y, si no hay ninguna, lo que viene con el sistema.
 */
final class AgendaTextos extends Model
{
    /** clave => [nombre, imagen incluida, texto incluido]. */
    public const PAGINAS = [
        'portada'       => ['Portada',                              'portada',  ''],
        'contraportada' => ['Contraportada',                        '',         'El amor de Cristo nos envía'],
        'mision'        => ['Misión (junto al resto de diciembre)', 'mision',   ''],
        'anunciar'      => ['Anunciar, Celebrar y Servir',          'anunciar', ''],
    ];

    /** Las líneas en mayúsculas son los encabezados. */
    public const SEMANAL = <<<'TXT'
SANTO ROSARIO
Lunes a viernes 6pm
sábado y domingo 5 pm Sede

MARTES
Visita a enfermos 10 am
Catequesis Centro
Jesús el Señor 5-8pm
Sto Rosario Llama de Amor 7:45-9:15 pm Sede

MIERCOLES
Santo Rosario 9am
Centro Jesús el Señor
Club AMA 10-12pm Sede
Grupo Jóvenes Raíces
8 pm Sede

JUEVES
Circulo Biblico 10 am Sede
Jueves Eucaristico en
C. Jesús el Sr. Misa 9 am
Rosario N. Sra. Fátima 7pm
Hora Santa 8pm
Catequesis Sede 6-8pm

VIERNES
Visita a enfermos 10 am
Catequesis 6-8pm
Grupo LMJ 7pm CJSR
Misa C. Jesús el Sr. 8 pm

SABADOS
Virgen Peregrina
en Misa 8 am Sede
Catequesis Centros
Sede y San Pío 9-11 am
Gpo Monaguillos 11-12 pm
Bautizos 11:30 am Sede
Grupo JECSA 4:30 pm

CASAS DE ORACION
COMUNIDAD SAN PIO
lunes San Lucas 5pm
Martes Santo Tomas 5pm
Viernes San José 5 pm
TXT;

    /**
     * El valor de la captura más reciente hasta ese año.
     *
     * @return array{anio: ?int, texto: string, imagen: string}
     */
    public function leer(int $anio, string $nombre): array
    {
        $filas = $this->fetchAll(
            'SELECT clave, valor FROM configuracion WHERE clave LIKE :patron',
            [':patron' => 'agenda\_%\_' . $nombre . '\_%']
        );
        $porAnio = [];
        foreach ($filas as $f) {
            if (preg_match('/^agenda_(\d{4})_' . $nombre . '_(texto|imagen)$/', $f['clave'], $m)
                && (int) $m[1] <= $anio && trim((string) $f['valor']) !== '') {
                $porAnio[(int) $m[1]][$m[2]] = (string) $f['valor'];
            }
        }
        if (!$porAnio) {
            return ['anio' => null, 'texto' => '', 'imagen' => ''];
        }
        $ultimo = max(array_keys($porAnio));
        return ['anio' => $ultimo] + $porAnio[$ultimo] + ['texto' => '', 'imagen' => ''];
    }

    public function semanal(int $anio): string
    {
        return $this->leer($anio, 'semanal')['texto'] ?: self::SEMANAL;
    }

    /** La columna en tandas, separadas por renglón en blanco: [[[línea, ¿encabezado?]]]. */
    public static function tandas(string $texto): array
    {
        $tandas = [];
        foreach (preg_split('/\R\s*\R/u', trim($texto)) ?: [] as $tanda) {
            $lineas = [];
            foreach (preg_split('/\R/u', trim($tanda)) as $linea) {
                $linea    = trim($linea);
                $lineas[] = [$linea, preg_match('/\p{Lu}/u', $linea) && !preg_match('/\p{Ll}/u', $linea)];
            }
            $tandas[] = $lineas;
        }
        return $tandas;
    }

    /**
     * Lo que se pinta en cada página sin calendario: la imagen o el texto.
     *
     * @return array<string, array{imagen: string, texto: string}> imagen como ruta relativa
     */
    public function paginas(int $anio): array
    {
        $paginas = [];
        foreach (self::PAGINAS as $clave => [, $imagen, $texto]) {
            $c = $this->leer($anio, $clave);
            if ($c['anio'] === null) {
                $c['imagen'] = $imagen !== '' ? 'assets/img/agenda/' . $imagen . '.png' : '';
                $c['texto']  = $texto;
            }
            $paginas[$clave] = ['imagen' => $c['imagen'], 'texto' => $c['texto']];
        }
        return $paginas;
    }

    /** Lo capturado para ese año exacto, sin heredar. */
    public function propio(int $anio, string $nombre, string $tipo): string
    {
        return (string) ($this->fetchColumn(
            'SELECT valor FROM configuracion WHERE clave = :clave',
            [':clave' => "agenda_{$anio}_{$nombre}_{$tipo}"]
        ) ?: '');
    }

    /** Vacío borra la captura de ese año, y vuelve a heredarse. */
    public function guardar(int $anio, string $nombre, string $tipo, string $valor): void
    {
        $clave = "agenda_{$anio}_{$nombre}_{$tipo}";
        if (trim($valor) === '') {
            $this->execute('DELETE FROM configuracion WHERE clave = :clave', [':clave' => $clave]);
            return;
        }
        $this->execute(
            "INSERT INTO configuracion (clave, valor, grupo) VALUES (:clave, :valor, 'agenda')
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)",
            [':clave' => $clave, ':valor' => $valor]
        );
    }
}
