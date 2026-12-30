<?php
/**
 * Layout del sitio público.
 *
 * Variables que puede definir el controlador:
 *   $titulo           encabezado de la página
 *   $metaTitulo       título del navegador y de los buscadores
 *   $metaDescripcion  resumen para buscadores y redes
 *   $ogImagen         imagen de vista previa al compartir
 *   $urlCanonica      dirección oficial de la página
 *   $sinIndexar       true para pedir a los buscadores que no la registren
 *   $hero             HTML de la cabecera destacada, si la hay
 *   $jsonLd           arreglo con datos estructurados (schema.org), o null
 */
$nombreSitio  = Config::get('parroquia_nombre', APP_NAME);
$tituloPagina = isset($metaTitulo) && $metaTitulo !== ''
    ? $metaTitulo . ' — ' . $nombreSitio
    : $nombreSitio;
$descripcion  = $metaDescripcion ?? Config::get('meta_descripcion');
$imagenSocial = $ogImagen ?? Config::get('og_imagen');
$canonica     = $urlCanonica ?? null;
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($tituloPagina) ?></title>

    <?php if ($descripcion !== ''): ?>
    <meta name="description" content="<?= e($descripcion) ?>">
    <?php endif; ?>
    <?php if (!empty($sinIndexar)): ?>
    <meta name="robots" content="noindex, follow">
    <?php endif; ?>
    <?php if ($canonica): ?>
    <link rel="canonical" href="<?= e(url_absoluta($canonica)) ?>">
    <?php endif; ?>

    <meta property="og:type"        content="website">
    <meta property="og:site_name"   content="<?= e($nombreSitio) ?>">
    <meta property="og:title"       content="<?= e($tituloPagina) ?>">
    <?php if ($canonica): ?>
    <meta property="og:url"         content="<?= e(url_absoluta($canonica)) ?>">
    <?php endif; ?>
    <?php if ($descripcion !== ''): ?>
    <meta property="og:description" content="<?= e($descripcion) ?>">
    <?php endif; ?>
    <?php if ($imagenSocial !== ''): ?>
    <meta property="og:image"       content="<?= e(url_absoluta(url_activo($imagenSocial))) ?>">
    <?php endif; ?>
    <meta name="twitter:card" content="summary_large_image">

    <?php if (!empty($jsonLd)): ?>
    <script type="application/ld+json"><?= json_encode(
        $jsonLd,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    ) ?></script>
    <?php endif; ?>

    <?php if (Config::tiene('favicon')): ?>
    <link rel="icon" href="<?= e(url_activo(Config::get('favicon'))) ?>">
    <?php endif; ?>

    <?php /* Marca que hay JavaScript antes de pintar nada: el CSS lo usa para
             que lo que depende de él —las pestañas de días en Horarios— se vea
             completo, todo desplegado, cuando el script no llega a cargar. */ ?>
    <script>document.documentElement.classList.add('js');</script>
    <?php /* Al recargar se empieza arriba, no donde se iba. Va en el head para
             llegar antes de que el navegador restaure la posición; «Atrás»
             sigue regresando al mismo lugar. */ ?>
    <script>
    (function () {
        var nav = window.performance && performance.getEntriesByType('navigation')[0];
        if (!nav || nav.type !== 'reload') { return; }
        history.scrollRestoration = 'manual';
        addEventListener('load', function () {
            // Un turno después: el navegador restaura la posición (o salta al
            // #ancla) al terminar de cargar, y esto tiene que ir detrás.
            setTimeout(function () {
                scrollTo({ top: 0, behavior: 'instant' });
                history.scrollRestoration = 'auto';
            }, 50);
        });
    })();
    </script>

    <link rel="preload" href="<?= e(url_activo('assets/fonts/fraunces-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="<?= e(url_activo('assets/fonts/inter-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(url_activo_versionado('assets/css/publico.css')) ?>">
</head>
<body class="sitio-publico">

<a class="visually-hidden-focusable salto-contenido" href="#contenido">Saltar al contenido</a>

<?php require BASE_PATH . '/shared/views/parciales/publico_navbar.php'; ?>

<?php if (!empty($hero)) { echo $hero; /* HTML compuesto por el controlador */ } ?>

<?php /* $sinContenedor: la vista arma sus propias franjas a todo el ancho
         (la portada); si no, va en el contenedor de siempre. */ ?>
<?php if (!empty($sinContenedor)): ?>
<main id="contenido">
    <?php if (!empty($flash)): ?>
    <div class="container pt-4"><?php require BASE_PATH . '/shared/views/parciales/flash.php'; ?></div>
    <?php endif; ?>
    <?php require $vistaPath; ?>
</main>
<?php else: ?>
<main id="contenido" class="py-4 py-md-5">
    <div class="container">
        <?php if (!empty($flash)) { require BASE_PATH . '/shared/views/parciales/flash.php'; } ?>
        <?php require $vistaPath; ?>
    </div>
</main>
<?php endif; ?>

<?php require BASE_PATH . '/shared/views/parciales/publico_footer.php'; ?>

<button type="button" class="volver-arriba" aria-label="Volver arriba" title="Volver arriba">
    <i class="bi bi-arrow-up" aria-hidden="true"></i>
</button>

<script>const APP_URL = <?= json_encode(url_base(), JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url_activo_versionado('assets/js/publico.js')) ?>"></script>
<?php if (isset($scriptExtra)) { echo $scriptExtra; } ?>
</body>
</html>
