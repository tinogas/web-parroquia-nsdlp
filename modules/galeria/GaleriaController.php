<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/core/Slug.php';
require_once BASE_PATH . '/modules/galeria/GaleriaModel.php';
require_once BASE_PATH . '/modules/galeria/GaleriaLimpieza.php';

/**
 * Álbumes de fotos en el panel.
 *
 * El alcance se comprueba siempre contra la pastoral del álbum leída de la
 * base, nunca contra lo que venga en el POST. Autorizar y rechazar son solo del
 * administrador: ni el editor, que en el resto de la galería puede con todo.
 */
class GaleriaController extends Controller
{
    /** Lo que hay que escribir para confirmar un borrado en bloque. */
    private const PALABRA = 'ELIMINAR';

    private GaleriaModel $modelo;

    public function __construct()
    {
        $this->modelo = new GaleriaModel();
    }

    // ── Álbumes ─────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->requirePermiso('galeria.ver');

        $filtros = ['publicados', 'sin_publicar'];
        if (Auth::esAdmin()) {
            $filtros[] = 'pendientes';
        }
        $filtro = in_array($this->getStr('filtro'), $filtros, true) ? $this->getStr('filtro') : 'todos';

        $this->render('galeria/lista', [
            'titulo'     => 'Galería',
            'listado'    => $this->modelo->albumes(max(1, $this->getInt('pagina', 1)), $filtro, $this->filtroPastoralSql()),
            'filtro'     => $filtro,
            'pendientes' => Auth::esAdmin() ? $this->modelo->pendientesTotal() : 0,
        ]);
    }

    public function crear(): void
    {
        $this->requirePermiso('galeria.crear');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->render('galeria/album_form', array_merge($this->opcionesPastoral(), [
                'titulo' => 'Nuevo álbum',
            ]));
            return;
        }
        $this->validarCsrf();

        try {
            $pastoralId = $this->pastoralIdValidado();
        } catch (RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            $this->redirect(url_admin('galeria', 'crear'));
            return;
        }

        $nombre = mb_substr($this->postStr('titulo'), 0, 140);
        if ($nombre === '') {
            Session::flash('error', 'Escribe el nombre del álbum.');
            $this->redirect(url_admin('galeria', 'crear'));
            return;
        }

        $liga = $this->postStr('liga_facebook');
        if (!$this->ligaFacebookValida($liga)) {
            Session::flash('error', self::AVISO_LIGA);
            $this->redirect(url_admin('galeria', 'crear'));
            return;
        }

        $id = $this->modelo->crearAlbum([
            'titulo'      => $nombre,
            'slug'        => Slug::unico($nombre, 'galeria_albumes'),
            'descripcion' => mb_substr($this->postStr('descripcion'), 0, 1000) ?: null,
            'fecha'       => $this->fechaValida($this->postStr('fecha')) ?? date('Y-m-d'),
            'pastoral_id' => $pastoralId,
            'usuario_id'  => (int) Auth::usuario()['id'],
            'liga_facebook' => $liga ?: null,
        ]);
        $this->auditoria('crear', 'galeria_albumes', $id);

        Session::flash('success', 'Álbum creado. Ahora sube las fotografías.');
        $this->irAlAlbum($id);
    }

    public function album(): void
    {
        $this->requirePermiso('galeria.ver');
        $album = $this->albumPropio($this->getInt('id'));

        $this->render('galeria/album', array_merge($this->opcionesPastoral(), [
            'titulo'      => $album['titulo'],
            'album'       => $album,
            'fotos'       => $this->modelo->fotos((int) $album['id']),
            'subidas'     => max(0, $this->getInt('subidas')),
            'scriptExtra' => '<script src="' . e(url_activo_versionado('assets/js/lightbox_galeria.js')) . '"></script>'
                           . '<script src="' . e(url_activo_versionado('assets/js/subir_galeria.js')) . '"></script>',
        ]));
    }

    public function guardarAlbum(): void
    {
        $this->requirePermiso('galeria.editar');
        $this->soloPost();
        $album = $this->albumPropio($this->postInt('id'));
        $id    = (int) $album['id'];

        // Publicado el álbum, su nombre, descripción y liga ya los vio el público:
        // cambiarlos es cosa del administrador.
        $textoFijo = $album['publicado'] && !Auth::esAdmin();

        $nombre = $textoFijo ? $album['titulo'] : mb_substr($this->postStr('titulo'), 0, 140);
        if ($nombre === '') {
            Session::flash('error', 'El álbum necesita un nombre.');
            $this->irAlAlbum($id);
        }

        $liga = $textoFijo ? (string) $album['liga_facebook'] : $this->postStr('liga_facebook');
        if (!$textoFijo && !$this->ligaFacebookValida($liga)) {
            Session::flash('error', self::AVISO_LIGA);
            $this->irAlAlbum($id);
        }

        // Cambiar de pastoral es mover el álbum de dueño: solo el administrador.
        $pastoralId = $album['pastoral_id'] !== null ? (int) $album['pastoral_id'] : null;
        if (Auth::esAdmin() && isset($_POST['pastoral_id'])) {
            $pastoralId = $this->postIntONull('pastoral_id');
        }

        $this->modelo->actualizarAlbum($id, [
            'titulo'      => $nombre,
            'descripcion' => $textoFijo ? $album['descripcion'] : (mb_substr($this->postStr('descripcion'), 0, 1000) ?: null),
            'fecha'       => $this->fechaValida($this->postStr('fecha')) ?? $album['fecha'],
            'pastoral_id' => $pastoralId,
            'liga_facebook' => $liga ?: null,
        ]);
        $this->auditoria('editar', 'galeria_albumes', $id);

        Session::flash('success', 'Álbum actualizado.');
        $this->irAlAlbum($id);
    }

    public function publicar(): void
    {
        $this->requirePermiso('galeria.publicar');
        $this->soloPost();
        $album = $this->albumPropio($this->postInt('id'));
        $id    = (int) $album['id'];

        $publicar = $this->postInt('publicar') === 1;
        $this->modelo->publicarAlbum($id, $publicar);
        $this->auditoria($publicar ? 'publicar' : 'despublicar', 'galeria_albumes', $id);

        Session::flash('success', $publicar
            ? 'Álbum publicado. En el sitio se ven solo las fotos que el administrador haya autorizado.'
            : 'El álbum ya no se ve en el sitio.');
        $this->irAlAlbum($id);
    }

    public function eliminarAlbum(): void
    {
        $this->requirePermiso('galeria.eliminar');
        $this->soloPost();
        $album = $this->albumPropio($this->postInt('id'));
        $id    = (int) $album['id'];

        $fotos = $this->modelo->fotos($id);
        $this->modelo->eliminarAlbum($id);
        foreach ($fotos as $foto) {
            $this->borrarArchivos($foto);
        }
        $this->auditoria('eliminar', 'galeria_albumes', $id, $album['titulo'] . ' (' . count($fotos) . ' fotos)');

        Session::flash('success', 'Álbum eliminado con sus fotografías.');
        $this->redirect(url_admin('galeria'));
    }

    // ── Fotografías ─────────────────────────────────────────────────────

    /**
     * Recibe una o varias fotos. subir_galeria.js las manda de una en una y ya
     * reducidas, esperando JSON; sin JavaScript llega el formulario entero.
     */
    public function subir(): void
    {
        $this->requirePermiso('galeria.crear');
        $this->soloPost();

        $porPartes = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
        $album     = $this->modelo->albumPorId($this->postInt('album_id'));
        $pastoral  = $album && $album['pastoral_id'] !== null ? (int) $album['pastoral_id'] : null;

        $rechazo = !$album ? 'No encontramos ese álbum.'
            : (!Auth::puedeSobrePastoral($pastoral) ? 'Ese álbum pertenece a otra pastoral.'
            : (!$this->postBool('autorizacion_imagen')
                ? 'Marca que tienes permiso de las personas que salen en las fotos.' : ''));

        if ($rechazo !== '') {
            if ($porPartes) {
                $this->json(['ok' => false, 'error' => $rechazo], 422);
            }
            Session::flash('error', $rechazo);
            $this->redirect($album && Auth::puedeSobrePastoral($pastoral)
                ? url_admin('galeria', 'album', ['id' => $album['id']])
                : url_admin('galeria'));
        }

        $errores = [];
        $nuevas  = Upload::fotosGaleria('fotos', $errores);
        foreach ($nuevas as $nueva) {
            $fotoId = $this->modelo->agregarFoto(
                $album,
                $nueva['archivo'],
                $nueva['miniatura'],
                (int) Auth::usuario()['id']
            );
            $this->auditoria('crear', 'galeria_imagenes', $fotoId);
        }

        if ($porPartes) {
            $this->json($nuevas
                ? ['ok' => true]
                : ['ok' => false, 'error' => $errores ? implode(' · ', $errores) : 'No llegó ninguna foto.'],
                $nuevas ? 200 : 422);
        }

        if ($nuevas) {
            Session::flash('success', count($nuevas) . ' fotografía(s) subidas. Esperan la autorización del administrador.');
        }
        if ($errores) {
            Session::flash('warning', 'Algunas fotos no se pudieron subir: ' . implode(' · ', $errores));
        }
        if (!$nuevas && !$errores) {
            Session::flash('error', 'Selecciona al menos una fotografía.');
        }
        $this->irAlAlbum((int) $album['id']);
    }

    /** Edita los datos de una foto. */
    public function guardar(): void
    {
        $this->requirePermiso('galeria.editar');
        $this->soloPost();
        $foto = $this->fotoPropia($this->postInt('id'));
        $id   = (int) $foto['id'];

        $datos = [
            'titulo'              => mb_substr($this->postStr('titulo'), 0, 140) ?: null,
            'alt_texto'           => mb_substr($this->postStr('alt_texto'), 0, 160) ?: null,
            'autorizacion_imagen' => $this->postBool('autorizacion_imagen'),
            'orden'               => min(999, max(0, $this->postInt('orden'))),
        ];

        // Lo autorizado fue una foto con su texto: si cambia el texto y quien
        // lo cambia no es el administrador, vuelve a revisión.
        $cambioTexto = (string) $datos['titulo'] !== (string) $foto['titulo']
                    || (string) $datos['alt_texto'] !== (string) $foto['alt_texto'];
        $vuelve = !Auth::esAdmin() && $cambioTexto && ($foto['autorizado'] || $foto['motivo_rechazo'] !== null);

        $this->modelo->actualizarFoto($id, $datos, $vuelve);
        $this->auditoria('editar', 'galeria_imagenes', $id);

        if ($vuelve) {
            Session::flash('warning', 'Fotografía actualizada. Como cambió su texto, vuelve a esperar autorización.');
        } else {
            Session::flash('success', 'Fotografía actualizada.');
        }
        $this->irAlAlbum((int) $foto['album_id']);
    }

    public function portada(): void
    {
        $this->requirePermiso('galeria.editar');
        $this->soloPost();
        $foto = $this->fotoPropia($this->postInt('id'));

        $this->modelo->ponerPortada((int) $foto['album_id'], (int) $foto['id']);
        $this->auditoria('editar', 'galeria_albumes', (int) $foto['album_id'], 'portada: foto ' . $foto['id']);

        Session::flash('success', 'Esa foto es ahora la portada del álbum. En el sitio se usa cuando esté autorizada.');
        $this->irAlAlbum((int) $foto['album_id']);
    }

    public function eliminar(): void
    {
        $this->requirePermiso('galeria.eliminar');
        $this->soloPost();
        $foto = $this->fotoPropia($this->postInt('id'));

        $this->modelo->eliminarFoto((int) $foto['id']);
        $this->borrarArchivos($foto);
        $this->auditoria('eliminar', 'galeria_imagenes', (int) $foto['id']);

        Session::flash('success', 'Fotografía eliminada.');
        $this->irAlAlbum((int) $foto['album_id']);
    }

    // ── Autorización (solo administrador) ───────────────────────────────

    /** Autoriza las fotos que venían en el formulario: fotos[id] = huella. */
    public function autorizar(): void
    {
        $this->requireAdmin();
        $this->soloPost();
        $album = $this->albumPropio($this->postInt('album_id'));

        $enviadas = is_array($_POST['fotos'] ?? null) ? $_POST['fotos'] : [];
        $hechas = $cambiadas = $sinPermiso = 0;

        foreach ($this->modelo->fotos((int) $album['id']) as $foto) {
            if (!isset($enviadas[$foto['id']])) {
                continue;
            }
            if ($enviadas[$foto['id']] !== GaleriaModel::huella($foto)) {
                $cambiadas++;
            } elseif (!$foto['autorizacion_imagen']) {
                $sinPermiso++;
            } elseif (!$foto['autorizado']) {
                $this->modelo->autorizar((int) $foto['id'], (int) Auth::usuario()['id']);
                $this->auditoria('autorizar', 'galeria_imagenes', (int) $foto['id']);
                $hechas++;
            }
        }

        if ($hechas) {
            Session::flash('success', $hechas . ' fotografía(s) autorizadas.');
        }
        if ($cambiadas) {
            Session::flash('warning', $cambiadas . ' cambiaron mientras las revisabas y siguen pendientes. Vuelve a verlas.');
        }
        if ($sinPermiso) {
            Session::flash('error', $sinPermiso . ' no tienen marcado el permiso de las personas y no se pueden autorizar.');
        }
        $this->irAlAlbum((int) $album['id']);
    }

    public function rechazar(): void
    {
        $this->requireAdmin();
        $this->soloPost();
        $foto = $this->fotoPropia($this->postInt('id'));

        $motivo = mb_substr($this->postStr('motivo'), 0, 300);
        if ($motivo === '') {
            Session::flash('error', 'Escribe el motivo del rechazo.');
            $this->irAlAlbum((int) $foto['album_id']);
        }

        $this->modelo->rechazar((int) $foto['id'], $motivo);
        $this->auditoria('rechazar', 'galeria_imagenes', (int) $foto['id'], $motivo);

        Session::flash('success', 'Fotografía rechazada.');
        $this->irAlAlbum((int) $foto['album_id']);
    }

    // ── Espacio y limpieza (solo administrador) ─────────────────────────

    public function espacio(): void
    {
        $this->requireAdmin();
        $limpieza = new GaleriaLimpieza();
        $limpieza->purgarVencidas();

        $disco = $limpieza->enDisco();
        $rechazadas = $limpieza->rechazadas();
        $pesoRechazadas = 0;
        foreach ($rechazadas as $foto) {
            $pesoRechazadas += ($disco[$foto['archivo']][0] ?? 0) + ($disco[$foto['miniatura'] ?? ''][0] ?? 0);
        }

        $this->render('galeria/espacio', [
            'titulo'         => 'Espacio de la galería',
            'total'          => array_sum(array_column($disco, 0)),
            'archivos'       => count($disco),
            'albumes'        => $limpieza->espacioPorAlbum($disco),
            'rechazadas'     => count($rechazadas),
            'pesoRechazadas' => $pesoRechazadas,
            'sueltos'        => $limpieza->sueltos($disco),
            'dias'           => GaleriaLimpieza::DIAS_RECHAZADA,
            'palabra'        => self::PALABRA,
        ]);
    }

    public function borrarRechazadas(): void
    {
        $this->exigirConfirmacion();
        $borradas = (new GaleriaLimpieza())->borrarRechazadas();
        $this->auditoria('eliminar', 'galeria_imagenes', 0, $borradas . ' foto(s) rechazadas, en bloque');

        Session::flash('success', $borradas . ' fotografía(s) rechazadas borradas.');
        $this->redirect(url_admin('galeria', 'espacio'));
    }

    public function borrarSueltos(): void
    {
        $this->exigirConfirmacion();
        $limpieza = new GaleriaLimpieza();

        // Solo lo que se le enseñó y sigue suelto: la lista que llega no se cree sola.
        $enviadas = array_filter((array) ($_POST['rutas'] ?? []), 'is_string');
        $borrar = array_intersect(array_keys($limpieza->sueltos($limpieza->enDisco())), $enviadas);
        foreach ($borrar as $ruta) {
            Upload::borrar($ruta);
        }
        $this->auditoria('eliminar', 'galeria_imagenes', 0, count($borrar) . ' archivo(s) sueltos de la galería');

        Session::flash('success', count($borrar) . ' archivo(s) sueltos borrados.');
        $this->redirect(url_admin('galeria', 'espacio'));
    }

    // ── Interno ─────────────────────────────────────────────────────────

    private function exigirConfirmacion(): void
    {
        $this->requireAdmin();
        $this->soloPost();
        if (mb_strtoupper(trim($this->postStr('confirmacion'))) !== self::PALABRA) {
            Session::flash('error', 'No se borró nada: escribe ' . self::PALABRA . ' para confirmar.');
            $this->redirect(url_admin('galeria', 'espacio'));
        }
    }

    /** Las acciones que escriben solo llegan por POST y con su token. */
    private function soloPost(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('galeria'));
        }
        $this->validarCsrf();
    }

    private function albumPropio(int $id): array
    {
        $album = $this->modelo->albumPorId($id);
        if (!$album) {
            Session::flash('error', 'No encontramos ese álbum.');
            $this->redirect(url_admin('galeria'));
        }
        $this->requireAlcancePastoral($album['pastoral_id'] !== null ? (int) $album['pastoral_id'] : null);
        return $album;
    }

    private function fotoPropia(int $id): array
    {
        $foto = $this->modelo->fotoPorId($id);
        if (!$foto) {
            Session::flash('error', 'No encontramos esa fotografía.');
            $this->redirect(url_admin('galeria'));
        }
        $this->requireAlcancePastoral($foto['album_pastoral_id'] !== null ? (int) $foto['album_pastoral_id'] : null);
        return $foto;
    }

    private function irAlAlbum(int $id): void
    {
        $this->redirect(url_admin('galeria', 'album', ['id' => $id]));
    }

    private function borrarArchivos(array $foto): void
    {
        Upload::borrar($foto['archivo']);
        Upload::borrar($foto['miniatura']);
    }

    private const AVISO_LIGA = 'La liga debe ser de Facebook (empieza con https://) y no pasar de 500 caracteres.';

    /** Vacía, o una dirección de Facebook: el botón público no lleva a otro lado. */
    private function ligaFacebookValida(string $liga): bool
    {
        return $liga === '' || (strlen($liga) <= 500
            && preg_match('#^https://([a-z0-9-]+\.)?(facebook\.com|fb\.com|fb\.watch)/#i', $liga) === 1
            && filter_var($liga, FILTER_VALIDATE_URL) !== false);
    }

    private function fechaValida(string $fecha): ?string
    {
        $d = DateTime::createFromFormat('!Y-m-d', $fecha);
        return $d && $d->format('Y-m-d') === $fecha ? $fecha : null;
    }
}
