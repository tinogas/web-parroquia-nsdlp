<?php
/**
 * Menú del sitio.
 *
 * Inicio primero y Contacto al final, en el botón dorado, son fijos. Lo de en
 * medio —las secciones fijas y las páginas libres— sale de menu_del_sitio()
 * (core/helpers.php), que se administra en Contenido → Menú del sitio: qué
 * se muestra, en qué orden y con qué nombre. Esa función ya descarta las
 * secciones cuyo módulo no existe, las apagadas y las páginas sin publicar, y
 * entrega el árbol: cada menú es un desplegable y cada submenú, un grupo que
 * se abre dentro de él (Bootstrap no anida desplegables).
 */
$moduloActual = $_GET['modulo'] ?? 'inicio';

// El router deja $_GET['slug'] tanto en /mi-pagina como en /pagina/mi-pagina.
$estaActiva = static fn (array $entrada): bool => $entrada['tipo'] === 'seccion'
    ? $moduloActual === $entrada['modulo']
    : $moduloActual === 'pagina' && ($_GET['slug'] ?? '') === $entrada['slug'];
$direccion = static fn (array $entrada): string => $entrada['tipo'] === 'seccion'
    ? url_publica($entrada['modulo'])
    : url_publica('pagina', ['slug' => $entrada['slug']]);
// Para marcar el menú o submenú donde está la página que se está viendo.
$contieneActiva = static function (array $menu) use (&$contieneActiva, $estaActiva): bool {
    foreach ($menu['hijos'] as $hija) {
        if ($hija['tipo'] === 'submenu' ? $contieneActiva($hija) : $estaActiva($hija)) {
            return true;
        }
    }
    return false;
};

// El nombre sale de Configuración, tal como se capturó. Si empieza con
// «Parroquia», esa palabra va arriba, en dorado, y el resto debajo.
$nombreMarca = trim(Config::get('parroquia_nombre', APP_NAME));
$lineaArriba = '';
if (preg_match('/^(parroquia)\s+(.+)$/iu', $nombreMarca, $partes)) {
    [, $lineaArriba, $nombreMarca] = $partes;
}
?>
<header>
<nav class="navbar navbar-expand-xl navbar-dark barra-sitio sticky-top">
    <div class="container">

        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= e(url_publica('inicio')) ?>">
            <?php if (Config::tiene('logo')): ?>
                <img src="<?= e(url_activo(Config::get('logo'))) ?>" alt="" height="38">
            <?php else: ?>
                <i class="bi bi-house-heart fs-4 text-dorado"></i>
            <?php endif; ?>
            <span class="marca-texto">
                <?php if ($lineaArriba !== ''): ?>
                <span class="marca-linea1"><?= e($lineaArriba) ?></span>
                <?php endif; ?>
                <span class="marca-linea2"><?= e($nombreMarca) ?></span>
            </span>
        </a>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse"
                data-bs-target="#menuSitio" aria-controls="menuSitio" aria-expanded="false"
                aria-label="Mostrar el menú">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="menuSitio">
            <ul class="navbar-nav ms-auto align-items-xl-center">
                <li class="nav-item">
                    <a class="nav-link <?= $moduloActual === 'inicio' ? 'active' : '' ?>"
                       href="<?= e(url_publica('inicio')) ?>">Inicio</a>
                </li>

                <?php foreach (menu_del_sitio() as $entrada): ?>
                    <?php if ($entrada['tipo'] === 'submenu'): ?>
                    <li class="nav-item dropdown">
                        <button type="button" class="nav-link dropdown-toggle <?= $contieneActiva($entrada) ? 'active' : '' ?>"
                                data-bs-toggle="dropdown" data-bs-auto-close="outside"
                                aria-expanded="false"><?= e($entrada['etiqueta']) ?></button>
                        <ul class="dropdown-menu">
                            <?php foreach ($entrada['hijos'] as $hija): ?>
                            <?php if ($hija['tipo'] === 'submenu'): ?>
                            <?php $abierto = $contieneActiva($hija); ?>
                            <li>
                                <button type="button" class="dropdown-item submenu-alterna"
                                        data-bs-toggle="collapse" data-bs-target="#submenu<?= (int) $hija['id'] ?>"
                                        aria-controls="submenu<?= (int) $hija['id'] ?>"
                                        aria-expanded="<?= $abierto ? 'true' : 'false' ?>">
                                    <?= e($hija['etiqueta']) ?> <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                </button>
                                <ul class="collapse list-unstyled submenu-lista <?= $abierto ? 'show' : '' ?>"
                                    id="submenu<?= (int) $hija['id'] ?>">
                                    <?php foreach ($hija['hijos'] as $nieta): ?>
                                    <li><a class="dropdown-item <?= $estaActiva($nieta) ? 'active' : '' ?>"
                                           href="<?= e($direccion($nieta)) ?>"><?= e($nieta['etiqueta']) ?></a></li>
                                    <?php endforeach; ?>
                                </ul>
                            </li>
                            <?php else: ?>
                            <li><a class="dropdown-item <?= $estaActiva($hija) ? 'active' : '' ?>"
                                   href="<?= e($direccion($hija)) ?>"><?= e($hija['etiqueta']) ?></a></li>
                            <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    </li>
                    <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $estaActiva($entrada) ? 'active' : '' ?>"
                           href="<?= e($direccion($entrada)) ?>"><?= e($entrada['etiqueta']) ?></a>
                    </li>
                    <?php endif; ?>
                <?php endforeach; ?>

                <?php if (Router::existeRutaPublica('contacto')): ?>
                <li class="nav-item ms-xl-2 mt-2 mt-xl-0">
                    <a class="btn btn-sm btn-dorado" href="<?= e(url_publica('contacto')) ?>">
                        <i class="bi bi-geo-alt me-1"></i>Contacto
                    </a>
                </li>
                <?php endif; ?>
            </ul>
        </div>

    </div>
</nav>
</header>
