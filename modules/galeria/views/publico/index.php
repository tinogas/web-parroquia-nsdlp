<h1 class="titulo-pagina mb-4">Galería</h1>

<?php if (!$listado['filas']): ?>
<p class="text-muted fst-italic">Todavía no hay fotografías publicadas.</p>
<?php endif; ?>

<div class="row g-3">
    <?php foreach ($listado['filas'] as $album): ?>
    <div class="col-6 col-md-4 col-lg-3">
        <?php require BASE_PATH . '/modules/galeria/views/publico/tarjeta.php'; ?>
    </div>
    <?php endforeach; ?>
</div>

<?php
$paginacion = $listado;
$paginaBase = url_publica('galeria');
require BASE_PATH . '/shared/views/parciales/paginacion.php';
?>
