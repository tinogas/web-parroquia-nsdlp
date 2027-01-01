<h1 class="h4 fw-bold mb-3"><?= e($titulo) ?></h1>

<form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'capacitacion', 'guardar')) ?>"
      class="card border-0 shadow-sm" style="max-width:46rem">
    <div class="card-body">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="id" value="<?= (int) ($capitulo['id'] ?? 0) ?>">

        <div class="mb-3">
            <label class="form-label" for="c_titulo">Título</label>
            <input type="text" class="form-control" id="c_titulo" name="titulo" maxlength="150" required
                   value="<?= e($capitulo['titulo'] ?? $sugerido) ?>">
        </div>
        <div class="mb-3">
            <label class="form-label" for="c_desc">De qué trata</label>
            <input type="text" class="form-control" id="c_desc" name="descripcion" maxlength="255"
                   value="<?= e($capitulo['descripcion'] ?? '') ?>">
        </div>
        <div class="mb-3">
            <label class="form-label" for="c_video">Liga del video</label>
            <input type="url" class="form-control" id="c_video" name="video_url" maxlength="255"
                   placeholder="https://youtu.be/…" value="<?= e($capitulo['video_url'] ?? '') ?>">
            <div class="form-text">La de YouTube se ve dentro del panel; cualquier otra sale como botón.</div>
        </div>
        <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="c_activo" name="activo" value="1"
                   <?= ($capitulo['activo'] ?? 1) ? 'checked' : '' ?>>
            <label class="form-check-label" for="c_activo">Visible para todas las cuentas</label>
        </div>

        <button type="submit" class="btn btn-primary">Guardar</button>
        <a href="<?= e(url_admin('capacitacion')) ?>" class="btn btn-outline-secondary">Cancelar</a>
    </div>
</form>
