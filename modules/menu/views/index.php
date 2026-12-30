<?php
/**
 * Contenido → Menú del sitio. Las flechas mueven el renglón dentro de la tabla
 * (assets/js/menu_sitio.js); el orden que se guarda es el de los renglones al
 * enviar, leído de los campos ocultos orden[].
 */
$deshabilitado = $puedeEditar ? '' : 'disabled';
?>
<div class="mb-4">
    <h1 class="h4 fw-bold mb-1">Menú del sitio</h1>
    <p class="text-muted mb-0 small">
        Lo que aparece en el menú de arriba del sitio, en qué orden y con qué nombre.
        Inicio va siempre primero y Contacto siempre al final, en el botón dorado.
    </p>
    <p class="text-muted mb-0 mt-2 small">
        Apagar una <strong>sección</strong> la quita del menú y de la portada, y su dirección deja de abrir;
        lo capturado en el panel no se borra. Una <strong>página</strong> apagada solo sale del menú.
    </p>
    <p class="text-muted mb-0 mt-2 small">
        Crea un <strong>menú</strong> (por ejemplo, «Comidas»), dentro de él si quieres <strong>submenús</strong>
        («Desayunos», «Cenas»), y en <strong>Cuelga de</strong> elige dónde va cada página o sección.
        Un menú sin nada visible dentro no se dibuja.
    </p>
</div>

<form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'menu', 'guardar')) ?>">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">

    <?php /* El primer botón del formulario es el que dispara Enter: que sea guardar. */ ?>
    <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true">Guardar</button>

    <?php if ($puedeEditar): ?>
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-5">
                    <label for="nuevo_nombre" class="form-label small fw-semibold mb-1">Nuevo menú o submenú</label>
                    <input type="text" name="nuevo_nombre" id="nuevo_nombre" class="form-control form-control-sm"
                           maxlength="60" placeholder="Nombre">
                </div>
                <div class="col-md-4">
                    <label for="nuevo_padre" class="form-label small fw-semibold mb-1">Dónde</label>
                    <select name="nuevo_padre" id="nuevo_padre" class="form-select form-select-sm">
                        <option value="0">En la barra (menú)</option>
                        <?php foreach ($destinos as $destinoId => $destino): ?>
                        <?php if ($destino['nivel'] === 0): ?>
                        <option value="<?= (int) $destinoId ?>">Dentro de <?= e($destino['nombre']) ?> (submenú)</option>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" name="agregar" value="1" class="btn btn-sm btn-outline-primary w-100">
                        <i class="bi bi-plus-lg me-1"></i>Crear
                    </button>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-4">
        <div class="table-responsive">
            <table class="table align-middle mb-0" id="tablaMenu">
                <thead class="table-light">
                    <tr>
                        <th style="width:6rem">Orden</th>
                        <th style="width:6rem" class="text-center">Mostrar</th>
                        <th>Entrada</th>
                        <th style="min-width:14rem">Nombre en el menú</th>
                        <th style="min-width:14rem">Cuelga de</th>
                    </tr>
                </thead>
                <tbody>
                    <tr class="table-light text-muted">
                        <td><i class="bi bi-lock" title="Fijo"></i></td>
                        <td class="text-center"><i class="bi bi-check-lg"></i></td>
                        <td>Inicio <span class="small">· siempre primero</span></td>
                        <td class="small">Inicio</td>
                        <td></td>
                    </tr>

                    <?php foreach ($entradas as $entrada): ?>
                    <?php
                    $llave   = $entrada['llave'];
                    $id      = 'm_' . str_replace(':', '_', $llave);
                    $esGrupo = $entrada['tipo'] === 'grupo';
                    ?>
                    <tr data-movible data-llave="<?= e($llave) ?>" data-padre="<?= e($entrada['padre']) ?>"
                        data-nivel="<?= (int) $entrada['nivel'] ?>" data-nombre="<?= e($entrada['nombre']) ?>"
                        <?= $esGrupo ? 'class="table-secondary"' : '' ?>>
                        <td class="text-nowrap">
                            <input type="hidden" name="orden[]" value="<?= e($llave) ?>">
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
                                       name="visible[<?= e($llave) ?>]" id="<?= e($id) ?>" value="1"
                                       <?= $entrada['visible'] ? 'checked' : '' ?> <?= $deshabilitado ?>
                                       aria-label="Mostrar <?= e($entrada['nombre']) ?>">
                            </div>
                        </td>
                        <td data-sangria style="padding-left: <?= .5 + 1.75 * $entrada['nivel'] ?>rem">
                            <label for="<?= e($id) ?>" class="fw-semibold mb-0"><?= e($entrada['nombre']) ?></label>
                            <?php if ($entrada['tipo'] === 'pagina'): ?>
                                <span class="badge bg-info-subtle text-info-emphasis ms-1">Página</span>
                                <?php if (!$entrada['publicada']): ?>
                                <div class="small text-warning-emphasis">
                                    <i class="bi bi-exclamation-triangle me-1"></i>Sin publicar: no aparece aunque esté marcada.
                                </div>
                                <?php endif; ?>
                            <?php elseif ($esGrupo): ?>
                                <span class="badge bg-primary-subtle text-primary-emphasis ms-1" data-clase>
                                    <?= $entrada['nivel'] === 0 ? 'Menú' : 'Submenú' ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Sección</span>
                            <?php endif; ?>
                            <div class="small text-muted" data-ruta>
                                <?= $entrada['ruta'] ? '↳ ' . e(implode(' › ', $entrada['ruta'])) : '' ?>
                            </div>
                        </td>
                        <td>
                            <input type="text" name="etiqueta[<?= e($llave) ?>]" class="form-control form-control-sm"
                                   value="<?= e($entrada['etiqueta']) ?>" maxlength="60"
                                   placeholder="<?= e($entrada['nombre']) ?>" <?= $deshabilitado ?>
                                   aria-label="Nombre en el menú de <?= e($entrada['nombre']) ?>">
                        </td>
                        <td>
                            <div class="d-flex gap-2">
                                <select name="padre[<?= e($llave) ?>]" class="form-select form-select-sm" data-cuelga
                                        aria-label="De qué menú cuelga <?= e($entrada['nombre']) ?>" <?= $deshabilitado ?>>
                                    <option value="">Directo en la barra</option>
                                    <?php foreach ($destinos as $destinoId => $destino): ?>
                                    <?php
                                    // Un submenú solo cuelga de un menú de la barra, y nada de sí mismo.
                                    if ($esGrupo && ($destino['nivel'] > 0 || $llave === 'g:' . $destinoId)) {
                                        continue;
                                    }
                                    ?>
                                    <option value="g:<?= (int) $destinoId ?>" <?= $entrada['padre'] === 'g:' . $destinoId ? 'selected' : '' ?>>
                                        <?= e($destino['nombre']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if ($esGrupo && $puedeEditar): ?>
                                <button type="submit" name="quitar" value="<?= (int) substr($llave, 2) ?>"
                                        class="btn btn-sm btn-outline-danger" title="Quitar este menú"
                                        aria-label="Quitar <?= e($entrada['nombre']) ?>"
                                        data-confirmar="¿Quitar «<?= e($entrada['nombre']) ?>»? Lo que cuelga de él no se borra: sube un nivel.">
                                    <i class="bi bi-trash"></i>
                                </button>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>

                    <tr class="table-light text-muted">
                        <td><i class="bi bi-lock" title="Fijo"></i></td>
                        <td class="text-center"><i class="bi bi-check-lg"></i></td>
                        <td>Contacto <span class="small">· siempre al final, en el botón dorado</span></td>
                        <td class="small">Contacto</td>
                        <td></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-3">
        <?php if ($puedeEditar): ?>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1"></i>Guardar menú
        </button>
        <?php endif; ?>
        <a href="<?= e(url_publica('inicio')) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary">
            <i class="bi bi-box-arrow-up-right me-1"></i>Ver el sitio
        </a>
        <span class="small text-muted">
            El nombre vacío deja el de siempre. Las páginas nuevas se agregan desde Contenido → Páginas.
        </span>
    </div>
</form>
