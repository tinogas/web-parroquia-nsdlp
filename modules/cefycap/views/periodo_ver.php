<?php
$cf_titulo = $periodo['nombre'];
$cf_texto  = fecha_larga($periodo['fecha_inicio']) . ' – ' . fecha_larga($periodo['fecha_fin'])
           . ($periodo['activo'] ? ' · Vigente' : ' · Cerrado');
$cf_actual = 'periodos';
require __DIR__ . '/_encabezado.php';

$puedeEditar = Auth::tienePermiso('cefycap.editar');
$activos     = array_filter($alumnos, static fn (array $a): bool => (bool) $a['activo']);
?>
<?php if (!$grados): ?>
<p class="text-muted small">Primero agrega los grados y sus materias en
    <a href="<?= e(url_admin('cefycap', 'plan')) ?>">Grados y materias</a>.</p>
<?php endif; ?>

<?php foreach ($grados as $g): ?>
<?php
$delGrado  = $inscritos[(int) $g['id']] ?? [];
$yaEstan   = array_map('intval', array_column($delGrado, 'alumno_id'));
$porSumar  = array_filter($activos, static fn (array $a): bool => !in_array((int) $a['id'], $yaEstan, true));
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h2 class="h5 fw-bold mb-0"><?= e($g['nombre']) ?></h2>
            <?php if ($delGrado): ?>
            <a class="btn btn-sm btn-outline-secondary" target="_blank"
               href="<?= e(url_admin('cefycap', 'boleta_imprimir', ['periodo' => $periodo['id'], 'grado' => $g['id']])) ?>">
                <i class="bi bi-printer me-1"></i>Imprimir las boletas del grado
            </a>
            <?php endif; ?>
        </div>

        <h3 class="h6 fw-bold">Materias y maestros</h3>
        <?php if (!$g['materias']): ?>
        <p class="text-muted small">Este grado todavía no tiene materias.</p>
        <?php else: ?>
        <form method="POST" accept-charset="UTF-8" class="mb-4" action="<?= e(url_post('admin', 'cefycap', 'maestros_asignar')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="periodo_id" value="<?= (int) $periodo['id'] ?>">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-2">
                    <thead class="table-light"><tr><th>Materia</th><th>Maestro</th><th>&nbsp;</th></tr></thead>
                    <tbody>
                    <?php foreach ($g['materias'] as $m): ?>
                        <?php $actual = $asignados[(int) $m['id']] ?? 0; ?>
                        <?php if (!$m['activo'] && !$actual) continue; ?>
                        <tr>
                            <td><?= e($m['nombre']) ?></td>
                            <td>
                                <select name="maestro[<?= (int) $m['id'] ?>]" class="form-select form-select-sm"
                                        aria-label="Maestro de <?= e($m['nombre']) ?>" <?= $puedeEditar ? '' : 'disabled' ?>>
                                    <option value="">— Sin asignar —</option>
                                    <?php foreach ($maestros as $mt): ?>
                                    <?php if (!$mt['activo'] && (int) $mt['id'] !== $actual) continue; ?>
                                    <option value="<?= (int) $mt['id'] ?>" <?= (int) $mt['id'] === $actual ? 'selected' : '' ?>><?= e($mt['nombre']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td class="text-end">
                                <?php if ($puedeEditar): ?>
                                <a class="btn btn-sm btn-outline-primary text-nowrap"
                                   href="<?= e(url_admin('cefycap', 'calificar_materia', ['periodo' => $periodo['id'], 'materia' => $m['id']])) ?>">
                                    Calificar
                                </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($puedeEditar): ?>
            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar maestros</button>
            <?php endif; ?>
        </form>
        <?php endif; ?>

        <h3 class="h6 fw-bold">Alumnos inscritos (<?= count($delGrado) ?>)</h3>
        <?php if ($delGrado): ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead class="table-light"><tr><th>Alumno</th><th>Calificadas</th><th>&nbsp;</th></tr></thead>
                <tbody>
                <?php foreach ($delGrado as $i): ?>
                    <tr>
                        <td><?= e($i['nombre']) ?></td>
                        <td class="small"><?= (int) $i['calificadas'] ?> de <?= (int) $i['materias'] ?></td>
                        <td class="text-end">
                            <div class="d-flex gap-1 justify-content-end">
                                <a class="btn btn-sm btn-outline-primary" href="<?= e(url_admin('cefycap', 'boleta', ['id' => $i['id']])) ?>">Boleta</a>
                                <?php if (Auth::tienePermiso('cefycap.eliminar')): ?>
                                <form method="POST" accept-charset="UTF-8" class="m-0"
                                      action="<?= e(url_post('admin', 'cefycap', 'inscripcion_eliminar')) ?>"
                                      onsubmit="return confirm('¿Quitar a este alumno del grado? Se borra su boleta de este ciclo, con sus calificaciones.');">
                                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                    <input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger" aria-label="Quitar"><i class="bi bi-trash"></i></button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <p class="text-muted small">Todavía no hay alumnos en este grado.</p>
        <?php endif; ?>

        <?php if ($puedeEditar && $porSumar): ?>
        <details>
            <summary class="btn btn-sm btn-outline-primary"><i class="bi bi-person-plus me-1"></i>Inscribir alumnos</summary>
            <form method="POST" accept-charset="UTF-8" class="mt-3" action="<?= e(url_post('admin', 'cefycap', 'inscribir')) ?>">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="periodo_id" value="<?= (int) $periodo['id'] ?>">
                <input type="hidden" name="grado_id" value="<?= (int) $g['id'] ?>">
                <div class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-1 mb-2">
                    <?php foreach ($porSumar as $a): ?>
                    <div class="col">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="alumnos[]" value="<?= (int) $a['id'] ?>"
                                   id="al<?= (int) $g['id'] ?>_<?= (int) $a['id'] ?>">
                            <label class="form-check-label small" for="al<?= (int) $g['id'] ?>_<?= (int) $a['id'] ?>"><?= e($a['nombre']) ?></label>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-sm btn-primary">Inscribir a los marcados</button>
            </form>
        </details>
        <?php elseif ($puedeEditar && !$activos): ?>
        <p class="small mb-0">Agrega alumnos en <a href="<?= e(url_admin('cefycap', 'alumnos')) ?>">Alumnos</a> para inscribirlos.</p>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
