<?php
require_once BASE_PATH . '/modules/eventos/ImportadorAgenda.php';

/**
 * Arma un mes de la agenda parroquial impresa a partir de los eventos.
 *
 * El texto de cada cuadro sale del título, el lugar y la hora: los eventos con
 * el mismo título el mismo día se juntan en un solo bloque («C. San Pío 5 pm y
 * Sede 6 pm»). `texto_impreso` lo sustituye cuando hace falta otra redacción.
 */
final class AgendaImpresa
{
    /** Nombre del lugar (comparable) => como se abrevia en el impreso. */
    private const LUGARES = [
        'parroquia nuestra senora de la paz' => 'Sede',
        'san pio de pietrelcina'             => 'C. San Pío',
        'jesus el senor'                     => 'C. Jesús el Señor',
    ];

    /**
     * @param array $eventos filas de EventoModel::paraAgendaImpresa()
     * @return list<array{celdas: array, barras: list<array>, carriles: int[]}>
     *         Una fila por semana, de domingo a sábado. La sexta semana no
     *         tiene fila propia: sus días comparten cuadro con los de la quinta.
     */
    public static function mes(array $eventos, int $anio, int $mes): array
    {
        $primero  = new DateTimeImmutable(sprintf('%04d-%02d-01', $anio, $mes));
        $dias     = (int) $primero->format('t');
        $desfase  = (int) $primero->format('w');
        $semanasN = min(5, (int) ceil(($desfase + $dias) / 7));

        $porDia = [];
        $largos = [];
        foreach ($eventos as $e) {
            $inicio = substr($e['fecha_inicio'], 0, 10);
            $fin    = !empty($e['fecha_fin']) ? substr($e['fecha_fin'], 0, 10) : $inicio;
            // Lo de varios días y el aviso de oficina cerrada van en barra.
            if ($fin > $inicio || str_contains(ImportadorAgenda::comparable($e['titulo']), 'oficina cerrada')) {
                $largos[] = [$inicio, $fin, $e];
                continue;
            }
            if (substr($inicio, 0, 7) === $primero->format('Y-m')) {
                $porDia[(int) substr($inicio, 8, 2)][] = $e;
            }
        }

        $semanas = [];
        for ($s = 0; $s < $semanasN; $s++) {
            $semanas[] = ['celdas' => array_fill(0, 7, null), 'barras' => [], 'carriles' => array_fill(0, 7, 0)];
        }
        for ($d = 1; $d <= $dias; $d++) {
            $pos    = $desfase + $d - 1;
            $col    = $pos % 7;
            $semana = intdiv($pos, 7);
            $celda  = ['dia' => $d, 'bloques' => self::bloques($porDia[$d] ?? []), 'extra' => null];
            if ($semana < $semanasN) {
                $semanas[$semana]['celdas'][$col] = $celda;
            } else {
                $semanas[$semanasN - 1]['celdas'][$col]['extra'] = $celda;
            }
        }

        self::ponerBarras($semanas, $largos, $primero, $desfase, $dias);
        return $semanas;
    }

    /** @param list<array{0: string, 1: string, 2: array}> $largos */
    private static function ponerBarras(array &$semanas, array $largos, DateTimeImmutable $primero, int $desfase, int $dias): void
    {
        // Primero lo que empieza antes y, a igual día, lo que más dura.
        usort($largos, static fn (array $a, array $b): int => [$a[0], $b[1]] <=> [$b[0], $a[1]]);
        $mesIni = $primero->format('Y-m-01');
        $mesFin = $primero->format('Y-m-t');

        $vistas = [];
        foreach ($largos as [$inicio, $fin, $e]) {
            $desde = max($inicio, $mesIni);
            $hasta = min($fin, $mesFin);
            $texto = self::textoDeBarra($e);
            // La misma barra capturada dos veces (un centro y otro) sale una.
            $clave = $desde . $hasta . ImportadorAgenda::comparable($texto);
            if ($desde > $hasta || isset($vistas[$clave])) {
                continue;
            }
            $vistas[$clave] = true;

            $a = $desfase + (int) substr($desde, 8, 2) - 1;
            $b = $desfase + (int) substr($hasta, 8, 2) - 1;
            foreach ($semanas as $s => &$semana) {
                $col1 = max($a, $s * 7) - $s * 7;
                $col2 = min($b, $s * 7 + 6) - $s * 7;
                if ($col1 > $col2) {
                    continue;
                }
                $carril = max(array_slice($semana['carriles'], $col1, $col2 - $col1 + 1));
                for ($c = $col1; $c <= $col2; $c++) {
                    $semana['carriles'][$c] = $carril + 1;
                }
                // La barra que cruza de página se parte, y su texto con ella.
                $tramos = ($col1 <= 3 && $col2 >= 4) ? [[$col1, 3], [4, $col2]] : [[$col1, $col2]];
                $partes = self::repartirTexto($texto, array_map(static fn (array $t): int => $t[1] - $t[0] + 1, $tramos));
                foreach ($tramos as $i => [$t1, $t2]) {
                    $semana['barras'][] = [
                        'desde'  => $t1,
                        'hasta'  => $t2,
                        'carril' => $carril,
                        'texto'  => $partes[$i],
                        'gris'   => str_contains(ImportadorAgenda::comparable($texto), 'oficina cerrada'),
                    ];
                }
            }
            unset($semana);
        }
    }

    private static function textoDeBarra(array $e): string
    {
        $manual = trim((string) ($e['texto_impreso'] ?? ''));
        return $manual !== '' ? $manual : $e['titulo'];
    }

    /** Reparte las palabras en proporción a las columnas que ocupa cada tramo. */
    private static function repartirTexto(string $texto, array $anchos): array
    {
        if (count($anchos) === 1) {
            return [$texto];
        }
        $palabras = preg_split('/\s+/u', trim($texto)) ?: [$texto];
        if (count($palabras) < 3) {
            return $anchos[0] >= $anchos[1] ? [$texto, ''] : ['', $texto];
        }
        $meta    = mb_strlen($texto) * $anchos[0] / array_sum($anchos);
        $primera = [];
        while ($palabras && mb_strlen(implode(' ', $primera)) + mb_strlen($palabras[0]) / 2 < $meta) {
            $primera[] = array_shift($palabras);
        }
        return [implode(' ', $primera), implode(' ', $palabras)];
    }

    /**
     * Los bloques de un día: lo que no tiene hora primero y luego por hora.
     *
     * @return list<array{ids: int[], titulo: string, detalle: string, resaltar: bool}>
     */
    public static function bloques(array $eventos): array
    {
        $grupos = [];
        foreach ($eventos as $e) {
            $grupos[ImportadorAgenda::comparable($e['titulo'])][] = $e;
        }

        $bloques = [];
        foreach ($grupos as $grupo) {
            $manual = '';
            $horas  = [];
            foreach ($grupo as $e) {
                $manual = $manual ?: trim((string) ($e['texto_impreso'] ?? ''));
                $horas[] = !empty($e['todo_el_dia']) ? '' : substr($e['fecha_inicio'], 11, 5);
            }
            $horas = array_filter($horas);
            $bloques[] = [
                'ids'      => array_map('intval', array_column($grupo, 'id')),
                'orden'    => $horas ? min($horas) : '',
                'titulo'   => $manual !== '' ? $manual : $grupo[0]['titulo'],
                'detalle'  => $manual !== '' ? '' : self::detalle($grupo),
                'resaltar' => (bool) array_filter(array_column($grupo, 'resaltar_impreso')),
            ];
        }
        usort($bloques, static fn (array $a, array $b): int => $a['orden'] <=> $b['orden']);
        return $bloques;
    }

    /** Lugar y hora de un grupo de eventos del mismo título. */
    private static function detalle(array $grupo): string
    {
        $titulo  = $grupo[0]['titulo'];
        $conHora = (bool) preg_match('/\d\s*(:\d\d)?\s*(am|pm)\b/iu', $titulo);

        $pares = [];
        foreach ($grupo as $e) {
            $lugar = self::lugarCorto((string) ($e['lugar'] ?? ''));
            if ($lugar !== '' && str_contains(ImportadorAgenda::comparable($titulo), ImportadorAgenda::comparable($lugar))) {
                $lugar = '';
            }
            $hora = '';
            if (!$conHora && empty($e['todo_el_dia'])) {
                $ini  = substr($e['fecha_inicio'], 11, 5);
                $fin  = !empty($e['fecha_fin']) ? substr($e['fecha_fin'], 11, 5) : '';
                $hora = $ini . ($fin !== '' && $fin !== '23:59' && $fin !== $ini ? '-' . $fin : '');
            }
            $pares[$lugar . '|' . $hora] = [$lugar, $hora];
        }
        uasort($pares, static fn (array $a, array $b): int => [$a[1], $a[0]] <=> [$b[1], $b[0]]);

        $lugares = array_values(array_unique(array_column($pares, 0)));
        $horas   = array_values(array_unique(array_column($pares, 1)));

        if (count($horas) === 1) {                 // Sede y C. San Pío 9 a 11 am
            return trim(self::unir(array_filter($lugares)) . ' ' . self::horas(array_filter($horas)));
        }
        if (count($lugares) === 1) {               // Sede 9 am, 12 y 6 pm
            return trim($lugares[0] . ' ' . self::horas(array_filter($horas)));
        }
        $partes = [];                              // C. San Pío 5 pm y Sede 6 pm
        foreach ($lugares as $lugar) {
            $suyas = [];
            foreach ($pares as [$l, $h]) {
                if ($l === $lugar && $h !== '') {
                    $suyas[] = $h;
                }
            }
            $partes[] = trim($lugar . ' ' . self::horas($suyas));
        }
        return self::unir(array_filter($partes));
    }

    private static function lugarCorto(string $lugar): string
    {
        return self::LUGARES[ImportadorAgenda::comparable($lugar)] ?? trim($lugar);
    }

    /** «a, b y c». */
    private static function unir(array $partes): string
    {
        $partes = array_values($partes);
        $ultima = array_pop($partes);
        return $partes ? implode(', ', $partes) . ' y ' . $ultima : (string) $ultima;
    }

    /** De ['09:00', '12:00', '18:00'] a «9 am, 12 y 6 pm»; 'HH:MM-HH:MM' es un rango. */
    private static function horas(array $horas): string
    {
        $horas = array_values($horas);
        $partes = [];
        foreach ($horas as $i => $h) {
            if (str_contains($h, '-')) {
                [$ini, $fin] = explode('-', $h);
                [$n1, $s1] = self::hora($ini);
                [$n2, $s2] = self::hora($fin);
                $partes[] = $n1 . ($s1 !== $s2 ? " {$s1}" : '') . " a {$n2} {$s2}";
                continue;
            }
            [$n, $s] = self::hora($h);
            // El «am»/«pm» se dice una vez por tanda: 12 y 7 pm.
            $siguiente = isset($horas[$i + 1]) && !str_contains($horas[$i + 1], '-') ? self::hora($horas[$i + 1])[1] : '';
            $partes[]  = $n . ($s === $siguiente ? '' : " {$s}");
        }
        return self::unir($partes);
    }

    /** @return array{0: string, 1: string} número y «am» o «pm» */
    private static function hora(string $hhmm): array
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));
        return [(($h + 11) % 12 + 1) . ($m ? sprintf(':%02d', $m) : ''), $h < 12 ? 'am' : 'pm'];
    }
}
