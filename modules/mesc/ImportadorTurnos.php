<?php
/**
 * Importador de turnos de MESC desde un CSV.
 *
 * Columnas (las marcadas con * son obligatorias; el orden no importa):
 *   fecha*        AAAA-MM-DD
 *   hora          HH:MM, o vacío si el turno no tiene hora
 *   descripcion*  p. ej. «Misa», «Santísimo», «Misa San Pío»
 *   etiqueta      texto libre que se agrega a la descripción, sin asignar a nadie
 *   ministros*    nombres separados por «;». Pueden estar vacíos
 *   revisar       columna de notas para quien prepara el archivo; se ignora
 *
 * analizar() no escribe nada: devuelve cada fila con su estado (nuevo, existe o
 * error) para revisarla antes de guardar. Un error en una fila no detiene a las
 * demás, pero el controlador no deja confirmar mientras haya errores.
 */
final class ImportadorTurnos
{
    /** Tamaño máximo del archivo: un año de turnos pesa unos pocos KB. */
    public const TAMANO_MAXIMO = 512 * 1024;

    /**
     * @param string $contenido  texto del CSV tal como llegó (UTF-8 o Windows-1252)
     * @param array  $ministros  filas de mesc_ministros activas de la pastoral: id, nombre
     * @param array  $existentes claves «AAAA-MM-DD HH:MM» (o «AAAA-MM-DD» sin hora) ya guardadas
     * @return array{filas: list<array>, errores: int, nuevos: int, existentes: int, error_archivo: ?string}
     */
    public static function analizar(string $contenido, array $ministros, array $existentes): array
    {
        $vacio = ['filas' => [], 'errores' => 0, 'nuevos' => 0, 'existentes' => 0, 'error_archivo' => null];

        $contenido = self::aUtf8($contenido);
        $h = fopen('php://temp', 'r+');
        fwrite($h, $contenido);
        rewind($h);

        $cabecera = fgetcsv($h);
        if ($cabecera === false || $cabecera === [null]) {
            return ['error_archivo' => 'El archivo está vacío.'] + $vacio;
        }
        $cabecera = array_map(static fn ($c) => strtolower(trim((string) $c)), $cabecera);
        foreach (['fecha', 'descripcion', 'ministros'] as $obligatoria) {
            if (!in_array($obligatoria, $cabecera, true)) {
                return ['error_archivo' => "Falta la columna «{$obligatoria}»."] + $vacio;
            }
        }

        $porNombre = [];
        foreach ($ministros as $m) {
            $porNombre[self::normalizarNombre((string) $m['nombre'])] = (int) $m['id'];
        }
        $existentes = array_fill_keys($existentes, true);
        $vistos     = [];
        $filas      = [];
        $linea      = 1;

        while (($campos = fgetcsv($h)) !== false) {
            $linea++;
            if ($campos === [null]) {
                continue; // línea en blanco
            }
            $dato = [];
            foreach ($cabecera as $i => $nombre) {
                $dato[$nombre] = trim((string) ($campos[$i] ?? ''));
            }
            if (implode('', $dato) === '') {
                continue;
            }

            $fila = self::analizarFila($dato, $linea, $porNombre);

            if ($fila['estado'] !== 'error') {
                $clave = $fila['fecha'] . ' ' . ($fila['hora'] !== null ? substr($fila['hora'], 0, 5) : '');
                $clave = rtrim($clave);
                if (isset($vistos[$clave])) {
                    $fila['estado']  = 'error';
                    $fila['mensaje'] = "Repetido en el archivo (ya aparece en la línea {$vistos[$clave]}).";
                } elseif (isset($existentes[$clave])) {
                    $fila['estado']  = 'existe';
                    $fila['mensaje'] = 'Ya está en el calendario: se omite.';
                } else {
                    $vistos[$clave] = $linea;
                }
            }
            $filas[] = $fila;
        }
        fclose($h);

        if ($filas === []) {
            return ['error_archivo' => 'El archivo no tiene turnos.'] + $vacio;
        }

        $contar = array_count_values(array_column($filas, 'estado'));
        return [
            'filas'         => $filas,
            'errores'       => $contar['error'] ?? 0,
            'nuevos'        => $contar['nuevo'] ?? 0,
            'existentes'    => $contar['existe'] ?? 0,
            'error_archivo' => null,
        ];
    }

    /** @return array{linea:int, fecha:string, hora:?string, descripcion:string, ministro_ids:list<int>, ministros:list<string>, estado:string, mensaje:string} */
    private static function analizarFila(array $dato, int $linea, array $porNombre): array
    {
        $fila = [
            'linea'        => $linea,
            'fecha'        => $dato['fecha'] ?? '',
            'hora'         => null,
            'descripcion'  => '',
            'ministro_ids' => [],
            'ministros'    => [],
            'estado'       => 'error',
            'mensaje'      => '',
        ];

        $errores = [];

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fila['fecha'])
            || !checkdate((int) substr($fila['fecha'], 5, 2), (int) substr($fila['fecha'], 8, 2), (int) substr($fila['fecha'], 0, 4))) {
            $errores[] = 'Fecha inválida (use AAAA-MM-DD).';
        }

        $hora = $dato['hora'] ?? '';
        if ($hora !== '') {
            if (preg_match('/^(\d{1,2}):(\d{2})$/', $hora, $m) && (int) $m[1] < 24 && (int) $m[2] < 60) {
                $fila['hora'] = sprintf('%02d:%02d:00', (int) $m[1], (int) $m[2]);
            } else {
                $errores[] = 'Hora inválida (use HH:MM).';
            }
        }

        $descripcion = $dato['descripcion'] ?? '';
        if ($descripcion === '') {
            $errores[] = 'Falta la descripción.';
        }
        $etiqueta = $dato['etiqueta'] ?? '';
        $fila['descripcion'] = $etiqueta !== '' ? $descripcion . ' · ' . $etiqueta : $descripcion;

        foreach (array_filter(array_map('trim', explode(';', $dato['ministros'] ?? ''))) as $nombre) {
            $clave = self::normalizarNombre($nombre);
            if (!isset($porNombre[$clave])) {
                $errores[] = "No hay ministro activo llamado «{$nombre}» en MESC.";
                continue;
            }
            $fila['ministro_ids'][] = $porNombre[$clave];
            $fila['ministros'][]    = $nombre;
        }

        if ($errores !== []) {
            $fila['mensaje'] = implode(' ', $errores);
            return $fila;
        }

        $fila['estado']  = 'nuevo';
        $fila['mensaje'] = $fila['ministros'] === []
            ? 'Sin ministros asignados.'
            : 'Se agregará.';
        return $fila;
    }

    /** Mayúsculas, sin acentos y sin espacios dobles: «Aimée» y «AIMEE» son el mismo nombre. */
    public static function normalizarNombre(string $nombre): string
    {
        $nombre = mb_strtoupper(trim($nombre), 'UTF-8');
        $nombre = strtr($nombre, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        return preg_replace('/\s+/', ' ', $nombre) ?? $nombre;
    }

    /** Excel en Windows suele guardar en Windows-1252; quita también la marca BOM. */
    private static function aUtf8(string $contenido): string
    {
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido) ?? $contenido;
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        return $contenido;
    }
}
