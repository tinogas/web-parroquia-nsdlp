<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * PortadaModel — Orden y visibilidad de los bloques de la portada (tabla
 * portada_bloques).
 *
 * El catálogo de bloques y su orden de siempre están en bloques_de_portada()
 * (core/helpers.php). Un bloque sin renglón en la tabla se muestra, en su lugar
 * de siempre: por eso no hacen falta semillas. El sitio público no lee este
 * modelo, lee portada_del_sitio().
 */
class PortadaModel extends Model
{
    /** Separación entre un orden y el siguiente, como en menu_sitio. */
    private const PASO = 10;

    /**
     * Todos los bloques, en el orden en que salen, para la pantalla del panel.
     *
     * @return list<array{clave: string, nombre: string, modulo: ?string, visible: int}>
     */
    public function entradas(): array
    {
        $filas = [];
        foreach ($this->fetchAll('SELECT clave, visible, orden FROM portada_bloques') as $fila) {
            $filas[$fila['clave']] = $fila;
        }

        $entradas = [];
        foreach (ordenar_bloques_de_portada($filas) as $clave) {
            [$nombre, $modulo] = bloques_de_portada()[$clave];
            $entradas[] = [
                'clave'   => $clave,
                'nombre'  => $nombre,
                'modulo'  => $modulo,
                'visible' => (int) ($filas[$clave]['visible'] ?? 1),
            ];
        }
        return $entradas;
    }

    /**
     * @param string[]            $orden    claves en el orden nuevo
     * @param array<string, bool> $visibles clave => se muestra
     */
    public function guardar(array $orden, array $visibles): void
    {
        $bloques = bloques_de_portada();

        $this->beginTransaction();
        try {
            $posicion = 0;
            foreach (array_unique($orden) as $clave) {
                if (!isset($bloques[$clave])) {
                    continue;
                }
                $posicion += self::PASO;
                $this->execute(
                    'INSERT INTO portada_bloques (clave, visible, orden, updated_at)
                     VALUES (:clave, :visible, :orden, NOW())
                     ON DUPLICATE KEY UPDATE visible = VALUES(visible), orden = VALUES(orden), updated_at = NOW()',
                    [':clave' => $clave, ':visible' => !empty($visibles[$clave]) ? 1 : 0, ':orden' => $posicion]
                );
            }
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }
}
