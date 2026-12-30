<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * MenuModel — El menú del sitio (tabla menu_sitio).
 *
 * Es un árbol entre Inicio y Contacto. Hay tres clases de renglón:
 *   - sección fija (clave = el módulo público),
 *   - página libre (pagina_id),
 *   - menú o submenú (sin clave ni página): solo un nombre del que cuelgan otros.
 * padre_id dice de qué menú cuelga cada uno; NULL = va directo en la barra.
 * Hay a lo más menú › submenú › página.
 *
 * El sitio público NO lee este modelo: lee menu_del_sitio() en
 * core/helpers.php, porque el menú se dibuja en todas las páginas y no puede
 * depender de que este módulo esté cargado.
 *
 * En las páginas, «se muestra» vive en dos lugares que se mantienen iguales:
 * menu_sitio.visible (lo que lee el menú) y paginas.en_menu (la palomita del
 * formulario de la página). Las dos pantallas escriben las dos.
 */
class MenuModel extends Model
{
    /** Separación entre un orden y el siguiente: deja hueco para insertar a mano. */
    private const PASO = 10;

    /**
     * Todas las entradas, en orden de árbol (cada menú seguido de lo que cuelga
     * de él), para la pantalla del panel: las ocho secciones fijas, TODAS las
     * páginas —estén o no en el menú; las que aún no tienen renglón van al
     * final, apagadas— y los menús creados.
     *
     * Cada entrada: llave ('s:horarios' / 'p:3' / 'g:12'), tipo, nombre (el de
     * siempre), etiqueta (el personalizado o ''), visible, padre ('g:…' o ''),
     * nivel (0 a 2), ruta (nombres de los menús de los que cuelga) y para
     * páginas su slug y si está publicada.
     */
    public function entradas(): array
    {
        $porClave  = [];
        $porPagina = [];
        $grupos    = [];
        foreach ($this->fetchAll('SELECT * FROM menu_sitio ORDER BY orden, id') as $fila) {
            if ($fila['clave'] !== null) {
                $porClave[$fila['clave']] = $fila;
            } elseif ($fila['pagina_id'] !== null) {
                $porPagina[(int) $fila['pagina_id']] = $fila;
            } else {
                $grupos[(int) $fila['id']] = $fila;
            }
        }

        $entradas = [];
        $sinRenglon = 100000;   // detrás de todo lo que ya tiene orden
        $comun = static function (?array $fila) use ($grupos, &$sinRenglon): array {
            $padre = (int) ($fila['padre_id'] ?? 0);
            return [
                'etiqueta' => (string) ($fila['etiqueta'] ?? ''),
                'padre'    => isset($grupos[$padre]) ? 'g:' . $padre : '',
                'orden'    => $fila ? (int) $fila['orden'] : $sinRenglon++,
            ];
        };

        foreach ($grupos as $id => $fila) {
            $entradas[] = $comun($fila) + [
                'llave' => 'g:' . $id, 'tipo' => 'grupo', 'nombre' => (string) $fila['etiqueta'],
                'visible' => (int) $fila['visible'], 'publicada' => 1, 'slug' => null, 'modulo' => null,
            ];
        }

        foreach (secciones_del_menu() as $clave => $nombre) {
            $fila = $porClave[$clave] ?? null;
            $entradas[] = $comun($fila) + [
                'llave' => 's:' . $clave, 'tipo' => 'seccion', 'nombre' => $nombre,
                'visible' => $fila ? (int) $fila['visible'] : 1,
                'publicada' => 1, 'slug' => null, 'modulo' => $clave,
            ];
        }

        foreach ($this->fetchAll('SELECT id, slug, titulo, publicada, en_menu FROM paginas ORDER BY orden, titulo') as $pagina) {
            $fila = $porPagina[(int) $pagina['id']] ?? null;
            $entradas[] = $comun($fila) + [
                'llave' => 'p:' . $pagina['id'], 'tipo' => 'pagina', 'nombre' => $pagina['titulo'],
                'visible' => $fila ? (int) $fila['visible'] : (int) $pagina['en_menu'],
                'publicada' => (int) $pagina['publicada'], 'slug' => $pagina['slug'], 'modulo' => null,
            ];
        }

        usort($entradas, static fn (array $a, array $b): int => $a['orden'] <=> $b['orden']);

        $hijos = [];
        foreach ($entradas as $entrada) {
            $hijos[$entrada['padre']][] = $entrada;
        }

        $arbol = [];
        $recorrer = static function (string $padre, array $ruta) use (&$recorrer, &$arbol, $hijos): void {
            foreach ($hijos[$padre] ?? [] as $entrada) {
                $arbol[] = $entrada + ['nivel' => count($ruta), 'ruta' => $ruta];
                if ($entrada['tipo'] === 'grupo') {
                    $recorrer($entrada['llave'], array_merge($ruta, [$entrada['nombre']]));
                }
            }
        };
        $recorrer('', []);

        return $arbol;
    }

    /**
     * Los menús y submenús de los que se puede colgar algo:
     * id => ['nombre' => 'Comidas › Desayunos', 'nivel' => 1].
     */
    public function destinos(): array
    {
        $destinos = [];
        foreach ($this->entradas() as $entrada) {
            if ($entrada['tipo'] === 'grupo') {
                $destinos[(int) substr($entrada['llave'], 2)] = [
                    'nombre' => implode(' › ', array_merge($entrada['ruta'], [$entrada['nombre']])),
                    'nivel'  => $entrada['nivel'],
                ];
            }
        }
        return $destinos;
    }

    /**
     * Guarda el menú completo tal como quedó en la pantalla.
     *
     * @param string[]              $orden     llaves ('s:…' / 'p:…' / 'g:…') en el orden nuevo
     * @param array<string, bool>   $visibles  llave => se muestra
     * @param array<string, string> $etiquetas llave => nombre personalizado ('' = el de siempre)
     * @param array<string, string> $padres    llave => 'g:…' del que cuelga ('' = la barra)
     * @return bool true si hubo que subir algún submenú para no pasar de tres niveles
     */
    public function guardar(array $orden, array $visibles, array $etiquetas, array $padres): bool
    {
        $secciones = secciones_del_menu();
        $paginas   = array_map('intval', array_column(
            $this->fetchAll('SELECT id FROM paginas'), 'id'
        ));
        $grupos    = array_map('intval', array_column(
            $this->fetchAll('SELECT id FROM menu_sitio WHERE clave IS NULL AND pagina_id IS NULL'), 'id'
        ));

        $pedido = static function (string $llave) use ($padres, $grupos): ?int {
            [$tipo, $valor] = array_pad(explode(':', (string) ($padres[$llave] ?? ''), 2), 2, '');
            // Apuntarse a sí mismo es lo mismo que no colgar de nada.
            return $tipo === 'g' && $llave !== 'g:' . (int) $valor && in_array((int) $valor, $grupos, true)
                ? (int) $valor : null;
        };

        // Un submenú solo puede colgar de un menú de la barra: si cuelga de otro
        // submenú, sube un nivel; si ni así se puede, queda en la barra.
        $ajustado = false;
        $padreDeGrupo = static function (int $id) use ($pedido, &$ajustado): ?int {
            $padre = $pedido('g:' . $id);
            if ($padre === null) {
                return null;
            }
            $abuelo = $pedido('g:' . $padre);
            if ($abuelo === null) {
                return $padre;
            }
            $ajustado = true;
            return $abuelo !== $id && $pedido('g:' . $abuelo) === null ? $abuelo : null;
        };

        $this->beginTransaction();
        try {
            $posicion = 0;
            foreach ($orden as $llave) {
                [$tipo, $valor] = array_pad(explode(':', (string) $llave, 2), 2, '');
                $visible  = !empty($visibles[$llave]) ? 1 : 0;
                $etiqueta = trim(mb_substr((string) ($etiquetas[$llave] ?? ''), 0, 60));

                if ($tipo === 'g' && in_array((int) $valor, $grupos, true)) {
                    $posicion += self::PASO;
                    // Un menú sin nombre no sirve: vacío, se queda con el que tenía.
                    $this->execute(
                        'UPDATE menu_sitio SET etiqueta = COALESCE(:etiqueta, etiqueta), padre_id = :padre,
                                               visible = :visible, orden = :orden, updated_at = NOW()
                          WHERE id = :id',
                        [':etiqueta' => $etiqueta === '' ? null : $etiqueta, ':padre' => $padreDeGrupo((int) $valor),
                         ':visible' => $visible, ':orden' => $posicion, ':id' => (int) $valor]
                    );
                    continue;
                }

                if ($tipo === 's' && isset($secciones[$valor])) {
                    $clave = $valor;
                    $paginaId = null;
                    $nombre = $secciones[$valor];
                } elseif ($tipo === 'p' && in_array((int) $valor, $paginas, true)) {
                    $clave = null;
                    $paginaId = (int) $valor;
                    $nombre = null;
                } else {
                    continue;   // llave desconocida o página borrada mientras tanto
                }

                $posicion += self::PASO;
                // Escribir el nombre de siempre es lo mismo que no cambiarlo.
                if ($etiqueta === '' || $etiqueta === $nombre) {
                    $etiqueta = null;
                }

                $this->execute(
                    'INSERT INTO menu_sitio (clave, pagina_id, padre_id, etiqueta, visible, orden, updated_at)
                     VALUES (:clave, :pagina, :padre, :etiqueta, :visible, :orden, NOW())
                     ON DUPLICATE KEY UPDATE padre_id = VALUES(padre_id), etiqueta = VALUES(etiqueta),
                                             visible = VALUES(visible), orden = VALUES(orden), updated_at = NOW()',
                    [':clave' => $clave, ':pagina' => $paginaId, ':padre' => $pedido((string) $llave),
                     ':etiqueta' => $etiqueta, ':visible' => $visible, ':orden' => $posicion]
                );

                if ($paginaId !== null) {
                    $this->execute('UPDATE paginas SET en_menu = :v WHERE id = :id',
                                   [':v' => $visible, ':id' => $paginaId]);
                }
            }
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }

        return $ajustado;
    }

    /**
     * Crea un menú (en la barra) o un submenú (dentro de un menú de la barra).
     * Devuelve false si falta el nombre.
     */
    public function agregarGrupo(string $nombre, int $padreId): bool
    {
        $nombre = trim(mb_substr(trim($nombre), 0, 60));
        if ($nombre === '') {
            return false;
        }

        $destinos = $this->destinos();
        $padre = isset($destinos[$padreId]) && $destinos[$padreId]['nivel'] === 0 ? $padreId : null;

        $this->execute(
            'INSERT INTO menu_sitio (padre_id, etiqueta, visible, orden, updated_at)
             VALUES (:padre, :etiqueta, 1, :orden, NOW())',
            [':padre' => $padre, ':etiqueta' => $nombre, ':orden' => $this->siguienteOrden()]
        );
        return true;
    }

    /** Quita un menú o submenú. Lo que colgaba de él sube un nivel; no se borra. */
    public function eliminarGrupo(int $id): void
    {
        $grupo = $this->fetchOne(
            'SELECT padre_id FROM menu_sitio WHERE id = :id AND clave IS NULL AND pagina_id IS NULL',
            [':id' => $id]
        );
        if (!$grupo) {
            return;
        }

        $this->beginTransaction();
        try {
            $this->execute('UPDATE menu_sitio SET padre_id = :nuevo WHERE padre_id = :id',
                           [':nuevo' => $grupo['padre_id'], ':id' => $id]);
            $this->execute('DELETE FROM menu_sitio WHERE id = :id', [':id' => $id]);
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    /** Dónde está cada página del menú: pagina_id => 'Comidas › Desayunos' ('' = la barra). */
    public function rutasDePaginas(): array
    {
        $rutas = [];
        foreach ($this->entradas() as $entrada) {
            if ($entrada['tipo'] === 'pagina') {
                $rutas[(int) substr($entrada['llave'], 2)] = implode(' › ', $entrada['ruta']);
            }
        }
        return $rutas;
    }

    public function padreDePagina(int $paginaId): int
    {
        return (int) $this->fetchColumn('SELECT padre_id FROM menu_sitio WHERE pagina_id = :id', [':id' => $paginaId]);
    }

    private function siguienteOrden(): int
    {
        return (int) $this->fetchColumn('SELECT COALESCE(MAX(orden), 0) FROM menu_sitio') + self::PASO;
    }

    /**
     * La palomita «Mostrar en el menú» del formulario de una página y de dónde
     * cuelga (0 = la barra). Si la página aún no tiene renglón y se marca, entra
     * al final; desde Contenido → Menú del sitio se acomoda después.
     */
    public function sincronizarPagina(int $paginaId, bool $enMenu, int $padreId): void
    {
        $padre = isset($this->destinos()[$padreId]) ? $padreId : null;
        $existe = $this->fetchColumn('SELECT id FROM menu_sitio WHERE pagina_id = :id', [':id' => $paginaId]);

        if ($existe) {
            $this->execute('UPDATE menu_sitio SET visible = :v, padre_id = :p, updated_at = NOW() WHERE pagina_id = :id',
                           [':v' => $enMenu ? 1 : 0, ':p' => $padre, ':id' => $paginaId]);
        } elseif ($enMenu) {
            $this->execute(
                'INSERT INTO menu_sitio (pagina_id, padre_id, visible, orden, updated_at)
                 VALUES (:id, :p, 1, :orden, NOW())',
                [':id' => $paginaId, ':p' => $padre, ':orden' => $this->siguienteOrden()]
            );
        }
    }
}
