<?php
$ds_texto  = 'Qué sábado le toca a cada equipo llevar el desayuno a los niños del catecismo de San Pío.';
$ds_actual = 'calendario';
require __DIR__ . '/_encabezado.php';

$activos     = array_filter($equipos, static fn (array $e): bool => (bool) $e['activo']);
$puedeEditar = Auth::tienePermiso('desayunador.editar');
$hoy         = date('Y-m-d');
?>

<?php if (Auth::tienePermiso('desayunador.crear')): ?>
<?php /* Plegado cuando ya hay calendario: lo primero que se ve es el calendario. */ ?>
<button type="button" class="btn btn-primary btn-sm mb-3" data-bs-toggle="collapse" data-bs-target="#repartir"
        aria-expanded="<?= $proximo === null ? 'true' : 'false' ?>" aria-controls="repartir">
    <i class="bi bi-calendar-plus me-1"></i>Repartir sábados
</button>
<div class="collapse <?= $proximo === null ? 'show' : '' ?>" id="repartir">
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <?php if (!$activos): ?>
        <p class="text-muted small mb-0">
            Primero <a href="<?= e(url_admin('desayunador', 'equipos')) ?>">crea los equipos</a>.
        </p>
        <?php else: ?>
        <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'desayunador', 'generar')) ?>"
              class="row g-3 align-items-end">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="col-sm-6 col-lg-3">
                <label for="desde" class="form-label small fw-semibold">Desde</label>
                <input type="date" class="form-control" id="desde" name="desde" value="<?= e($hoy) ?>" required>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="hasta" class="form-label small fw-semibold">Hasta</label>
                <input type="date" class="form-control" id="hasta" name="hasta"
                       value="<?= e(date('Y-m-d', strtotime('+3 months'))) ?>" required>
            </div>
            <div class="col-sm-6 col-lg-3">
                <label for="empieza" class="form-label small fw-semibold">Empieza</label>
                <select class="form-select" id="empieza" name="empieza">
                    <option value="0">Sigue la rotación</option>
                    <?php foreach ($activos as $equipo): ?>
                    <option value="<?= (int) $equipo['id'] ?>"><?= e($equipo['nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-lg-3">
                <button type="submit" class="btn btn-primary w-100"><i class="bi bi-calendar-plus me-1"></i>Repartir</button>
            </div>
            <div class="col-12">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="reemplazar" value="1" id="reemplazar">
                    <label class="form-check-label small" for="reemplazar">
                        Volver a repartir también los sábados que ya tienen equipo
                    </label>
                </div>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div class="btn-group btn-group-sm" role="group" aria-label="Cómo ver el calendario">
                <?php foreach ($vistas as $clave => $etiqueta): ?>
                <a href="<?= e($irA($clave, $ancla)) ?>" class="btn <?= $vista === $clave ? 'btn-primary' : 'btn-outline-secondary' ?>"
                   <?= $vista === $clave ? 'aria-current="true"' : '' ?>><?= e($etiqueta) ?></a>
                <?php endforeach; ?>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if ($vista !== 'lista'): ?>
                <a href="<?= e($urlAnterior) ?>" class="btn btn-sm btn-outline-secondary" aria-label="Anterior"><i class="bi bi-chevron-left"></i></a>
                <a href="<?= e($irA($vista, new DateTimeImmutable('today'))) ?>" class="btn btn-sm btn-outline-secondary">Hoy</a>
                <a href="<?= e($urlSiguiente) ?>" class="btn btn-sm btn-outline-secondary" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></a>
                <?php endif; ?>
                <a href="<?= e(url_admin('desayunador', 'imprimir', $vista === 'lista' ? [] : ['desde' => $desde, 'hasta' => $hasta])) ?>"
                   target="_blank" class="btn btn-sm btn-outline-secondary" title="Hoja de lo que se ve, para imprimir o guardar como PDF">
                    <i class="bi bi-printer me-1"></i>Imprimir
                </a>
            </div>
        </div>

        <?php if ($periodo !== null): ?>
        <h2 class="h5 fw-bold mb-2"><?= e($periodo) ?></h2>
        <?php endif; ?>

        <?php if ($activos): /* Qué color es cada equipo: en el año y en el celular no cabe el nombre. */ ?>
        <div class="d-flex flex-wrap gap-3 small mb-3">
            <?php foreach ($activos as $equipo): ?>
            <span><span class="ds-color" style="background:<?= e($colores[(int) $equipo['id']]) ?>"></span><?= e($equipo['nombre']) ?></span>
            <?php endforeach; ?>
            <span class="text-muted"><span class="ds-color" style="background:#8a8f98"></span>No hay desayuno</span>
        </div>
        <?php endif; ?>

        <?php require __DIR__ . '/vista_' . $vista . '.php'; ?>
    </div>
</div>

<?php foreach ($puedeEditar ? $turnos : [] as $t): $id = (int) $t['id']; ?>
<div class="modal fade" id="turno<?= $id ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h2 class="h6 modal-title fw-bold">Sábado <?= e(fecha_larga($t['fecha'])) ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <form method="POST" accept-charset="UTF-8" id="fturno<?= $id ?>"
                      action="<?= e(url_post('admin', 'desayunador', 'turno_guardar')) ?>">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <label for="eq<?= $id ?>" class="form-label small fw-semibold">Quién lleva el desayuno</label>
                    <select class="form-select mb-3" id="eq<?= $id ?>" name="equipo_id">
                        <option value="">No hay desayuno</option>
                        <?php foreach ($equipos as $equipo): ?>
                        <?php if (!$equipo['activo'] && (int) $equipo['id'] !== (int) $t['equipo_id']) continue; ?>
                        <option value="<?= (int) $equipo['id'] ?>" <?= (int) $equipo['id'] === (int) $t['equipo_id'] ? 'selected' : '' ?>>
                            <?= e($equipo['nombre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <label for="nt<?= $id ?>" class="form-label small fw-semibold">Nota</label>
                    <input type="text" class="form-control" id="nt<?= $id ?>" name="nota" maxlength="160"
                           value="<?= e($t['nota']) ?>" placeholder="Vacaciones, menú…">
                </form>
            </div>
            <div class="modal-footer border-0 justify-content-between">
                <?php if (Auth::tienePermiso('desayunador.eliminar')): ?>
                <form method="POST" accept-charset="UTF-8" class="m-0"
                      action="<?= e(url_post('admin', 'desayunador', 'turno_eliminar')) ?>"
                      onsubmit="return confirm('¿Quitar este sábado del calendario?')">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button type="submit" class="btn btn-sm btn-outline-danger">Quitar</button>
                </form>
                <?php else: ?><span></span><?php endif; ?>
                <button type="submit" class="btn btn-primary" form="fturno<?= $id ?>">Guardar</button>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>
