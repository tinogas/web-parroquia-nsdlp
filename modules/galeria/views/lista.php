<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Galería</h1>
        <p class="text-muted mb-0 small">
            En el sitio se ven los álbumes <strong>publicados</strong>, y de ellos solo las fotos
            <strong>autorizadas</strong> por el administrador.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if (Auth::esAdmin()): ?>
        <a href="<?= e(url_admin('galeria', 'espacio')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-hdd me-1"></i>Espacio y limpieza
        </a>
        <?php endif; ?>
        <?php if (Auth::tienePermiso('galeria.crear')): ?>
        <a href="<?= e(url_admin('galeria', 'crear')) ?>" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Nuevo álbum
        </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($pendientes): ?>
<div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
    <span>
        <i class="bi bi-hourglass-split me-1"></i>
        <strong><?= (int) $pendientes ?></strong> fotografía(s) esperan tu autorización.
    </span>
    <a href="<?= e(url_admin('galeria', '', ['filtro' => 'pendientes'])) ?>" class="btn btn-sm btn-warning">Revisar</a>
</div>
<?php endif; ?>

<?php
$filtros = ['todos' => 'Todos', 'publicados' => 'Publicados', 'sin_publicar' => 'Sin publicar'];
if (Auth::esAdmin()) {
    $filtros['pendientes'] = 'Por autorizar';
}
?>
<div class="btn-group btn-group-sm mb-3 flex-wrap" role="group">
    <?php foreach ($filtros as $clave => $etiqueta): ?>
    <a href="<?= e(url_admin('galeria', '', $clave !== 'todos' ? ['filtro' => $clave] : [])) ?>"
       class="btn <?= $filtro === $clave ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= e($etiqueta) ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$listado['filas']): ?>
<div class="card border-0 shadow-sm">
    <div class="card-body text-center py-5">
        <div class="display-6 text-body-tertiary mb-2"><i class="bi bi-images"></i></div>
        <p class="text-muted mb-0">No hay álbumes que mostrar.</p>
    </div>
</div>
<?php else: ?>
<div class="row g-3">
    <?php foreach ($listado['filas'] as $album): ?>
    <div class="col-6 col-md-4 col-lg-3">
        <a href="<?= e(url_admin('galeria', 'album', ['id' => $album['id']])) ?>"
           class="card border-0 shadow-sm h-100 text-decoration-none text-body">
            <?php if ($album['portada']): ?>
            <img src="<?= e(url_activo($album['portada'])) ?>" class="card-img-top" alt="" loading="lazy"
                 style="height:140px;object-fit:cover">
            <?php else: ?>
            <div class="card-img-top d-flex align-items-center justify-content-center bg-light text-body-tertiary"
                 style="height:140px"><i class="bi bi-images fs-1"></i></div>
            <?php endif; ?>
            <div class="card-body p-2">
                <h2 class="h6 fw-bold mb-1"><?= e($album['titulo']) ?></h2>
                <p class="small text-muted mb-2">
                    <?= e(fecha_larga($album['fecha'])) ?> · <?= (int) $album['total'] ?> foto(s)
                </p>
                <div class="d-flex flex-wrap gap-1">
                    <?php if ($album['publicado']): ?>
                    <span class="badge bg-success-subtle text-success-emphasis">Publicado</span>
                    <?php else: ?>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis">Sin publicar</span>
                    <?php endif; ?>
                    <?php if ($album['pendientes']): ?>
                    <span class="badge bg-warning text-dark"><?= (int) $album['pendientes'] ?> pendiente(s)</span>
                    <?php endif; ?>
                    <?php if ($album['rechazadas']): ?>
                    <span class="badge bg-danger-subtle text-danger-emphasis"><?= (int) $album['rechazadas'] ?> rechazada(s)</span>
                    <?php endif; ?>
                    <span class="badge bg-light text-secondary border text-wrap text-start">
                        <?= e($album['pastoral_nombre'] ?? 'General') ?>
                    </span>
                </div>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$paginacion = $listado;
$paginaBase = url_admin('galeria', '', $filtro !== 'todos' ? ['filtro' => $filtro] : []);
require BASE_PATH . '/shared/views/parciales/paginacion.php';
?>
