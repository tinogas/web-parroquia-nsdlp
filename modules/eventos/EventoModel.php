<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * EventoModel — Celebraciones y actividades con fecha concreta.
 *
 * A diferencia de horarios (que es recurrencia semanal), aquí cada fila es una
 * ocurrencia real: la boda del sábado, la posada del 16 de diciembre. Ver
 * docs/ARQUITECTURA.md
 */
class EventoModel extends Model
{
    /**
     * Listado del panel. $anio, $mes y $dia acotan por la fecha de inicio del
     * evento: con un año cargado entero, 467 eventos son 32 páginas y encontrar
     * uno concreto pasando páginas no es viable.
     *
     * `$pastorales` y `$centros` ya vienen cruzados con el alcance de quien
     * mira (Controller::pastoralesVisibles() y centrosVisibles()): son a la vez
     * el filtro que eligió en pantalla y el límite de lo que le corresponde. Un
     * null dentro de cualquiera de las dos listas incluye el contenido sin
     * pastoral o sin sede.
     */
    public function listar(
        int $pagina,
        string $filtro = 'todos',
        ?array $pastorales = null,
        ?array $centros = null,
        ?int $anio = null,
        ?int $mes = null,
        ?int $dia = null
    ): array {
        [$where, $params] = $this->condicionesLista($filtro, $pastorales, $centros, $anio, $mes, $dia);

        return $this->paginar(
            self::SELECT_LISTA . " {$where} ORDER BY e.fecha_inicio DESC, e.id DESC",
            $params,
            $pagina,
            15
        );
    }

    /**
     * Lo mismo que listar() pero sin paginar y en orden cronológico, que es
     * como se lee un listado en papel o en Excel. Lo usan la exportación y la
     * hoja de impresión (EventoController::exportar() e imprimir()).
     */
    public function listarTodos(
        string $filtro = 'todos',
        ?array $pastorales = null,
        ?array $centros = null,
        ?int $anio = null,
        ?int $mes = null,
        ?int $dia = null
    ): array {
        [$where, $params] = $this->condicionesLista($filtro, $pastorales, $centros, $anio, $mes, $dia);

        return $this->fetchAll(
            self::SELECT_LISTA . " {$where} ORDER BY e.fecha_inicio ASC, e.id ASC",
            $params
        );
    }

    /** estado => [etiqueta, color de Bootstrap] */
    public const ESTADOS = [
        'borrador'   => ['Borrador',   'warning'],
        'autorizado' => ['Autorizado', 'info'],
        'publicado'  => ['Publicado',  'success'],
    ];

    /** 'borrador', 'autorizado' (falta publicarlo) o 'publicado'. */
    public static function estado(array $evento): string
    {
        if (!empty($evento['publicado'])) {
            return 'publicado';
        }
        return !empty($evento['autorizado']) ? 'autorizado' : 'borrador';
    }

    private const SELECT_LISTA =
        'SELECT e.*, u.nombre AS autor, p.nombre AS pastoral_nombre, c.nombre AS centro_nombre
           FROM eventos e
           LEFT JOIN usuarios u ON u.id = e.usuario_id
           LEFT JOIN pastorales p ON p.id = e.pastoral_id
           LEFT JOIN centros c ON c.id = e.centro_id';

    /** WHERE de la lista de eventos —estado, fecha, pastoral y sede— como [sql, params]. */
    private function condicionesLista(
        string $filtro,
        ?array $pastorales,
        ?array $centros,
        ?int $anio,
        ?int $mes,
        ?int $dia
    ): array {
        $condiciones = [];
        $params      = [];

        if ($filtro === 'publicados') {
            $condiciones[] = 'e.publicado = 1';
        } elseif ($filtro === 'autorizados') {
            $condiciones[] = 'e.publicado = 0 AND e.autorizado = 1';
        } elseif ($filtro === 'borradores') {
            $condiciones[] = 'e.publicado = 0 AND e.autorizado = 0';
        }

        [$condicionFecha, $paramsFecha] = $this->condicionFecha($anio, $mes, $dia);
        if ($condicionFecha !== '') {
            $condiciones[] = $condicionFecha;
            $params += $paramsFecha;
        }

        foreach ([[$pastorales, 'e.pastoral_id'], [$centros, 'e.centro_id']] as [$ids, $columna]) {
            [$condicion, $paramsAlcance] = $this->condicionAlcance($ids, $columna);
            if ($condicion !== '') {
                $condiciones[] = $condicion;
                $params += $paramsAlcance;
            }
        }

        return [$condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '', $params];
    }

    /**
     * Condición por día, mes y año de `fecha_inicio`, como [sql, params]. Los
     * tres son opcionales y se combinan en cualquier orden: un año entero, un
     * mes de un año, un día concreto, o «los días 16 de cualquier mes».
     *
     * Cuando hay año se compara por rango y no con YEAR()/MONTH()/DAY(): una
     * función sobre la columna deja fuera el índice `idx_eve_fecha`. Sin año no
     * queda más remedio que usarlas.
     */
    private function condicionFecha(?int $anio, ?int $mes, ?int $dia = null): array
    {
        if ($anio === null) {
            $partes = [];
            $params = [];
            if ($mes !== null) {
                $partes[] = 'MONTH(e.fecha_inicio) = :mes';
                $params[':mes'] = $mes;
            }
            if ($dia !== null) {
                $partes[] = 'DAY(e.fecha_inicio) = :dia';
                $params[':dia'] = $dia;
            }
            return $partes ? [implode(' AND ', $partes), $params] : ['', []];
        }

        // Sin mes, el día suelto tampoco puede ir por rango: «los días 16 de 2026».
        if ($mes === null) {
            $extra = $dia !== null ? ' AND DAY(e.fecha_inicio) = :dia' : '';
            return [
                'e.fecha_inicio >= :desde AND e.fecha_inicio < :hasta' . $extra,
                [':desde' => sprintf('%04d-01-01 00:00:00', $anio),
                 ':hasta' => sprintf('%04d-01-01 00:00:00', $anio + 1)]
                    + ($dia !== null ? [':dia' => $dia] : []),
            ];
        }

        // Un día que no existe en ese mes no puede tener eventos. Sin esto, el
        // rango de un «29 de febrero de 2026» se normalizaría al 1 de marzo y
        // devolvería los eventos de otro día.
        if ($dia !== null && !checkdate($mes, $dia, $anio)) {
            return ['1 = 0', []];
        }

        $desde = $dia !== null
            ? sprintf('%04d-%02d-%02d', $anio, $mes, $dia)
            : sprintf('%04d-%02d-01', $anio, $mes);
        $hasta = date('Y-m-d', (int) strtotime($desde . ($dia !== null ? ' +1 day' : ' +1 month')));

        return [
            'e.fecha_inicio >= :desde AND e.fecha_inicio < :hasta',
            [':desde' => $desde . ' 00:00:00', ':hasta' => $hasta . ' 00:00:00'],
        ];
    }

    /**
     * Años que de verdad tienen eventos, de más reciente a más antiguo, para no
     * ofrecer un selector lleno de años vacíos. Acompaña a los filtros de
     * pastoral y sede que estén puestos, para que los años ofrecidos
     * correspondan a lo que se está viendo y no a todo el histórico.
     */
    public function aniosConEventos(?array $pastorales = null, ?array $centros = null): array
    {
        $condiciones = [];
        $params      = [];
        foreach ([[$pastorales, 'e.pastoral_id'], [$centros, 'e.centro_id']] as [$ids, $columna]) {
            [$condicion, $paramsAlcance] = $this->condicionAlcance($ids, $columna);
            if ($condicion !== '') {
                $condiciones[] = $condicion;
                $params += $paramsAlcance;
            }
        }
        $where = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';

        return array_map(
            'intval',
            array_column(
                $this->fetchAll(
                    "SELECT DISTINCT YEAR(e.fecha_inicio) AS anio FROM eventos e
                     {$where} ORDER BY anio DESC",
                    $params
                ),
                'anio'
            )
        );
    }

    public function porId(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM eventos WHERE id = :id', [':id' => $id]);
    }

    /**
     * El evento que ya ocupa ese horario en ese lugar, o null. Cuenta borradores
     * y publicados. El lugar es la sede más el texto de «Lugar»; si va vacío, el
     * nombre de la sede.
     *
     * Con hora, choca lo que se encima. Los de todo el día solo chocan con uno
     * del mismo título: un mismo día lleva varias celebraciones y avisos.
     *
     * @param array $datos titulo, fecha_inicio, fecha_fin, todo_el_dia, lugar, centro_id
     */
    public function choqueDeHorario(array $datos, int $exceptoId = 0): ?array
    {
        $lugar  = trim((string) $datos['lugar']);
        $params = [
            ':id'      => $exceptoId,
            ':centro'  => $datos['centro_id'],
            ':centro2' => $datos['centro_id'],
            ':lugar'   => $lugar,
        ];

        if ($datos['todo_el_dia']) {
            $cuando = 'e.todo_el_dia = 1 AND DATE(e.fecha_inicio) = :dia AND e.titulo = :titulo';
            $params += [':dia' => substr($datos['fecha_inicio'], 0, 10), ':titulo' => $datos['titulo']];
        } else {
            $cuando = 'e.todo_el_dia = 0 AND (e.fecha_inicio = :inicio
                       OR (e.fecha_inicio < :fin AND COALESCE(e.fecha_fin, e.fecha_inicio) > :inicio2))';
            $params += [
                ':inicio'  => $datos['fecha_inicio'],
                ':inicio2' => $datos['fecha_inicio'],
                ':fin'     => $datos['fecha_fin'] ?: $datos['fecha_inicio'],
            ];
            // Sin sede ni lugar no hay espacio que ocupar: solo la copia exacta.
            if ($lugar === '' && $datos['centro_id'] === null) {
                $cuando .= ' AND e.titulo = :titulo';
                $params[':titulo'] = $datos['titulo'];
            }
        }

        return $this->fetchOne(
            "SELECT e.id, e.titulo, e.fecha_inicio, e.todo_el_dia,
                    COALESCE(NULLIF(TRIM(e.lugar), ''), c.nombre, '') AS donde
               FROM eventos e LEFT JOIN centros c ON c.id = e.centro_id
              WHERE e.id <> :id AND e.centro_id <=> :centro
                AND COALESCE(NULLIF(TRIM(e.lugar), ''), c.nombre, '')
                    = COALESCE(NULLIF(:lugar, ''), (SELECT nombre FROM centros WHERE id = :centro2), '')
                AND {$cuando}
              ORDER BY e.fecha_inicio LIMIT 1",
            $params
        );
    }

    public function porSlugPublicado(string $slug): ?array
    {
        return $this->fetchOne('SELECT * FROM eventos WHERE slug = :slug AND publicado = 1', [':slug' => $slug]);
    }

    /** slug + fecha de todos los publicados. Para sitemap.xml. */
    public function paraSitemap(): array
    {
        return $this->fetchAll('SELECT slug, created_at AS modificado FROM eventos WHERE publicado = 1');
    }

    /**
     * La próxima fiesta patronal de la parroquia, para la franja de la
     * portada, con su novena y si ese día hay kermés. Solo eventos publicados:
     * la franja aparece cuando la fiesta se publica en la agenda y se va sola
     * al día siguiente.
     *
     * No hay un campo "es la fiesta patronal": se reconoce por el título, que
     * es como viene escrita en la agenda que se importa cada año ("FIESTA
     * PATRONAL NUESTRA SEÑORA DE LA PAZ Misa"). Se queda con la de la sede o
     * la que no tiene sede, no con la de un centro —San Pío celebra la suya
     * en septiembre—, y solo si falta menos de $dias.
     *
     * @return ?array{fiesta: array, novena: ?array, kermes: bool}
     */
    public function fiestaPatronalProxima(int $dias = 60): ?array
    {
        $deLaSede = '(e.centro_id IS NULL OR c.tipo = \'sede\')';

        $fiesta = $this->fetchOne(
            "SELECT e.* FROM eventos e LEFT JOIN centros c ON c.id = e.centro_id
              WHERE e.publicado = 1 AND {$deLaSede}
                AND e.titulo LIKE '%fiesta patronal%'
                AND DATE(e.fecha_inicio) >= CURDATE()
                AND DATE(e.fecha_inicio) <= DATE_ADD(CURDATE(), INTERVAL " . max(1, $dias) . " DAY)
              ORDER BY e.fecha_inicio
              LIMIT 1"
        );
        if (!$fiesta) {
            return null;
        }

        // La novena es la que termina antes de la fiesta y empezó, a lo más,
        // dos semanas antes: hay otras novenas en el año (Guadalupe, Navidad).
        $novena = $this->fetchOne(
            "SELECT e.* FROM eventos e LEFT JOIN centros c ON c.id = e.centro_id
              WHERE e.publicado = 1 AND {$deLaSede}
                AND e.titulo LIKE '%novena%'
                AND DATE(COALESCE(e.fecha_fin, e.fecha_inicio)) < DATE(:fiesta1)
                AND DATE(e.fecha_inicio) >= DATE_SUB(DATE(:fiesta2), INTERVAL 15 DAY)
              ORDER BY e.fecha_inicio DESC
              LIMIT 1",
            [':fiesta1' => $fiesta['fecha_inicio'], ':fiesta2' => $fiesta['fecha_inicio']]
        );

        $kermes = (bool) $this->fetchColumn(
            "SELECT COUNT(*) FROM eventos
              WHERE publicado = 1 AND titulo LIKE '%kerm%' AND DATE(fecha_inicio) = DATE(:fiesta)",
            [':fiesta' => $fiesta['fecha_inicio']]
        );

        return ['fiesta' => $fiesta, 'novena' => $novena, 'kermes' => $kermes];
    }

    /**
     * Próximos eventos a partir de ahora, para la portada y la página de
     * eventos. $pastoralId acota a "el calendario de esta pastoral" en su
     * ficha pública (issue #3).
     */
    public function proximos(int $limite = 6, ?int $pastoralId = null): array
    {
        $condicionPastoral = $pastoralId !== null ? ' AND pastoral_id = :pastoral' : '';
        return $this->fetchAll(
            'SELECT * FROM eventos
              WHERE publicado = 1
                AND ((fecha_fin IS NOT NULL AND fecha_fin >= NOW())
                  OR (fecha_fin IS NULL AND fecha_inicio >= NOW()))'
                . $condicionPastoral . '
              ORDER BY fecha_inicio ASC
              LIMIT ' . max(1, $limite),
            $pastoralId !== null ? [':pastoral' => $pastoralId] : []
        );
    }

    /**
     * Los eventos marcados con "Cuenta regresiva en la portada" que empiezan
     * de hoy a $dias, del más próximo al más lejano. Con el mismo criterio de
     * fecha que fiestaPatronalProxima(): la franja dura hasta que acaba el día
     * en que empieza el evento. Cuáles se muestran de verdad —el más próximo
     * siempre, los demás si faltan 30 días o menos— lo decide la portada,
     * porque compiten también con la fiesta patronal.
     */
    public function cuentasRegresivas(int $dias = 60): array
    {
        return $this->fetchAll(
            'SELECT * FROM eventos
              WHERE publicado = 1 AND cuenta_regresiva = 1
                AND DATE(fecha_inicio) >= CURDATE()
                AND DATE(fecha_inicio) <= DATE_ADD(CURDATE(), INTERVAL ' . max(1, $dias) . ' DAY)
              ORDER BY fecha_inicio'
        );
    }

    /**
     * Los destacados —o con cuenta regresiva, que también llevan estrella— que
     * todavía no terminan y empiezan dentro de $dias. La portada los suma a sus
     * próximos nueve: con cerca de 470 eventos al año, esos nueve cubren una
     * semana, y marcar un evento de dentro de un mes no serviría de nada si
     * solo apareciera cuando ya está encima.
     */
    public function destacadosProximos(int $dias = 60): array
    {
        return $this->fetchAll(
            'SELECT * FROM eventos
              WHERE publicado = 1 AND (destacado = 1 OR cuenta_regresiva = 1)
                AND ((fecha_fin IS NOT NULL AND fecha_fin >= NOW())
                  OR (fecha_fin IS NULL AND fecha_inicio >= NOW()))
                AND fecha_inicio <= DATE_ADD(NOW(), INTERVAL ' . max(1, $dias) . ' DAY)
              ORDER BY fecha_inicio'
        );
    }

    /**
     * Eventos publicados vigentes en algún día del rango [$desde, $hasta],
     * ambos inclusive y en formato 'Y-m-d' (issue de revisión de módulos:
     * antes solo traía los que INICIABAN dentro del mes, así que un evento de
     * varios días desaparecía del todo en cuanto el calendario cruzaba a un
     * mes siguiente mientras seguía en curso). Un evento entra si su rango
     * [fecha_inicio, fecha_fin] se traslapa con el pedido, aunque haya
     * empezado antes o termine después; `EventoPublicoController::diasDelEvento()`
     * recorta ese rango a los días que de verdad caen dentro.
     *
     * El rango es libre para que el calendario público pueda pedir un día, una
     * semana, un mes o un año con la misma consulta.
     * $pastoralId filtra al calendario propio de una pastoral (issue #3).
     */
    public function entreFechas(string $desde, string $hasta, ?int $pastoralId = null): array
    {
        $condicionPastoral = $pastoralId !== null ? ' AND pastoral_id = :pastoral' : '';
        return $this->fetchAll(
            'SELECT id, slug, titulo, fecha_inicio, fecha_fin, todo_el_dia, lugar, color
               FROM eventos
              WHERE publicado = 1 AND DATE(fecha_inicio) <= :hasta
                AND DATE(COALESCE(fecha_fin, fecha_inicio)) >= :desde'
                . $condicionPastoral . '
              ORDER BY fecha_inicio',
            [':desde' => $desde, ':hasta' => $hasta]
                + ($pastoralId !== null ? [':pastoral' => $pastoralId] : [])
        );
    }

    /**
     * Lo mismo que entreFechas(), pero para la agenda interna del panel: sin la
     * condición `publicado = 1`, porque ahí el equipo tiene que ver también lo
     * que todavía es borrador —de eso se trata que la agenda sea interna—, y
     * con el nombre de la pastoral para poder etiquetar cada casilla.
     *
     * No filtra por el alcance de quien mira: la agenda es de toda la parroquia
     * y todas las pastorales se ven entre sí. Lo que sí respeta el alcance es
     * escribir, que se comprueba con requireAlcancePastoral() al editar.
     *
     * $pastorales y $centros son los filtros que la persona eligió en pantalla,
     * no su alcance: null = todas, o la lista de ids a la que quiera acotar.
     */
    public function agenda(
        string $desde,
        string $hasta,
        ?array $pastorales = null,
        ?array $centros = null
    ): array {
        $filtro = '';
        $params = [':desde' => $desde, ':hasta' => $hasta];
        foreach ([[$pastorales, 'e.pastoral_id'], [$centros, 'e.centro_id']] as [$ids, $columna]) {
            [$condicion, $paramsAlcance] = $this->condicionAlcance($ids, $columna);
            if ($condicion !== '') {
                $filtro .= ' AND ' . $condicion;
                $params += $paramsAlcance;
            }
        }

        return $this->fetchAll(
            'SELECT e.id, e.slug, e.titulo, e.fecha_inicio, e.fecha_fin, e.todo_el_dia,
                    e.lugar, e.color, e.publicado, e.autorizado, e.pastoral_id, e.centro_id,
                    p.nombre AS pastoral_nombre, c.nombre AS centro_nombre
               FROM eventos e
               LEFT JOIN pastorales p ON p.id = e.pastoral_id
               LEFT JOIN centros c ON c.id = e.centro_id
              WHERE DATE(e.fecha_inicio) <= :hasta
                AND DATE(COALESCE(e.fecha_fin, e.fecha_inicio)) >= :desde'
                . $filtro . '
              ORDER BY e.fecha_inicio',
            $params
        );
    }

    /** Atajo de entreFechas() para un mes entero. */
    public function delMes(int $anio, int $mes, ?int $pastoralId = null): array
    {
        $primero = sprintf('%04d-%02d-01', $anio, $mes);
        $ultimo  = date('Y-m-t', (int) strtotime($primero));
        return $this->entreFechas($primero, $ultimo, $pastoralId);
    }

    /**
     * Los eventos de un periodo con lo que necesita la agenda impresa. Sin
     * borradores salvo que se pidan, para revisar antes de autorizar.
     */
    public function paraAgendaImpresa(string $desde, string $hasta, bool $conBorradores): array
    {
        return $this->fetchAll(
            'SELECT id, titulo, fecha_inicio, fecha_fin, todo_el_dia, lugar, texto_impreso, resaltar_impreso
               FROM eventos
              WHERE omitir_impreso = 0 AND DATE(fecha_inicio) <= :hasta
                AND DATE(COALESCE(fecha_fin, fecha_inicio)) >= :desde'
                . ($conBorradores ? '' : ' AND (autorizado = 1 OR publicado = 1)') . '
              ORDER BY fecha_inicio, id',
            [':desde' => $desde, ':hasta' => $hasta]
        );
    }

    /** @param int[] $ids */
    public function resaltarImpreso(array $ids, int $valor): void
    {
        foreach ($ids as $id) {
            $this->execute(
                'UPDATE eventos SET resaltar_impreso = :valor WHERE id = :id',
                [':valor' => $valor, ':id' => $id]
            );
        }
    }

    /** Lo que ImportadorAgenda necesita para no duplicar. */
    public function paraImportar(): array
    {
        return $this->fetchAll('SELECT titulo, fecha_inicio, pastoral_id, publicado FROM eventos');
    }

    /**
     * Crea las filas ya revisadas por ImportadorAgenda, todas o ninguna. Vuelve
     * a mirar el calendario por si alguien capturó algo mientras se revisaba.
     *
     * @return array{0: int, 1: int, 2: int[]} creadas, omitidas y los ids creados
     */
    public function importar(array $filas, int $publicado, int $usuarioId): array
    {
        $clave = static fn (string $inicio, string $titulo): string =>
            $inicio . '|' . ImportadorAgenda::comparable($titulo);
        $antes = [];
        foreach ($this->paraImportar() as $e) {
            $antes[$clave($e['fecha_inicio'], $e['titulo'])] = true;
        }

        $creadas = $omitidas = 0;
        $ids = [];
        $this->beginTransaction();
        try {
            foreach ($filas as $f) {
                $inicio = $f['fecha'] . ' ' . ($f['hora'] ?: '00:00') . ':00';
                if (isset($antes[$clave($inicio, $f['titulo'])])) {
                    $omitidas++;
                    continue;
                }
                $fin = null;
                if ($f['fecha_fin'] !== '') {
                    $fin = $f['fecha_fin'] . ' ' . ($f['hora_fin'] ?: '23:59') . ':00';
                } elseif ($f['hora_fin'] !== '') {
                    $fin = $f['fecha'] . ' ' . $f['hora_fin'] . ':00';
                }
                $descripcion = ImportadorAgenda::comparable($f['descripcion']) === ImportadorAgenda::comparable($f['titulo'])
                    ? '' : $f['descripcion'];

                $nuevo = $this->crear([
                    'slug'         => Slug::unico($f['titulo'] . ' ' . $f['fecha'], 'eventos'),
                    'titulo'       => $f['titulo'],
                    'descripcion'  => $descripcion !== '' ? '<p>' . htmlspecialchars($descripcion, ENT_QUOTES, 'UTF-8') . '</p>' : null,
                    'imagen'       => null,
                    'lugar'        => $f['lugar'] ?: null,
                    'fecha_inicio' => $inicio,
                    'fecha_fin'    => $fin,
                    'todo_el_dia'  => $f['hora'] === '' ? 1 : 0,
                    'pastoral_id'  => $f['pastoral_id'],
                    'centro_id'    => $f['centro_id'],
                    'color'        => $f['color'],
                    'publicado'    => $publicado,
                    'resaltar_impreso' => $f['resaltar'] ?? 0,
                    'texto_impreso'    => ($f['texto_impreso'] ?? '') ?: null,
                ], $usuarioId);
                $this->sellarAutorizacion($nuevo, $usuarioId);
                $creadas++;
                $ids[] = $nuevo;
            }
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }

        return [$creadas, $omitidas, $ids];
    }

    public function crear(array $datos, int $usuarioId): int
    {
        $this->execute(
            'INSERT INTO eventos
                (slug, titulo, descripcion, imagen, lugar, fecha_inicio, fecha_fin,
                 todo_el_dia, pastoral_id, centro_id, color, publicado, autorizado,
                 destacado, cuenta_regresiva, texto_impreso, resaltar_impreso, omitir_impreso, usuario_id)
             VALUES
                (:slug, :titulo, :descripcion, :imagen, :lugar, :inicio, :fin,
                 :todoDia, :pastoral, :centro, :color, :publicado, :autorizado,
                 :destacado, :cuentaRegresiva, :textoImpreso, :resaltar, :omitirImpreso, :usuario)',
            $this->parametros($datos) + [':usuario' => $usuarioId]
        );
        return $this->lastInsertId();
    }

    public function actualizar(int $id, array $datos): int
    {
        return $this->execute(
            'UPDATE eventos
                SET slug = :slug, titulo = :titulo, descripcion = :descripcion, imagen = :imagen,
                    lugar = :lugar, fecha_inicio = :inicio, fecha_fin = :fin, todo_el_dia = :todoDia,
                    pastoral_id = :pastoral, centro_id = :centro, color = :color, publicado = :publicado,
                    autorizado = :autorizado, destacado = :destacado, cuenta_regresiva = :cuentaRegresiva,
                    texto_impreso = :textoImpreso, resaltar_impreso = :resaltar, omitir_impreso = :omitirImpreso
              WHERE id = :id',
            $this->parametros($datos) + [':id' => $id]
        );
    }

    /** Anota quién y cuándo autorizó; si ya no está autorizado, lo borra. */
    public function sellarAutorizacion(int $id, int $usuarioId): void
    {
        $this->execute(
            'UPDATE eventos
                SET autorizado_por = IF(autorizado = 1, COALESCE(autorizado_por, :usuario), NULL),
                    autorizado_at  = IF(autorizado = 1, COALESCE(autorizado_at, NOW()), NULL)
              WHERE id = :id',
            [':usuario' => $usuarioId, ':id' => $id]
        );
    }

    /** Autoriza uno. Devuelve 1 si cambió, 0 si ya lo estaba. */
    public function autorizar(int $id, int $usuarioId): int
    {
        return $this->execute(
            'UPDATE eventos SET autorizado = 1, autorizado_por = :usuario, autorizado_at = NOW()
              WHERE id = :id AND autorizado = 0',
            [':usuario' => $usuarioId, ':id' => $id]
        );
    }

    /** Publica uno. El que no está autorizado no se toca. */
    public function publicar(int $id): int
    {
        return $this->execute(
            'UPDATE eventos SET publicado = 1 WHERE id = :id AND autorizado = 1 AND publicado = 0',
            [':id' => $id]
        );
    }

    public function eliminar(int $id): int
    {
        return $this->execute('DELETE FROM eventos WHERE id = :id', [':id' => $id]);
    }

    private function parametros(array $datos): array
    {
        return [
            ':slug'        => $datos['slug'],
            ':titulo'      => $datos['titulo'],
            ':descripcion' => $datos['descripcion'],
            ':imagen'      => $datos['imagen'],
            ':lugar'       => $datos['lugar'],
            ':inicio'      => $datos['fecha_inicio'],
            ':fin'         => $datos['fecha_fin'],
            ':todoDia'     => $datos['todo_el_dia'],
            ':pastoral'    => $datos['pastoral_id'],
            ':centro'      => $datos['centro_id'] ?? null,   // el importador no la manda
            ':color'       => $datos['color'],
            ':publicado'   => $datos['publicado'],
            // Sin dato, lo que entra publicado entra autorizado (importadores).
            ':autorizado'  => (int) ($datos['autorizado'] ?? $datos['publicado']),
            // Con ?? porque herramientas/importar_agenda.php no las manda, y
            // un NULL explícito en una columna NOT NULL no toma el DEFAULT.
            ':destacado'       => (int) ($datos['destacado'] ?? 0),
            ':cuentaRegresiva' => (int) ($datos['cuenta_regresiva'] ?? 0),
            ':textoImpreso'    => $datos['texto_impreso'] ?? null,
            ':resaltar'        => (int) ($datos['resaltar_impreso'] ?? 0),
            ':omitirImpreso'   => (int) ($datos['omitir_impreso'] ?? 0),
        ];
    }
}
