<?php
$cf_titulo = 'Alumnos';
$cf_texto  = 'Los alumnos de la escuela y sus boletas, una por grado y ciclo.';
$cf_actual = 'alumnos';
require __DIR__ . '/_encabezado.php';
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <?php if (!$alumnos): ?>
        <p class="text-muted small mb-3">Todavía no hay alumnos registrados.</p>
        <?php else: ?>
        <div class="table-responsive mb-3">
            <table class="table table-sm align-middle">
                <thead class="table-light">
                    <tr><th>Nombre</th><th>Boletas</th><th class="d-none d-md-table-cell">Contacto</th><th>&nbsp;</th></tr>
                </thead>
                <tbody>
                <?php foreach ($alumnos as $a): ?>
                    <tr class="<?= $a['activo'] ? '' : 'text-muted' ?>">
                        <td><?= e($a['nombre']) ?><?= $a['activo'] ? '' : ' (inactivo)' ?></td>
                        <td class="small">
                            <?php foreach ($boletas[(int) $a['id']] ?? [] as $b): ?>
                            <a href="<?= e(url_admin('cefycap', 'boleta', ['id' => $b['id']])) ?>" class="d-block">
                                <?= e($b['grado']) ?> · <?= e($b['periodo']) ?>
                            </a>
                            <?php endforeach; ?>
                            <?= isset($boletas[(int) $a['id']]) ? '' : '—' ?>
                        </td>
                        <td class="d-none d-md-table-cell small">
                            <?= e(implode(' · ', array_filter([$a['telefono'], $a['email']]))) ?>
                        </td>
                        <td class="text-end">
                            <div class="d-flex gap-1 justify-content-end">
                                <?php if (Auth::tienePermiso('personas.contactar')): ?>
                                <?= boton_whatsapp($a['telefono'], $a['nombre']) ?>
                                <?php endif; ?>
                                <?php if (Auth::tienePermiso('cefycap.editar')): ?>
                                <button type="button" class="btn btn-sm btn-outline-primary" aria-label="Editar"
                                        data-bs-toggle="modal" data-bs-target="#alumno<?= (int) $a['id'] ?>">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if (Auth::tienePermiso('cefycap.crear')): ?>
        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#alumnoNuevo">
            <i class="bi bi-plus-lg me-1"></i>Agregar alumno
        </button>
        <?php endif; ?>
    </div>
</div>

<?php
$dibujarModal = static function (string $idModal, ?array $a, string $csrf) {
    ?>
    <div class="modal fade" id="<?= e($idModal) ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" accept-charset="UTF-8"
                  action="<?= e(url_post('admin', 'cefycap', 'alumno_guardar')) ?>" class="modal-content">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int) ($a['id'] ?? 0) ?>">
                <div class="modal-header border-0 pb-0">
                    <h2 class="h6 modal-title fw-bold"><?= $a ? 'Editar alumno' : 'Nuevo alumno' ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Nombre completo</label>
                        <input type="text" name="nombre" class="form-control form-control-sm"
                               value="<?= e((string) ($a['nombre'] ?? '')) ?>" maxlength="140" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Teléfono</label>
                        <input type="tel" name="telefono" class="form-control form-control-sm" placeholder="662 220 7214"
                               value="<?= e((string) ($a['telefono'] ?? '')) ?>" maxlength="20">
                        <div class="form-text"><?= e(TELEFONO_FORMATO) ?></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Correo</label>
                        <input type="email" name="email" class="form-control form-control-sm"
                               value="<?= e((string) ($a['email'] ?? '')) ?>" maxlength="150">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="activo" value="1"
                               id="act<?= e($idModal) ?>" <?= (!$a || $a['activo']) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="act<?= e($idModal) ?>">Activo</label>
                    </div>
                </div>
                <div class="modal-footer border-0 justify-content-between">
                    <?php if ($a && Auth::tienePermiso('cefycap.eliminar')): ?>
                    <button type="submit" formaction="<?= e(url_post('admin', 'cefycap', 'alumno_eliminar')) ?>" formnovalidate
                            class="btn btn-outline-danger btn-sm" onclick="return confirm('¿Eliminar este alumno y sus inscripciones?');">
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

$dibujarModal('alumnoNuevo', null, $csrf);
foreach ($alumnos as $a) {
    $dibujarModal('alumno' . (int) $a['id'], $a, $csrf);
}
?>
