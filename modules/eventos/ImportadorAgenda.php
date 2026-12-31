<?php
/**
 * Importador de la agenda anual desde un CSV.
 *
 * El CSV sale de la hoja de la agenda con:
 *   python herramientas/extraer_agenda.py "AGENDA 2027 FINAL.xlsx" --anio 2027
 *   python herramientas/extraer_agenda.py --anio 2027 --a-csv agenda-2027.csv
 *
 * Columnas (las marcadas con * son obligatorias; el orden no importa):
 *   fecha*       AAAA-MM-DD o DD/MM/AAAA
 *   fecha_fin    AAAA-MM-DD, para lo que dura varios días
 *   hora, hora_fin  HH:MM; sin hora es de todo el día
 *   titulo*
 *   lugar        si es un centro, el evento queda en ese centro; si no, en la sede
 *   pastoral     nombre tal como está en Pastorales, o vacío
 *   tipo         evento | mensual | periodo
 *   descripcion  el texto como venía en la hoja
 *   omitir       cualquier texto: llega desmarcada a la revisión
 *   revisar      nota para quien autoriza
 *   resaltar     cualquier texto: sale en negritas en la agenda impresa
 *   texto_impreso  lo que dirá el impreso, si no es lo que se arma solo
 *
 * analizar() no escribe nada. Cada fila sale con un estado:
 *   nuevo    se puede importar
 *   parecido ya hay algo de esa pastoral ese día y a esa hora: llega desmarcada
 *   revisar  marcada con «omitir»: llega desmarcada
 *   existe   mismo día, título y hora: se omite siempre
 *   error    no se puede importar; mientras haya uno no se confirma nada
 */
final class ImportadorAgenda
{
    public const TAMANO_MAXIMO = 512 * 1024;

    private const COLOR          = '#002A80';
    private const COLOR_PERIODO  = '#55a54a';

    /**
     * @param string $contenido  el CSV tal como llegó (UTF-8 o Windows-1252)
     * @param array  $pastorales filas con id y nombre
     * @param array  $centros    filas activas con id, tipo y nombre
     * @param array  $existentes filas de eventos: titulo, fecha_inicio, pastoral_id, publicado
     * @return array{filas: list<array>, conteo: array<string,int>, error_archivo: ?string}
     */
    public static function analizar(string $contenido, array $pastorales, array $centros, array $existentes): array
    {
        $vacio = ['filas' => [], 'conteo' => [], 'error_archivo' => null];

        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $h = fopen('php://temp', 'r+');
        fwrite($h, $contenido);
        rewind($h);

        // Excel guarda con «;» en algunos equipos: manda el separador de la cabecera.
        $primera = (string) fgets($h);
        $sep = substr_count($primera, ';') > substr_count($primera, ',') ? ';' : ',';
        rewind($h);

        $cabecera = fgetcsv($h, null, $sep);
        if ($cabecera === false || $cabecera === [null]) {
            return ['error_archivo' => 'El archivo está vacío.'] + $vacio;
        }
        $cabecera = array_map(static fn ($c) => strtolower(trim((string) $c)), $cabecera);
        foreach (['fecha', 'titulo'] as $obligatoria) {
            if (!in_array($obligatoria, $cabecera, true)) {
                return ['error_archivo' => "Falta la columna «{$obligatoria}»."] + $vacio;
            }
        }

        $idPastoral = [];
        foreach ($pastorales as $p) {
            $idPastoral[self::comparable($p['nombre'])] = (int) $p['id'];
        }

        $porDia = [];
        foreach ($existentes as $e) {
            $porDia[substr($e['fecha_inicio'], 0, 10)][] = [
                'titulo'    => $e['titulo'],
                'clave'     => self::comparable($e['titulo']),
                'hora'      => substr($e['fecha_inicio'], 11, 5),
                'pastoral'  => $e['pastoral_id'] !== null ? (int) $e['pastoral_id'] : null,
                'publicado' => (int) $e['publicado'],
            ];
        }

        $filas  = [];
        $vistos = [];
        $linea  = 1;
        while (($campos = fgetcsv($h, null, $sep)) !== false) {
            $linea++;
            $d = [];
            foreach ($cabecera as $i => $nombre) {
                $d[$nombre] = trim((string) ($campos[$i] ?? ''));
            }
            if (implode('', $d) === '') {
                continue;
            }

            $fila = self::analizarFila($d, $linea, $idPastoral, $centros);

            if ($fila['estado'] !== 'error') {
                $clave = self::comparable($fila['titulo']);
                // El lugar entra en la clave: la misma misa a la misma hora en dos centros son dos.
                $unica = $fila['fecha'] . '|' . $fila['hora'] . '|' . $clave . '|' . self::comparable($fila['lugar']);

                foreach ($porDia[$fila['fecha']] ?? [] as $ya) {
                    $horaYa   = $ya['hora'] === '00:00' ? '' : $ya['hora'];
                    $borrador = $ya['publicado'] ? '' : ' (borrador)';
                    if ($ya['clave'] === $clave && ($fila['hora'] === '' || $horaYa === '' || $horaYa === $fila['hora'])) {
                        $fila['estado']  = 'existe';
                        $fila['mensaje'] = "Ya está en el calendario{$borrador}: se omite.";
                        break;
                    }
                    if ($fila['pastoral_id'] !== null && $ya['pastoral'] === $fila['pastoral_id'] && $horaYa === $fila['hora']) {
                        $fila['estado']  = 'parecido';
                        $fila['mensaje'] = "Ya hay «{$ya['titulo']}»{$borrador} ese día a esa hora.";
                    }
                }

                if ($fila['estado'] !== 'existe' && isset($vistos[$unica])) {
                    $fila['estado']  = 'existe';
                    $fila['mensaje'] = "Repetido en el archivo (línea {$vistos[$unica]}): se omite.";
                }
                $vistos[$unica] ??= $linea;
            }
            $filas[] = $fila;
        }
        fclose($h);

        if ($filas === []) {
            return ['error_archivo' => 'El archivo no tiene actividades.'] + $vacio;
        }

        return [
            'filas'         => $filas,
            'conteo'        => array_count_values(array_column($filas, 'estado')),
            'error_archivo' => null,
        ];
    }

    private static function analizarFila(array $d, int $linea, array $idPastoral, array $centros): array
    {
        $errores = [];

        $fecha = self::normalizarFecha($d['fecha'] ?? '');
        if (!self::esFecha($fecha)) {
            $errores[] = 'Fecha inválida (use AAAA-MM-DD).';
        }
        $fechaFin = self::normalizarFecha($d['fecha_fin'] ?? '');
        if ($fechaFin !== '' && (!self::esFecha($fechaFin) || $fechaFin < $fecha)) {
            $errores[] = 'Fecha final inválida.';
        }
        $horas = [];
        foreach (['hora', 'hora_fin'] as $campo) {
            $valor = preg_replace('/^(\d{1,2}:\d{2}):00$/', '$1', $d[$campo] ?? '');
            if ($valor !== '' && !preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $valor)) {
                $errores[] = 'Hora inválida (use HH:MM).';
                $valor = '';
            }
            $horas[$campo] = $valor !== '' ? str_pad($valor, 5, '0', STR_PAD_LEFT) : '';
        }
        $titulo = $d['titulo'] ?? '';
        if ($titulo === '' || mb_strlen($titulo) > 180) {
            $errores[] = $titulo === '' ? 'Falta el título.' : 'Título demasiado largo.';
        }

        $nombrePastoral = $d['pastoral'] ?? '';
        $pastoralId     = null;
        if ($nombrePastoral !== '') {
            $pastoralId = $idPastoral[self::comparable($nombrePastoral)] ?? null;
            if ($pastoralId === null) {
                $errores[] = "No hay una pastoral llamada «{$nombrePastoral}».";
            }
        }

        $lugar = mb_substr($d['lugar'] ?? '', 0, 160);
        $omitir = ($d['omitir'] ?? '') !== '';
        $nota   = $d['revisar'] ?? '';

        return [
            'linea'       => $linea,
            'fecha'       => $fecha,
            'fecha_fin'   => $fechaFin,
            'hora'        => $horas['hora'],
            'hora_fin'    => $horas['hora_fin'],
            'titulo'      => $titulo,
            'lugar'       => $lugar,
            'pastoral'    => $nombrePastoral,
            'pastoral_id' => $pastoralId,
            'centro_id'   => self::centroDe($lugar, $centros),
            'color'       => ($d['tipo'] ?? '') === 'periodo' ? self::COLOR_PERIODO : self::COLOR,
            'descripcion' => $d['descripcion'] ?? '',
            'resaltar'    => ($d['resaltar'] ?? '') !== '' ? 1 : 0,
            'texto_impreso' => mb_substr($d['texto_impreso'] ?? '', 0, 400),
            'nota'        => $nota,
            'estado'      => $errores ? 'error' : ($omitir ? 'revisar' : 'nuevo'),
            'mensaje'     => implode(' ', $errores),
        ];
    }

    /**
     * El centro que nombra el lugar; las casas de oración son de San Pío y todo
     * lo demás —o sin lugar— queda en la sede, como la agenda de 2026.
     */
    private static function centroDe(string $lugar, array $centros): ?int
    {
        $clave = self::comparable($lugar);
        $sede  = null;
        foreach ($centros as $c) {
            if ($c['tipo'] === 'sede') {
                $sede ??= (int) $c['id'];
            } elseif ($clave !== '' && ($clave === self::comparable($c['nombre'])
                || (str_starts_with($clave, 'casa de oracion') && str_starts_with(self::comparable($c['nombre']), 'san pio')))) {
                return (int) $c['id'];
            }
        }
        return $sede;
    }

    /** Sin acentos, en minúsculas y con un solo espacio. */
    public static function comparable(string $texto): string
    {
        $texto = strtr(mb_strtolower(trim($texto), 'UTF-8'),
            ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $texto) ?? '');
    }

    /** Excel reescribe 2027-01-31 como 31/01/2027 al guardar el CSV. */
    private static function normalizarFecha(string $f): string
    {
        return preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $f, $m)
            ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1])
            : $f;
    }

    private static function esFecha(string $f): bool
    {
        return (bool) preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $f, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
