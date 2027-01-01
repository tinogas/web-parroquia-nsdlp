<div class="capacitacion">
    <a href="<?= e(url_admin('capacitacion')) ?>" class="small text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i>Todos los videos
    </a>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mt-2 mb-3">
        <div>
            <h1 class="h4 fw-bold mb-1"><?= e($capitulo['titulo']) ?></h1>
            <?php if ($capitulo['descripcion']): ?><p class="text-muted small mb-0"><?= e($capitulo['descripcion']) ?></p><?php endif; ?>
        </div>
        <?php if (Auth::esAdmin()): ?>
        <a href="<?= e(url_admin('capacitacion', 'editar', ['id' => $capitulo['id']])) ?>" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-pencil me-1"></i>Editar
        </a>
        <?php endif; ?>
    </div>

    <?php if ($youtube): ?>
    <div class="ratio ratio-16x9 mb-2">
        <iframe src="https://www.youtube-nocookie.com/embed/<?= e($youtube) ?>?rel=0"
                title="Video: <?= e($capitulo['titulo']) ?>" allowfullscreen
                referrerpolicy="strict-origin-when-cross-origin"
                allow="encrypted-media; picture-in-picture; fullscreen"></iframe>
    </div>
    <?php endif; ?>
    <?php if ($video !== ''): ?>
    <p class="mb-3">
        <a href="<?= e($video) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-box-arrow-up-right me-1"></i><?= $youtube ? 'Abrir en YouTube' : 'Ver el video' ?>
        </a>
    </p>
    <?php else: ?>
    <p class="text-muted small"><i class="bi bi-camera-video-off me-1"></i>Todavía no tiene liga.</p>
    <?php endif; ?>

    <div class="d-flex justify-content-between gap-2 mt-3">
        <?php if ($anterior): ?>
        <a href="<?= e(url_admin('capacitacion', 'ver', ['id' => $anterior['id']])) ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-chevron-left me-1"></i><?= e($anterior['titulo']) ?>
        </a>
        <?php else: ?><span></span><?php endif; ?>
        <?php if ($siguiente): ?>
        <a href="<?= e(url_admin('capacitacion', 'ver', ['id' => $siguiente['id']])) ?>" class="btn btn-sm btn-outline-secondary">
            <?= e($siguiente['titulo']) ?><i class="bi bi-chevron-right ms-1"></i>
        </a>
        <?php endif; ?>
    </div>
</div>
