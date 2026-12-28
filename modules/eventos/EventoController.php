<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/modules/eventos/EventoModel.php';
require_once BASE_PATH . '/modules/pastorales/PastoralModel.php';
require_once BASE_PATH . '/modules/centros/CentroModel.php';
require_once BASE_PATH . '/core/Calendario.php';
require_once BASE_PATH . '/modules/eventos/ImportadorAgenda.php';
require_once BASE_PATH . '/modules/eventos/AgendaImpresa.php';
require_once BASE_PATH . '/modules/eventos/AgendaTextos.php';
require_once BASE_PATH . '/modules/eventos/NotificacionModel.php';

class EventoController extends Controller
{
    private EventoModel $modelo;

    public function __construct()
    {
        $this->modelo = new EventoModel();
    }

    public function index(): void
    {
        $this->requirePermiso('eventos.ver');

        $this->renderLista($this->filtrosDeLista());
    }

    /**
     * La lista completa —todas las páginas, con los mismos filtros que hay en
     * pantalla— como hoja de Excel. Ver core/Xlsx.php.
     */
    public function exportar(): void
    {
        $this->requirePermiso('eventos.ver');

        require_once BASE_PATH . '/core/Xlsx.php';

        $f       = $this->filtrosDeLista();
        $eventos = $this->eventosDeLista($f);

        $hoja = new Xlsx('Eventos', [
            ['Fecha',    12, 'fecha'],
            ['Hora',      9, 'hora'],
            ['Termina',  12, 'fecha'],
            ['Hora fin',  9, 'hora'],
            ['Evento',   45, 'texto'],
            ['Pastoral', 30, 'texto'],
            ['Sede',     24, 'texto'],
            ['Lugar',    28, 'texto'],
            ['Estado',   11, 'texto'],
            ['Capturó',  22, 'texto'],
        ]);
        foreach ($eventos as $ev) {
            $ini = (string) $ev['fecha_inicio'];
            $fin = $ev['fecha_fin'] ? (string) $ev['fecha_fin'] : '';
            $hoja->fila([
                substr($ini, 0, 10),
                $ev['todo_el_dia'] ? 'Todo el día' : substr($ini, 11, 5),
                // «Termina» solo cuando es otro día: si no, repetiría la fecha.
                $fin !== '' && substr($fin, 0, 10) !== substr($ini, 0, 10) ? substr($fin, 0, 10) : '',
                // 23:59 es «hasta que acabe el día» (agenda importada), no una hora.
                $fin !== '' && !$ev['todo_el_dia'] && !in_array(substr($fin, 11, 5), ['00:00', '23:59'], true)
                    ? substr($fin, 11, 5) : '',
                $ev['titulo'],
                $ev['pastoral_nombre'] ?? 'General',
                $ev['centro_nombre'] ?? '',
                $ev['lugar'] ?? '',
                EventoModel::ESTADOS[EventoModel::estado($ev)][0],
                $ev['autor'] ?? '',
            ]);
        }

        $this->auditoria('exportar', 'eventos', 0, 'Excel, ' . count($eventos) . ' eventos');
        $hoja->descargar($this->nombreDeArchivo($f) . '.xlsx');
    }

    /**
     * La lista completa en hoja aparte, para imprimirla o guardarla como PDF
     * con el propio navegador —como el calendario MESC, los horarios o el
     * mapa de pastorales: sin librería de PDF—. Con ?pdf=1 la hoja lleva el
     * aviso de elegir «Guardar como PDF» en el diálogo de impresión.
     */
    public function imprimir(): void
    {
        $this->requirePermiso('eventos.ver');

        $f       = $this->filtrosDeLista();
        $eventos = $this->eventosDeLista($f);
        $esPdf   = $this->getStr('pdf') !== '';

        $this->auditoria('exportar', 'eventos', 0, ($esPdf ? 'PDF, ' : 'Impresión, ') . count($eventos) . ' eventos');

        $this->renderSinLayout('eventos/lista_imprimir', [
            'eventos'   => $eventos,
            'filtros'   => $this->descripcionDeFiltros($f),
            'esPdf'     => $esPdf,
            'archivo'   => $this->nombreDeArchivo($f),
            'urlVolver' => url_admin('eventos', '', $this->parametrosDeLista($f)),
        ]);
    }

    /** Los filtros puestos, en palabras, para el encabezado de la hoja impresa. */
    private function descripcionDeFiltros(array $f): array
    {
        $filtros = [];
        if ($f['filtro'] !== 'todos') {
            $filtros[] = 'Solo ' . $f['filtro'];
        }
        if ($f['anio'] !== null || $f['mes'] !== null || $f['dia'] !== null) {
            $filtros[] = 'Con fecha de inicio ' . $this->descripcionFecha($f['anio'], $f['mes'], $f['dia']);
        }
        if ($f['filtroPastoral'] === 'mias') {
            $filtros[] = 'Solo mis pastorales';
        } elseif ($f['filtroPastoral'] !== '') {
            foreach ($f['pastorales'] as $p) {
                if ((string) $p['id'] === $f['filtroPastoral']) { $filtros[] = 'Pastoral: ' . $p['nombre']; }
            }
        } elseif (!Auth::tieneAlcanceGlobal()) {
            $filtros[] = 'Mis pastorales y las generales';
        }
        if ($f['filtroCentro'] !== '') {
            foreach ($f['centros'] as $c) {
                if ((string) $c['id'] === $f['filtroCentro']) { $filtros[] = 'Sede: ' . $c['nombre']; }
            }
        }
        return $filtros;
    }

    /**
     * Los filtros de la lista leídos de la URL y ya recortados al alcance de
     * quien la mira. Los comparten la lista, la exportación y la impresión,
     * para que lo que se descarga sea exactamente lo que hay en pantalla.
     */
    private function filtrosDeLista(): array
    {
        $filtro = in_array($this->getStr('filtro'), ['publicados', 'autorizados', 'borradores'], true)
            ? $this->getStr('filtro') : 'todos';

        // Cada quien trabaja sobre lo de su pastoral y su sede, más lo general de
        // la parroquia; lo de otra pastoral o de otra comunidad no sale en este
        // listado. Para ver todo lo que hay programado —que es lo que hace falta
        // para no pisarse el salón— está la agenda interna, que no recorta nada.
        $pastorales = $this->pastoralesDelFiltro();
        $centros    = $this->centrosDelFiltro();
        [$filtroPastoral, $idsPastoral] = $this->filtroPastoral($pastorales);
        [$filtroCentro,   $idsCentro]   = $this->filtroCentro($centros);
        $idsPastoral = $this->pastoralesVisibles($idsPastoral);
        $idsCentro   = $this->centrosVisibles($idsCentro);
        $anios = $this->modelo->aniosConEventos($idsPastoral, $idsCentro);

        // Un valor fuera de rango se ignora y el listado vuelve a mostrarlo todo:
        // es un filtro, no una búsqueda que deba fallar con un error.
        $anio = $this->getInt('anio', 0);
        $anio = in_array($anio, $anios, true) ? $anio : null;
        $mes  = $this->getInt('mes', 0);
        $mes  = ($mes >= 1 && $mes <= 12) ? $mes : null;
        $dia  = $this->getInt('dia', 0);
        $dia  = ($dia >= 1 && $dia <= 31) ? $dia : null;

        // Un 31 de febrero no existe: se descarta el día y queda el mes, que es
        // lo que la persona tenía delante antes de cambiar de mes en el selector.
        if ($dia !== null && $mes !== null && !checkdate($mes, $dia, $anio ?? 2000)) {
            $dia = null;
        }

        return compact('filtro', 'pastorales', 'centros', 'filtroPastoral', 'idsPastoral',
                       'filtroCentro', 'idsCentro', 'anios', 'anio', 'mes', 'dia');
    }

    private function eventosDeLista(array $f): array
    {
        return $this->modelo->listarTodos(
            $f['filtro'], $f['idsPastoral'], $f['idsCentro'], $f['anio'], $f['mes'], $f['dia']
        );
    }

    /** Los filtros puestos, como parámetros de URL: los mismos que lleva la lista. */
    private function parametrosDeLista(array $f): array
    {
        return array_filter([
            'filtro'   => $f['filtro'] !== 'todos' ? $f['filtro'] : null,
            'pastoral' => $f['filtroPastoral'] !== '' ? $f['filtroPastoral'] : null,
            'centro'   => $f['filtroCentro'] !== '' ? $f['filtroCentro'] : null,
            'anio'     => $f['anio'],
            'mes'      => $f['mes'],
            'dia'      => $f['dia'],
        ], static fn ($v) => $v !== null);
    }

    /** «eventos-2027-borradores», «eventos-2026-03», «eventos»… */
    private function nombreDeArchivo(array $f): string
    {
        $partes = ['eventos'];
        if ($f['anio'] !== null) { $partes[] = (string) $f['anio']; }
        if ($f['mes'] !== null)  { $partes[] = sprintf('%02d', $f['mes']); }
        if ($f['dia'] !== null)  { $partes[] = sprintf('%02d', $f['dia']); }
        if ($f['filtro'] !== 'todos') { $partes[] = $f['filtro']; }
        return implode('-', $partes);
    }

    /** La lista en pantalla, paginada, con los filtros de filtrosDeLista(). */
    private function renderLista(array $f): void
    {
        extract($f);
        $this->render('eventos/lista', [
            'titulo'  => 'Eventos',
            'listado' => $this->modelo->listar(
                max(1, $this->getInt('pagina', 1)),
                $filtro,
                $idsPastoral,
                $idsCentro,
                $anio,
                $mes,
                $dia
            ),
            'filtro'          => $filtro,
            'anio'            => $anio,
            'mes'             => $mes,
            'dia'             => $dia,
            'anios'           => $anios,
            'diasDelMes'      => $this->diasDelMes($anio, $mes),
            'descripcionFecha' => $this->descripcionFecha($anio, $mes, $dia),
            'pastorales'      => $pastorales,
            'filtroPastoral'  => $filtroPastoral,
            'centros'         => $centros,
            'filtroCentro'    => $filtroCentro,
            'tieneAlcance'    => Auth::pastoralesPermitidas() !== [],
        ]);
    }

    // ── Calendario y propuestas ─────────────────────────────────────────────

    /** Color de un evento sin color propio: el mismo azul del sitio y de la agenda. */
    private const COLOR_EVENTO = '#1e4d8b';

    /**
     * Los eventos en calendario, con la misma cuadrícula que el sitio (día,
     * semana, mes y año) pero con los borradores a la vista, con borde
     * punteado. Es la Agenda recortada a eventos y con un filtro de estado
     * de servidor: la Agenda junta cursos y solo deja ocultar borradores en
     * pantalla, y aquí se quiere poder quedarse con «solo lo propuesto».
     *
     * Como la Agenda, no recorta por alcance: mirar el calendario completo es
     * lo que evita que dos pastorales tomen el mismo salón. El enlace a
     * editar solo se dibuja sobre lo propio (urlDeEdicion()).
     */
    public function calendario(): void
    {
        $this->requirePermiso('eventos.ver');

        $estado     = $this->estadoSolicitado('todos');
        $pastorales = (new PastoralModel())->paraSelector();
        $centros    = (new CentroModel())->activos();
        [$filtroPastoral, $idsPastoral] = $this->filtroPastoral($pastorales);
        [$filtroCentro,   $idsCentro]   = $this->filtroCentro($centros);

        $vista = Calendario::vistaSolicitada($_GET);
        $ancla = Calendario::fechaSolicitada($_GET);
        [$desde, $hasta] = Calendario::limites($vista, $ancla);

        $items = array_map(
            [$this, 'itemDeCalendario'],
            $this->delEstado($this->modelo->agenda($desde, $hasta, $idsPastoral, $idsCentro), $estado)
        );
        $porDia  = Calendario::repartirPorDia($items, $desde, $hasta);
        $comunes = ($estado !== 'todos' ? ['estado' => $estado] : [])
                 + ($filtroPastoral !== '' ? ['pastoral' => $filtroPastoral] : [])
                 + ($filtroCentro !== '' ? ['centro' => $filtroCentro] : []);

        $urlDe = static fn (string $v, DateTimeImmutable $f): string =>
            url_admin('eventos', 'calendario', ['vista' => $v, 'fecha' => $f->format('Y-m-d')] + $comunes);
        $urlsVista = [];
        foreach (array_keys(Calendario::VISTAS) as $unaVista) {
            $urlsVista[$unaVista] = $urlDe($unaVista, $ancla);
        }

        $this->render('eventos/calendario', [
            'titulo'         => 'Eventos — Calendario',
            'calRuta'        => ['eventos', 'calendario'],
            'vista'          => $vista,
            'vistas'         => Calendario::VISTAS,
            'fecha'          => $ancla->format('Y-m-d'),
            'periodo'        => Calendario::titulo($vista, $ancla),
            'dias'           => Calendario::diasDelPeriodo($vista, $desde, $hasta, $porDia),
            'semanas'        => $vista === 'mes'  ? Calendario::cuadriculaDelMes($ancla, $porDia)  : [],
            'meses'          => $vista === 'anio' ? Calendario::cuadriculaDelAnio($ancla, $porDia) : [],
            // Eventos distintos, no días ocupados.
            'total'          => count($items),
            'urlAnterior'    => $urlDe($vista, Calendario::desplazar($vista, $ancla, -1)),
            'urlSiguiente'   => $urlDe($vista, Calendario::desplazar($vista, $ancla, 1)),
            'urlHoy'         => $urlDe($vista, new DateTimeImmutable('today')),
            'urlsVista'      => $urlsVista,
            'incluyeHoy'     => date('Y-m-d') >= $desde && date('Y-m-d') <= $hasta,
            'comunes'        => $comunes,
            'estado'         => $estado,
            'pastorales'     => $pastorales,
            'filtroPastoral' => $filtroPastoral,
            'centros'        => $centros,
            'filtroCentro'   => $filtroCentro,
            'tieneAlcance'   => Auth::pastoralesPermitidas() !== [],
        ]);
    }

    /**
     * Lo que cada pastoral tiene programado para un año —por omisión el que
     * viene—, en una tabla de pastorales por meses. Es la pantalla para
     * revisar el calendario del año siguiente: las pastorales capturan sus
     * fechas como borrador y aquí se ven todas juntas, con las que todavía
     * no han propuesto nada.
     *
     * Quien tiene alcance global ve todas las pastorales; una coordinación,
     * solo las suyas (y no la lista de quién falta, que no le toca).
     */
    public function propuestas(): void
    {
        $this->requirePermiso('eventos.ver');

        $estado = $this->estadoSolicitado('todos');

        $centros = (new CentroModel())->activos();
        [$filtroCentro, $idsCentro] = $this->filtroCentro($centros);

        $global     = Auth::tieneAlcanceGlobal();
        $permitidas = $global ? null : Auth::pastoralesPermitidas();

        // Los años salen de lo capturado, más el actual y el que viene. Se puede
        // abrir uno más que el último: en cuanto tiene una fecha, ya cuenta y
        // aparece el que le sigue.
        $hoy        = (int) date('Y');
        $conEventos = $this->modelo->aniosConEventos($permitidas);
        $anios      = array_merge($conEventos, [$hoy, $hoy + 1]);
        $siguiente  = max($anios) + 1;
        $anio       = $this->getInt('anio', $hoy + 1);
        if (!in_array($anio, $anios, true) && $anio !== $siguiente) {
            $anio = $hoy + 1;
        }
        $anios = array_unique(array_merge($anios, [$anio]));
        sort($anios);

        $eventos = $this->delEstado(
            $this->modelo->agenda($anio . '-01-01', $anio . '-12-31', $permitidas, $idsCentro),
            $estado
        );

        // [pastoral_id, o 0 para lo general de la parroquia][mes] => eventos.
        $celdas = [];
        foreach ($eventos as $evento) {
            // Un evento que empezó en diciembre del año anterior y sigue en
            // enero se pinta en enero, que es donde cae dentro de este año.
            $mes = (int) substr((string) $evento['fecha_inicio'], 0, 4) < $anio
                ? 1
                : (int) substr((string) $evento['fecha_inicio'], 5, 2);
            $evento['url'] = $this->urlDeEdicion($evento);
            $celdas[(int) ($evento['pastoral_id'] ?? 0)][$mes][] = $evento;
        }

        $agrupado = (new PastoralModel())->agrupadoVisible($permitidas);

        // Las pastorales activas que no tienen nada en el año. Solo para quien
        // ve todas: a una coordinación no le toca llevar esa cuenta. Las
        // Comisiones no cuentan —casi nunca programan a su nombre, lo hacen
        // sus dimensiones—, y contarlas como «faltan» sería ruido.
        $sinPropuestas = [];
        if ($global) {
            $hojas = $agrupado['sueltas'];
            foreach ($agrupado['comisiones'] as $grupo) {
                array_push($hojas, ...$grupo['hijas']);
            }
            foreach ($hojas as $pastoral) {
                if (!empty($pastoral['activa']) && empty($celdas[(int) $pastoral['id']])) {
                    $sinPropuestas[] = $pastoral;
                }
            }
            usort($sinPropuestas, static fn (array $a, array $b): int => strcmp($a['nombre'], $b['nombre']));
        }

        $this->render('eventos/propuestas', [
            'titulo'        => 'Eventos — Propuestas ' . $anio,
            'anio'          => $anio,
            'anios'         => $anios,
            'siguiente'     => in_array($siguiente, $anios, true) ? null : $siguiente,
            'estado'        => $estado,
            'centros'       => $centros,
            'filtroCentro'  => $filtroCentro,
            'agrupado'      => $agrupado,
            'celdas'        => $celdas,
            'global'        => $global,
            'total'         => count($eventos),
            'conPropuestas' => count(array_filter(array_keys($celdas), static fn (int $id): bool => $id !== 0)),
            'sinPropuestas' => $sinPropuestas,
        ]);
    }

    /** ?estado= todos | publicados | borradores; cualquier otra cosa, el de omisión. */
    private function estadoSolicitado(string $omision): string
    {
        $estado = $this->getStr('estado');
        return in_array($estado, ['todos', 'publicados', 'autorizados', 'borradores'], true) ? $estado : $omision;
    }

    private function delEstado(array $eventos, string $estado): array
    {
        if ($estado === 'todos') {
            return $eventos;
        }
        $buscado = ['publicados' => 'publicado', 'autorizados' => 'autorizado', 'borradores' => 'borrador'][$estado];
        return array_values(array_filter(
            $eventos,
            static fn (array $e): bool => EventoModel::estado($e) === $buscado
        ));
    }

    /** Un evento de EventoModel::agenda() con la forma que esperan las vistas del calendario. */
    private function itemDeCalendario(array $evento): array
    {
        return [
            'tipo'            => 'evento',
            'id'              => (int) $evento['id'],
            'titulo'          => $evento['titulo'],
            'fecha_inicio'    => $evento['fecha_inicio'],
            'fecha_fin'       => $evento['fecha_fin'],
            'todo_el_dia'     => (int) $evento['todo_el_dia'],
            'lugar'           => $evento['lugar'],
            'color'           => $evento['color'] ?: self::COLOR_EVENTO,
            'publicado'       => (int) $evento['publicado'],
            'autorizado'      => (int) $evento['autorizado'],
            'estado'          => $evento['publicado'] ? 'publico'
                                 : ($evento['autorizado'] ? 'autorizado' : 'borrador'),
            'pastoral_id'     => $evento['pastoral_id'] !== null ? (int) $evento['pastoral_id'] : null,
            'pastoral_nombre' => $evento['pastoral_nombre'],
            'centro_nombre'   => $evento['centro_nombre'],
            'url'             => $this->urlDeEdicion($evento),
        ];
    }

    /**
     * El formulario del evento, o null si quien mira no puede editarlo: un
     * enlace que acaba en «no tienes permiso» es peor que no tener enlace. La
     * misma regla que AgendaController::urlDeEdicion().
     */
    private function urlDeEdicion(array $evento): ?string
    {
        $puede = Auth::tienePermiso('eventos.editar')
              && Auth::puedeSobrePastoral($evento['pastoral_id'] !== null ? (int) $evento['pastoral_id'] : null)
              && Auth::puedeSobreCentro($evento['centro_id'] !== null ? (int) $evento['centro_id'] : null);

        return $puede ? url_admin('eventos', 'editar', ['id' => (int) $evento['id']]) : null;
    }

    /**
     * Cuántos días ofrecer en el selector: los del mes elegido, o 31 mientras no
     * haya mes. 2000 es bisiesto, así que sin año un 29 de febrero sigue siendo
     * elegible.
     */
    private function diasDelMes(?int $anio, ?int $mes): int
    {
        if ($mes === null) {
            return 31;
        }
        return (int) date('t', (int) mktime(0, 0, 0, $mes, 1, $anio ?? 2000));
    }

    /** «el 21 de noviembre de 2026», «en noviembre de cualquier año»… */
    private function descripcionFecha(?int $anio, ?int $mes, ?int $dia): string
    {
        if ($anio === null && $mes === null && $dia === null) {
            return '';
        }

        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                  'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $nombreMes = $mes !== null ? $meses[$mes - 1] : null;

        // Sin mes, el día solo se puede decir en plural («los días 16»), y no se
        // le añade «de cualquier año» porque ya sonaría a trabalenguas.
        if ($dia !== null && $nombreMes === null) {
            return "los días {$dia}" . ($anio !== null ? " de {$anio}" : '');
        }
        if ($nombreMes === null) {
            return "en {$anio}";
        }

        $texto = $dia !== null ? "el {$dia} de {$nombreMes}" : "en {$nombreMes}";
        return $texto . ($anio !== null ? " de {$anio}" : ' de cualquier año');
    }

    public function nuevo(): void
    {
        $this->requirePermiso('eventos.crear');

        $this->render('eventos/form', array_merge($this->opcionesPastoral(), $this->opcionesCentro(), [
            'titulo'                    => 'Nuevo evento',
            'evento'                    => null,
            'pastoralIdPreseleccionado' => $this->pastoralIdPreseleccionado(),
            'scriptExtra'               => $this->scriptEditor(),
        ]));
    }

    public function editar(): void
    {
        $this->requirePermiso('eventos.editar');

        $evento = $this->modelo->porId($this->getInt('id'));
        if (!$evento) {
            Session::flash('error', 'No encontramos ese evento.');
            $this->redirect(url_admin('eventos'));
            return;
        }
        $this->requireAlcanceContenido(
            $evento['pastoral_id'] !== null ? (int) $evento['pastoral_id'] : null,
            $evento['centro_id'] !== null ? (int) $evento['centro_id'] : null
        );

        $this->render('eventos/form', array_merge($this->opcionesPastoral(), $this->opcionesCentro(), [
            'titulo'      => $evento['titulo'],
            'evento'      => $evento,
            'scriptExtra' => $this->scriptEditor(),
        ]));
    }

    /**
     * Duplicar, como en cualquier calendario: el mismo evento —título, horario,
     * lugar, descripción, pastoral, sede, color, imagen y, para quien puede
     * marcarlos, destacado y cuenta regresiva— en otra fecha. Abre
     * el formulario de evento nuevo ya lleno; nada se guarda hasta que se
     * pulsa Guardar, así que arrepentirse es solo no guardar.
     *
     * Hace falta poder crear eventos y que el original sea de su pastoral y
     * sede: duplicar lo ajeno sería una forma de leer lo que no le toca.
     */
    public function duplicar(): void
    {
        $this->requirePermiso('eventos.crear');

        $original = $this->modelo->porId($this->getInt('id'));
        if (!$original) {
            Session::flash('error', 'No encontramos ese evento.');
            $this->redirect(url_admin('eventos'));
            return;
        }
        $this->requireAlcanceContenido(
            $original['pastoral_id'] !== null ? (int) $original['pastoral_id'] : null,
            $original['centro_id'] !== null ? (int) $original['centro_id'] : null
        );

        $this->render('eventos/form', array_merge($this->opcionesPastoral(), $this->opcionesCentro(), [
            'titulo'      => 'Duplicar evento',
            'evento'      => null,
            'original'    => $original,
            'scriptExtra' => $this->scriptEditor(),
        ]));
    }

    /**
     * El evento del que se está haciendo copia, si el formulario viene de
     * Duplicar y quien guarda todavía puede verlo; si no, null y se guarda
     * como un evento nuevo cualquiera (sin imagen heredada).
     */
    private function originalDeDuplicado(): ?array
    {
        $id = $this->postInt('duplicar_de');
        $original = $id ? $this->modelo->porId($id) : null;
        if (!$original
            || !Auth::puedeSobrePastoral($original['pastoral_id'] !== null ? (int) $original['pastoral_id'] : null)
            || !Auth::puedeSobreCentro($original['centro_id'] !== null ? (int) $original['centro_id'] : null)) {
            return null;
        }
        return $original;
    }

    public function guardar(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('eventos'));
            return;
        }
        $this->validarCsrf();

        $id        = $this->postInt('id');
        $existente = $id ? $this->modelo->porId($id) : null;
        $this->requirePermiso($existente ? 'eventos.editar' : 'eventos.crear');
        if ($existente) {
            $this->requireAlcanceContenido(
                $existente['pastoral_id'] !== null ? (int) $existente['pastoral_id'] : null,
                $existente['centro_id'] !== null ? (int) $existente['centro_id'] : null
            );
        }
        $original = $existente ? null : $this->originalDeDuplicado();

        // A dónde volver si algo falta: al mismo formulario del que se vino.
        $urlFormulario = $id
            ? url_admin('eventos', 'editar', ['id' => $id])
            : ($original ? url_admin('eventos', 'duplicar', ['id' => (int) $original['id']]) : url_admin('eventos', 'nuevo'));

        $titulo = $this->postStr('titulo');
        $inicio = $this->postStr('fecha_inicio');

        if ($titulo === '' || $inicio === '') {
            Session::flash('error', 'El evento necesita título y fecha de inicio.');
            $this->redirect($urlFormulario);
            return;
        }

        try {
            $pastoralId = $this->pastoralIdValidado();
            $centroId   = $this->centroIdValidado();
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            $this->redirect($urlFormulario);
            return;
        }

        // No se aparta dos veces el mismo horario en el mismo lugar. Al editar
        // solo se revisa si cambió algo de eso, para que un choque que ya venía
        // (de la agenda importada) no impida corregir lo demás.
        $horario = [
            'titulo'       => $titulo,
            'fecha_inicio' => str_replace('T', ' ', $inicio) . ':00',
            'fecha_fin'    => $this->postStr('fecha_fin') !== '' ? str_replace('T', ' ', $this->postStr('fecha_fin')) . ':00' : null,
            'todo_el_dia'  => $this->postBool('todo_el_dia'),
            'lugar'        => $this->postStr('lugar') ?: null,
            'centro_id'    => $centroId,
        ];
        $cambiaHorario = !$existente;
        foreach ($horario as $campo => $valor) {
            if ($existente && ($campo !== 'titulo' || $horario['todo_el_dia'])
                && (string) $existente[$campo] !== (string) $valor) {
                $cambiaHorario = true;
            }
        }
        $choque = $cambiaHorario ? $this->modelo->choqueDeHorario($horario, $id) : null;
        if ($choque) {
            $this->formularioConChoque($choque, $existente, $original, $horario + ['pastoral_id' => $pastoralId]);
            return;
        }

        $slugPedido = $this->postStr('slug');
        $slug = $slugPedido !== ''
            ? Slug::unico($slugPedido, 'eventos', $id ?: null)
            : ($existente ? $existente['slug'] : Slug::unico($titulo, 'eventos'));

        $imagen = $existente['imagen'] ?? null;
        try {
            if ($original) {
                $imagen = $this->imagenDeDuplicado($original);
            } else {
                $imagen = $this->procesarImagen($imagen);
            }
        } catch (RuntimeException $e) {
            Session::flash('warning', 'El evento se guardó, pero la imagen no: ' . $e->getMessage());
        }

        $fin = $this->postStr('fecha_fin');

        $puedePublicar = Auth::tienePermiso('eventos.publicar');
        $publicado = $puedePublicar ? $this->postBool('publicado') : (int) ($existente['publicado'] ?? 0);

        $textoImpreso = mb_substr(str_replace("\r", '', $this->postStr('texto_impreso')), 0, 400) ?: null;

        // Sin autorización del administrador no se publica. Él la da al marcar
        // «Autorizado» o al publicar; a los demás, cambiar qué, cuándo o dónde
        // les quita la que tenía, porque lo autorizado fue otra cosa.
        if (Auth::esAdmin()) {
            $autorizado = (int) ($this->postBool('autorizado') || $publicado);
        } else {
            $autorizado = (int) ($existente['autorizado'] ?? 0);
            foreach ($horario as $campo => $valor) {
                if ($autorizado && (string) $existente[$campo] !== (string) $valor) {
                    $autorizado = 0;
                    Session::flash('warning', 'El evento volvió a borrador: cambió lo que se había autorizado.');
                }
            }
            // Cambiar lo que dirá el impreso es cambiar lo autorizado.
            if ($autorizado && (string) $existente['texto_impreso'] !== (string) $textoImpreso) {
                $autorizado = 0;
                Session::flash('warning', 'El evento volvió a borrador: cambió el texto de la agenda impresa.');
            }
            if (!$autorizado) {
                $publicado = 0;
            }
        }

        // Lo que sale en la portada de toda la parroquia lo deciden quienes
        // llevan el contenido general (administrador y editor), no cada
        // coordinador para los eventos de su pastoral. A los demás el
        // formulario no les enseña las casillas, y aquí se ignora lo que manden:
        // se queda como estaba, y un evento nuevo nace sin marcar.
        $puedeDestacar   = Auth::tieneAlcanceGlobal();
        $destacado       = $puedeDestacar ? $this->postBool('destacado') : (int) ($existente['destacado'] ?? 0);
        $cuentaRegresiva = $puedeDestacar ? $this->postBool('cuenta_regresiva') : (int) ($existente['cuenta_regresiva'] ?? 0);

        $datos = [
            'slug'         => $slug,
            'titulo'       => $titulo,
            'descripcion'  => SanitizadorHtml::limpiar($this->postHtml('descripcion')) ?: null,
            'imagen'       => $imagen,
            'lugar'        => $this->postStr('lugar') ?: null,
            'fecha_inicio' => str_replace('T', ' ', $inicio) . ':00',
            'fecha_fin'    => $fin !== '' ? str_replace('T', ' ', $fin) . ':00' : null,
            'todo_el_dia'  => $this->postBool('todo_el_dia'),
            'pastoral_id'  => $pastoralId,
            'centro_id'    => $centroId,
            'color'        => $this->postStr('color') ?: '#1e4d8b',
            'publicado'    => $publicado,
            'autorizado'   => $autorizado,
            'destacado'        => $destacado,
            'cuenta_regresiva' => $cuentaRegresiva,
            'texto_impreso'    => $textoImpreso,
            'resaltar_impreso' => $this->postBool('resaltar_impreso'),
            'omitir_impreso'   => $this->postBool('omitir_impreso'),
        ];

        if ($existente) {
            $this->modelo->actualizar($id, $datos);
            $this->modelo->sellarAutorizacion($id, (int) Auth::usuario()['id']);
            $this->auditoria('editar', 'eventos', $id, $titulo);
            if (!Session::hayFlash()) { Session::flash('success', 'Evento actualizado.'); }
        } else {
            $id = $this->modelo->crear($datos, (int) Auth::usuario()['id']);
            $this->modelo->sellarAutorizacion($id, (int) Auth::usuario()['id']);
            $this->auditoria('crear', 'eventos', $id, $original ? $titulo . ' (copia del #' . (int) $original['id'] . ')' : $titulo);
            Session::flash('success', match (true) {
                !$autorizado       => 'Evento guardado como borrador; falta que el administrador lo autorice.',
                $original !== null => 'Evento duplicado.',
                default            => 'Evento creado.',
            });
        }

        $this->avisarDeGuardado($id, $existente, $publicado, $autorizado);
        $this->redirect(url_admin('eventos'));
    }

    /** La campanita: ver NotificacionModel. $antes es null en un evento nuevo. */
    private function avisarDeGuardado(int $id, ?array $antes, int $publicado, int $autorizado): void
    {
        $avisos  = new NotificacionModel();
        $usuario = (int) Auth::usuario()['id'];

        if (!$antes) {
            $avisos->avisar('nuevo', [$id], $usuario);
        } elseif (!$autorizado && !empty($antes['autorizado'])) {
            $avisos->avisar('revision', [$id], $usuario);
        }
        if ($publicado && empty($antes['publicado'])) {
            $avisos->avisar('publicado', [$id], $usuario);
        } elseif ($autorizado && empty($antes['autorizado'])) {
            $avisos->avisar('autorizado', [$id], $usuario);
        }
    }

    /**
     * Vuelve a pintar el formulario con lo que se había escrito y el aviso de
     * que el horario está ocupado. Sin redirigir: se perdería la captura.
     */
    private function formularioConChoque(array $choque, ?array $existente, ?array $original, array $horario): void
    {
        $cuando = fecha_larga(substr($choque['fecha_inicio'], 0, 10))
            . ($choque['todo_el_dia'] ? '' : ' a las ' . substr($choque['fecha_inicio'], 11, 5));

        Session::flash('error', 'No se guardó: ese horario ya está ocupado'
            . ($choque['donde'] !== '' ? ' en ' . $choque['donde'] : '')
            . ' por «' . $choque['titulo'] . '» (' . $cuando . '). Cambia la hora, la fecha o el lugar.');

        $base      = $existente ?? $original;
        $capturado = $horario + [
            'descripcion'      => SanitizadorHtml::limpiar($this->postHtml('descripcion')),
            'imagen'           => $base['imagen'] ?? null,
            'color'            => $this->postStr('color') ?: '#1e4d8b',
            'publicado'        => $this->postBool('publicado'),
            'autorizado'       => $this->postBool('autorizado'),
            'destacado'        => $this->postBool('destacado'),
            'cuenta_regresiva' => $this->postBool('cuenta_regresiva'),
            'texto_impreso'    => $this->postStr('texto_impreso'),
            'resaltar_impreso' => $this->postBool('resaltar_impreso'),
            'omitir_impreso'   => $this->postBool('omitir_impreso'),
        ];

        $this->render('eventos/form', array_merge($this->opcionesPastoral(), $this->opcionesCentro(), [
            'titulo'      => $existente ? $existente['titulo'] : 'Nuevo evento',
            'evento'      => $existente,
            'original'    => $original,
            'capturado'   => $capturado,
            'scriptExtra' => $this->scriptEditor(),
        ]));
    }

    // ── Autorizar y publicar, de uno o de varios ────────────────────────

    public function autorizar(): void
    {
        $this->requirePermiso('eventos.ver');
        if (!Auth::esAdmin()) {
            Session::flash('error', 'Solo el administrador autoriza eventos.');
            $this->redirect(url_admin('eventos'));
            return;
        }
        $this->cambiarEnLote('autorizar');
    }

    public function publicar(): void
    {
        $this->requirePermiso('eventos.publicar');
        $this->cambiarEnLote('publicar');
    }

    /**
     * Sobre el botón de una fila («uno»), las casillas marcadas («ids») o todo
     * lo que da el filtro puesto, que viaja en la URL del formulario.
     */
    private function cambiarEnLote(string $accion): void
    {
        $f     = $this->filtrosDeLista();
        $volver = url_admin('eventos', '', $this->parametrosDeLista($f));
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect($volver);
            return;
        }
        $this->validarCsrf();

        if ($this->postInt('uno')) {
            $ids = [$this->postInt('uno')];
        } elseif ($this->postBool('todo_filtro')) {
            $ids = array_column($this->eventosDeLista($f), 'id');
        } else {
            $ids = (array) ($_POST['ids'] ?? []);
        }
        $ids = array_unique(array_filter(array_map('intval', $ids)));

        $usuario = (int) Auth::usuario()['id'];
        $hechos  = [];
        $sinAutorizar = 0;
        foreach ($ids as $id) {
            $ev = $this->modelo->porId($id);
            if (!$ev || !$this->urlDeEdicion($ev)) {
                continue;   // ajeno o borrado mientras tanto
            }
            if ($accion === 'autorizar') {
                $cambio = $this->modelo->autorizar($id, $usuario);
            } else {
                $cambio = $this->modelo->publicar($id);
                $sinAutorizar += $ev['autorizado'] ? 0 : 1;
            }
            if ($cambio) {
                $this->auditoria($accion, 'eventos', $id, $ev['titulo']);
                $hechos[] = $id;
            }
        }

        (new NotificacionModel())->avisar($accion === 'autorizar' ? 'autorizado' : 'publicado', $hechos, $usuario);
        $hechos = count($hechos);

        if (!$ids) {
            Session::flash('error', 'No marcaste ningún evento.');
        } else {
            $como = $accion === 'autorizar' ? 'autorizado' : 'publicado';
            Session::flash($hechos ? 'success' : 'warning',
                $hechos === 1 ? "1 evento {$como}." : "{$hechos} eventos {$como}s.");
            if ($sinAutorizar) {
                Session::flash('warning', "{$sinAutorizar} sin autorizar no se publicaron.");
            }
        }
        $this->redirect($volver);
    }

    // ── Avisos de la campanita ──────────────────────────────────────────

    public function notificaciones(): void
    {
        $this->requirePermiso('eventos.ver');

        $modelo  = new NotificacionModel();
        $usuario = (int) Auth::usuario()['id'];
        $this->render('eventos/notificaciones', [
            'titulo'         => 'Mis avisos de eventos',
            'notificaciones' => $modelo->recientes($usuario),
            'hayPendientes'  => $modelo->contarSinLeer($usuario) > 0,
        ]);
    }

    /** Abrir un aviso: se marca leído (salvo con «Usar como…») y lleva a lo suyo. */
    public function notificacion(): void
    {
        $this->requirePermiso('eventos.ver');

        $modelo  = new NotificacionModel();
        $usuario = (int) Auth::usuario()['id'];
        $aviso   = $modelo->de($this->getInt('id'), $usuario);
        if (!$aviso) {
            $this->redirect(url_admin('eventos', 'notificaciones'));
            return;
        }
        if (!Auth::estaImpersonando()) {
            $modelo->marcarLeida((int) $aviso['id'], $usuario);
        }

        $evento = $aviso['evento_id'] ? $this->modelo->porId((int) $aviso['evento_id']) : null;
        $url    = $evento ? $this->urlDeEdicion($evento) : null;
        // Sin un evento que abrir (resume varios, o no puede editarlo): la lista.
        $this->redirect($url ?? url_admin('eventos', '', array_filter([
            'pastoral' => $aviso['pastoral_id'],
            'filtro'   => ['nuevo' => 'borradores', 'revision' => 'borradores',
                           'autorizado' => 'autorizados', 'publicado' => 'publicados'][$aviso['tipo']],
        ])));
    }

    public function notificacionesLeidas(): void
    {
        $this->requirePermiso('eventos.ver');
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->validarCsrf();
            if (!Auth::estaImpersonando()) {
                (new NotificacionModel())->marcarTodas((int) Auth::usuario()['id']);
            }
        }
        $this->redirect(url_admin('eventos', 'notificaciones'));
    }

    public function eliminar(): void
    {
        $this->requirePermiso('eventos.eliminar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('eventos'));
            return;
        }
        $this->validarCsrf();

        $id     = $this->postInt('id');
        $evento = $this->modelo->porId($id);
        if ($evento) {
            $this->requireAlcanceContenido(
                $evento['pastoral_id'] !== null ? (int) $evento['pastoral_id'] : null,
                $evento['centro_id'] !== null ? (int) $evento['centro_id'] : null
            );
            Upload::borrar($evento['imagen']);
            $this->modelo->eliminar($id);
            $this->auditoria('eliminar', 'eventos', $id, $evento['titulo']);
            Session::flash('success', 'Evento eliminado.');
        }

        $this->redirect(url_admin('eventos'));
    }

    // ── Importar la agenda desde CSV ────────────────────────────────────
    // Dos pasos: el archivo se revisa primero (nada se guarda) y solo al
    // autorizar se crean las actividades elegidas. Lo revisado queda en la
    // sesión y se usa una vez.

    /** Cargar la agenda de toda la parroquia: administrador o editor. */
    private function requireImportar(): void
    {
        $this->requirePermiso('eventos.crear');
        $this->requirePermiso('eventos.publicar');
        if (!Auth::tieneAlcanceGlobal()) {
            Session::flash('error', 'Importar la agenda de toda la parroquia es del administrador o del editor.');
            $this->redirect(url_admin('eventos'));
            exit;
        }
    }

    /**
     * El cuadernillo de la agenda en hojas tabloide (un mes o el libro armado),
     * para imprimirlo o guardarlo como PDF con el navegador.
     */
    public function agendaImpresa(): void
    {
        $this->requirePermiso('eventos.ver');

        // A partir de octubre lo que se prepara es el año siguiente.
        $anio = $this->getInt('anio') ?: (int) date('Y') + ((int) date('n') >= 10 ? 1 : 0);
        $anio = max(2000, min(2100, $anio));
        $mes  = isset($_GET['mes']) ? max(0, min(12, $this->getInt('mes'))) : 1;   // 0 = el libro
        $conBorradores = $this->getStr('borradores') !== '';
        $papel = $this->getStr('papel') === 'carta' ? 'carta' : 'tabloide';

        $meses = [];
        foreach ($mes ? [$mes] : range(1, 12) as $m) {
            $primero = sprintf('%04d-%02d-01', $anio, $m);
            $meses[$m] = AgendaImpresa::mes(
                $this->modelo->paraAgendaImpresa($primero, date('Y-m-t', (int) strtotime($primero)), $conBorradores),
                $anio,
                $m
            );
        }

        $this->renderSinLayout('eventos/agenda_impresa', [
            'meses'         => $meses,
            'anio'          => $anio,
            'mes'           => $mes,
            'papel'         => $papel,
            'conBorradores' => $conBorradores,
            'semanal'       => AgendaTextos::tandas((new AgendaTextos())->semanal($anio)),
            'paginas'       => (new AgendaTextos())->paginas($anio),
            'puedeEditar'   => Auth::esAdmin(),
        ]);
    }

    /** Actividades semanales, portada y demás páginas del cuadernillo, por año. */
    public function agendaTextos(): void
    {
        $this->requireAdminAgenda();

        $anio    = max(2000, min(2100, $this->getInt('anio') ?: (int) date('Y') + ((int) date('n') >= 10 ? 1 : 0)));
        $textos  = new AgendaTextos();
        $vigente = $textos->paginas($anio);

        $paginas = [];
        foreach (AgendaTextos::PAGINAS as $clave => [$nombre]) {
            $de = $textos->leer($anio, $clave)['anio'];
            $paginas[$clave] = $vigente[$clave] + [
                'nombre'   => $nombre,
                'propia'   => $de === $anio,
                'heredado' => $de === $anio ? '' : ($de ? "Viene de {$de}." : 'La que trae el sistema.'),
            ];
        }

        $this->render('eventos/agenda_textos', [
            'anio'    => $anio,
            'semanal' => $textos->semanal($anio),
            'paginas' => $paginas,
        ]);
    }

    public function guardarAgendaTextos(): void
    {
        $this->requireAdminAgenda();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('eventos', 'agenda_textos'));
            return;
        }
        $this->validarCsrf();

        $anio    = max(2000, min(2100, $this->postInt('anio')));
        $textos  = new AgendaTextos();
        $errores = [];
        $limpio  = static fn (string $t): string => trim(str_replace("\r\n", "\n", $t));

        // Lo que quedó igual a lo heredado no se guarda: así sigue heredándose.
        $semanal = $limpio($this->postStr('semanal'));
        if ($semanal !== $limpio($textos->semanal($anio))) {
            $textos->guardar($anio, 'semanal', 'texto', $semanal);
        }

        $vigente = $textos->paginas($anio);
        foreach (array_keys(AgendaTextos::PAGINAS) as $clave) {
            $anterior = $textos->propio($anio, $clave, 'imagen');
            if ($this->postStr($clave . '_quitar') !== '') {
                Upload::borrar($anterior);
                $textos->guardar($anio, $clave, 'imagen', '');
                $textos->guardar($anio, $clave, 'texto', '');
                continue;
            }
            try {
                $nueva = (string) Upload::imagen($clave . '_imagen', 'agenda', $clave, $anterior);
            } catch (RuntimeException $e) {
                $errores[] = AgendaTextos::PAGINAS[$clave][0] . ': ' . $e->getMessage();
                continue;
            }
            $texto = $limpio($this->postStr($clave . '_texto'));
            if ($nueva !== $anterior) {
                $textos->guardar($anio, $clave, 'imagen', $nueva);
                $textos->guardar($anio, $clave, 'texto', $texto);
            } elseif ($texto !== $limpio($vigente[$clave]['texto'])) {
                // Cambiar el texto sin subir imagen deja la página en puro texto.
                Upload::borrar($anterior);
                $textos->guardar($anio, $clave, 'imagen', '');
                $textos->guardar($anio, $clave, 'texto', $texto);
            }
        }

        $this->auditoria('editar', 'configuracion', $anio, 'Textos de la agenda impresa');
        Session::flash($errores ? 'error' : 'success', $errores ? implode(' ', $errores) : 'Se guardaron los textos de la agenda ' . $anio . '.');
        $this->redirect(url_admin('eventos', 'agenda_textos', ['anio' => $anio]));
    }

    /** Desde la vista del cuadernillo: poner o quitar las negritas de un bloque. */
    public function resaltarImpreso(): void
    {
        $this->requirePermiso('eventos.ver');
        if (!Auth::esAdmin() || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->json(['ok' => false], 403);
        }
        $this->validarCsrf();

        $ids = array_filter(array_map('intval', explode(',', $this->postStr('ids'))));
        $this->modelo->resaltarImpreso($ids, $this->postInt('valor') ? 1 : 0);
        $this->json(['ok' => true]);
    }

    private function requireAdminAgenda(): void
    {
        $this->requirePermiso('eventos.ver');
        if (!Auth::esAdmin()) {
            Session::flash('error', 'Solo el administrador cambia los textos de la agenda.');
            $this->redirect(url_admin('eventos'));
            exit;
        }
    }

    public function importar(): void
    {
        $this->requireImportar();

        $resultado = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->validarCsrf();
            Session::delete('agenda_importar');
            $contenido = $this->leerCsvImportar();
            if ($contenido !== null) {
                $resultado = ImportadorAgenda::analizar(
                    $contenido,
                    (new PastoralModel())->paraSelector(),
                    (new CentroModel())->activos(),
                    $this->modelo->paraImportar()
                );
                if ($resultado['error_archivo'] === null && empty($resultado['conteo']['error'])) {
                    Session::set('agenda_importar', $resultado['filas']);
                }
            }
        }

        $this->render('eventos/importar', [
            'titulo'    => 'Importar agenda',
            'resultado' => $resultado,
        ]);
    }

    public function importarConfirmar(): void
    {
        $this->requireImportar();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('eventos', 'importar'));
            return;
        }
        $this->validarCsrf();

        $revisado = Session::get('agenda_importar');
        $publicar = $this->postStr('publicar');
        if (!Auth::esAdmin() && $publicar === '1') {
            $publicar = '0';   // sin autorización del administrador no se publica
        }
        $lineas   = array_flip(array_map('intval', explode(',', $this->postStr('lineas'))));
        Session::delete('agenda_importar');
        if (!is_array($revisado) || !in_array($publicar, ['0', '1'], true)) {
            Session::flash('error', 'No hay un archivo revisado para guardar. Súbelo de nuevo.');
            $this->redirect(url_admin('eventos', 'importar'));
            return;
        }

        $elegidas = array_values(array_filter($revisado, static fn (array $f): bool =>
            in_array($f['estado'], ['nuevo', 'parecido', 'revisar'], true) && isset($lineas[$f['linea']])));
        if (!$elegidas) {
            Session::flash('error', 'No elegiste ninguna actividad.');
            $this->redirect(url_admin('eventos', 'importar'));
            return;
        }

        set_time_limit(300);
        $usuario = (int) Auth::usuario()['id'];
        [$creados, $omitidos, $ids] = $this->modelo->importar($elegidas, (int) $publicar, $usuario);
        $avisos = new NotificacionModel();
        $avisos->avisar('nuevo', $ids, $usuario);
        if ($publicar === '1') {
            $avisos->avisar('publicado', $ids, $usuario);
        }

        $como = $publicar === '1' ? 'publicadas' : 'como borrador';
        $this->auditoria('importar', 'eventos', 0, "{$creados} actividades {$como} desde CSV");
        Session::flash('success', "Se importaron {$creados} actividades {$como}."
            . ($omitidos ? " Se omitieron {$omitidos} que ya estaban." : ''));
        $this->redirect(url_admin('eventos', '', ['anio' => (int) substr($elegidas[0]['fecha'], 0, 4)]));
    }

    /** Lee el CSV subido. Devuelve null y avisa si el archivo no sirve. */
    private function leerCsvImportar(): ?string
    {
        $archivo = $_FILES['archivo'] ?? null;
        if (!is_array($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Session::flash('error', 'Elige un archivo CSV.');
            return null;
        }
        if (($archivo['size'] ?? 0) > ImportadorAgenda::TAMANO_MAXIMO
            || !in_array(strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true)) {
            Session::flash('error', 'El archivo debe ser un .csv de hasta 512 KB.');
            return null;
        }
        $contenido = file_get_contents($archivo['tmp_name']);
        return $contenido === false ? null : $contenido;
    }

    private function procesarImagen(?string $actual): ?string
    {
        if (!empty($_POST['imagen_quitar'])) {
            Upload::borrar($actual);
            return null;
        }
        return Upload::imagen('imagen', 'eventos', 'evento', $actual);
    }

    /**
     * La imagen de la copia: la que se suba en el formulario, ninguna si se
     * marcó «Quitar», o si no, una copia del archivo del original —nunca el
     * mismo archivo, porque borrar o cambiar la imagen de uno se llevaría la
     * del otro—. El archivo del original no se toca en ningún caso.
     */
    private function imagenDeDuplicado(array $original): ?string
    {
        if (!empty($_POST['imagen_quitar'])) {
            return null;
        }
        $subida = Upload::imagen('imagen', 'eventos', 'evento', null);
        if ($subida !== null) {
            return $subida;
        }
        if (empty($original['imagen'])) {
            return null;
        }
        $copia = Upload::copiar($original['imagen'], 'eventos', 'evento');
        if ($copia === null) {
            throw new RuntimeException('no se pudo copiar la del evento original.');
        }
        return $copia;
    }

    private function scriptEditor(): string
    {
        return '<script src="' . e(url_activo_versionado('assets/js/editor.js')) . '"></script>';
    }
}
