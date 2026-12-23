<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/modules/mesc/MescModel.php';
require_once BASE_PATH . '/modules/mesc/ImportadorTurnos.php';
require_once BASE_PATH . '/modules/personas/PersonaModel.php';
require_once BASE_PATH . '/core/CambiosTurnoAcciones.php';
require_once BASE_PATH . '/core/EnlacePersonalAcciones.php';

/**
 * MescController — Exclusivo de la pastoral "Ministro Extraordinario de la
 * Sagrada Comunión": ninguna acción muestra ni acepta otra pastoral.
 * pastoralIdOFallar() resuelve esa única pastoral y corta el flujo con un
 * mensaje claro si todavía no existe o el usuario no tiene alcance sobre
 * ella (revisión de módulos: antes ofrecía un selector con cualquier
 * pastoral que administrara el usuario —incluyendo pastorales genéricas sin
 * nada que ver con MESC—, igual que se corrigió antes en Catequesis y
 * Proclamadores, que habían copiado ese mismo patrón).
 */
class MescController extends Controller
{
    use CambiosTurnoAcciones;
    use EnlacePersonalAcciones;

    private MescModel $modelo;

    public function __construct()
    {
        $this->modelo = new MescModel();
    }

    public function index(): void
    {
        $this->requirePermiso('mesc.ver');

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $filtro = in_array($this->getStr('filtro'), ['activas', 'inactivas'], true)
            ? $this->getStr('filtro') : 'activas';

        $this->render('mesc/lista', [
            'titulo'  => 'MESC — Visitas a enfermos',
            'listado' => $this->modelo->listar(max(1, $this->getInt('pagina', 1)), $filtro, $pastoralId),
            'filtro'  => $filtro,
        ]);
    }

    public function nueva(): void
    {
        $this->requirePermiso('mesc.crear');

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $this->render('mesc/form', [
            'titulo'      => 'Nueva visita',
            'visita'      => null,
            'pastoralId'  => $pastoralId,
            'scriptExtra' => $this->scriptMapa(),
        ]);
    }

    public function editar(): void
    {
        $this->requirePermiso('mesc.editar');

        $visita = $this->modelo->porId($this->getInt('id'));
        if (!$visita) {
            Session::flash('error', 'No encontramos esa visita.');
            $this->redirect(url_admin('mesc'));
            return;
        }
        $this->requireAlcancePastoral((int) $visita['pastoral_id']);

        $this->render('mesc/form', [
            'titulo'      => $visita['nombre_enfermo'],
            'visita'      => $visita,
            'pastoralId'  => (int) $visita['pastoral_id'],
            'scriptExtra' => $this->scriptMapa(),
        ]);
    }

    public function guardar(): void
    {
        $id       = $this->postInt('id');
        $existente = $id ? $this->modelo->porId($id) : null;

        $this->requirePermiso($existente ? 'mesc.editar' : 'mesc.crear');
        if ($existente) {
            $this->requireAlcancePastoral((int) $existente['pastoral_id']);
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc'));
            return;
        }
        $this->validarCsrf();

        $pastoralId = $existente ? (int) $existente['pastoral_id'] : $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $nombreEnfermo = $this->postStr('nombre_enfermo');
        $direccion     = $this->postStr('direccion');

        if ($nombreEnfermo === '' || $direccion === '') {
            Session::flash('error', 'La visita necesita el nombre del enfermo y una dirección.');
            $this->redirect($id ? url_admin('mesc', 'editar', ['id' => $id]) : url_admin('mesc', 'nueva'));
            return;
        }
        // Los dos teléfonos de la visita: el de la casa y el de quien la pidió.
        // Aquí importa más que en otras partes —de este dato depende avisar que
        // se va en camino— y es el único formulario con dos a la vez.
        if (!telefono_valido($this->postStr('telefono')) || !telefono_valido($this->postStr('solicitante_telefono'))) {
            Session::flash('error', 'Alguno de los dos teléfonos no tiene un formato válido. ' . TELEFONO_FORMATO);
            $this->redirect($id ? url_admin('mesc', 'editar', ['id' => $id]) : url_admin('mesc', 'nueva'));
            return;
        }

        $lat = $this->postStr('latitud');
        $lng = $this->postStr('longitud');

        $datos = [
            'pastoral_id'            => $pastoralId,
            'nombre_enfermo'         => $nombreEnfermo,
            'direccion'              => $direccion,
            'latitud'                => $lat !== '' ? (float) $lat : null,
            'longitud'               => $lng !== '' ? (float) $lng : null,
            'telefono'               => $this->postStr('telefono') ?: null,
            'solicitante_nombre'     => $this->postStr('solicitante_nombre') ?: null,
            'solicitante_parentesco' => $this->postStr('solicitante_parentesco') ?: null,
            'solicitante_telefono'   => $this->postStr('solicitante_telefono') ?: null,
            'notas'                  => $this->postStr('notas') ?: null,
            'activo'                 => $this->postBool('activo'),
        ];

        if ($existente) {
            $this->modelo->actualizar($id, $datos);
            $this->auditoria('editar', 'mesc_visitas', $id, $nombreEnfermo);
            Session::flash('success', 'Visita actualizada.');
        } else {
            $id = $this->modelo->crear($datos, (int) Auth::usuario()['id']);
            $this->auditoria('crear', 'mesc_visitas', $id, $nombreEnfermo);
            Session::flash('success', 'Visita registrada.');
        }

        $this->redirect(url_admin('mesc'));
    }

    public function eliminar(): void
    {
        $this->requirePermiso('mesc.eliminar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc'));
            return;
        }
        $this->validarCsrf();

        $id     = $this->postInt('id');
        $visita = $this->modelo->porId($id);
        if ($visita) {
            $this->requireAlcancePastoral((int) $visita['pastoral_id']);
            $this->modelo->eliminar($id);
            $this->auditoria('eliminar', 'mesc_visitas', $id, $visita['nombre_enfermo']);
            Session::flash('success', 'Visita eliminada.');
        }

        $this->redirect(url_admin('mesc'));
    }

    // ── Rutas ────────────────────────────────────────────────────────────

    public function rutas(): void
    {
        $this->requirePermiso('mesc.ver');

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $this->render('mesc/rutas_lista', [
            'titulo' => 'Rutas de visita',
            'rutas'  => $this->modelo->rutasDe($pastoralId),
        ]);
    }

    public function rutaNueva(): void
    {
        $this->requirePermiso('mesc.crear');

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $this->render('mesc/ruta_nueva', [
            'titulo'  => 'Generar ruta de visitas',
            'visitas' => $this->modelo->activasPara($pastoralId),
        ]);
    }

    public function rutaGenerar(): void
    {
        $this->requirePermiso('mesc.crear');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'rutas'));
            return;
        }
        $this->validarCsrf();

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $idsElegidos = array_values(array_unique(array_map('intval',
            array_filter((array) ($_POST['visitas'] ?? []), 'is_numeric')
        )));
        if (!$idsElegidos) {
            Session::flash('error', 'Elige al menos una visita para generar la ruta.');
            $this->redirect(url_admin('mesc', 'ruta_nueva'));
            return;
        }

        // Revalidado contra las visitas reales de la pastoral: nunca se confía en qué IDs venían marcados en el POST.
        $disponibles = $this->modelo->activasPara($pastoralId);
        $porId       = [];
        foreach ($disponibles as $visita) {
            $porId[(int) $visita['id']] = $visita;
        }
        $visitas = [];
        foreach ($idsElegidos as $id) {
            if (isset($porId[$id])) {
                $visitas[] = $porId[$id];
            }
        }
        if (!$visitas) {
            Session::flash('error', 'Esas visitas ya no están disponibles.');
            $this->redirect(url_admin('mesc', 'ruta_nueva'));
            return;
        }

        $origen = $this->origenParroquia();
        $ordenadas = $this->modelo->ordenSugerido($visitas, $origen);
        $idsEnOrden = array_map(static fn (array $v): int => (int) $v['id'], $ordenadas);

        $nombre = $this->postStr('nombre') ?: ('Ruta del ' . fecha_larga(date('Y-m-d')));
        $rutaId = $this->modelo->crearRuta($pastoralId, $nombre, $idsEnOrden, (int) Auth::usuario()['id']);
        $this->auditoria('crear', 'mesc_rutas', $rutaId, $nombre);

        Session::flash('success', 'Ruta generada con ' . count($idsEnOrden) . ' visita(s). Puedes reordenarla antes de exportarla.');
        $this->redirect(url_admin('mesc', 'ruta_editar', ['id' => $rutaId]));
    }

    public function rutaEditar(): void
    {
        $this->requirePermiso('mesc.ver');

        $ruta = $this->modelo->rutaPorId($this->getInt('id'));
        if (!$ruta) {
            Session::flash('error', 'No encontramos esa ruta.');
            $this->redirect(url_admin('mesc', 'rutas'));
            return;
        }
        $this->requireAlcancePastoral((int) $ruta['pastoral_id']);

        $this->render('mesc/ruta_editar', [
            'titulo'  => $ruta['nombre'],
            'ruta'    => $ruta,
            'visitas' => $this->modelo->visitasDeRuta((int) $ruta['id']),
        ]);
    }

    public function rutaReordenar(): void
    {
        $this->requirePermiso('mesc.crear');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'rutas'));
            return;
        }
        $this->validarCsrf();

        $rutaId = $this->postInt('ruta_id');
        $ruta   = $this->modelo->rutaPorId($rutaId);
        if (!$ruta) {
            $this->redirect(url_admin('mesc', 'rutas'));
            return;
        }
        $this->requireAlcancePastoral((int) $ruta['pastoral_id']);

        $ordenPorVisitaId = [];
        foreach ((array) ($_POST['orden'] ?? []) as $visitaId => $orden) {
            if (is_numeric($visitaId) && is_numeric($orden)) {
                $ordenPorVisitaId[(int) $visitaId] = (int) $orden;
            }
        }
        $this->modelo->reordenarRuta($rutaId, $ordenPorVisitaId);
        Session::flash('success', 'Orden actualizado.');

        $this->redirect(url_admin('mesc', 'ruta_editar', ['id' => $rutaId]));
    }

    public function rutaExportar(): void
    {
        $this->requirePermiso('mesc.ver');

        $ruta = $this->modelo->rutaPorId($this->getInt('id'));
        if (!$ruta) {
            $this->redirect(url_admin('mesc', 'rutas'));
            return;
        }
        $this->requireAlcancePastoral((int) $ruta['pastoral_id']);

        $visitas = $this->modelo->visitasDeRuta((int) $ruta['id']);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . Slug::generar($ruta['nombre']) . '.csv"');
        echo "\xEF\xBB\xBF"; // BOM: para que Excel abra el UTF-8 sin destrozar los acentos.

        $salida = fopen('php://output', 'w');
        fputcsv($salida, ['Orden', 'Enfermo', 'Dirección', 'Teléfono', 'Solicitante', 'Parentesco', 'Tel. solicitante', 'Notas']);
        foreach ($visitas as $i => $visita) {
            fputcsv($salida, [
                $i + 1,
                $visita['nombre_enfermo'],
                $visita['direccion'],
                $visita['telefono'],
                $visita['solicitante_nombre'],
                $visita['solicitante_parentesco'],
                $visita['solicitante_telefono'],
                $visita['notas'],
            ]);
        }
        fclose($salida);
        exit;
    }

    public function rutaEliminar(): void
    {
        $this->requirePermiso('mesc.eliminar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'rutas'));
            return;
        }
        $this->validarCsrf();

        $id   = $this->postInt('id');
        $ruta = $this->modelo->rutaPorId($id);
        if ($ruta) {
            $this->requireAlcancePastoral((int) $ruta['pastoral_id']);
            $this->modelo->eliminarRuta($id);
            $this->auditoria('eliminar', 'mesc_rutas', $id, $ruta['nombre']);
            Session::flash('success', 'Ruta eliminada.');
        }

        $this->redirect(url_admin('mesc', 'rutas'));
    }

    // ── Ministros ────────────────────────────────────────────────────────

    public function ministros(): void
    {
        $this->requirePermiso('mesc.ver');

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $ministros = $this->modelo->ministros($pastoralId);
        $this->render('mesc/ministros_lista', [
            'titulo'     => 'Ministros MESC',
            'pastoralId' => $pastoralId,
            'ministros'  => $ministros,
            'personas'   => (new PersonaModel())->paraSelector(),
            // Cómo va el enlace personal de cada uno (core/EnlacePersonal.php).
            'enlaces'    => (new EnlacePersonal())->estados(array_column($ministros, 'persona_id')),
        ]);
    }

    public function ministroGuardar(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'ministros'));
            return;
        }
        $this->validarCsrf();

        $id        = $this->postInt('id');
        $existente = $id ? $this->modelo->ministroPorId($id) : null;
        $this->requirePermiso($existente ? 'mesc.editar' : 'mesc.crear');

        $pastoralId = $existente ? (int) $existente['pastoral_id'] : $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }
        $this->requireAlcancePastoral($pastoralId);

        // El ministro se elige del equipo pastoral, pero su `nombre` NO se toma
        // de la ficha: es el nombre corto con el que se le conoce en el
        // calendario de turnos —«Zulema», «Tino»—, donde no cabe el nombre
        // completo, y es la clave con la que se le reconoce al capturar un
        // calendario que venga de fuera. Por eso se guarda siempre, aunque
        // haya persona vinculada, y sincronizarPersonal() tampoco lo pisa. Lo
        // que sí manda la ficha es el teléfono, que no tiene esa doble vida.
        $personaId = $this->postIntONull('persona_id');
        $persona   = $personaId ? (new PersonaModel())->porId($personaId) : null;
        if (!$persona) {
            $personaId = null;
        }

        $nombre   = $this->postStr('nombre');
        $telefono = $persona ? $persona['telefono'] : ($this->postStr('telefono') ?: null);

        // Sin nombre corto, el primero de su ficha es el default razonable:
        // «Zulema Maria Alavrez Andrade» → «Zulema», que es justo la forma en
        // que están capturados los demás.
        if ($nombre === '' && $persona) {
            $nombre = strtok(trim((string) $persona['nombre']), ' ') ?: (string) $persona['nombre'];
        }

        if ($nombre === '') {
            Session::flash('error', 'El ministro necesita un nombre corto, o elige a alguien del equipo pastoral.');
            $this->redirect(url_admin('mesc', 'ministros'));
            return;
        }
        // Solo lo escrito a mano: con ficha vinculada, el teléfono viene de
        // ella y ya se validó al guardarla.
        if (!$persona && !telefono_valido($this->postStr('telefono'))) {
            Session::flash('error', 'El teléfono no tiene un formato válido. ' . TELEFONO_FORMATO);
            $this->redirect(url_admin('mesc', 'ministros'));
            return;
        }

        $datos = [
            'pastoral_id' => $pastoralId,
            'persona_id'  => $personaId,
            'nombre'      => $nombre,
            'telefono'    => $telefono,
            'activo'      => $this->postBool('activo'),
        ];

        if ($existente) {
            $this->modelo->actualizarMinistro($id, $datos);
            $this->auditoria('editar', 'mesc_ministros', $id, $nombre);
            Session::flash('success', 'Ministro actualizado.');
        } else {
            $id = $this->modelo->crearMinistro($datos);
            $this->auditoria('crear', 'mesc_ministros', $id, $nombre);
            Session::flash('success', 'Ministro agregado.');
        }

        $this->redirect(url_admin('mesc', 'ministros'));
    }

    public function ministroEliminar(): void
    {
        $this->requirePermiso('mesc.eliminar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'ministros'));
            return;
        }
        $this->validarCsrf();

        $id       = $this->postInt('id');
        $ministro = $this->modelo->ministroPorId($id);
        if ($ministro) {
            $this->requireAlcancePastoral((int) $ministro['pastoral_id']);
            $this->modelo->eliminarMinistro($id);
            $this->auditoria('eliminar', 'mesc_ministros', $id, $ministro['nombre']);
            Session::flash('success', 'Ministro eliminado.');
        }

        $this->redirect(url_admin('mesc', 'ministros'));
    }

    // ── Turnos ───────────────────────────────────────────────────────────

    public function turnos(): void
    {
        $this->requirePermiso('mesc.ver');

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $anio = $this->getInt('anio', (int) date('Y'));
        $mes  = $this->getInt('mes', (int) date('n'));
        if ($mes < 1 || $mes > 12) { $mes = (int) date('n'); }
        if ($anio < 2000 || $anio > 2100) { $anio = (int) date('Y'); }

        $mesAnterior   = $mes === 1 ? 12 : $mes - 1;
        $anioAnterior  = $mes === 1 ? $anio - 1 : $anio;
        $mesSiguiente  = $mes === 12 ? 1 : $mes + 1;
        $anioSiguiente = $mes === 12 ? $anio + 1 : $anio;

        $ministro = $this->ministroPedido($pastoralId);
        $filtro   = $ministro ? ['ministro' => (int) $ministro['id']] : [];

        $turnosDelMes = $this->modelo->turnosDelMes($anio, $mes, $pastoralId, $ministro ? (int) $ministro['id'] : null);

        $this->render('mesc/turnos', [
            'titulo'          => 'Calendario de turnos',
            'anio'            => $anio,
            'mes'             => $mes,
            'nombreMes'       => $this->nombreMes($mes) . ' ' . $anio,
            'semanas'         => $this->construirCalendarioTurnos($anio, $mes, $turnosDelMes),
            'ministros'       => $this->modelo->ministros($pastoralId),
            'ministro'        => $ministro,
            'totalTurnos'     => count(array_filter($turnosDelMes, static fn (array $t): bool => !$t['cedido'])),
            'urlCambios'      => url_admin('mesc', 'cambios', ['anio' => $anio, 'mes' => $mes]),
            'urlMesAnterior'  => url_admin('mesc', 'turnos', ['anio' => $anioAnterior, 'mes' => $mesAnterior] + $filtro),
            'urlMesSiguiente' => url_admin('mesc', 'turnos', ['anio' => $anioSiguiente, 'mes' => $mesSiguiente] + $filtro),
            'urlImprimir'     => url_admin('mesc', 'turnos_imprimir', ['anio' => $anio, 'mes' => $mes] + $filtro),
            'urlSinFiltro'    => url_admin('mesc', 'turnos', ['anio' => $anio, 'mes' => $mes]),
        ]);
    }

    /**
     * El calendario del mes en hoja aparte, con los nombres cortos de cada
     * ministro a la vista: es el formato que se reparte impreso o se comparte
     * como imagen, y el que hasta ahora se armaba a mano fuera del sistema.
     *
     * Página independiente sin el layout del panel, igual que la vista de
     * impresión del organigrama (NosotrosController::organigramaImprimir()):
     * sin librería de PDF ni de imagen —el proyecto no admite dependencias en
     * el servidor—, se imprime, se guarda como PDF o se captura con el propio
     * navegador.
     */
    public function turnosImprimir(): void
    {
        $this->requirePermiso('mesc.ver');

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $anio = $this->getInt('anio', (int) date('Y'));
        $mes  = $this->getInt('mes', (int) date('n'));
        if ($mes < 1 || $mes > 12) { $mes = (int) date('n'); }
        if ($anio < 2000 || $anio > 2100) { $anio = (int) date('Y'); }

        $ministro = $this->ministroPedido($pastoralId);
        $filtro   = $ministro ? ['ministro' => (int) $ministro['id']] : [];

        // En la hoja personal, solo donde sirve: los turnos que cedió ya no son
        // suyos, y en papel no hay forma de tacharlos sin que confundan.
        $turnosDelMes = array_filter(
            $this->modelo->turnosDelMes($anio, $mes, $pastoralId, $ministro ? (int) $ministro['id'] : null),
            static fn (array $t): bool => !$t['cedido']
        );

        $this->renderSinLayout('mesc/turnos_imprimir', [
            'nombreMes'  => $this->nombreMes($mes) . ' ' . $anio,
            'semanas'    => $this->construirCalendarioTurnos($anio, $mes, $turnosDelMes),
            'ministro'   => $ministro,
            'urlVolver'  => url_admin('mesc', 'turnos', ['anio' => $anio, 'mes' => $mes] + $filtro),
        ]);
    }

    public function turnoNuevo(): void
    {
        $this->requirePermiso('mesc.crear');

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $this->render('mesc/turno_form', [
            'titulo'           => 'Nuevo turno',
            'turno'            => null,
            'pastoralId'       => $pastoralId,
            'ministrosActivos' => $this->modelo->ministrosActivos($pastoralId),
            'asignados'        => [],
            'fechaSugerida'    => $this->getStr('fecha'),
            'colores'          => $this->modelo->coloresLiturgicos(),
        ]);
    }

    public function turnoEditar(): void
    {
        $this->requirePermiso('mesc.editar');

        $turno = $this->modelo->turnoPorId($this->getInt('id'));
        if (!$turno) {
            Session::flash('error', 'No encontramos ese turno.');
            $this->redirect(url_admin('mesc', 'turnos'));
            return;
        }
        $this->requireAlcancePastoral((int) $turno['pastoral_id']);

        $this->render('mesc/turno_form', [
            'titulo'           => $turno['descripcion'],
            'turno'            => $turno,
            'pastoralId'       => (int) $turno['pastoral_id'],
            'ministrosActivos' => $this->modelo->ministrosActivos((int) $turno['pastoral_id']),
            'asignados'        => array_map(
                static fn (array $m): int => (int) $m['id'],
                $this->modelo->ministrosDeTurno((int) $turno['id'])
            ),
            'fechaSugerida'    => '',
            'colores'          => $this->modelo->coloresLiturgicos(),
            'turnoRol'         => $this->modelo->turnoConRol((int) $turno['id'], (int) $turno['pastoral_id']),
            'cambiosTurno'     => $this->modelo->cambiosDeTurno((int) $turno['id']),
        ]);
    }

    public function turnoGuardar(): void
    {
        $id        = $this->postInt('id');
        $existente = $id ? $this->modelo->turnoPorId($id) : null;

        $this->requirePermiso($existente ? 'mesc.editar' : 'mesc.crear');
        if ($existente) {
            $this->requireAlcancePastoral((int) $existente['pastoral_id']);
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'turnos'));
            return;
        }
        $this->validarCsrf();

        $pastoralId = $existente ? (int) $existente['pastoral_id'] : $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $fecha       = $this->postStr('fecha');
        $descripcion = $this->postStr('descripcion');
        if ($fecha === '' || $descripcion === '') {
            Session::flash('error', 'El turno necesita fecha y descripción.');
            $this->redirect($id ? url_admin('mesc', 'turno_editar', ['id' => $id]) : url_admin('mesc', 'turno_nuevo'));
            return;
        }

        $ministrosDisponibles = $this->modelo->ministrosActivos($pastoralId);
        $idsValidos           = array_map(static fn (array $m): int => (int) $m['id'], $ministrosDisponibles);
        $ministroIds          = array_values(array_intersect(
            array_map('intval', array_filter((array) ($_POST['ministros'] ?? []), 'is_numeric')),
            $idsValidos
        ));

        $colorId = $this->postIntONull('color_liturgico_id');
        if ($colorId !== null && !$this->modelo->colorLiturgicoPorId($colorId)) {
            $colorId = null;
        }

        $datos = [
            'pastoral_id'        => $pastoralId,
            'fecha'              => $fecha,
            'hora'               => $this->postStr('hora') ?: null,
            'descripcion'        => $descripcion,
            'color_liturgico_id' => $colorId,
        ];

        if ($existente) {
            $this->modelo->actualizarTurno($id, $datos, $ministroIds);
            $this->auditoria('editar', 'mesc_turnos', $id, $descripcion);
            Session::flash('success', 'Turno actualizado.');
        } else {
            $id = $this->modelo->crearTurno($datos, $ministroIds, (int) Auth::usuario()['id']);
            $this->auditoria('crear', 'mesc_turnos', $id, $descripcion);
            Session::flash('success', 'Turno registrado.');
        }

        $this->redirect(url_admin('mesc', 'turnos', ['anio' => (int) substr($fecha, 0, 4), 'mes' => (int) substr($fecha, 5, 2)]));
    }

    public function turnoEliminar(): void
    {
        $this->requirePermiso('mesc.eliminar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'turnos'));
            return;
        }
        $this->validarCsrf();

        $id    = $this->postInt('id');
        $turno = $this->modelo->turnoPorId($id);
        if ($turno) {
            $this->requireAlcancePastoral((int) $turno['pastoral_id']);
            $this->modelo->eliminarTurno($id);
            $this->auditoria('eliminar', 'mesc_turnos', $id, $turno['descripcion']);
            Session::flash('success', 'Turno eliminado.');
        }

        $this->redirect(url_admin('mesc', 'turnos'));
    }

    // ── Importar turnos desde CSV ────────────────────────────────────────
    // Dos pasos: el archivo se revisa primero (nada se guarda) y solo al confirmar
    // se escriben los turnos nuevos. Lo revisado queda en la sesión y se usa una vez.

    public function turnosImportar(): void
    {
        $this->requirePermiso('mesc.crear');

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $resultado = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->validarCsrf();
            $contenido = $this->leerCsvImportar();
            if ($contenido !== null) {
                $resultado = ImportadorTurnos::analizar(
                    $contenido,
                    $this->modelo->ministrosActivos($pastoralId),
                    $this->modelo->clavesDeTurnos($pastoralId)
                );
                // Solo se guarda para confirmar si el archivo entero es válido.
                if ($resultado['error_archivo'] === null && $resultado['errores'] === 0 && $resultado['nuevos'] > 0) {
                    Session::set('mesc_importar', ['pastoral_id' => $pastoralId, 'filas' => $resultado['filas']]);
                } else {
                    Session::delete('mesc_importar');
                }
            }
        }

        $this->render('mesc/turnos_importar', [
            'titulo'     => 'Importar turnos',
            'resultado'  => $resultado,
            'pastoralId' => $pastoralId,
        ]);
    }

    public function turnosImportarConfirmar(): void
    {
        $this->requirePermiso('mesc.crear');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'turnos_importar'));
            return;
        }
        $this->validarCsrf();

        $pastoralId = $this->pastoralIdOFallar();
        if ($pastoralId === null) {
            return;
        }

        $revisado = Session::get('mesc_importar');
        Session::delete('mesc_importar');
        if (!is_array($revisado) || ($revisado['pastoral_id'] ?? null) !== $pastoralId) {
            Session::flash('error', 'No hay un archivo revisado para guardar. Súbelo de nuevo.');
            $this->redirect(url_admin('mesc', 'turnos_importar'));
            return;
        }

        // Se vuelve a mirar el calendario: si alguien capturó un turno mientras tanto, no se duplica.
        $ocupadas = array_flip($this->modelo->clavesDeTurnos($pastoralId));
        $usuarioId = (int) Auth::usuario()['id'];
        $creados = 0;
        $omitidos = 0;
        $primera = null;

        foreach ($revisado['filas'] as $fila) {
            if ($fila['estado'] !== 'nuevo') {
                continue;
            }
            $clave = rtrim($fila['fecha'] . ' ' . ($fila['hora'] !== null ? substr($fila['hora'], 0, 5) : ''));
            if (isset($ocupadas[$clave])) {
                $omitidos++;
                continue;
            }
            $this->modelo->crearTurno([
                'pastoral_id'        => $pastoralId,
                'fecha'              => $fila['fecha'],
                'hora'               => $fila['hora'],
                'descripcion'        => $fila['descripcion'],
                'color_liturgico_id' => null,
            ], $fila['ministro_ids'], $usuarioId);
            $ocupadas[$clave] = true;
            $creados++;
            $primera ??= $fila['fecha'];
        }

        $this->auditoria('importar', 'mesc_turnos', 0, "{$creados} turnos desde CSV");
        Session::flash('success', "Se registraron {$creados} turnos. Se omitieron {$omitidos} que ya estaban.");

        $fecha = $primera ?? date('Y-m-d');
        $this->redirect(url_admin('mesc', 'turnos', ['anio' => (int) substr($fecha, 0, 4), 'mes' => (int) substr($fecha, 5, 2)]));
    }

    /** Lee el CSV subido. Devuelve null y avisa si el archivo no sirve. */
    private function leerCsvImportar(): ?string
    {
        $archivo = $_FILES['archivo'] ?? null;
        if (!is_array($archivo) || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            Session::flash('error', 'Elige un archivo CSV.');
            return null;
        }
        if (($archivo['size'] ?? 0) > ImportadorTurnos::TAMANO_MAXIMO) {
            Session::flash('error', 'El archivo es demasiado grande.');
            return null;
        }
        if (!in_array(strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION)), ['csv', 'txt'], true)) {
            Session::flash('error', 'El archivo debe ser .csv.');
            return null;
        }
        $contenido = file_get_contents($archivo['tmp_name']);
        return $contenido === false ? null : $contenido;
    }

    // ── Colores litúrgicos ───────────────────────────────────────────────
    // Catálogo de referencia (issue #3): a diferencia del resto del módulo,
    // no tiene alcance por pastoral —es un catálogo compartido por cualquier
    // pastoral que registre turnos—, así que solo exige el permiso mesc.*.

    public function colores(): void
    {
        $this->requirePermiso('mesc.ver');

        $this->render('mesc/colores_lista', [
            'titulo'  => 'Colores litúrgicos',
            'colores' => $this->modelo->coloresLiturgicos(),
        ]);
    }

    public function colorGuardar(): void
    {
        $id        = $this->postInt('id');
        $this->requirePermiso($id ? 'mesc.editar' : 'mesc.crear');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'colores'));
            return;
        }
        $this->validarCsrf();

        $nombre = $this->postStr('nombre');
        $hex    = $this->postStr('color_hex');
        $significado = $this->postStr('significado');
        if ($nombre === '' || !preg_match('/^#[0-9a-fA-F]{6}$/', $hex) || $significado === '') {
            Session::flash('error', 'El color necesita nombre, un tono válido (#rrggbb) y su significado.');
            $this->redirect(url_admin('mesc', 'colores'));
            return;
        }

        $datos = [
            'nombre'      => $nombre,
            'color_hex'   => $hex,
            'significado' => $significado,
            'orden'       => $this->postInt('orden'),
        ];

        $existente = $id ? $this->modelo->colorLiturgicoPorId($id) : null;
        if ($existente) {
            $this->modelo->actualizarColorLiturgico($id, $datos);
            $this->auditoria('editar', 'colores_liturgicos', $id, $nombre);
            Session::flash('success', 'Color actualizado.');
        } else {
            $id = $this->modelo->crearColorLiturgico($datos);
            $this->auditoria('crear', 'colores_liturgicos', $id, $nombre);
            Session::flash('success', 'Color agregado.');
        }

        $this->redirect(url_admin('mesc', 'colores'));
    }

    public function colorEliminar(): void
    {
        $this->requirePermiso('mesc.eliminar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('mesc', 'colores'));
            return;
        }
        $this->validarCsrf();

        $id    = $this->postInt('id');
        $color = $this->modelo->colorLiturgicoPorId($id);
        if ($color) {
            $this->modelo->eliminarColorLiturgico($id);
            $this->auditoria('eliminar', 'colores_liturgicos', $id, $color['nombre']);
            Session::flash('success', 'Color eliminado. Los turnos que lo usaban quedan sin color asignado.');
        }

        $this->redirect(url_admin('mesc', 'colores'));
    }

    // ── Cambios de turno (core/CambiosTurnoAcciones.php) ─────────────────

    protected function cambiosConfig(): array
    {
        return CambiosTurno::MODULOS['mesc'];
    }

    /** El botón de enlace de la lista de ministros (core/EnlacePersonalAcciones.php). */
    protected function enlaceConfig(): array
    {
        $cfg = $this->cambiosConfig();
        return ['permiso' => 'mesc.editar', 'tabla' => $cfg['tablas']['personas'],
                'singular' => $cfg['singular'], 'titulo' => $cfg['titulo'], 'turnos' => true];
    }

    protected function personasDelModulo(int $pastoralId): array
    {
        return $this->modelo->ministros($pastoralId);
    }

    // ── Privados ─────────────────────────────────────────────────────────

    /**
     * Resuelve la pastoral de MESC, la única que administra este módulo. Si
     * todavía no existe (instalación nueva) o el usuario no tiene alcance
     * sobre ella, corta el flujo con un mensaje claro en vez de un error a
     * medias más adelante.
     */
    private function pastoralIdOFallar(): ?int
    {
        $pastoralId = $this->modelo->pastoralId();
        if ($pastoralId === null) {
            Session::flash('error', 'Todavía no existe la pastoral de MESC. Créala primero desde Pastorales.');
            $this->redirect(url_admin('pastorales'));
            return null;
        }
        if (!Auth::puedeSobrePastoral($pastoralId)) {
            Session::flash('error', 'No administras la pastoral de MESC.');
            $this->redirect(url_admin('panel'));
            return null;
        }
        return $pastoralId;
    }

    /** Coordenadas de la parroquia, como punto de partida de la ruta. Null si no están configuradas. */
    private function origenParroquia(): ?array
    {
        $lat = Config::get('latitud', '');
        $lng = Config::get('longitud', '');
        return ($lat !== '' && $lng !== '') ? ['lat' => (float) $lat, 'lng' => (float) $lng] : null;
    }

    /** Leaflet + OpenStreetMap por CDN, sin llave de API: ver el comentario de CSP en .htaccess. */
    private function scriptMapa(): string
    {
        return '<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css">'
             . '<script src="https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js"></script>'
             . '<script src="' . e(url_activo('assets/js/mapa_mesc.js')) . '?v=' . e(APP_VERSION) . '"></script>';
    }

    /**
     * El ministro del filtro del calendario (?ministro=id), o null si no se
     * pidió o no es de esta pastoral: un id ajeno se ignora en silencio y se
     * ve el calendario completo, en vez de un mes vacío que parecería real.
     */
    private function ministroPedido(int $pastoralId): ?array
    {
        $id = $this->getInt('ministro');
        if ($id <= 0) {
            return null;
        }
        $ministro = $this->modelo->ministroPorId($id);
        return $ministro && (int) $ministro['pastoral_id'] === $pastoralId ? $ministro : null;
    }

    /** Cuadrícula del mes en semanas de 7 casillas, análoga a EventoPublicoController pero sobre fecha DATE. */
    private function construirCalendarioTurnos(int $anio, int $mes, array $turnosDelMes): array
    {
        $turnosPorDia = [];
        foreach ($turnosDelMes as $turno) {
            $dia = (int) substr((string) $turno['fecha'], 8, 2);
            $turnosPorDia[$dia][] = $turno;
        }

        $primerDia    = new DateTimeImmutable(sprintf('%04d-%02d-01', $anio, $mes));
        $diasEnMes    = (int) $primerDia->format('t');
        $diaSemanaIni = (int) $primerDia->format('w');
        $hoy          = date('Y-m-d');

        $semanas = [];
        $semana  = array_fill(0, $diaSemanaIni, null);

        for ($dia = 1; $dia <= $diasEnMes; $dia++) {
            $fecha    = sprintf('%04d-%02d-%02d', $anio, $mes, $dia);
            $semana[] = [
                'dia'    => $dia,
                'fecha'  => $fecha,
                'turnos' => $turnosPorDia[$dia] ?? [],
                'hoy'    => $fecha === $hoy,
            ];
            if (count($semana) === 7) {
                $semanas[] = $semana;
                $semana    = [];
            }
        }
        if ($semana) {
            while (count($semana) < 7) {
                $semana[] = null;
            }
            $semanas[] = $semana;
        }
        return $semanas;
    }

    private function nombreMes(int $mes): string
    {
        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                  'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        return ucfirst($meses[$mes - 1] ?? '');
    }
}
