<?php
$cf_titulo = 'Maestros';
$cf_texto  = 'Quienes dan clase. La materia de cada uno se asigna en el ciclo.';
$cf_actual = 'maestros';
require __DIR__ . '/_encabezado.php';

// El cuadro «Enlace personal» va antes de la tabla: define el botón de cada renglón.
if (Auth::tienePermiso('cefycap.editar')) {
    $ep_url     = url_post('admin', 'cefycap', 'enlace_personal');
    $ep_explica = EnlacePersonal::explicacion('CEFyCAP', false);
    require BASE_PATH . '/shared/views/parciales/enlace_personal_modal.php';
}
?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <?php if (!$maestros): ?>
        <p class="text-muted small mb-3">Todavía no hay maestros registrados.</p>
        <?php else: ?>
        <?php
        $mw_lista = 'maestros';
        $mw_filas = $maestros;
        require BASE_PATH . '/shared/views/parciales/mensaje_whatsapp.php';
        ?>
        <div class="table-responsive mb-3">
            <table class="table table-sm align-middle">
                <thead class="table-light">
                    <tr><th>Nombre</th><th>Materias del ciclo vigente</th><th class="d-none d-md-table-cell">Contacto</th><th>&nbsp;</th></tr>
                </thead>
                <tbody>
                <?php foreach ($maestros as $m): ?>
                    <tr class="<?= $m['activo'] ? '' : 'text-muted' ?>">
                        <td><?= e($m['nombre']) ?><?= $m['activo'] ? '' : ' (inactivo)' ?></td>
                        <td class="small"><?= e(implode(', ', $materias[(int) $m['id']] ?? [])) ?: '—' ?></td>
                        <td class="d-none d-md-table-cell small">
                            <?= e(implode(' · ', array_filter([$m['telefono'], $m['email']]))) ?>
                        </td>
                        <td class="text-end">
                            <div class="d-flex gap-1 justify-content-end">
                                <?php if (Auth::tienePermiso('personas.contactar')): ?>
                                <?= boton_whatsapp($m['telefono'], $m['nombre']) ?>
                                <?php endif; ?>
                                <?php if (Auth::tienePermiso('cefycap.editar')): ?>
                                <?= enlace_personal_boton($m, $enlaces[(int) $m['persona_id']] ?? null) ?>
                                <button type="button" class="btn btn-sm btn-outline-primary" aria-label="Editar"
                                        data-bs-toggle="modal" data-bs-target="#maestro<?= (int) $m['id'] ?>">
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
        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#maestroNuevo">
            <i class="bi bi-plus-lg me-1"></i>Agregar maestro
        </button>
        <?php endif; ?>
    </div>
</div>

<?php
$dibujarModal = static function (string $idModal, ?array $m, string $csrf, array $personas) {
    $personaId = (int) ($m['persona_id'] ?? 0);
    ?>
    <div class="modal fade" id="<?= e($idModal) ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" accept-charset="UTF-8"
                  action="<?= e(url_post('admin', 'cefycap', 'maestro_guardar')) ?>" class="modal-content">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int) ($m['id'] ?? 0) ?>">
                <div class="modal-header border-0 pb-0">
                    <h2 class="h6 modal-title fw-bold"><?= $m ? 'Editar maestro' : 'Nuevo maestro' ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">¿Quién es?</label>
                        <select name="persona_id" class="form-select form-select-sm">
                            <option value="">— Todavía no está en el equipo pastoral —</option>
                            <?php foreach ($personas as $persona): ?>
                            <option value="<?= (int) $persona['id'] ?>" <?= $personaId === (int) $persona['id'] ? 'selected' : '' ?>>
                                <?= e($persona['nombre']) ?><?= $persona['cargo'] ? ' — ' . e($persona['cargo']) : '' ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Nombre, si no está en el equipo pastoral</label>
                        <input type="text" name="nombre" class="form-control form-control-sm"
                               value="<?= e($personaId ? '' : (string) ($m['nombre'] ?? '')) ?>" maxlength="140">
                        <div class="form-text">Se ignora si arriba eliges a alguien del equipo.</div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Teléfono</label>
                        <input type="tel" name="telefono" class="form-control form-control-sm" placeholder="662 220 7214"
                               value="<?= e($personaId ? '' : (string) ($m['telefono'] ?? '')) ?>" maxlength="20">
                        <div class="form-text"><?= e(TELEFONO_FORMATO) ?></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Correo</label>
                        <input type="email" name="email" class="form-control form-control-sm"
                               value="<?= e($personaId ? '' : (string) ($m['email'] ?? '')) ?>" maxlength="150">
                        <?php if ($personaId): ?>
                        <div class="form-text">El teléfono y el correo vienen de su ficha del equipo pastoral.</div>
                        <?php endif; ?>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="activo" value="1"
                               id="act<?= e($idModal) ?>" <?= (!$m || $m['activo']) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="act<?= e($idModal) ?>">Activo</label>
                    </div>
                </div>
                <div class="modal-footer border-0 justify-content-between">
                    <?php if ($m && Auth::tienePermiso('cefycap.eliminar')): ?>
                    <button type="submit" formaction="<?= e(url_post('admin', 'cefycap', 'maestro_eliminar')) ?>"
                            class="btn btn-outline-danger btn-sm" onclick="return confirm('¿Eliminar este maestro?');">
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

$dibujarModal('maestroNuevo', null, $csrf, $personas);
foreach ($maestros as $m) {
    $dibujarModal('maestro' . (int) $m['id'], $m, $csrf, $personas);
}
?>
