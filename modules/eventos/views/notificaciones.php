<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h1 class="h4 fw-bold mb-0">Mis avisos de eventos</h1>
    <?php if ($hayPendientes): ?>
    <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'eventos', 'notificaciones_leidas')) ?>" class="m-0">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <button type="submit" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-check2-all me-1"></i>Marcar todo como leído
        </button>
    </form>
    <?php endif; ?>
</div>

<?php if (!$notificaciones): ?>
<p class="text-muted">Todavía no tienes avisos de eventos.</p>
<?php else: ?>
<div class="list-group">
    <?php foreach ($notificaciones as $n): ?>
    <a class="list-group-item list-group-item-action d-flex gap-3 align-items-start"
       href="<?= e(url_admin('eventos', 'notificacion', ['id' => $n['id']])) ?>">
        <i class="bi <?= e(NotificacionModel::icono($n['tipo'])) ?> text-dorado mt-1"></i>
        <span class="flex-grow-1">
            <span class="d-block <?= $n['leida_at'] ? '' : 'fw-semibold' ?>"><?= e($n['titulo']) ?></span>
            <span class="d-block small text-muted"><?= e($n['detalle']) ?></span>
        </span>
        <?php if (!$n['leida_at']): ?>
        <span class="badge bg-danger">Sin leer</span>
        <?php endif; ?>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>
