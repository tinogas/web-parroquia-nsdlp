<?php
$cf_titulo = 'Ciclos y boletas';
$cf_texto  = 'En cada ciclo se asignan los maestros, se inscribe a los alumnos y se capturan las calificaciones.';
$cf_actual = 'periodos';
require __DIR__ . '/_encabezado.php';
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <?php if (!$periodos): ?>
        <p class="text-muted small mb-3">Todavía no hay ciclos registrados.</p>
        <?php else: ?>
        <div class="table-responsive mb-3">
            <table class="table table-sm align-middle">
                <thead class="table-light">
                    <tr><th>Ciclo</th><th class="d-none d-md-table-cell">Vigencia</th><th>Alumnos</th><th>Estado</th><th>&nbsp;</th></tr>
                </thead>
                <tbody>
                <?php foreach ($periodos as $p): ?>
                    <tr>
                        <td><a href="<?= e(url_admin('cefycap', 'periodo_ver', ['id' => $p['id']])) ?>"><?= e($p['nombre']) ?></a></td>
                        <td class="d-none d-md-table-cell small text-muted"><?= e(fecha_larga($p['fecha_inicio'])) ?> – <?= e(fecha_larga($p['fecha_fin'])) ?></td>
                        <td><?= (int) $p['alumnos'] ?></td>
                        <td>
                            <?php if ($p['activo']): ?>
                            <span class="badge bg-success-subtle text-success-emphasis">Vigente</span>
                            <?php else: ?>
                            <span class="badge bg-secondary-subtle text-secondary-emphasis">Cerrado</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <a href="<?= e(url_admin('cefycap', 'periodo_ver', ['id' => $p['id']])) ?>" class="btn btn-sm btn-outline-secondary">Abrir</a>
                            <?php if (Auth::tienePermiso('cefycap.editar')): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary" aria-label="Editar"
                                    data-bs-toggle="modal" data-bs-target="#periodo<?= (int) $p['id'] ?>">
                                <i class="bi bi-pencil"></i>
                            </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if (Auth::tienePermiso('cefycap.crear')): ?>
        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#periodoNuevo">
            <i class="bi bi-plus-lg me-1"></i>Agregar ciclo
        </button>
        <?php endif; ?>
    </div>
</div>

<?php
$dibujarModal = static function (string $idModal, ?array $p, string $csrf) {
    ?>
    <div class="modal fade" id="<?= e($idModal) ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" accept-charset="UTF-8"
                  action="<?= e(url_post('admin', 'cefycap', 'periodo_guardar')) ?>" class="modal-content">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int) ($p['id'] ?? 0) ?>">
                <div class="modal-header border-0 pb-0">
                    <h2 class="h6 modal-title fw-bold"><?= $p ? 'Editar ciclo' : 'Nuevo ciclo' ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Nombre</label>
                        <input type="text" name="nombre" class="form-control form-control-sm" maxlength="60"
                               value="<?= e((string) ($p['nombre'] ?? '')) ?>" placeholder="Ej. Enero – junio 2027" required>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Desde</label>
                            <input type="date" name="fecha_inicio" class="form-control form-control-sm"
                                   onchange="proponerTermino(this)"
                                   value="<?= e((string) ($p['fecha_inicio'] ?? '')) ?>" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Hasta</label>
                            <input type="date" name="fecha_fin" class="form-control form-control-sm"
                                   value="<?= e((string) ($p['fecha_fin'] ?? '')) ?>">
                        </div>
                        <div class="col-12 form-text">Cada curso dura seis meses: el término se llena solo y se puede ajustar.</div>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="activo" value="1"
                               id="act<?= e($idModal) ?>" <?= (!$p || $p['activo']) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="act<?= e($idModal) ?>">Vigente</label>
                    </div>
                </div>
                <div class="modal-footer border-0 justify-content-between">
                    <?php if ($p && Auth::tienePermiso('cefycap.eliminar')): ?>
                    <button type="submit" formaction="<?= e(url_post('admin', 'cefycap', 'periodo_eliminar')) ?>" formnovalidate
                            class="btn btn-outline-danger btn-sm" onclick="return confirm('¿Eliminar este ciclo, sus maestros asignados y sus inscripciones?');">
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

$dibujarModal('periodoNuevo', null, $csrf);
foreach ($periodos as $p) {
    $dibujarModal('periodo' . (int) $p['id'], $p, $csrf);
}
?>
<script>
// Término propuesto: seis meses después del inicio, menos un día.
function proponerTermino(inicio) {
    var p = inicio.value.split('-').map(Number);
    if (p.length !== 3 || p[0] < 1000) { return; }
    var mes = p[1] - 1 + <?= (int) CefycapModel::DURACION_MESES ?>;
    var ultimo = new Date(Date.UTC(p[0], mes + 1, 0)).getUTCDate();
    var fin = new Date(Date.UTC(p[0], mes, Math.min(p[2], ultimo) - 1));
    inicio.form.elements.fecha_fin.value = fin.toISOString().slice(0, 10);
}
</script>
