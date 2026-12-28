<?php
/**
 * Captura de lo que el cuadernillo no saca de los eventos.
 * Variables: $anio, $semanal, $paginas (clave => [texto, imagen, propioTexto, propioImagen, heredado]).
 */
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Agenda impresa <?= (int) $anio ?>: textos y portada</h1>
        <p class="text-muted small mb-0">Lo que sale en el cuadernillo y no viene de los eventos.</p>
    </div>
    <div class="d-flex gap-2">
        <?php foreach ([$anio - 1, $anio + 1] as $otro): ?>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e(url_admin('eventos', 'agenda_textos', ['anio' => $otro])) ?>"><?= (int) $otro ?></a>
        <?php endforeach; ?>
        <a class="btn btn-sm btn-outline-primary" href="<?= e(url_admin('eventos', 'agenda_impresa', ['anio' => $anio, 'mes' => 0, 'borradores' => 1])) ?>"
           target="_blank" rel="noopener"><i class="bi bi-journal-text me-1"></i>Ver el libro</a>
    </div>
</div>

<form method="post" enctype="multipart/form-data"
      action="<?= e(url_post('admin', 'eventos', 'guardar_agenda_textos')) ?>">
    <input type="hidden" name="_csrf" value="<?= e(Session::getCsrfToken()) ?>">
    <input type="hidden" name="anio" value="<?= (int) $anio ?>">

    <div class="card mb-4"><div class="card-body">
        <label class="form-label fw-semibold" for="semanal">Actividades semanales</label>
        <textarea class="form-control font-monospace" id="semanal" name="semanal" rows="22"><?= e($semanal) ?></textarea>
        <div class="form-text">Sale igual en todos los meses. Las líneas en MAYÚSCULAS salen como encabezado; un renglón en blanco separa cada día.</div>
    </div></div>

    <div class="row g-4 mb-4">
    <?php foreach ($paginas as $clave => $p): ?>
        <div class="col-lg-6"><div class="card h-100"><div class="card-body">
            <h2 class="h6 fw-bold"><?= e($p['nombre']) ?></h2>
            <?php if ($p['heredado']): ?><p class="small text-muted mb-2"><?= e($p['heredado']) ?></p><?php endif; ?>
            <?php if ($p['imagen'] !== ''): ?>
            <img src="<?= e(url_activo($p['imagen'])) ?>" alt="" class="img-thumbnail d-block mb-2" style="max-height:180px">
            <?php endif; ?>
            <label class="form-label small mb-1" for="<?= e($clave) ?>_imagen">Imagen de la página</label>
            <input type="file" class="form-control form-control-sm mb-2" id="<?= e($clave) ?>_imagen"
                   name="<?= e($clave) ?>_imagen" accept="image/png,image/jpeg,image/webp">
            <label class="form-label small mb-1" for="<?= e($clave) ?>_texto">O solo texto (la primera línea es el título)</label>
            <textarea class="form-control form-control-sm" id="<?= e($clave) ?>_texto" name="<?= e($clave) ?>_texto"
                      rows="4"><?= e($p['texto']) ?></textarea>
            <?php if ($p['propia']): ?>
            <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" id="<?= e($clave) ?>_quitar" name="<?= e($clave) ?>_quitar" value="1">
                <label class="form-check-label small" for="<?= e($clave) ?>_quitar">Quitar lo capturado para <?= (int) $anio ?></label>
            </div>
            <?php endif; ?>
        </div></div></div>
    <?php endforeach; ?>
    </div>

    <p class="small text-muted">Si una página tiene imagen, se imprime la imagen y no el texto. La imagen va en horizontal o cuadrada, de 4 MB como máximo.</p>
    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>Guardar</button>
</form>
