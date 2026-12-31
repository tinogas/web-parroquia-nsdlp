<?php
$cf_titulo = 'Boleta de ' . $insc['alumno'];
$cf_texto  = $insc['grado'] . ' · ' . $insc['periodo'];
$cf_actual = 'periodos';
require __DIR__ . '/_encabezado.php';

$puedeEditar = Auth::tienePermiso('cefycap.editar');
?>
<div class="d-flex gap-2 flex-wrap mb-3">
    <a href="<?= e(url_admin('cefycap', 'periodo_ver', ['id' => $insc['periodo_id']])) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Volver al ciclo
    </a>
    <a href="<?= e(url_admin('cefycap', 'boleta_imprimir', ['id' => $insc['id']])) ?>" class="btn btn-sm btn-outline-secondary" target="_blank">
        <i class="bi bi-printer me-1"></i>Imprimir boleta
    </a>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <form method="POST" accept-charset="UTF-8" id="formBoleta" action="<?= e(url_post('admin', 'cefycap', 'boleta_guardar')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="id" value="<?= (int) $insc['id'] ?>">
        </form>

        <?php if (!$renglones): ?>
        <p class="text-muted small">Esta boleta no tiene materias.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead class="table-light"><tr><th>Materia</th><th class="d-none d-md-table-cell">Maestro</th><th>Calificación</th><th>&nbsp;</th></tr></thead>
                <tbody>
                <?php foreach ($renglones as $r): ?>
                    <tr>
                        <td>
                            <?= e($r['materia']) ?>
                            <?php if ((int) $r['grado_id'] !== (int) $insc['grado_id']): ?>
                            <span class="badge bg-secondary-subtle text-secondary-emphasis"><?= e($r['grado']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="d-none d-md-table-cell small"><?= e((string) $r['maestro']) ?: '—' ?></td>
                        <td>
                            <select name="calificacion[<?= (int) $r['materia_id'] ?>]" form="formBoleta" class="form-select form-select-sm w-auto"
                                    aria-label="Calificación de <?= e($r['materia']) ?>" <?= $puedeEditar ? '' : 'disabled' ?>>
                                <option value="">—</option>
                                <?php foreach (CefycapModel::CALIFICACIONES as $clave => $nombre): ?>
                                <option value="<?= e($clave) ?>" <?= $r['calificacion'] === $clave ? 'selected' : '' ?>><?= e($clave) ?> · <?= e($nombre) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td class="text-end">
                            <?php if ($puedeEditar): ?>
                            <form method="POST" accept-charset="UTF-8" class="m-0" action="<?= e(url_post('admin', 'cefycap', 'boleta_materia_quitar')) ?>"
                                  onsubmit="return confirm('¿Quitar esta materia de la boleta? Se pierde su calificación.');">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="id" value="<?= (int) $insc['id'] ?>">
                                <input type="hidden" name="materia_id" value="<?= (int) $r['materia_id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Quitar <?= e($r['materia']) ?>"><i class="bi bi-x-lg"></i></button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <div class="mb-3">
            <label class="form-label small fw-semibold" for="observaciones">Observaciones</label>
            <textarea name="observaciones" id="observaciones" form="formBoleta" class="form-control form-control-sm" rows="3"
                      maxlength="500" <?= $puedeEditar ? '' : 'disabled' ?>><?= e((string) $insc['observaciones']) ?></textarea>
        </div>
        <?php if ($puedeEditar): ?>
        <button type="submit" form="formBoleta" class="btn btn-primary btn-sm"><i class="bi bi-check-lg me-1"></i>Guardar boleta</button>
        <?php endif; ?>
    </div>
</div>

<?php if ($puedeEditar && $otras): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <h2 class="h6 fw-bold">Agregar otra materia</h2>
        <form method="POST" accept-charset="UTF-8" class="row g-2" action="<?= e(url_post('admin', 'cefycap', 'boleta_materia_agregar')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="id" value="<?= (int) $insc['id'] ?>">
            <div class="col-sm-8 col-md-6">
                <select name="materia_id" class="form-select form-select-sm" aria-label="Materia" required>
                    <option value="">Elige una…</option>
                    <?php foreach ($otras as $grado => $materias): ?>
                    <optgroup label="<?= e($grado) ?>">
                        <?php foreach ($materias as $m): ?>
                        <option value="<?= (int) $m['id'] ?>"><?= e($m['nombre']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-3"><button type="submit" class="btn btn-sm btn-outline-primary w-100">Agregar</button></div>
        </form>
    </div>
</div>
<?php endif; ?>
