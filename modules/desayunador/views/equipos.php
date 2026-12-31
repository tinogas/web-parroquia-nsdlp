<?php
$ds_texto  = 'Los equipos, formados con personas del equipo pastoral. El número es el orden en que se turnan; las flechas lo cambian.';
$ds_actual = 'equipos';
require __DIR__ . '/_encabezado.php';

$puedeCrear  = Auth::tienePermiso('desayunador.crear');
$puedeEditar = Auth::tienePermiso('desayunador.editar');
// Un modal por equipo y, si puede crear, uno más en blanco (id 0).
$formularios = $puedeEditar ? $equipos : [];
if ($puedeCrear) {
    $formularios[] = ['id' => 0, 'nombre' => 'Equipo ' . (count($equipos) + 1), 'activo' => 1];
}
?>

<?php if ($puedeCrear): ?>
<button type="button" class="btn btn-primary btn-sm mb-3" data-bs-toggle="modal" data-bs-target="#equipo0">
    <i class="bi bi-plus-lg me-1"></i>Nuevo equipo
</button>
<?php endif; ?>

<?php if (!$equipos): ?>
<p class="text-muted">Todavía no hay equipos.</p>
<?php endif; ?>

<div class="row g-3">
<?php foreach ($equipos as $i => $equipo): $suyos = $integrantes[(int) $equipo['id']] ?? []; ?>
    <div class="col-12 col-xl-8">
        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <h2 class="h6 fw-bold mb-0">
                        <span class="badge rounded-pill text-bg-secondary me-1" title="Orden en la rotación"><?= $i + 1 ?></span>
                        <?= e($equipo['nombre']) ?>
                        <?php if (!$equipo['activo']): ?><span class="badge bg-light text-dark border fw-normal">Inactivo</span><?php endif; ?>
                    </h2>
                    <div class="d-flex gap-1">
                        <?php if ($puedeEditar): ?>
                        <form method="POST" accept-charset="UTF-8" class="m-0 d-flex gap-1"
                              action="<?= e(url_post('admin', 'desayunador', 'equipo_mover')) ?>">
                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="id" value="<?= (int) $equipo['id'] ?>">
                            <button type="submit" name="hacia" value="arriba" class="btn btn-sm btn-outline-secondary"
                                    title="Subir en el orden" aria-label="Subir <?= e($equipo['nombre']) ?>"
                                    <?= $i === 0 ? 'disabled' : '' ?>><i class="bi bi-arrow-up"></i></button>
                            <button type="submit" name="hacia" value="abajo" class="btn btn-sm btn-outline-secondary"
                                    title="Bajar en el orden" aria-label="Bajar <?= e($equipo['nombre']) ?>"
                                    <?= $i === count($equipos) - 1 ? 'disabled' : '' ?>><i class="bi bi-arrow-down"></i></button>
                        </form>
                        <button type="button" class="btn btn-sm btn-outline-primary" title="Editar equipo"
                                data-bs-toggle="modal" data-bs-target="#equipo<?= (int) $equipo['id'] ?>"><i class="bi bi-pencil"></i></button>
                        <?php endif; ?>
                        <?php if (Auth::tienePermiso('desayunador.eliminar')): ?>
                        <form method="POST" accept-charset="UTF-8" class="m-0"
                              action="<?= e(url_post('admin', 'desayunador', 'equipo_eliminar')) ?>"
                              onsubmit="return confirm('¿Eliminar este equipo?')">
                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="id" value="<?= (int) $equipo['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar equipo"><i class="bi bi-trash"></i></button>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php if (!$suyos): ?>
                <p class="text-muted small mb-0">Sin integrantes.</p>
                <?php else: ?>
                <ul class="list-unstyled small mb-0">
                    <?php foreach ($suyos as $p): ?><li><i class="bi bi-person me-1 text-muted"></i><?= e($p['nombre']) ?></li><?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
<?php endforeach; ?>
</div>

<?php foreach ($formularios as $equipo):
    $id    = (int) $equipo['id'];
    $suyos = array_map('intval', array_column($integrantes[$id] ?? [], 'id'));
?>
<div class="modal fade" id="equipo<?= $id ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <form method="POST" accept-charset="UTF-8" class="modal-content"
              action="<?= e(url_post('admin', 'desayunador', 'equipo_guardar')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $id ?>">
            <div class="modal-header border-0 pb-0">
                <h2 class="h6 modal-title fw-bold"><?= $id ? 'Editar equipo' : 'Nuevo equipo' ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <label for="nombre<?= $id ?>" class="form-label small fw-semibold">Nombre</label>
                <input type="text" class="form-control mb-3" id="nombre<?= $id ?>" name="nombre" maxlength="100"
                       value="<?= e($equipo['nombre']) ?>" required>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" name="activo" value="1" id="activo<?= $id ?>"
                           <?= $equipo['activo'] ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="activo<?= $id ?>">Activo (entra en la rotación)</label>
                </div>
                <label for="buscar<?= $id ?>" class="form-label small fw-semibold">Integrantes</label>
                <input type="search" class="form-control form-control-sm mb-2 ds-buscar" id="buscar<?= $id ?>"
                       placeholder="Buscar en el equipo pastoral…">
                <div class="border rounded p-2" style="max-height:16rem;overflow:auto">
                    <?php foreach ($candidatos as $p): ?>
                    <div class="form-check ds-persona">
                        <input class="form-check-input" type="checkbox" name="personas[]" value="<?= (int) $p['id'] ?>"
                               id="p<?= $id ?>_<?= (int) $p['id'] ?>" <?= in_array((int) $p['id'], $suyos, true) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="p<?= $id ?>_<?= (int) $p['id'] ?>">
                            <?= e($p['nombre']) ?>
                            <?php if ($p['de_la_pastoral']): ?><span class="badge bg-light text-dark border fw-normal">Desayunador</span><?php endif; ?>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
                <p class="text-muted small mt-2 mb-0">¿No aparece alguien? Primero hay que darle de alta en el equipo pastoral.</p>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-primary">Guardar</button>
            </div>
        </form>
    </div>
</div>
<?php endforeach; ?>

<script>
document.querySelectorAll('.ds-buscar').forEach(function (campo) {
    var plano = function (t) { return t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase(); };
    campo.addEventListener('input', function () {
        var busca = plano(campo.value);
        campo.closest('.modal-body').querySelectorAll('.ds-persona').forEach(function (fila) {
            fila.hidden = plano(fila.textContent).indexOf(busca) === -1;
        });
    });
    // Enter en el buscador no debe guardar el equipo.
    campo.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') ev.preventDefault(); });
});
</script>
