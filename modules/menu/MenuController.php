<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/modules/menu/MenuModel.php';

/**
 * Contenido → Menú del sitio.
 *
 * El árbol del menú público: menús, submenús y lo que cuelga de ellos
 * (secciones fijas y páginas libres), qué se muestra, en qué orden y con qué
 * nombre. Inicio y Contacto son fijos y no aparecen aquí. Ver MenuModel y
 * menu_del_sitio().
 */
class MenuController extends Controller
{
    private MenuModel $modelo;

    public function __construct()
    {
        $this->modelo = new MenuModel();
    }

    public function index(): void
    {
        $this->requirePermiso('menu.ver');

        $this->render('menu/index', [
            'titulo'        => 'Menú del sitio',
            'entradas'      => $this->modelo->entradas(),
            'destinos'      => $this->modelo->destinos(),
            'puedeEditar'   => Auth::tienePermiso('menu.editar'),
            'scriptExtra'   => '<script src="' . e(url_activo_versionado('assets/js/menu_sitio.js')) . '"></script>',
        ]);
    }

    public function guardar(): void
    {
        $this->requirePermiso('menu.editar');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect(url_admin('menu'));
            return;
        }
        $this->validarCsrf();

        $orden     = array_map('strval', (array) ($_POST['orden'] ?? []));
        $visibles  = array_map('boolval', (array) ($_POST['visible'] ?? []));
        $etiquetas = array_map('strval', (array) ($_POST['etiqueta'] ?? []));

        $padres    = array_map('strval', (array) ($_POST['padre'] ?? []));

        // Crear y quitar van en el mismo formulario: primero se guarda lo que
        // está en pantalla, para no perder cambios sin guardar.
        $ajustado = $this->modelo->guardar($orden, $visibles, $etiquetas, $padres);
        $mensaje  = 'Menú guardado. Así se ve ya en el sitio.';

        if ($this->postStr('agregar') !== '') {
            if ($this->modelo->agregarGrupo($this->postStr('nuevo_nombre'), $this->postInt('nuevo_padre'))) {
                $mensaje = 'Menú creado. Cuelga de él lo que quieras con la columna «Cuelga de».';
            } else {
                Session::flash('error', 'El menú nuevo necesita un nombre.');
            }
        } elseif ($this->postInt('quitar') > 0) {
            $this->modelo->eliminarGrupo($this->postInt('quitar'));
            $mensaje = 'Menú quitado. Lo que colgaba de él subió un nivel.';
        }

        if ($ajustado) {
            $mensaje .= ' Un submenú no puede ir dentro de otro submenú, así que se reacomodó.';
        }

        $this->auditoria('editar', 'menu_sitio', 0, 'Menú del sitio');
        Session::flash('success', $mensaje);

        $this->redirect(url_admin('menu'));
    }
}
