<?php
/**
 * La tarjeta de un sábado, para la lista y la vista de día.
 * Variables: $t (turno), $colores, $integrantes, $puedeEditar, $proximo, $hoy.
 */
$color = $colores[(int) $t['equipo_id']] ?? '#8a8f98';
?>
<div class="ds-turno d-flex align-items-start gap-3 <?= $t['fecha'] < $hoy ? 'text-muted' : '' ?>" style="--equipo:<?= e($color) ?>">
    <div class="text-center flex-shrink-0" style="width:3.5rem">
        <div class="small">sáb</div>
        <div class="fs-4 fw-bold lh-1"><?= (int) substr($t['fecha'], 8, 2) ?></div>
    </div>
    <div class="flex-grow-1">
        <?php if ($t['equipo_id'] === null): ?>
        <span class="fw-semibold">No hay desayuno</span>
        <?php else: ?>
        <span class="fw-semibold"><?= e($t['equipo']) ?></span>
        <span class="d-block small text-muted">
            <?= e(implode(', ', array_column($integrantes[(int) $t['equipo_id']] ?? [], 'nombre')) ?: 'Sin integrantes') ?>
        </span>
        <?php endif; ?>
        <?php if ($t['nota']): ?><span class="d-block small"><i class="bi bi-chat-left-text me-1"></i><?= e($t['nota']) ?></span><?php endif; ?>
        <?php if ((int) $t['id'] === $proximo): ?><span class="badge bg-warning-subtle text-warning-emphasis">Próximo</span><?php endif; ?>
    </div>
    <?php if ($puedeEditar): ?>
    <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" title="Cambiar este sábado"
            data-bs-toggle="modal" data-bs-target="#turno<?= (int) $t['id'] ?>"><i class="bi bi-pencil"></i></button>
    <?php endif; ?>
</div>
