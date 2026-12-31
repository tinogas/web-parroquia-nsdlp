<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/modules/cefycap/CefycapModel.php';
require_once BASE_PATH . '/modules/personas/PersonaModel.php';
require_once BASE_PATH . '/modules/pastorales/PastoralModel.php';
require_once BASE_PATH . '/core/EnlacePersonalAcciones.php';

/**
 * CefycapController — La escuela CEFyCAP, módulo exclusivo de su pastoral.
 *
 * Las calificaciones y boletas las ven solo la coordinación de CEFyCAP y el
 * administrador: ni Editor ni Consulta tienen permisos `cefycap.*` en la
 * matriz. No las reparta a otro rol sin revisar esto.
 *
 * Toda acción pasa por acceso() o enviado(), que exigen el permiso y
 * administrar la pastoral; los registros se leen siempre filtrados por ella.
 */
class CefycapController extends Controller
{
    use EnlacePersonalAcciones;

    private CefycapModel $modelo;
    private PastoralModel $pastorales;

    public function __construct()
    {
        $this->modelo     = new CefycapModel();
        $this->pastorales = new PastoralModel();
    }

    // ── Maestros (pantalla principal) ───────────────────────────────────

    public function index(): void
    {
        $pid      = $this->acceso('cefycap.ver');
        $maestros = $this->modelo->maestros($pid);

        $this->render('cefycap/maestros_lista', [
            'titulo'     => 'CEFyCAP — Maestros',
            'pastoralId' => $pid,
            'maestros'   => $maestros,
            'materias'   => $this->modelo->materiasPorMaestro($pid),
            'personas'   => (new PersonaModel())->paraSelector(),
            'enlaces'    => (new EnlacePersonal())->estados(array_column($maestros, 'persona_id')),
        ]);
    }

    /** El botón de enlace de la lista de maestros (core/EnlacePersonalAcciones.php). */
    protected function enlaceConfig(): array
    {
        return ['permiso' => 'cefycap.editar', 'tabla' => 'cefycap_maestros',
                'singular' => 'maestro', 'titulo' => 'CEFyCAP', 'turnos' => false];
    }

    /** Lo pide core/EnlacePersonalAcciones.php. */
    private function pastoralIdOFallar(): ?int
    {
        return $this->acceso('cefycap.editar');
    }

    public function maestroGuardar(): void
    {
        $volver = url_admin('cefycap');
        $id     = $this->postInt('id');
        $pid    = $this->enviado($id ? 'cefycap.editar' : 'cefycap.crear', $volver);
        if ($id && !$this->modelo->maestro($id, $pid)) {
            $this->fallo('No encontramos ese maestro.', $volver);
        }

        // Del equipo pastoral si ya está ahí; si no, los campos libres.
        $personaId = $this->postIntONull('persona_id');
        $persona   = $personaId ? (new PersonaModel())->porId($personaId) : null;
        $datos = [
            'persona_id' => $persona ? $personaId : null,
            'nombre'     => $persona ? $persona['nombre'] : $this->postStr('nombre'),
            'telefono'   => $persona ? $persona['telefono'] : $this->postStrONull('telefono'),
            'email'      => $persona ? $persona['email'] : $this->postStrONull('email'),
            'activo'     => $this->postBool('activo'),
        ];
        if ($datos['nombre'] === '') {
            $this->fallo('El maestro necesita un nombre, o elige a alguien del equipo pastoral.', $volver);
        }
        if (!$persona && !telefono_valido($datos['telefono'])) {
            $this->fallo('El teléfono no tiene un formato válido. ' . TELEFONO_FORMATO, $volver);
        }
        foreach ($this->modelo->maestros($pid) as $otro) {
            if ($persona && (int) $otro['persona_id'] === $personaId && (int) $otro['id'] !== $id) {
                $this->fallo('Esa persona ya está en la lista de maestros.', $volver);
            }
        }

        $nuevoId = $this->modelo->guardarMaestro($id, $pid, $datos);
        $this->auditoria($id ? 'editar' : 'crear', 'cefycap_maestros', $nuevoId, $datos['nombre']);
        $this->listo($id ? 'Maestro actualizado.' : 'Maestro agregado.', $volver);
    }

    public function maestroEliminar(): void
    {
        $volver  = url_admin('cefycap');
        $pid     = $this->enviado('cefycap.eliminar', $volver);
        $maestro = $this->modelo->maestro($this->postInt('id'), $pid);
        if (!$maestro) {
            $this->fallo('No encontramos ese maestro.', $volver);
        }
        if ($this->modelo->maestroTieneMaterias((int) $maestro['id'])) {
            $this->fallo('No se puede eliminar: tiene materias asignadas en algún ciclo. Márcalo como inactivo.', $volver);
        }
        $this->modelo->eliminarMaestro((int) $maestro['id']);
        $this->auditoria('eliminar', 'cefycap_maestros', (int) $maestro['id'], $maestro['nombre']);
        $this->listo('Maestro eliminado.', $volver);
    }

    // ── Alumnos ─────────────────────────────────────────────────────────

    public function alumnos(): void
    {
        $pid = $this->acceso('cefycap.ver');
        $this->render('cefycap/alumnos_lista', [
            'titulo'  => 'CEFyCAP — Alumnos',
            'alumnos' => $this->modelo->alumnos($pid),
            'boletas' => $this->modelo->boletasPorAlumno($pid),
        ]);
    }

    public function alumnoGuardar(): void
    {
        $volver = url_admin('cefycap', 'alumnos');
        $id     = $this->postInt('id');
        $pid    = $this->enviado($id ? 'cefycap.editar' : 'cefycap.crear', $volver);
        if ($id && !$this->modelo->alumno($id, $pid)) {
            $this->fallo('No encontramos ese alumno.', $volver);
        }

        $datos = [
            'nombre'   => $this->postStr('nombre'),
            'telefono' => $this->postStrONull('telefono'),
            'email'    => $this->postStrONull('email'),
            'activo'   => $this->postBool('activo'),
        ];
        if ($datos['nombre'] === '') {
            $this->fallo('El alumno necesita un nombre.', $volver);
        }
        if (!telefono_valido($datos['telefono'])) {
            $this->fallo('El teléfono no tiene un formato válido. ' . TELEFONO_FORMATO, $volver);
        }

        $nuevoId = $this->modelo->guardarAlumno($id, $pid, $datos);
        $this->auditoria($id ? 'editar' : 'crear', 'cefycap_alumnos', $nuevoId, $datos['nombre']);
        $this->listo($id ? 'Alumno actualizado.' : 'Alumno agregado.', $volver);
    }

    public function alumnoEliminar(): void
    {
        $volver = url_admin('cefycap', 'alumnos');
        $pid    = $this->enviado('cefycap.eliminar', $volver);
        $alumno = $this->modelo->alumno($this->postInt('id'), $pid);
        if (!$alumno) {
            $this->fallo('No encontramos ese alumno.', $volver);
        }
        if ($this->modelo->alumnoTieneCalificaciones((int) $alumno['id'])) {
            $this->fallo('No se puede eliminar: ya tiene calificaciones. Márcalo como inactivo.', $volver);
        }
        $this->modelo->eliminarAlumno((int) $alumno['id']);
        $this->auditoria('eliminar', 'cefycap_alumnos', (int) $alumno['id'], $alumno['nombre']);
        $this->listo('Alumno eliminado.', $volver);
    }

    // ── Grados y materias ───────────────────────────────────────────────

    public function plan(): void
    {
        $pid = $this->acceso('cefycap.ver');
        $this->render('cefycap/plan', [
            'titulo' => 'CEFyCAP — Grados y materias',
            'grados' => $this->modelo->plan($pid),
        ]);
    }

    public function gradoGuardar(): void
    {
        $volver = url_admin('cefycap', 'plan');
        $id     = $this->postInt('id');
        $pid    = $this->enviado($id ? 'cefycap.editar' : 'cefycap.crear', $volver);
        if ($id && !$this->modelo->grado($id, $pid)) {
            $this->fallo('No encontramos ese grado.', $volver);
        }
        $nombre = $this->postStr('nombre');
        if ($nombre === '') {
            $this->fallo('El grado necesita un nombre.', $volver);
        }
        $nuevoId = $this->modelo->guardarGrado($id, $pid, $nombre, max(0, $this->postInt('orden')));
        $this->auditoria($id ? 'editar' : 'crear', 'cefycap_grados', $nuevoId, $nombre);
        $this->listo($id ? 'Grado actualizado.' : 'Grado agregado.', $volver);
    }

    public function gradoEliminar(): void
    {
        $volver = url_admin('cefycap', 'plan');
        $pid    = $this->enviado('cefycap.eliminar', $volver);
        $grado  = $this->modelo->grado($this->postInt('id'), $pid);
        if (!$grado) {
            $this->fallo('No encontramos ese grado.', $volver);
        }
        if ($this->modelo->gradoEnUso((int) $grado['id'])) {
            $this->fallo('No se puede eliminar: el grado tiene materias o alumnos inscritos.', $volver);
        }
        $this->modelo->eliminarGrado((int) $grado['id']);
        $this->auditoria('eliminar', 'cefycap_grados', (int) $grado['id'], $grado['nombre']);
        $this->listo('Grado eliminado.', $volver);
    }

    public function materiaGuardar(): void
    {
        $volver  = url_admin('cefycap', 'plan');
        $id      = $this->postInt('id');
        $pid     = $this->enviado($id ? 'cefycap.editar' : 'cefycap.crear', $volver);
        $materia = $id ? $this->modelo->materia($id, $pid) : null;
        $gradoId = $materia ? (int) $materia['grado_id'] : $this->postInt('grado_id');
        if (($id && !$materia) || !$this->modelo->grado($gradoId, $pid)) {
            $this->fallo('No encontramos esa materia.', $volver);
        }
        $nombre = $this->postStr('nombre');
        if ($nombre === '') {
            $this->fallo('La materia necesita un nombre.', $volver);
        }
        $nuevoId = $this->modelo->guardarMateria(
            $id, $gradoId, $nombre, max(0, $this->postInt('orden')), $this->postBool('activo')
        );
        $this->auditoria($id ? 'editar' : 'crear', 'cefycap_materias', $nuevoId, $nombre);
        $this->listo($id ? 'Materia actualizada.' : 'Materia agregada.', $volver);
    }

    public function materiaEliminar(): void
    {
        $volver  = url_admin('cefycap', 'plan');
        $pid     = $this->enviado('cefycap.eliminar', $volver);
        $materia = $this->modelo->materia($this->postInt('id'), $pid);
        if (!$materia) {
            $this->fallo('No encontramos esa materia.', $volver);
        }
        if ($this->modelo->materiaTieneCalificaciones((int) $materia['id'])) {
            $this->fallo('No se puede eliminar: ya tiene calificaciones. Márcala como inactiva.', $volver);
        }
        $this->modelo->eliminarMateria((int) $materia['id']);
        $this->auditoria('eliminar', 'cefycap_materias', (int) $materia['id'], $materia['nombre']);
        $this->listo('Materia eliminada.', $volver);
    }

    // ── Ciclos ──────────────────────────────────────────────────────────

    public function periodos(): void
    {
        $pid = $this->acceso('cefycap.ver');
        $this->render('cefycap/periodos_lista', [
            'titulo'   => 'CEFyCAP — Ciclos',
            'periodos' => $this->modelo->periodos($pid),
        ]);
    }

    public function periodoVer(): void
    {
        $pid     = $this->acceso('cefycap.ver');
        $periodo = $this->periodoOFallar($this->getInt('id'), $pid);

        $this->render('cefycap/periodo_ver', [
            'titulo'      => 'CEFyCAP — ' . $periodo['nombre'],
            'periodo'     => $periodo,
            'grados'      => $this->modelo->plan($pid),
            'asignados'   => $this->modelo->maestrosDelPeriodo((int) $periodo['id']),
            'maestros'    => $this->modelo->maestros($pid),
            'inscritos'   => $this->modelo->inscritos((int) $periodo['id']),
            'alumnos'     => $this->modelo->alumnos($pid),
        ]);
    }

    public function periodoGuardar(): void
    {
        $volver = url_admin('cefycap', 'periodos');
        $id     = $this->postInt('id');
        $pid    = $this->enviado($id ? 'cefycap.editar' : 'cefycap.crear', $volver);
        if ($id) {
            $this->periodoOFallar($id, $pid);
        }
        $datos = [
            'nombre'       => $this->postStr('nombre'),
            'fecha_inicio' => $this->postStr('fecha_inicio'),
            'fecha_fin'    => $this->postStr('fecha_fin'),
            'activo'       => $this->postBool('activo'),
        ];
        $datos['fecha_fin'] = $datos['fecha_fin'] ?: CefycapModel::terminoDe($datos['fecha_inicio']);
        if ($datos['nombre'] === '' || $datos['fecha_inicio'] === '' || $datos['fecha_fin'] === '') {
            $this->fallo('El ciclo necesita nombre y fecha de inicio.', $volver);
        }
        if ($datos['fecha_fin'] < $datos['fecha_inicio']) {
            $this->fallo('La fecha de término no puede ser anterior a la de inicio.', $volver);
        }
        $nuevoId = $this->modelo->guardarPeriodo($id, $pid, $datos);
        $this->auditoria($id ? 'editar' : 'crear', 'cefycap_periodos', $nuevoId, $datos['nombre']);
        $this->listo($id ? 'Ciclo actualizado.' : 'Ciclo agregado.', $volver);
    }

    public function periodoEliminar(): void
    {
        $volver  = url_admin('cefycap', 'periodos');
        $pid     = $this->enviado('cefycap.eliminar', $volver);
        $periodo = $this->periodoOFallar($this->postInt('id'), $pid);
        if ($this->modelo->periodoTieneCalificaciones((int) $periodo['id'])) {
            $this->fallo('No se puede eliminar: el ciclo ya tiene calificaciones.', $volver);
        }
        $this->modelo->eliminarPeriodo((int) $periodo['id']);
        $this->auditoria('eliminar', 'cefycap_periodos', (int) $periodo['id'], $periodo['nombre']);
        $this->listo('Ciclo eliminado.', $volver);
    }

    /** Guarda de una vez quién da cada materia del ciclo. */
    public function maestrosAsignar(): void
    {
        $pid     = $this->enviado('cefycap.editar', url_admin('cefycap', 'periodos'));
        $periodo = $this->periodoOFallar($this->postInt('periodo_id'), $pid);

        foreach ((array) ($_POST['maestro'] ?? []) as $materiaId => $maestroId) {
            if (!$this->modelo->materia((int) $materiaId, $pid)) {
                continue;
            }
            $maestroId = (int) $maestroId;
            if ($maestroId && !$this->modelo->maestro($maestroId, $pid)) {
                continue;
            }
            $this->modelo->asignarMaestro((int) $periodo['id'], (int) $materiaId, $maestroId ?: null);
        }
        $this->auditoria('editar', 'cefycap_periodo_materias', (int) $periodo['id'], 'Maestros de ' . $periodo['nombre']);
        $this->listo('Maestros guardados.', url_admin('cefycap', 'periodo_ver', ['id' => $periodo['id']]));
    }

    public function inscribir(): void
    {
        $pid     = $this->enviado('cefycap.editar', url_admin('cefycap', 'periodos'));
        $periodo = $this->periodoOFallar($this->postInt('periodo_id'), $pid);
        $volver  = url_admin('cefycap', 'periodo_ver', ['id' => $periodo['id']]);
        $grado   = $this->modelo->grado($this->postInt('grado_id'), $pid);

        $alumnos = [];
        foreach ((array) ($_POST['alumnos'] ?? []) as $alumnoId) {
            if ($this->modelo->alumno((int) $alumnoId, $pid)) {
                $alumnos[] = (int) $alumnoId;
            }
        }
        if (!$grado || !$alumnos) {
            $this->fallo('Marca al menos un alumno para inscribir.', $volver);
        }

        $nuevos = $this->modelo->inscribir((int) $periodo['id'], (int) $grado['id'], $alumnos);
        $this->auditoria('crear', 'cefycap_inscripciones', (int) $periodo['id'], "{$nuevos} en {$grado['nombre']}");
        $this->listo($nuevos === 1 ? '1 alumno inscrito.' : "{$nuevos} alumnos inscritos.", $volver);
    }

    public function inscripcionEliminar(): void
    {
        $pid    = $this->enviado('cefycap.eliminar', url_admin('cefycap', 'periodos'));
        $insc   = $this->inscripcionOFallar($this->postInt('id'), $pid);
        $this->modelo->eliminarInscripcion((int) $insc['id']);
        $this->auditoria('eliminar', 'cefycap_inscripciones', (int) $insc['id'], $insc['alumno'] . ' — ' . $insc['grado']);
        $this->listo('Inscripción eliminada.', url_admin('cefycap', 'periodo_ver', ['id' => $insc['periodo_id']]));
    }

    // ── Calificaciones y boletas ────────────────────────────────────────

    public function boleta(): void
    {
        $pid  = $this->acceso('cefycap.ver');
        $insc = $this->inscripcionOFallar($this->getInt('id'), $pid);

        $renglones = $this->modelo->renglonesBoleta((int) $insc['id']);
        $llevadas  = array_map('intval', array_column($renglones, 'materia_id'));
        $otras     = [];
        foreach ($this->modelo->plan($pid) as $grado) {
            foreach ($grado['materias'] as $m) {
                if ($m['activo'] && !in_array((int) $m['id'], $llevadas, true)) {
                    $otras[$grado['nombre']][] = $m;
                }
            }
        }

        $this->render('cefycap/boleta', [
            'titulo'    => 'Boleta — ' . $insc['alumno'],
            'insc'      => $insc,
            'renglones' => $renglones,
            'otras'     => $otras,
        ]);
    }

    public function boletaGuardar(): void
    {
        $pid    = $this->enviado('cefycap.editar', url_admin('cefycap', 'periodos'));
        $insc   = $this->inscripcionOFallar($this->postInt('id'), $pid);
        $id     = (int) $insc['id'];

        foreach ((array) ($_POST['calificacion'] ?? []) as $materiaId => $valor) {
            $this->modelo->calificar($id, (int) $materiaId, $this->calificacionValida($valor));
        }
        $this->modelo->guardarObservaciones($id, mb_substr($this->postStr('observaciones'), 0, 500) ?: null);
        // Sin las calificaciones en la bitácora: solo quién capturó y de quién.
        $this->auditoria('editar', 'cefycap_calificaciones', $id, $insc['alumno'] . ' — ' . $insc['grado']);
        $this->listo('Boleta guardada.', url_admin('cefycap', 'boleta', ['id' => $id]));
    }

    public function boletaMateriaAgregar(): void
    {
        $pid     = $this->enviado('cefycap.editar', url_admin('cefycap', 'periodos'));
        $insc    = $this->inscripcionOFallar($this->postInt('id'), $pid);
        $volver  = url_admin('cefycap', 'boleta', ['id' => $insc['id']]);
        $materia = $this->modelo->materia($this->postInt('materia_id'), $pid);
        if (!$materia) {
            $this->fallo('Elige una materia.', $volver);
        }
        $this->modelo->agregarMateria((int) $insc['id'], (int) $materia['id']);
        $this->auditoria('editar', 'cefycap_calificaciones', (int) $insc['id'], 'Agrega ' . $materia['nombre'] . ' a ' . $insc['alumno']);
        $this->listo('Materia agregada.', $volver);
    }

    public function boletaMateriaQuitar(): void
    {
        $pid     = $this->enviado('cefycap.editar', url_admin('cefycap', 'periodos'));
        $insc    = $this->inscripcionOFallar($this->postInt('id'), $pid);
        $volver  = url_admin('cefycap', 'boleta', ['id' => $insc['id']]);
        $materia = $this->modelo->materia($this->postInt('materia_id'), $pid);
        if (!$materia) {
            $this->fallo('No encontramos esa materia.', $volver);
        }
        $this->modelo->quitarMateria((int) $insc['id'], (int) $materia['id']);
        $this->auditoria('editar', 'cefycap_calificaciones', (int) $insc['id'], 'Quita ' . $materia['nombre'] . ' a ' . $insc['alumno']);
        $this->listo('Materia quitada de la boleta.', $volver);
    }

    /** Todos los alumnos de una materia en una sola pantalla. */
    public function calificarMateria(): void
    {
        $pid     = $this->acceso('cefycap.editar');
        $periodo = $this->periodoOFallar($this->getInt('periodo'), $pid);
        $materia = $this->modelo->materia($this->getInt('materia'), $pid);
        if (!$materia) {
            $this->fallo('No encontramos esa materia.', url_admin('cefycap', 'periodo_ver', ['id' => $periodo['id']]));
        }
        $maestroId = $this->modelo->maestrosDelPeriodo((int) $periodo['id'])[(int) $materia['id']] ?? 0;

        $this->render('cefycap/calificar_materia', [
            'titulo'  => 'Calificar — ' . $materia['nombre'],
            'periodo' => $periodo,
            'materia' => $materia,
            'maestro' => $maestroId ? $this->modelo->maestro($maestroId, $pid) : null,
            'alumnos' => $this->modelo->alumnosDeMateria((int) $periodo['id'], (int) $materia['id']),
        ]);
    }

    public function calificarGuardar(): void
    {
        $pid     = $this->enviado('cefycap.editar', url_admin('cefycap', 'periodos'));
        $periodo = $this->periodoOFallar($this->postInt('periodo_id'), $pid);
        $materia = $this->modelo->materia($this->postInt('materia_id'), $pid);
        if (!$materia) {
            $this->fallo('No encontramos esa materia.', url_admin('cefycap', 'periodo_ver', ['id' => $periodo['id']]));
        }

        foreach ((array) ($_POST['calificacion'] ?? []) as $inscripcionId => $valor) {
            $insc = $this->modelo->inscripcion((int) $inscripcionId, $pid);
            if ($insc && (int) $insc['periodo_id'] === (int) $periodo['id']) {
                $this->modelo->calificar((int) $insc['id'], (int) $materia['id'], $this->calificacionValida($valor));
            }
        }
        $this->auditoria('editar', 'cefycap_calificaciones', (int) $materia['id'], $materia['nombre'] . ' — ' . $periodo['nombre']);
        $this->listo('Calificaciones guardadas.', url_admin('cefycap', 'periodo_ver', ['id' => $periodo['id']]));
    }

    /** Hoja para imprimir: una boleta (?id=) o todas las de un grado (?periodo=&grado=). */
    public function boletaImprimir(): void
    {
        $pid = $this->acceso('cefycap.ver');

        if ($this->getInt('id')) {
            $inscripciones = [$this->inscripcionOFallar($this->getInt('id'), $pid)];
        } else {
            $periodo       = $this->periodoOFallar($this->getInt('periodo'), $pid);
            $inscripciones = [];
            foreach ($this->modelo->inscritos((int) $periodo['id'])[$this->getInt('grado')] ?? [] as $fila) {
                $inscripciones[] = $this->modelo->inscripcion((int) $fila['id'], $pid);
            }
            if (!$inscripciones) {
                $this->fallo('No hay alumnos inscritos en ese grado.', url_admin('cefycap', 'periodo_ver', ['id' => $periodo['id']]));
            }
        }

        $boletas = [];
        foreach ($inscripciones as $insc) {
            $boletas[] = $insc + ['renglones' => $this->modelo->renglonesBoleta((int) $insc['id'])];
        }
        $this->renderSinLayout('cefycap/boleta_imprimir', ['boletas' => $boletas]);
    }

    // ── Actividades y documentos (las tablas comunes de cada pastoral) ──

    public function actividades(): void
    {
        $pid = $this->acceso('cefycap.ver');
        $this->render('cefycap/actividades_lista', [
            'titulo'      => 'CEFyCAP — Actividades',
            'pastoralId'  => $pid,
            'actividades' => $this->pastorales->tablero($pid),
        ]);
    }

    public function actividadGuardar(): void
    {
        $volver    = url_admin('cefycap', 'actividades');
        $id        = $this->postInt('id');
        $pid       = $this->enviado($id ? 'cefycap.editar' : 'cefycap.crear', $volver);
        $existente = $id ? $this->pastorales->entradaTablero($id) : null;
        if ($id && (!$existente || (int) $existente['pastoral_id'] !== $pid)) {
            $this->fallo('No encontramos esa actividad.', $volver);
        }

        $datos = [
            'pastoral_id'  => $pid,
            'titulo'       => $this->postStr('titulo'),
            'descripcion'  => trim(strip_tags((string) ($_POST['descripcion'] ?? ''))) ?: null,
            'fecha_inicio' => $this->postStr('fecha_inicio'),
            'fecha_fin'    => $this->postStr('fecha_fin') ?: null,
            'publicado'    => $this->postBool('publicado'),
            'orden'        => $this->postInt('orden'),
        ];
        if ($datos['titulo'] === '' || $datos['fecha_inicio'] === '') {
            $this->fallo('La actividad necesita título y fecha de inicio.', $volver);
        }
        if ($datos['fecha_fin'] !== null && $datos['fecha_fin'] < $datos['fecha_inicio']) {
            $this->fallo('La fecha de término no puede ser anterior a la de inicio.', $volver);
        }

        if ($existente) {
            $this->pastorales->actualizarEntradaTablero($id, $datos);
        } else {
            $id = $this->pastorales->crearEntradaTablero($datos, (int) Auth::usuario()['id']);
        }
        $this->auditoria($existente ? 'editar' : 'crear', 'pastoral_tablero', $id, $datos['titulo']);
        $this->listo($existente ? 'Actividad actualizada.' : 'Actividad agregada.', $volver);
    }

    public function actividadEliminar(): void
    {
        $volver    = url_admin('cefycap', 'actividades');
        $pid       = $this->enviado('cefycap.eliminar', $volver);
        $actividad = $this->pastorales->entradaTablero($this->postInt('id'));
        if (!$actividad || (int) $actividad['pastoral_id'] !== $pid) {
            $this->fallo('No encontramos esa actividad.', $volver);
        }
        $this->pastorales->eliminarEntradaTablero((int) $actividad['id']);
        $this->auditoria('eliminar', 'pastoral_tablero', (int) $actividad['id'], $actividad['titulo']);
        $this->listo('Actividad eliminada.', $volver);
    }

    public function documentos(): void
    {
        $pid = $this->acceso('cefycap.ver');
        $this->render('cefycap/documentos_lista', [
            'titulo'     => 'CEFyCAP — Documentos',
            'pastoralId' => $pid,
            'documentos' => $this->pastorales->documentos($pid),
        ]);
    }

    public function documentoGuardar(): void
    {
        $volver = url_admin('cefycap', 'documentos');
        $pid    = $this->enviado('cefycap.crear', $volver);
        $titulo = $this->postStr('titulo');
        if ($titulo === '') {
            $this->fallo('El documento necesita un título.', $volver);
        }
        try {
            $archivo = Upload::documento('archivo', 'cefycap', 'documento');
        } catch (RuntimeException $e) {
            $this->fallo('No se pudo subir el documento: ' . $e->getMessage(), $volver);
        }
        if (!$archivo) {
            $this->fallo('Elige un archivo PDF para subir.', $volver);
        }
        $id = $this->pastorales->crearDocumento([
            'pastoral_id' => $pid,
            'titulo'      => $titulo,
            'archivo'     => $archivo,
            'orden'       => $this->postInt('orden'),
            'activo'      => 1,
        ], (int) Auth::usuario()['id']);
        $this->auditoria('crear', 'pastoral_documentos', $id, $titulo);
        $this->listo('Documento agregado.', $volver);
    }

    public function documentoEliminar(): void
    {
        $volver    = url_admin('cefycap', 'documentos');
        $pid       = $this->enviado('cefycap.eliminar', $volver);
        $documento = $this->pastorales->documentoPorId($this->postInt('id'));
        if (!$documento || (int) $documento['pastoral_id'] !== $pid) {
            $this->fallo('No encontramos ese documento.', $volver);
        }
        Upload::borrar($documento['archivo']);
        $this->pastorales->eliminarDocumento((int) $documento['id']);
        $this->auditoria('eliminar', 'pastoral_documentos', (int) $documento['id'], $documento['titulo']);
        $this->listo('Documento eliminado.', $volver);
    }

    // ── Privados ────────────────────────────────────────────────────────

    /** Exige el permiso y administrar CEFyCAP; devuelve el id de su pastoral. */
    private function acceso(string $permiso): int
    {
        $this->requirePermiso($permiso);
        $pastoralId = $this->modelo->pastoralId();
        if ($pastoralId === null) {
            $this->fallo('Todavía no existe la pastoral "CEFyCAP". Créala primero desde Pastorales.', url_admin('pastorales'));
        }
        if (!Auth::puedeSobrePastoral($pastoralId)) {
            $this->fallo('No administras la pastoral de CEFyCAP.', url_admin('panel'));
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

    private function periodoOFallar(int $id, int $pastoralId): array
    {
        return $this->modelo->periodo($id, $pastoralId)
            ?? $this->fallo('No encontramos ese ciclo.', url_admin('cefycap', 'periodos'));
    }

    private function inscripcionOFallar(int $id, int $pastoralId): array
    {
        return $this->modelo->inscripcion($id, $pastoralId)
            ?? $this->fallo('No encontramos esa inscripción.', url_admin('cefycap', 'periodos'));
    }

    private function calificacionValida(mixed $valor): ?string
    {
        return isset(CefycapModel::CALIFICACIONES[(string) $valor]) ? (string) $valor : null;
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
