<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/modules/capacitacion/CapacitacionModel.php';

/**
 * CapacitacionController — El manual en PDF y los videos de capacitación. Los
 * ve cualquier cuenta del panel; la lista y las ligas las cambia solo el
 * administrador. Los videos no se guardan aquí: se liga el que está en YouTube.
 */
class CapacitacionController extends Controller
{
    private const MANUAL = BASE_PATH . '/docs/manual/Manual-de-usuario.pdf';

    private CapacitacionModel $modelo;

    public function __construct()
    {
        $this->modelo = new CapacitacionModel();
    }

    public function index(): void
    {
        $this->requireAuth();
        $this->render('capacitacion/lista', [
            'titulo'    => 'Capacitación',
            'capitulos' => $this->modelo->todos(!Auth::esAdmin()),
            'manualMb'  => is_file(self::MANUAL) ? round(filesize(self::MANUAL) / 1048576, 1) : null,
        ]);
    }

    public function ver(): void
    {
        $this->requireAuth();
        $capitulo = $this->modelo->porId($this->getInt('id'));
        if (!$capitulo || (!$capitulo['activo'] && !Auth::esAdmin())) {
            $this->fallo('Ese video no existe.');
        }

        $visibles = $this->modelo->todos(!Auth::esAdmin());
        $i        = array_search((int) $capitulo['id'], array_map('intval', array_column($visibles, 'id')), true);
        $video    = (string) $capitulo['video_url'];

        $this->render('capacitacion/ver', [
            'titulo'    => $capitulo['titulo'],
            'capitulo'  => $capitulo,
            'video'     => $video,
            'youtube'   => self::youtubeId($video),
            'anterior'  => $visibles[$i - 1] ?? null,
            'siguiente' => $visibles[$i + 1] ?? null,
        ]);
    }

    /** El manual completo. Está en docs/, que el servidor no publica: sale por aquí. */
    public function manual(): void
    {
        $this->requireAuth();
        if (!is_file(self::MANUAL)) {
            $this->fallo('Todavía no está el PDF del manual.');
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="Manual-de-usuario.pdf"');
        header('Content-Length: ' . filesize(self::MANUAL));
        header_remove('Pragma');
        header_remove('Expires');
        header('Cache-Control: private, no-cache');
        readfile(self::MANUAL);
        exit;
    }

    // ── Administración ──────────────────────────────────────────────────

    public function editar(): void
    {
        $this->requireAdmin();
        $id       = $this->getInt('id');
        $capitulo = $id ? $this->modelo->porId($id) : null;
        if ($id && !$capitulo) {
            $this->fallo('Ese video no existe.');
        }
        $this->render('capacitacion/form', [
            'titulo'   => $capitulo ? 'Editar video' : 'Nuevo video',
            'capitulo' => $capitulo,
            // Uno nuevo ya trae el número que sigue, para que se enliste como los demás.
            'sugerido' => $capitulo ? '' : $this->siguienteNumero() . '. ',
        ]);
    }

    public function guardar(): void
    {
        $this->enviado();
        $id      = $this->postInt('id');
        $volver  = url_admin('capacitacion', 'editar', $id ? ['id' => $id] : []);
        $titulo  = mb_substr($this->postStr('titulo'), 0, 150);
        $video   = $this->postStr('video_url');

        if ($titulo === '') {
            $this->fallo('Escribe el título.', $volver);
        }
        if (!self::ligaValida($video)) {
            $this->fallo('La liga del video debe empezar con https:// y no pasar de 255 caracteres.', $volver);
        }

        $id = $this->modelo->guardar($id, [
            'titulo'      => $titulo,
            'descripcion' => mb_substr($this->postStr('descripcion'), 0, 255) ?: null,
            'video_url'   => $video ?: null,
            'activo'      => $this->postBool('activo'),
        ]);
        $this->auditoria('guardar', 'capacitacion', $id, $titulo);
        $this->listo('Video guardado.');
    }

    /** Todas las ligas en una sola pantalla, para pegarlas de corrido. */
    public function ligas(): void
    {
        $this->requireAdmin();
        $this->render('capacitacion/ligas', [
            'titulo'    => 'Ligas de los videos',
            'capitulos' => $this->modelo->todos(),
        ]);
    }

    public function ligasGuardar(): void
    {
        $this->enviado();
        $ligas = is_array($_POST['video'] ?? null) ? $_POST['video'] : [];
        $malas = [];
        foreach ($this->modelo->todos() as $c) {
            $id = (int) $c['id'];
            if (!isset($ligas[$id]) || !is_string($ligas[$id])) {
                continue;
            }
            $url = trim($ligas[$id]);
            if (!self::ligaValida($url)) {
                $malas[] = $c['titulo'];
                continue;
            }
            $this->modelo->guardarVideo($id, $url ?: null);
        }
        $this->auditoria('editar', 'capacitacion', 0, 'Ligas de los videos');
        if ($malas) {
            $this->fallo('No se guardó la liga de: ' . implode(', ', $malas) . '. Debe empezar con https://.',
                         url_admin('capacitacion', 'ligas'));
        }
        $this->listo('Ligas guardadas.');
    }

    public function mover(): void
    {
        $this->enviado();
        $this->modelo->mover($this->postInt('id'), $this->postStr('hacia') === 'arriba' ? -1 : 1);
        $this->redirect(url_admin('capacitacion'));
    }

    public function eliminar(): void
    {
        $this->enviado();
        $id = $this->postInt('id');
        $this->modelo->eliminar($id);
        $this->auditoria('eliminar', 'capacitacion', $id);
        $this->listo('Video quitado de la lista.');
    }

    // ── Apoyo ───────────────────────────────────────────────────────────

    private static function ligaValida(string $url): bool
    {
        return $url === '' || (str_starts_with($url, 'https://') && strlen($url) <= 255
            && filter_var($url, FILTER_VALIDATE_URL) !== false);
    }

    /** El identificador del video si la liga es de YouTube. */
    private static function youtubeId(string $url): ?string
    {
        $patron = '#^https://(?:youtu\.be/|(?:www\.|m\.)?youtube\.com/(?:watch\?(?:[^\#]*&)?v=|embed/|shorts/|live/))([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])#';
        return preg_match($patron, $url, $m) ? $m[1] : null;
    }

    private function siguienteNumero(): int
    {
        // (int) de «25. Avisos» es 25, y de un título sin número, 0.
        $numeros = array_map('intval', array_column($this->modelo->todos(), 'titulo'));
        return max([0, ...$numeros]) + 1;
    }

    private function enviado(): void
    {
        $this->requireAdmin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('capacitacion'));
        }
        $this->validarCsrf();
    }

    private function fallo(string $mensaje, ?string $url = null): never
    {
        Session::flash('error', $mensaje);
        $this->redirect($url ?? url_admin('capacitacion'));
        exit;
    }

    private function listo(string $mensaje): never
    {
        Session::flash('success', $mensaje);
        $this->redirect(url_admin('capacitacion'));
        exit;
    }
}
