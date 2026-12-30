<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * VisitaModel — Contador de visitas del sitio.
 *
 * «Personas» son visitantes distintos en un día. Al sumar semanas, meses o años
 * se suman los días: quien entra el lunes y el martes cuenta dos veces. Es el
 * precio de no seguir a nadie con cookies. Ver docs/PRIVACIDAD.md
 */
class VisitaModel extends Model
{
    /**
     * Primer día que cuenta. Antes de VISITAS_INICIO todo es de prueba y se ve;
     * a partir de ese día lo anterior deja de sumarse, sin borrar nada.
     */
    public static function desde(?string $hoy = null): string
    {
        return ($hoy ?? date('Y-m-d')) >= VISITAS_INICIO ? VISITAS_INICIO : '2000-01-01';
    }

    public function registrar(string $ip, string $navegador): void
    {
        $hoy = date('Y-m-d');

        // El primer visitante del día estrena sal y tira lo de días anteriores.
        $nuevoDia = $this->execute(
            'INSERT IGNORE INTO visitas_dia (fecha, sal) VALUES (:fecha, :sal)',
            [':fecha' => $hoy, ':sal' => bin2hex(random_bytes(16))]
        );
        if ($nuevoDia) {
            $this->execute('DELETE FROM visitas_huellas WHERE fecha < :fecha', [':fecha' => $hoy]);
            $this->execute('UPDATE visitas_dia SET sal = NULL WHERE fecha < :fecha', [':fecha' => $hoy]);
        }

        $sal = (string) $this->fetchColumn('SELECT sal FROM visitas_dia WHERE fecha = :fecha', [':fecha' => $hoy]);
        $persona = $this->execute(
            'INSERT IGNORE INTO visitas_huellas (fecha, huella) VALUES (:fecha, :huella)',
            [':fecha' => $hoy, ':huella' => hash('sha256', $sal . '|' . $ip . '|' . $navegador)]
        );
        $this->execute(
            'UPDATE visitas_dia SET personas = personas + :persona, vistas = vistas + 1 WHERE fecha = :fecha',
            [':persona' => $persona, ':fecha' => $hoy]
        );
    }

    /** El número que se enseña al pie del sitio. */
    public function total(): int
    {
        return (int) $this->fetchColumn(
            'SELECT COALESCE(SUM(personas), 0) FROM visitas_dia WHERE fecha >= :desde',
            [':desde' => self::desde()]
        );
    }

    /** Un renglón por día con visitas, del más viejo al más nuevo. */
    public function dias(): array
    {
        return $this->fetchAll(
            'SELECT fecha, personas, vistas FROM visitas_dia WHERE fecha >= :desde ORDER BY fecha',
            [':desde' => self::desde()]
        );
    }

    /**
     * Agrupa los días en periodos seguidos, con ceros donde no hubo nadie, desde
     * el primer día con datos hasta hoy.
     *
     * @param  array  $dias Los de dias()
     * @param  string $por  'dia', 'semana' (de lunes a domingo), 'mes' o 'anio'
     * @return array<int, array{clave: string, corto: string, largo: string, personas: int, vistas: int}>
     */
    public static function agrupar(array $dias, string $por, ?string $hoy = null): array
    {
        if (!$dias) {
            return [];
        }
        $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $porFecha = array_column($dias, null, 'fecha');
        $periodos = [];

        $fin = new DateTimeImmutable($hoy ?? date('Y-m-d'));
        for ($d = new DateTimeImmutable($dias[0]['fecha']); $d <= $fin; $d = $d->modify('+1 day')) {
            $mes = $meses[(int) $d->format('n') - 1];
            [$clave, $corto, $largo] = match ($por) {
                'semana' => (static function () use ($d, $meses) {
                    $lunes = $d->modify('monday this week');
                    $corto = $lunes->format('j') . ' ' . $meses[(int) $lunes->format('n') - 1];
                    return [$d->format('o-W'), $corto, 'Semana del ' . fecha_larga($lunes->format('Y-m-d'))];
                })(),
                'mes'    => [$d->format('Y-m'), $mes . ' ' . $d->format('y'), $mes . ' ' . $d->format('Y')],
                'anio'   => [$d->format('Y'), $d->format('Y'), $d->format('Y')],
                default  => [$d->format('Y-m-d'), $d->format('j') . ' ' . $mes, fecha_larga($d->format('Y-m-d'))],
            };
            $periodos[$clave] ??= ['clave' => $clave, 'corto' => $corto, 'largo' => $largo, 'personas' => 0, 'vistas' => 0];
            $fila = $porFecha[$d->format('Y-m-d')] ?? null;
            $periodos[$clave]['personas'] += (int) ($fila['personas'] ?? 0);
            $periodos[$clave]['vistas']   += (int) ($fila['vistas'] ?? 0);
        }

        return array_values($periodos);
    }
}
