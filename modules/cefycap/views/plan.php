<?php
$cf_titulo = 'Grados y materias';
$cf_texto  = 'Las materias que se cursan en cada grado. Quien se inscribe en un grado las recibe todas.';
$cf_actual = 'plan';
require __DIR__ . '/_encabezado.php';
?>
<?php if (!$grados): ?>
<p class="text-muted small">Todavía no hay grados. Empieza por agregar el primero.</p>
<?php endif; ?>

<?php foreach ($grados as $g): ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h6 fw-bold mb-0"><?= e($g['nombre']) ?></h2>
            <?php if (Auth::tienePermiso('cefycap.editar')): ?>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#grado<?= (int) $g['id'] ?>">
                <i class="bi bi-pencil me-1"></i>Editar grado
            </button>
            <?php endif; ?>
        </div>
        <?php if (!$g['materias']): ?>
        <p class="text-muted small mb-3">Este grado todavía no tiene materias.</p>
        <?php else: ?>
        <ul class="list-group list-group-flush mb-3">
            <?php foreach ($g['materias'] as $m): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center px-0 <?= $m['activo'] ? '' : 'text-muted' ?>">
                <span><?= e($m['nombre']) ?><?= $m['activo'] ? '' : ' (inactiva)' ?></span>
                <?php if (Auth::tienePermiso('cefycap.editar')): ?>
                <button type="button" class="btn btn-sm btn-outline-primary" aria-label="Editar materia"
                        data-bs-toggle="modal" data-bs-target="#materia<?= (int) $m['id'] ?>">
                    <i class="bi bi-pencil"></i>
                </button>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <?php if (Auth::tienePermiso('cefycap.crear')): ?>
        <form method="POST" accept-charset="UTF-8" class="row g-2"
              action="<?= e(url_post('admin', 'cefycap', 'materia_guardar')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="grado_id" value="<?= (int) $g['id'] ?>">
            <input type="hidden" name="orden" value="<?= count($g['materias']) + 1 ?>">
            <input type="hidden" name="activo" value="1">
            <div class="col-sm-8 col-md-6">
                <input type="text" name="nombre" class="form-control form-control-sm" maxlength="120"
                       placeholder="Nombre de la materia" aria-label="Nueva materia de <?= e($g['nombre']) ?>" required>
            </div>
            <div class="col-sm-4 col-md-3">
                <button type="submit" class="btn btn-sm btn-outline-primary w-100"><i class="bi bi-plus-lg me-1"></i>Agregar materia</button>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>

<?php if (Auth::tienePermiso('cefycap.crear')): ?>
<button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#gradoNuevo">
    <i class="bi bi-plus-lg me-1"></i>Agregar grado
</button>
<?php endif; ?>

<?php
/* Un solo dibujante para grado y materia: cambian el destino y el interruptor. */
$dibujarModal = static function (string $idModal, string $que, ?array $fila, int $orden, string $csrf) {
    $esMateria = $que === 'materia';
    ?>
    <div class="modal fade" id="<?= e($idModal) ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" accept-charset="UTF-8"
                  action="<?= e(url_post('admin', 'cefycap', $que . '_guardar')) ?>" class="modal-content">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int) ($fila['id'] ?? 0) ?>">
                <div class="modal-header border-0 pb-0">
                    <h2 class="h6 modal-title fw-bold"><?= $fila ? "Editar {$que}" : "Nuevo {$que}" ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Nombre</label>
                        <input type="text" name="nombre" class="form-control form-control-sm"
                               value="<?= e((string) ($fila['nombre'] ?? '')) ?>" maxlength="<?= $esMateria ? 120 : 80 ?>"
                               <?= $esMateria ? '' : 'placeholder="Ej. Primer grado"' ?> required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Orden</label>
                        <input type="number" name="orden" class="form-control form-control-sm" min="0" max="999"
                               value="<?= (int) ($fila['orden'] ?? $orden) ?>">
                    </div>
                    <?php if ($esMateria): ?>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="activo" value="1"
                               id="act<?= e($idModal) ?>" <?= $fila['activo'] ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="act<?= e($idModal) ?>">Activa</label>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer border-0 justify-content-between">
                    <?php if ($fila && Auth::tienePermiso('cefycap.eliminar')): ?>
                    <button type="submit" formaction="<?= e(url_post('admin', 'cefycap', $que . '_eliminar')) ?>" formnovalidate
                            class="btn btn-outline-danger btn-sm" onclick="return confirm('¿Eliminar?');">
                        <i class="bi bi-trash me-1"></i>Eliminar
                    </button>
                    <?php else: ?>
                    <span></span>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg me-1"></i>Guardar</button>
                </div>
            </form>
        </div>
    </div>
    <?php
};

$dibujarModal('gradoNuevo', 'grado', null, count($grados) + 1, $csrf);
foreach ($grados as $g) {
    $dibujarModal('grado' . (int) $g['id'], 'grado', $g, 0, $csrf);
    foreach ($g['materias'] as $m) {
        $dibujarModal('materia' . (int) $m['id'], 'materia', $m, 0, $csrf);
    }
}
?>
