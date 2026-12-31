<?php
$cf_titulo = $materia['nombre'];
$cf_texto  = $materia['grado'] . ' · ' . $periodo['nombre'] . ' · ' . ($maestro ? 'Maestro: ' . $maestro['nombre'] : 'Sin maestro asignado');
$cf_actual = 'periodos';
require __DIR__ . '/_encabezado.php';
?>
<a href="<?= e(url_admin('cefycap', 'periodo_ver', ['id' => $periodo['id']])) ?>" class="btn btn-sm btn-outline-secondary mb-3">
    <i class="bi bi-arrow-left me-1"></i>Volver al ciclo
</a>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <?php if (!$alumnos): ?>
        <p class="text-muted small mb-0">Nadie lleva esta materia en este ciclo.</p>
        <?php else: ?>
        <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'cefycap', 'calificar_guardar')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="periodo_id" value="<?= (int) $periodo['id'] ?>">
            <input type="hidden" name="materia_id" value="<?= (int) $materia['id'] ?>">
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead class="table-light"><tr><th>Alumno</th><th>Calificación</th></tr></thead>
                    <tbody>
                    <?php foreach ($alumnos as $a): ?>
                        <tr>
                            <td><?= e($a['nombre']) ?></td>
                            <td>
                                <select name="calificacion[<?= (int) $a['inscripcion_id'] ?>]" class="form-select form-select-sm w-auto"
                                        aria-label="Calificación de <?= e($a['nombre']) ?>">
                                    <option value="">—</option>
                                    <?php foreach (CefycapModel::CALIFICACIONES as $clave => $nombre): ?>
                                    <option value="<?= e($clave) ?>" <?= $a['calificacion'] === $clave ? 'selected' : '' ?>><?= e($clave) ?> · <?= e($nombre) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg me-1"></i>Guardar calificaciones</button>
        </form>
        <?php endif; ?>
    </div>
</div>
