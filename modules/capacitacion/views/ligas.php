<h1 class="h4 fw-bold mb-1">Ligas de los videos</h1>
<p class="text-muted small mb-3">Pega la liga de cada video y guarda una sola vez. Un renglón vacío deja el capítulo sin video.</p>

<form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'capacitacion', 'ligas_guardar')) ?>"
      class="card border-0 shadow-sm" style="max-width:56rem">
    <div class="card-body">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <?php foreach ($capitulos as $c): ?>
        <div class="row g-1 align-items-center mb-2">
            <label class="col-md-5 col-form-label col-form-label-sm" for="v<?= (int) $c['id'] ?>"><?= e($c['titulo']) ?></label>
            <div class="col-md-7">
                <input type="url" class="form-control form-control-sm" id="v<?= (int) $c['id'] ?>"
                       name="video[<?= (int) $c['id'] ?>]" maxlength="255" placeholder="https://youtu.be/…"
                       value="<?= e($c['video_url'] ?? '') ?>">
            </div>
        </div>
        <?php endforeach; ?>
        <button type="submit" class="btn btn-primary mt-2">Guardar ligas</button>
        <a href="<?= e(url_admin('capacitacion')) ?>" class="btn btn-outline-secondary mt-2">Cancelar</a>
    </div>
</form>
