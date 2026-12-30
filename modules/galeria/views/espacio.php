<?php
$peso = static fn (int $b): string => $b >= 1073741824 ? number_format($b / 1073741824, 2) . ' GB'
    : ($b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format($b / 1024) . ' KB');

/** El formulario de borrado: hay que escribir la palabra, y el servidor la vuelve a revisar. */
$confirmar = static function (string $accion, string $boton, array $rutas = []) use ($palabra, $csrf): void { ?>
    <form method="post" action="<?= e(url_post('admin', 'galeria', $accion)) ?>" class="d-flex flex-wrap gap-2 align-items-center">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <?php foreach ($rutas as $ruta): ?>
        <input type="hidden" name="rutas[]" value="<?= e($ruta) ?>">
        <?php endforeach; ?>
        <label class="small" for="confirmar-<?= e($accion) ?>">Para confirmar escribe <strong><?= e($palabra) ?></strong></label>
        <input type="text" name="confirmacion" id="confirmar-<?= e($accion) ?>" class="form-control form-control-sm"
               style="max-width:11rem" autocomplete="off" required>
        <button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash me-1"></i><?= e($boton) ?></button>
    </form>
<?php };
?>
<div class="mb-4">
    <a href="<?= e(url_admin('galeria')) ?>" class="small text-decoration-none"><i class="bi bi-arrow-left me-1"></i>Galería</a>
    <h1 class="h4 fw-bold mb-1 mt-1">Espacio y limpieza</h1>
    <p class="text-muted mb-0 small">
        La galería ocupa <strong><?= e($peso($total)) ?></strong> en <?= number_format($archivos) ?> archivo(s).
        Lo que se borra aquí <strong>no se puede recuperar</strong>.
    </p>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 fw-bold">Fotos rechazadas</h2>
        <?php if ($rechazadas): ?>
        <p class="small text-muted">
            Hay <strong><?= (int) $rechazadas ?></strong>, que pesan <?= e($peso($pesoRechazadas)) ?>.
            Se borran solas <?= (int) $dias ?> días después de rechazadas; aquí puedes borrarlas todas ya.
        </p>
        <?php $confirmar('borrarRechazadas', 'Borrar las rechazadas'); ?>
        <?php else: ?>
        <p class="small text-muted mb-0">No hay fotos rechazadas.</p>
        <?php endif; ?>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 fw-bold">Archivos sueltos</h2>
        <?php if ($sueltos): ?>
        <p class="small text-muted">
            <?= count($sueltos) ?> imagen(es), <?= e($peso(array_sum($sueltos))) ?>, que están en el servidor pero en ningún álbum.
            Revísalas antes de borrar.
        </p>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <?php foreach ($sueltos as $ruta => $bytes): ?>
            <a href="<?= e(url_activo($ruta)) ?>" target="_blank" rel="noopener" title="<?= e($ruta . ' · ' . $peso($bytes)) ?>">
                <img src="<?= e(url_activo($ruta)) ?>" alt="<?= e(basename($ruta)) ?>" loading="lazy"
                     class="rounded border" style="width:72px;height:72px;object-fit:cover">
            </a>
            <?php endforeach; ?>
        </div>
        <?php $confirmar('borrarSueltos', 'Borrar los archivos sueltos', array_keys($sueltos)); ?>
        <?php else: ?>
        <p class="small text-muted mb-0">No hay archivos sueltos.</p>
        <?php endif; ?>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead><tr><th class="ps-3">Álbum</th><th class="text-end">Fotos</th><th class="text-end">Rechazadas</th><th class="text-end pe-3">Espacio</th></tr></thead>
            <tbody>
                <?php foreach ($albumes as $a): ?>
                <tr>
                    <td class="ps-3">
                        <a href="<?= e(url_admin('galeria', 'album', ['id' => $a['id']])) ?>"><?= e($a['titulo']) ?></a>
                        <span class="d-block small text-muted"><?= e($a['pastoral'] ?? 'General') ?></span>
                    </td>
                    <td class="text-end"><?= (int) $a['fotos'] ?></td>
                    <td class="text-end"><?= (int) $a['rechazadas'] ?></td>
                    <td class="text-end pe-3 text-nowrap"><?= e($peso($a['bytes'])) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (!$albumes): ?>
                <tr><td colspan="4" class="text-center text-muted py-4">Todavía no hay álbumes.</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
