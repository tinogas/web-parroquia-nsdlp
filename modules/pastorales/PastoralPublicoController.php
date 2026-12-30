<?php
require_once BASE_PATH . '/core/ControllerPublico.php';
require_once BASE_PATH . '/modules/pastorales/PastoralModel.php';
require_once BASE_PATH . '/modules/bloques/BloqueModel.php';
require_once BASE_PATH . '/modules/centros/CentroModel.php';
require_once BASE_PATH . '/modules/avisos/AvisoModel.php';
require_once BASE_PATH . '/modules/eventos/EventoModel.php';
require_once BASE_PATH . '/modules/galeria/GaleriaModel.php';

class PastoralPublicoController extends ControllerPublico
{
    public function index(): void
    {
        $agrupado = (new PastoralModel())->activasAgrupadas();

        $this->render('pastorales/publico/index', [
            'metaTitulo'      => 'Pastorales',
            'metaDescripcion' => 'Pastorales y grupos de la Parroquia Nuestra Señora de la Paz: coro, catequesis, caridad, jóvenes y más.',
            'urlCanonica'     => url_publica('pastorales'),
            'comisiones'      => $agrupado['comisiones'],
            'sueltas'         => $agrupado['sueltas'],
            'bloques'         => (new BloqueModel())->porZona('pastorales'),
        ]);
    }

    public function ver(): void
    {
        $slug     = $this->slug();
        $modelo   = new PastoralModel();
        $pastoral = $slug !== '' ? $modelo->porSlugActiva($slug) : null;

        if (!$pastoral) {
            // Dirección que cambió (ver PASTORAL_SLUGS_ANTERIORES): se manda a la nueva.
            if ($slug !== '' && isset(PASTORAL_SLUGS_ANTERIORES[$slug])) {
                header('Location: ' . url_publica('pastorales', ['slug' => PASTORAL_SLUGS_ANTERIORES[$slug]]), true, 301);
                return;
            }
            $this->noEncontrado();
            return;
        }

        $pastoralId = (int) $pastoral['id'];

        $this->render('pastorales/publico/detalle', [
            'metaTitulo'      => $pastoral['nombre'],
            'metaDescripcion' => $pastoral['descripcion_corta'] ?: resumen($pastoral['descripcion']),
            'ogImagen'        => $pastoral['imagen'] ?: null,
            'urlCanonica'     => url_publica('pastorales', ['slug' => $pastoral['slug']]),
            'pastoral'        => $pastoral,
            'comisionPadre'   => $pastoral['pastoral_padre_id'] ? $modelo->porId((int) $pastoral['pastoral_padre_id']) : null,
            'hijas'           => $modelo->hijasActivas($pastoralId),
            'centro'          => $pastoral['centro_id'] ? (new CentroModel())->porId((int) $pastoral['centro_id']) : null,
            'actividades'     => $modelo->actividadesActivas($pastoralId),
            'avisos'          => seccion_visible('avisos') ? (new AvisoModel())->publicadosPorPastoral($pastoralId) : [],
            'documentos'      => $modelo->documentosActivos($pastoralId),
            'proximosEventos' => seccion_visible('eventos') ? (new EventoModel())->proximos(4, $pastoralId) : [],
            'albumes'         => seccion_visible('galeria') ? (new GaleriaModel())->albumesPublicosDePastoral($pastoralId) : [],
        ]);
    }

    private function slug(): string
    {
        $slug = strtolower(trim((string) ($_GET['slug'] ?? '')));
        return preg_match('/^[a-z0-9\-]{1,80}$/', $slug) ? $slug : '';
    }
}
