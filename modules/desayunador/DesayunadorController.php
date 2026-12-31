<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/core/Calendario.php';
require_once BASE_PATH . '/modules/desayunador/DesayunadorModel.php';

/**
 * DesayunadorController — Módulo de la pastoral «Cáritas Desayunador»: equipos
 * del equipo pastoral y el calendario de sábados en que cada uno lleva el
 * desayuno a los niños del catecismo de San Pío.
 *
 * Toda acción pasa por acceso() o enviado(), que exigen el permiso y
 * administrar la pastoral.
 */
class DesayunadorController extends Controller
{
    /** Lo más largo que se genera de una vez, en días. */
    private const MAX_DIAS = 371;

    /** Un color por equipo; se reparten según el orden en que se crearon. */
    private const COLORES = ['#002A80', '#b35309', '#2e7d32', '#7b2d8e', '#c0392b',
                             '#00796b', '#8d6e00', '#ad1457', '#455a64', '#5d4037'];

    private DesayunadorModel $modelo;

    public function __construct()
    {
        $this->modelo = new DesayunadorModel();
    }

    // ── Calendario (pantalla principal) ─────────────────────────────────

    public function index(): void
    {
        $pid     = $this->acceso('desayunador.ver');
        $vistas  = ['lista' => 'Lista'] + Calendario::VISTAS;
        $vista   = $this->getStr('vista');
        $vista   = isset($vistas[$vista]) ? $vista : Calendario::VISTA_POR_OMISION;
        $todo    = $this->getStr('ver') === 'todo';

        // Sin fecha pedida se abre donde está el próximo desayuno, no en un mes vacío.
        $proximo = $this->modelo->turnos($pid, date('Y-m-d'))[0] ?? null;
        $ancla   = $this->fecha($this->getStr('fecha'))
                ?? new DateTimeImmutable($proximo['fecha'] ?? 'today');
        // La vista de día va de sábado en sábado.
        if ($vista === 'dia' && $ancla->format('N') !== '6') {
            $ancla = $ancla->modify('next saturday');
        }

        if ($vista === 'lista') {
            [$desde, $hasta] = [$todo ? '1000-01-01' : date('Y-m-01'), '9999-12-31'];
        } else {
            [$desde, $hasta] = Calendario::limites($vista, $ancla);
        }

        $equipos = $this->modelo->equipos($pid);
        $ids     = array_map('intval', array_column($equipos, 'id'));
        sort($ids);
        $colores = [];
        foreach ($ids as $i => $id) {
            $colores[$id] = self::COLORES[$i % count(self::COLORES)];
        }

        $turnos = $this->modelo->turnos($pid, $desde, $hasta);
        $items  = [];
        foreach ($turnos as $turno) {
            $items[] = $turno + [
                'fecha_inicio' => $turno['fecha'],
                'fecha_fin'    => null,
                'todo_el_dia'  => 1,
                'titulo'       => $turno['equipo'] ?? 'No hay desayuno',
                'color'        => $colores[(int) $turno['equipo_id']] ?? '#8a8f98',
            ];
        }
        $porDia = Calendario::repartirPorDia($items, $desde, $hasta);

        // Cada dirección lleva la vista y la fecha; la de día salta semanas enteras.
        $url     = static fn (string $v, DateTimeImmutable $f): string
            => url_admin('desayunador', '', ['vista' => $v, 'fecha' => $f->format('Y-m-d')]);
        $mover   = static fn (int $paso): DateTimeImmutable
            => Calendario::desplazar($vista === 'dia' ? 'semana' : $vista, $ancla, $paso);

        $this->render('desayunador/calendario', [
            'titulo'      => 'Cáritas Desayunador',
            'vista'       => $vista,
            'vistas'      => $vistas,
            'ancla'       => $ancla,
            'desde'       => $desde,
            'hasta'       => $hasta,
            'todo'        => $todo,
            'turnos'      => $turnos,
            'porDia'      => $porDia,
            'colores'     => $colores,
            'equipos'     => $equipos,
            'integrantes' => $this->modelo->integrantes($pid),
            'proximo'     => $proximo ? (int) $proximo['id'] : null,
            'irA'         => $url,
            'periodo'     => $vista === 'lista' ? null : Calendario::titulo($vista, $ancla),
            'urlAnterior' => $vista === 'lista' ? null : $url($vista, $mover(-1)),
            'urlSiguiente' => $vista === 'lista' ? null : $url($vista, $mover(1)),
        ]);
    }

    /** Reparte los sábados entre los equipos activos, por turnos. */
    public function generar(): void
    {
        $volver = url_admin('desayunador');
        $pid    = $this->enviado('desayunador.crear', $volver);

        $desde = $this->fecha($this->postStr('desde'));
        $hasta = $this->fecha($this->postStr('hasta'));
        if (!$desde || !$hasta || $hasta < $desde) {
            $this->fallo('Revisa las fechas: la final no puede ser anterior a la inicial.', $volver);
        }
        if ($desde->diff($hasta)->days > self::MAX_DIAS) {
            $this->fallo('Genera como máximo un año a la vez.', $volver);
        }
        $rotan = array_values(array_map('intval', array_column(
            array_filter($this->modelo->equipos($pid), static fn (array $e): bool => (bool) $e['activo']), 'id'
        )));
        if (!$rotan) {
            $this->fallo('Primero crea al menos un equipo activo.', $volver);
        }

        // Empieza con el equipo elegido o, si no, con el que sigue al último que sirvió.
        $posicion = array_search($this->postInt('empieza'), $rotan, true);
        if ($posicion === false) {
            $ultimo   = $this->modelo->ultimoEquipoAntesDe($pid, $desde->format('Y-m-d'));
            $anterior = $ultimo === null ? false : array_search($ultimo, $rotan, true);
            $posicion = $anterior === false ? 0 : $anterior + 1;
        }

        $ya = [];
        foreach ($this->modelo->turnos($pid, $desde->format('Y-m-d'), $hasta->format('Y-m-d')) as $t) {
            $ya[$t['fecha']] = $t;
        }
        $reemplazar = (bool) $this->postBool('reemplazar');
        $puestos    = 0;

        for ($dia = $desde->format('N') === '6' ? $desde : $desde->modify('next saturday');
             $dia <= $hasta; $dia = $dia->modify('+7 days')) {
            $fecha     = $dia->format('Y-m-d');
            $existente = $ya[$fecha] ?? null;

            // Un sábado marcado sin desayuno se respeta siempre y no gasta turno.
            if ($existente && $existente['equipo_id'] === null) {
                continue;
            }
            if ($existente && !$reemplazar) {
                // La rotación continúa desde quien ya estaba puesto.
                $suyo = array_search((int) $existente['equipo_id'], $rotan, true);
                if ($suyo !== false) {
                    $posicion = $suyo + 1;
                }
                continue;
            }
            $this->modelo->ponerTurno($pid, $fecha, $rotan[$posicion % count($rotan)], $existente['nota'] ?? null);
            $posicion++;
            $puestos++;
        }

        $this->auditoria('crear', 'desayunador_turnos', 0,
            "Calendario del {$desde->format('Y-m-d')} al {$hasta->format('Y-m-d')}: {$puestos} sábados");
        $this->listo($puestos
            ? "Listo: {$puestos} sábados repartidos."
            : 'No había sábados por llenar en esas fechas.', $volver);
    }

    public function turnoGuardar(): void
    {
        $volver = url_admin('desayunador');
        $pid    = $this->enviado('desayunador.editar', $volver);
        $turno  = $this->modelo->turno($this->postInt('id'), $pid);
        if (!$turno) {
            $this->fallo('No encontramos ese sábado.', $volver);
        }
        $equipoId = $this->postIntONull('equipo_id') ?: null;
        if ($equipoId !== null && !$this->modelo->equipo($equipoId, $pid)) {
            $this->fallo('No encontramos ese equipo.', $volver);
        }
        $this->modelo->actualizarTurno((int) $turno['id'], $equipoId, mb_substr($this->postStr('nota'), 0, 160) ?: null);
        $this->auditoria('editar', 'desayunador_turnos', (int) $turno['id'], 'Sábado ' . $turno['fecha']);
        Session::flash('success', 'Sábado actualizado.');
        $this->redirectBack($volver);
    }

    public function turnoEliminar(): void
    {
        $volver = url_admin('desayunador');
        $pid    = $this->enviado('desayunador.eliminar', $volver);
        $turno  = $this->modelo->turno($this->postInt('id'), $pid);
        if (!$turno) {
            $this->fallo('No encontramos ese sábado.', $volver);
        }
        $this->modelo->eliminarTurno((int) $turno['id']);
        $this->auditoria('eliminar', 'desayunador_turnos', (int) $turno['id'], 'Sábado ' . $turno['fecha']);
        Session::flash('success', 'Sábado quitado del calendario.');
        $this->redirectBack($volver);
    }

    /** Hoja para imprimir o mandar como PDF. */
    public function imprimir(): void
    {
        $pid   = $this->acceso('desayunador.ver');
        $desde = $this->fecha($this->getStr('desde'))?->format('Y-m-d') ?? date('Y-m-01');
        $hasta = $this->fecha($this->getStr('hasta'))?->format('Y-m-d') ?? '9999-12-31';

        $this->renderSinLayout('desayunador/imprimir', [
            'turnos'      => $this->modelo->turnos($pid, $desde, $hasta),
            'integrantes' => $this->modelo->integrantes($pid),
        ]);
    }

    // ── Equipos ─────────────────────────────────────────────────────────

    public function equipos(): void
    {
        $pid = $this->acceso('desayunador.ver');
        $this->render('desayunador/equipos', [
            'titulo'      => 'Cáritas Desayunador — Equipos',
            'equipos'     => $this->modelo->equipos($pid),
            'integrantes' => $this->modelo->integrantes($pid),
            'candidatos'  => $this->modelo->candidatos($pid),
        ]);
    }

    public function equipoGuardar(): void
    {
        $volver = url_admin('desayunador', 'equipos');
        $id     = $this->postInt('id');
        $pid    = $this->enviado($id ? 'desayunador.editar' : 'desayunador.crear', $volver);
        if ($id && !$this->modelo->equipo($id, $pid)) {
            $this->fallo('No encontramos ese equipo.', $volver);
        }
        $nombre = mb_substr($this->postStr('nombre'), 0, 100);
        if ($nombre === '') {
            $this->fallo('El equipo necesita un nombre.', $volver);
        }
        $personas = array_filter(array_map('intval', (array) ($_POST['personas'] ?? [])));

        $nuevoId = $this->modelo->guardarEquipo($id, $pid, $nombre, $this->postBool('activo'), $personas);
        $this->auditoria($id ? 'editar' : 'crear', 'desayunador_equipos', $nuevoId, $nombre);
        $this->listo($id ? 'Equipo actualizado.' : 'Equipo creado.', $volver);
    }

    /** Las flechas: cambian el lugar del equipo en la rotación. */
    public function equipoMover(): void
    {
        $volver = url_admin('desayunador', 'equipos');
        $pid    = $this->enviado('desayunador.editar', $volver);
        $equipo = $this->modelo->equipo($this->postInt('id'), $pid);
        if (!$equipo) {
            $this->fallo('No encontramos ese equipo.', $volver);
        }
        $this->modelo->moverEquipo((int) $equipo['id'], $pid, $this->postStr('hacia') === 'arriba' ? -1 : 1);
        $this->auditoria('editar', 'desayunador_equipos', (int) $equipo['id'], 'Cambio de orden: ' . $equipo['nombre']);
        $this->redirect($volver);
    }

    public function equipoEliminar(): void
    {
        $volver = url_admin('desayunador', 'equipos');
        $pid    = $this->enviado('desayunador.eliminar', $volver);
        $equipo = $this->modelo->equipo($this->postInt('id'), $pid);
        if (!$equipo) {
            $this->fallo('No encontramos ese equipo.', $volver);
        }
        if ($this->modelo->equipoTieneSabados((int) $equipo['id'])) {
            $this->fallo('No se puede eliminar: tiene sábados en el calendario. Márcalo como inactivo o cambia esos sábados.', $volver);
        }
        $this->modelo->eliminarEquipo((int) $equipo['id']);
        $this->auditoria('eliminar', 'desayunador_equipos', (int) $equipo['id'], $equipo['nombre']);
        $this->listo('Equipo eliminado.', $volver);
    }

    // ── Privados ────────────────────────────────────────────────────────

    private function fecha(string $valor): ?DateTimeImmutable
    {
        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
        return $dt && $dt->format('Y-m-d') === $valor ? $dt : null;
    }

    /** Exige el permiso y administrar el Desayunador; devuelve el id de su pastoral. */
    private function acceso(string $permiso): int
    {
        $this->requirePermiso($permiso);
        $pastoralId = $this->modelo->pastoralId();
        if ($pastoralId === null) {
            $this->fallo('Todavía no existe la pastoral "Cáritas Desayunador". Créala primero desde Pastorales.', url_admin('pastorales'));
        }
        if (!Auth::puedeSobrePastoral($pastoralId)) {
            $this->fallo('No administras la pastoral de Cáritas Desayunador.', url_admin('panel'));
        }
        return $pastoralId;
    }

    /** acceso() para lo que llega por formulario: además POST y token. */
    private function enviado(string $permiso, string $volver): int
    {
        $pastoralId = $this->acceso($permiso);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect($volver);
        }
        $this->validarCsrf();
        return $pastoralId;
    }

    private function fallo(string $mensaje, string $url): never
    {
        Session::flash('error', $mensaje);
        $this->redirect($url);
        exit;
    }

    private function listo(string $mensaje, string $url): never
    {
        Session::flash('success', $mensaje);
        $this->redirect($url);
        exit;
    }
}
