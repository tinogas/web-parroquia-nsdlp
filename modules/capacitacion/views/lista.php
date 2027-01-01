<?php $admin = Auth::esAdmin(); ?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Capacitación</h1>
        <p class="text-muted small mb-0">El manual de usuario y los videos de cada módulo.</p>
    </div>
    <?php if ($admin): ?>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url_admin('capacitacion', 'ligas')) ?>" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-link-45deg me-1"></i>Pegar ligas
        </a>
        <a href="<?= e(url_admin('capacitacion', 'editar')) ?>" class="btn btn-sm btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Nuevo video
        </a>
    </div>
    <?php endif; ?>
</div>

<?php if ($manualMb !== null): ?>
<a href="<?= e(url_admin('capacitacion', 'manual')) ?>" target="_blank" rel="noopener"
   class="card border-0 shadow-sm mb-4 text-decoration-none text-body">
    <div class="card-body d-flex align-items-center gap-3">
        <i class="bi bi-file-earmark-pdf fs-1 text-dorado"></i>
        <div class="flex-grow-1">
            <span class="fw-bold d-block">Manual de usuario</span>
            <span class="text-muted small">Todos los capítulos en un PDF (<?= e($manualMb) ?> MB)</span>
        </div>
        <span class="btn btn-sm btn-primary">Abrir</span>
    </div>
</a>
<?php endif; ?>

<h2 class="h6 fw-bold">Videos</h2>
<?php if (!$capitulos): ?>
<p class="text-muted">Todavía no hay videos.</p>
<?php else: ?>
<div class="list-group shadow-sm">
    <?php foreach ($capitulos as $i => $c): ?>
    <div class="list-group-item d-flex flex-wrap align-items-center gap-2">
        <a href="<?= e(url_admin('capacitacion', 'ver', ['id' => $c['id']])) ?>"
           class="text-decoration-none text-body text-break" style="flex:1 1 14rem;min-width:0">
            <span class="fw-semibold d-block"><?= e($c['titulo']) ?></span>
            <?php if ($c['descripcion']): ?><span class="text-muted small d-block"><?= e($c['descripcion']) ?></span><?php endif; ?>
        </a>
        <?php if ($c['video_url']): ?>
        <span class="badge bg-primary-subtle text-primary-emphasis"><i class="bi bi-play-circle me-1"></i>Video</span>
        <?php elseif ($admin): ?>
        <span class="badge bg-warning-subtle text-warning-emphasis">Sin video</span>
        <?php endif; ?>
        <?php if (!$c['activo']): ?><span class="badge bg-secondary">Oculto</span><?php endif; ?>

        <?php if ($admin): ?>
        <form method="POST" accept-charset="UTF-8" class="m-0 d-flex gap-1"
              action="<?= e(url_post('admin', 'capacitacion', 'mover')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
            <button type="submit" name="hacia" value="arriba" class="btn btn-sm btn-outline-secondary"
                    aria-label="Subir <?= e($c['titulo']) ?>" <?= $i === 0 ? 'disabled' : '' ?>><i class="bi bi-arrow-up"></i></button>
            <button type="submit" name="hacia" value="abajo" class="btn btn-sm btn-outline-secondary"
                    aria-label="Bajar <?= e($c['titulo']) ?>" <?= $i === count($capitulos) - 1 ? 'disabled' : '' ?>><i class="bi bi-arrow-down"></i></button>
        </form>
        <a href="<?= e(url_admin('capacitacion', 'editar', ['id' => $c['id']])) ?>" class="btn btn-sm btn-outline-primary"
           aria-label="Editar <?= e($c['titulo']) ?>"><i class="bi bi-pencil"></i></a>
        <form method="POST" accept-charset="UTF-8" class="m-0" action="<?= e(url_post('admin', 'capacitacion', 'eliminar')) ?>"
              onsubmit="return confirm('¿Quitar este video de la lista?')">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
            <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Eliminar <?= e($c['titulo']) ?>"><i class="bi bi-trash"></i></button>
        </form>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
