<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/modules/avisos/AvisoModel.php';
require_once BASE_PATH . '/modules/pastorales/PastoralModel.php';

class AvisoController extends Controller
{
    private AvisoModel $modelo;

    public function __construct()
    {
        $this->modelo = new AvisoModel();
    }

    public function index(): void
    {
        $this->requirePermiso('avisos.ver');

        $filtro = isset(ESTADOS_PUBLICACION[$this->getStr('filtro')]) ? $this->getStr('filtro') : 'todos';

        // Dos recortes distintos que se cruzan: lo que la persona eligió ver en
        // pantalla (o llegó ya puesto desde el panel de una pastoral), y lo que
        // le corresponde leer. Lo segundo no es el alcance de escritura de
        // siempre: audienciaInterna() sube a las Comisiones que agrupan sus
        // pastorales, y los borradores se recortan aparte dentro del modelo.
        $pastorales = $this->pastoralesDelFiltro();
        [$filtroPastoral, $idsPastoral] = $this->filtroPastoral($pastorales);
        [$audiencia, $propias] = $this->acotarAudiencia($idsPastoral);

        $this->render('avisos/lista', [
            'titulo'         => 'Avisos',
            'listado'        => $this->modelo->listar(
                max(1, $this->getInt('pagina', 1)),
                $filtro,
                $audiencia,
                $propias
            ),
            'filtro'         => $filtro,
            'pastorales'     => $pastorales,
            'filtroPastoral' => $filtroPastoral,
            'tieneAlcance'   => Auth::pastoralesPermitidas() !== [],
        ]);
    }

    public function nuevo(): void
    {
        $this->requirePermiso('avisos.crear');

        $this->render('avisos/form', array_merge($this->opcionesPastoral(), [
            'titulo'                    => 'Nuevo aviso',
            'aviso'                     => null,
            'pastoralIdPreseleccionado' => $this->pastoralIdPreseleccionado(),
            'scriptExtra'               => $this->scriptEditor(),
        ]));
    }

    public function editar(): void
    {
        $this->requirePermiso('avisos.editar');

        $aviso = $this->modelo->porId($this->getInt('id'));
        if (!$aviso) {
            Session::flash('error', 'No encontramos ese aviso.');
            $this->redirect(url_admin('avisos'));
            return;
        }
        $this->requireAlcancePastoral($aviso['pastoral_id'] !== null ? (int) $aviso['pastoral_id'] : null);

        $this->render('avisos/form', array_merge($this->opcionesPastoral(), [
            'titulo'      => $aviso['titulo'],
            'aviso'       => $aviso,
            'scriptExtra' => $this->scriptEditor(),
        ]));
    }

    public function guardar(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('avisos'));
            return;
        }
        $this->validarCsrf();

        $id       = $this->postInt('id');
        $existente = $id ? $this->modelo->porId($id) : null;
        $this->requirePermiso($existente ? 'avisos.editar' : 'avisos.crear');
        if ($existente) {
            $this->requireAlcancePastoral($existente['pastoral_id'] !== null ? (int) $existente['pastoral_id'] : null);
        }

        $titulo           = $this->postStr('titulo');
        $fechaPublicacion = $this->postStr('fecha_publicacion') ?: date('Y-m-d');
        $vigenteHasta     = $this->postStr('vigente_hasta') ?: null;

        if ($titulo === '' || !isset(AvisoModel::TIPOS[$this->postStr('tipo')])) {
            Session::flash('error', 'El aviso necesita título y tipo.');
            $this->redirect($id ? url_admin('avisos', 'editar', ['id' => $id]) : url_admin('avisos', 'nuevo'));
            return;
        }
        if ($vigenteHasta !== null && $vigenteHasta < $fechaPublicacion) {
            Session::flash('error', '"Visible hasta" no puede ser anterior a "Visible desde".');
            $this->redirect($id ? url_admin('avisos', 'editar', ['id' => $id]) : url_admin('avisos', 'nuevo'));
            return;
        }

        try {
            $pastoralId = $this->pastoralIdValidado();
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            $this->redirect($id ? url_admin('avisos', 'editar', ['id' => $id]) : url_admin('avisos', 'nuevo'));
            return;
        }

        $slugPedido = $this->postStr('slug');
        $slug = $slugPedido !== ''
            ? Slug::unico($slugPedido, 'avisos', $id ?: null)
            : ($existente ? $existente['slug'] : Slug::unico($titulo, 'avisos'));

        $imagen = $existente['imagen'] ?? null;
        $pdf    = $existente['archivo_pdf'] ?? null;
        try {
            $imagen = $this->procesarImagen($imagen);
            $pdf    = $this->procesarPdf($pdf);
        } catch (RuntimeException $e) {
            Session::flash('warning', 'El aviso se guardó, pero hubo un problema con un archivo: ' . $e->getMessage());
        }

        // Una liga que no sirve no tumba el aviso: se conserva la que había.
        $video    = $this->ligaCompleta($this->postStr('video_url'));
        $vertical = $this->postBool('video_vertical');
        $anterior = (string) ($existente['video_url'] ?? '');
        if ($video !== '' && !$this->esVideoDeFacebook($video)) {
            Session::flash('warning', 'El aviso se guardó sin cambiar el video: no se reconoció la liga como un '
                . 'video público de Facebook. Abre el video y copia la dirección completa de la barra del navegador.');
            $video = $anterior;
        } elseif ($video !== $anterior && str_contains($video, 'facebook.com/reel/')) {
            // Los reels se graban de pie. Solo al poner la liga: después se puede desmarcar.
            $vertical = 1;
        }

        $escalon = $this->escalonPublicacion('avisos.publicar', $existente);

        $datos = $escalon + [
            'slug'              => $slug,
            'titulo'            => $titulo,
            'resumen'           => $this->postStr('resumen') ?: null,
            'contenido'         => SanitizadorHtml::limpiar($this->postHtml('contenido')) ?: null,
            'imagen'            => $imagen,
            'video_url'         => $video ?: null,
            'video_vertical'    => $vertical,
            'tipo'              => $this->postStr('tipo'),
            'archivo_pdf'       => $pdf,
            'pastoral_id'       => $pastoralId,
            'fecha_publicacion' => $fechaPublicacion,
            'vigente_hasta'     => $vigenteHasta,
            'destacado'         => $this->postBool('destacado'),
        ];

        if ($existente) {
            $this->modelo->actualizar($id, $datos);
            $this->auditoria('editar', 'avisos', $id, $titulo);
            if (!Session::hayFlash()) { Session::flash('success', 'Aviso actualizado.'); }
        } else {
            $id = $this->modelo->crear($datos, (int) Auth::usuario()['id']);
            $this->auditoria('crear', 'avisos', $id, $titulo);
            if (!Session::hayFlash()) {
                Session::flash('success', 'Aviso creado como «'
                    . ESTADOS_PUBLICACION[estado_publicacion($datos)] . '».');
            }
        }

        $this->redirect(url_admin('avisos'));
    }

    /**
     * Lectura de solo lectura dentro del panel: es lo que abre un miembro de la
     * pastoral cuando le llega un aviso interno, y el destino de las miniaturas
     * del panel de inicio. Hace falta porque hasta ahora el listado solo sabía
     * llevar al formulario de edición, y un aviso que todavía no es público no
     * tiene página que enseñar.
     */
    public function ver(): void
    {
        $this->requirePermiso('avisos.ver');

        $aviso = $this->modelo->porId($this->getInt('id'));
        if (!$aviso) {
            Session::flash('error', 'No encontramos ese aviso.');
            $this->redirect(url_admin('avisos'));
            return;
        }

        $pastoralId = $aviso['pastoral_id'] !== null ? (int) $aviso['pastoral_id'] : null;
        $paraTodos  = $aviso['tipo'] === AvisoModel::TIPO_PARA_TODOS;
        if (!$this->puedeLeerInterno($pastoralId, (bool) $aviso['publicado_interno'], $paraTodos)) {
            Session::flash('error', 'Ese aviso no está publicado para tus pastorales.');
            $this->redirect(url_admin('avisos'));
            return;
        }

        // Abrirlo ES leerlo: así baja el contador de la campana y no vuelve a
        // subir. Solo cuenta lo ya publicado hacia dentro —el borrador que su
        // autora abre veinte veces mientras lo escribe no es una lectura de
        // nadie— y solo con sesión de verdad, no durante una impersonación:
        // marcaría como leído lo que esa persona no ha visto.
        if ($aviso['publicado_interno'] && !Auth::estaImpersonando()) {
            $this->modelo->marcarLeido((int) $aviso['id'], (int) Auth::usuario()['id']);
        }

        $this->render('avisos/ver', [
            'titulo'      => $aviso['titulo'],
            'aviso'       => $aviso,
            'pastoral'    => $pastoralId ? (new PastoralModel())->porId($pastoralId) : null,
            'puedeEditar' => Auth::tienePermiso('avisos.editar') && Auth::puedeSobrePastoral($pastoralId),
        ]);
    }

    public function eliminar(): void
    {
        $this->requirePermiso('avisos.eliminar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('avisos'));
            return;
        }
        $this->validarCsrf();

        $id    = $this->postInt('id');
        $aviso = $this->modelo->porId($id);
        if ($aviso) {
            $this->requireAlcancePastoral($aviso['pastoral_id'] !== null ? (int) $aviso['pastoral_id'] : null);
            Upload::borrar($aviso['imagen']);
            Upload::borrar($aviso['archivo_pdf']);
            $this->modelo->eliminar($id);
            $this->auditoria('eliminar', 'avisos', $id, $aviso['titulo']);
            Session::flash('success', 'Aviso eliminado.');
        }

        $this->redirect(url_admin('avisos'));
    }

    /**
     * El botón «Compartir» de Facebook da ligas cortas (/share/…, fb.watch) que
     * el reproductor no abre. Se le pregunta a Facebook a dónde llevan y se
     * guarda esa dirección, sin los parámetros de rastreo. Si no contesta, se
     * devuelve la liga tal cual y no pasa la validación.
     */
    private function ligaCompleta(string $liga): string
    {
        $corta = preg_match('#^https://(((www|web|m)\.)?facebook\.com/share/|fb\.watch/)#i', $liga);
        if (!$corta || !function_exists('curl_init')) {
            return $liga;
        }

        $consulta = curl_init($liga);
        curl_setopt_array($consulta, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            // Sin identificarse, Facebook responde «navegador no compatible».
            CURLOPT_USERAGENT      => 'curl/' . curl_version()['version'],
        ]);
        curl_exec($consulta);
        $destino = (string) curl_getinfo($consulta, CURLINFO_REDIRECT_URL);
        curl_close($consulta);

        if (!$this->esVideoDeFacebook($destino)) {
            return $liga;
        }
        // En /watch el número del video va en los parámetros.
        return str_contains($destino, '/watch') ? $destino : strtok($destino, '?');
    }

    /**
     * El reproductor incrustado solo entiende la dirección completa de un
     * video: con una liga corta o la de una página sale un recuadro vacío.
     */
    private function esVideoDeFacebook(string $liga): bool
    {
        $partes = parse_url($liga);

        return strlen($liga) <= 500
            && ($partes['scheme'] ?? '') === 'https'
            && preg_match('/^((www|web|m)\.)?facebook\.com$/i', $partes['host'] ?? '')
            && preg_match('#^/(watch|reel/|[^/]+/videos/)#', $partes['path'] ?? '')
            && filter_var($liga, FILTER_VALIDATE_URL) !== false;
    }

    private function procesarImagen(?string $actual): ?string
    {
        if (!empty($_POST['imagen_quitar'])) {
            Upload::borrar($actual);
            return null;
        }
        return Upload::imagen('imagen', 'avisos', 'aviso', $actual);
    }

    private function procesarPdf(?string $actual): ?string
    {
        if (!empty($_POST['archivo_pdf_quitar'])) {
            Upload::borrar($actual);
            return null;
        }
        return Upload::documento('archivo_pdf', 'boletines', 'boletin', $actual);
    }

    private function scriptEditor(): string
    {
        return '<script src="' . e(url_activo_versionado('assets/js/editor.js')) . '"></script>';
    }
}
