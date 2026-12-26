<?php
$resultado   = $resultado ?? null;
$hayRevision = $resultado !== null && $resultado['error_archivo'] === null;
$conteo      = $hayRevision ? $resultado['conteo'] : [];
$errores     = $conteo['error'] ?? 0;
$marcadas    = $conteo['nuevo'] ?? 0;
$MESES = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
          'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
$pestana = 'lista';
require __DIR__ . '/_pestanas.php';
?>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <h2 class="h6 fw-bold">Importar la agenda desde CSV</h2>
        <p class="small text-body-secondary mb-3">
            Columnas: <strong>fecha</strong> y <strong>titulo</strong> (obligatorias), fecha_fin, hora, hora_fin,
            lugar, pastoral, tipo, descripcion, omitir y revisar. Primero se revisa el archivo:
            no se guarda nada hasta que lo autorices.
        </p>
        <form method="POST" enctype="multipart/form-data" accept-charset="UTF-8"
              action="<?= e(url_post('admin', 'eventos', 'importar')) ?>" class="row g-3 align-items-end">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="col-md-8">
                <label for="archivo" class="form-label fw-semibold">Archivo CSV</label>
                <input type="file" name="archivo" id="archivo" class="form-control" accept=".csv,.txt" required>
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-outline-primary w-100">
                    <i class="bi bi-eye me-1"></i>Revisar archivo
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($resultado !== null && !$hayRevision): ?>
<div class="alert alert-danger"><?= e($resultado['error_archivo']) ?></div>
<?php endif; ?>

<?php if ($hayRevision): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <h2 class="h6 fw-bold mb-3">Revisión</h2>
        <p class="mb-3">
            <span class="badge text-bg-success"><?= (int) ($conteo['nuevo'] ?? 0) ?> nuevas</span>
            <span class="badge text-bg-warning"><?= (int) ($conteo['parecido'] ?? 0) ?> parecidas a algo ya capturado</span>
            <span class="badge text-bg-info"><?= (int) ($conteo['revisar'] ?? 0) ?> dudosas</span>
            <span class="badge text-bg-secondary"><?= (int) ($conteo['existe'] ?? 0) ?> ya existen</span>
            <?php if ($errores): ?><span class="badge text-bg-danger"><?= (int) $errores ?> con error</span><?php endif; ?>
        </p>
        <?php if ($errores): ?>
        <div class="alert alert-danger small">Corrige las filas con error en el archivo y súbelo otra vez: no se guarda nada mientras haya errores.</div>
        <?php else: ?>
        <p class="small text-body-secondary">
            Se importan las filas con palomita. Las parecidas y las dudosas llegan sin marcar.
        </p>
        <?php endif; ?>

        <div class="form-check form-switch mb-2">
            <input class="form-check-input" type="checkbox" id="soloObservaciones">
            <label class="form-check-label small" for="soloObservaciones">Ver solo las que tienen observaciones</label>
        </div>

        <div class="table-responsive" style="max-height:60vh">
            <table class="table table-sm align-middle small" id="tablaImportar">
                <thead class="table-light sticky-top">
                    <tr><th>Importar</th><th>Fecha</th><th>Hora</th><th>Actividad</th><th>Lugar</th><th>Pastoral</th><th>Observación</th></tr>
                </thead>
                <tbody>
                <?php $mesActual = ''; ?>
                <?php foreach ($resultado['filas'] as $f): ?>
                    <?php
                    $mes = substr($f['fecha'], 0, 7);
                    if ($mes !== $mesActual):
                        $mesActual = $mes;
                    ?>
                    <tr class="table-secondary" data-mes>
                        <th colspan="7"><?= e(($MESES[(int) substr($mes, 5, 2)] ?? '') . ' ' . substr($mes, 0, 4)) ?></th>
                    </tr>
                    <?php endif; ?>
                    <?php
                    $elegible = in_array($f['estado'], ['nuevo', 'parecido', 'revisar'], true);
                    $observacion = trim($f['mensaje'] . ' ' . $f['nota']);
                    ?>
                    <tr class="<?= $f['estado'] === 'error' ? 'table-danger' : ($f['estado'] === 'existe' ? 'text-body-secondary' : ($observacion !== '' ? 'table-warning' : '')) ?>"
                        <?= $observacion !== '' ? 'data-observacion' : '' ?>>
                        <td class="text-center">
                            <?php if ($elegible): ?>
                            <input type="checkbox" class="form-check-input" data-linea="<?= (int) $f['linea'] ?>"
                                   <?= $f['estado'] === 'nuevo' ? 'checked' : '' ?>
                                   aria-label="Importar <?= e($f['titulo']) ?>">
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td class="text-nowrap">
                            <?= e(substr($f['fecha'], 8, 2) . '/' . substr($f['fecha'], 5, 2)) ?>
                            <?php if ($f['fecha_fin'] !== ''): ?>– <?= e(substr($f['fecha_fin'], 8, 2) . '/' . substr($f['fecha_fin'], 5, 2)) ?><?php endif; ?>
                        </td>
                        <td><?= $f['hora'] !== '' ? e($f['hora']) : '—' ?></td>
                        <td title="<?= e($f['descripcion']) ?>"><?= e($f['titulo']) ?></td>
                        <td><?= e($f['lugar']) ?></td>
                        <td><?= e($f['pastoral']) ?></td>
                        <td><?= e($observacion) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if (!$errores): ?>
        <form method="POST" accept-charset="UTF-8" class="mt-3" id="formAutorizar"
              action="<?= e(url_post('admin', 'eventos', 'importar_confirmar')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <?php /* Un solo campo con las líneas elegidas: con una casilla por fila,
                     una agenda grande rebasaría max_input_vars y PHP las cortaría sin avisar. */ ?>
            <input type="hidden" name="lineas" id="lineas">
            <fieldset class="mb-3">
                <legend class="form-label small fw-semibold mb-1">¿Cómo entran al calendario?</legend>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="publicar" id="pubNo" value="0" required>
                    <label class="form-check-label" for="pubNo">Como borrador: solo se ven en el panel</label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="publicar" id="pubSi" value="1" <?= Auth::esAdmin() ? '' : 'disabled title="Solo el administrador puede publicar sin revisión"' ?>>
                    <label class="form-check-label" for="pubSi">Publicadas: se ven en la página de la parroquia</label>
                </div>
            </fieldset>
            <button type="submit" class="btn btn-primary" id="botonAutorizar">
                <i class="bi bi-check2-circle me-1"></i>Autorizar e importar <span data-cuantas><?= (int) $marcadas ?></span> actividades
            </button>
        </form>
        <?php endif; ?>
    </div>
</div>

<script>
(function () {
    var casillas = Array.prototype.slice.call(document.querySelectorAll('#tablaImportar [data-linea]'));
    var form = document.getElementById('formAutorizar');
    function elegidas() { return casillas.filter(function (c) { return c.checked; }); }
    function contar() {
        if (!form) { return; }
        var n = elegidas().length;
        form.querySelector('[data-cuantas]').textContent = n;
        document.getElementById('botonAutorizar').disabled = n === 0;
    }
    casillas.forEach(function (c) { c.addEventListener('change', contar); });
    document.getElementById('soloObservaciones').addEventListener('change', function () {
        var solo = this.checked;
        document.querySelectorAll('#tablaImportar tbody tr').forEach(function (tr) {
            tr.hidden = solo && !tr.hasAttribute('data-observacion') && !tr.hasAttribute('data-mes');
        });
    });
    if (form) {
        form.addEventListener('submit', function (ev) {
            var lista = elegidas().map(function (c) { return c.getAttribute('data-linea'); });
            if (!confirm('¿Importar ' + lista.length + ' actividades al calendario?')) {
                ev.preventDefault();
                return;
            }
            document.getElementById('lineas').value = lista.join(',');
        });
    }
    contar();
})();
</script>
<?php endif; ?>
