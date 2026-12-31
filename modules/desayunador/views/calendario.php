<?php
$ds_texto  = 'Qué sábado le toca a cada equipo llevar el desayuno a los niños del catecismo de San Pío.';
$ds_actual = 'calendario';
require __DIR__ . '/_encabezado.php';

$meses = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
          'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$porMes = [];
foreach ($turnos as $t) {
    $porMes[substr($t['fecha'], 0, 7)][] = $t;
}
$hoy     = date('Y-m-d');
$proximo = null;
foreach ($turnos as $t) {
    if ($t['fecha'] >= $hoy) {
        $proximo = (int) $t['id'];
        break;
    }
}
$activos     = array_filter($equipos, static fn (array $e): bool => (bool) $e['activo']);
$puedeEditar = Auth::tienePermiso('desayunador.editar');
?>

<?php if (Auth::tienePermiso('desayunador.crear')): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <h2 class="h6 fw-bold mb-2">Repartir sábados</h2>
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
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <a href="<?= e(url_admin('desayunador', '', $todo ? [] : ['ver' => 'todo'])) ?>" class="small">
        <?= $todo ? 'Ver solo desde este mes' : 'Ver también los meses anteriores' ?>
    </a>
    <?php if ($turnos): ?>
    <a href="<?= e(url_admin('desayunador', 'imprimir')) ?>" target="_blank" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-printer me-1"></i>Imprimir calendario
    </a>
    <?php endif; ?>
</div>

<?php if (!$turnos): ?>
<p class="text-muted">Todavía no hay sábados en el calendario.</p>
<?php endif; ?>

<?php foreach ($porMes as $mes => $delMes): ?>
<h2 class="h6 fw-bold mt-4"><?= e($meses[(int) substr($mes, 5, 2)] . ' ' . substr($mes, 0, 4)) ?></h2>
<div class="list-group shadow-sm mb-3">
    <?php foreach ($delMes as $t): ?>
    <div class="list-group-item d-flex justify-content-between align-items-start gap-3 <?= $t['fecha'] < $hoy ? 'text-muted' : '' ?>">
        <div class="text-center flex-shrink-0" style="width:3.5rem">
            <div class="small">sáb</div>
            <div class="fs-5 fw-bold"><?= (int) substr($t['fecha'], 8, 2) ?></div>
        </div>
        <div class="flex-grow-1">
            <?php if ($t['equipo_id'] === null): ?>
            <span class="fw-semibold">No hay desayuno</span>
            <?php else: ?>
            <span class="fw-semibold"><?= e($t['equipo']) ?></span>
            <span class="d-block small text-muted">
                <?= e(implode(', ', array_column($integrantes[(int) $t['equipo_id']] ?? [], 'nombre')) ?: 'Sin integrantes') ?>
            </span>
            <?php endif; ?>
            <?php if ($t['nota']): ?><span class="d-block small"><i class="bi bi-chat-left-text me-1"></i><?= e($t['nota']) ?></span><?php endif; ?>
            <?php if ((int) $t['id'] === $proximo): ?><span class="badge bg-warning-subtle text-warning-emphasis">Próximo</span><?php endif; ?>
        </div>
        <?php if ($puedeEditar): ?>
        <button type="button" class="btn btn-sm btn-outline-primary flex-shrink-0" title="Cambiar este sábado"
                data-bs-toggle="modal" data-bs-target="#turno<?= (int) $t['id'] ?>"><i class="bi bi-pencil"></i></button>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>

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
