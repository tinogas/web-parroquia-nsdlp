<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/modules/portada/PortadaModel.php';

/**
 * Contenido → Portada: en qué orden salen los bloques de la página principal y
 * cuáles se muestran. Usa los permisos del menú del sitio: es la misma tarea
 * (decidir qué se ve y dónde) y la hacen las mismas personas.
 */
class PortadaController extends Controller
{
    private PortadaModel $modelo;

    public function __construct()
    {
        $this->modelo = new PortadaModel();
    }

    public function index(): void
    {
        $this->requirePermiso('menu.ver');

        $this->render('portada/index', [
            'titulo'      => 'Portada',
            'entradas'    => $this->modelo->entradas(),
            'puedeEditar' => Auth::tienePermiso('menu.editar'),
            'scriptExtra' => '<script src="' . e(url_activo_versionado('assets/js/menu_sitio.js')) . '"></script>',
        ]);
    }

    public function guardar(): void
    {
        $this->requirePermiso('menu.editar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('portada'));
            return;
        }
        $this->validarCsrf();

        $orden    = array_map('strval', (array) ($_POST['orden'] ?? []));
        $visibles = array_map('boolval', (array) ($_POST['visible'] ?? []));

        $this->modelo->guardar($orden, $visibles);
        $this->auditoria('editar', 'portada_bloques', 0, 'Portada');
        Session::flash('success', 'Portada guardada. Así se ve ya en el sitio.');

        $this->redirect(url_admin('portada'));
    }
}
