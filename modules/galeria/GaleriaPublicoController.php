<?php
require_once BASE_PATH . '/core/ControllerPublico.php';
require_once BASE_PATH . '/modules/galeria/GaleriaModel.php';

class GaleriaPublicoController extends ControllerPublico
{
    /** Las tarjetas de los álbumes. */
    public function index(): void
    {
        $this->render('galeria/publico/index', [
            'metaTitulo'      => 'Galería',
            'metaDescripcion' => 'Fotografías de la vida de la Parroquia Nuestra Señora de la Paz.',
            'urlCanonica'     => url_publica('galeria'),
            'listado'         => (new GaleriaModel())->albumesPublicos(max(1, $this->getInt('pagina', 1))),
        ]);
    }

    /** Un álbum con sus fotos autorizadas. */
    public function ver(): void
    {
        $slug   = strtolower(trim((string) ($_GET['slug'] ?? '')));
        $modelo = new GaleriaModel();
        $album  = preg_match('/^[a-z0-9\-]{1,120}$/', $slug) ? $modelo->albumPublicoPorSlug($slug) : null;

        if (!$album) {
            $this->noEncontrado();
            return;
        }

        $this->render('galeria/publico/ver', [
            'metaTitulo'      => $album['titulo'],
            'metaDescripcion' => $album['descripcion']
                ? resumen($album['descripcion'])
                : 'Fotografías: ' . $album['titulo'] . '.',
            'ogImagen'        => $album['portada'],
            'urlCanonica'     => url_publica('galeria', ['slug' => $album['slug']]),
            'album'           => $album,
            'fotos'           => $modelo->fotosVisibles((int) $album['id']),
            'scriptExtra'     => '<script src="' . e(url_activo_versionado('assets/js/lightbox_galeria.js')) . '"></script>',
        ]);
    }
}
