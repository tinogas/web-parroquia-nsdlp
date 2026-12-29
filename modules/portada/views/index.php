<?php
/**
 * Contenido → Portada. Las flechas son las mismas de Menú del sitio
 * (assets/js/menu_sitio.js, que actúa sobre #tablaMenu).
 */
$deshabilitado = $puedeEditar ? '' : 'disabled';
?>
<div class="mb-4">
    <h1 class="h4 fw-bold mb-1">Portada</h1>
    <p class="text-muted mb-0 small">
        Los bloques de la página principal, en el orden en que salen. Apagar uno solo lo quita de la
        portada: su página y el menú siguen igual.
    </p>
</div>

<form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'portada', 'guardar')) ?>">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <div class="card border-0 shadow-sm mb-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0" id="tablaMenu">
                <thead class="table-light">
                    <tr>
                        <th style="width:6rem">Orden</th>
                        <th style="width:6rem" class="text-center">Mostrar</th>
                        <th>Bloque</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="table-light text-muted">
                        <td><i class="bi bi-lock" title="Fijo"></i></td>
                        <td class="text-center"><i class="bi bi-check-lg"></i></td>
                        <td>Cabecera o carrusel <span class="small">· siempre primero</span></td>
                    </tr>

                    <?php foreach ($entradas as $entrada): ?>
                    <?php $id = 'b_' . $entrada['clave']; ?>
                    <tr data-movible>
                        <td class="text-nowrap">
                            <input type="hidden" name="orden[]" value="<?= e($entrada['clave']) ?>">
                            <button type="button" class="btn btn-sm btn-outline-secondary px-2" data-subir
                                    aria-label="Subir <?= e($entrada['nombre']) ?>" <?= $deshabilitado ?>>
                                <i class="bi bi-arrow-up"></i>
                            </button>
                            <button type="button" class="btn btn-sm btn-outline-secondary px-2" data-bajar
                                    aria-label="Bajar <?= e($entrada['nombre']) ?>" <?= $deshabilitado ?>>
                                <i class="bi bi-arrow-down"></i>
                            </button>
                        </td>
                        <td class="text-center">
                            <div class="form-check form-switch d-inline-block m-0">
                                <input class="form-check-input" type="checkbox" role="switch"
                                       name="visible[<?= e($entrada['clave']) ?>]" id="<?= e($id) ?>" value="1"
                                       <?= $entrada['visible'] ? 'checked' : '' ?> <?= $deshabilitado ?>
                                       aria-label="Mostrar <?= e($entrada['nombre']) ?>">
                            </div>
                        </td>
                        <td>
                            <label for="<?= e($id) ?>" class="fw-semibold mb-0"><?= e($entrada['nombre']) ?></label>
                            <?php if ($entrada['modulo'] !== null && !seccion_visible($entrada['modulo'])): ?>
                            <div class="small text-warning-emphasis">
                                <i class="bi bi-exclamation-triangle me-1"></i>Su sección está apagada en Menú del sitio: no sale aunque esté marcado.
                            </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-3">
        <?php if ($puedeEditar): ?>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1"></i>Guardar portada
        </button>
        <?php endif; ?>
        <a href="<?= e(url_publica('inicio')) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary">
            <i class="bi bi-box-arrow-up-right me-1"></i>Ver el sitio
        </a>
        <span class="small text-muted">
            Un bloque sin nada que mostrar (por ejemplo, sin evangelio de hoy) no sale aunque esté marcado.
        </span>
    </div>
</form>
