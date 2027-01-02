<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <nav aria-label="Ubicación">
            <ol class="breadcrumb small mb-1">
                <li class="breadcrumb-item">
                    <a href="<?= e(url_admin('galeria')) ?>" class="text-decoration-none">Galería</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page">Nuevo álbum</li>
            </ol>
        </nav>
        <h1 class="h4 fw-bold mb-0">Nuevo álbum</h1>
    </div>
    <a href="<?= e(url_admin('galeria')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Volver
    </a>
</div>

<div class="row justify-content-center">
    <div class="col-lg-7">
        <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'galeria', 'crear')) ?>"
              class="card border-0 shadow-sm">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="card-body p-4">
                <div class="mb-3">
                    <label for="titulo" class="form-label fw-semibold">Nombre del álbum</label>
                    <input type="text" name="titulo" id="titulo" class="form-control" maxlength="140" required>
                </div>
                <div class="mb-3">
                    <label for="fecha" class="form-label fw-semibold">Fecha</label>
                    <input type="date" name="fecha" id="fecha" class="form-control" value="<?= e(date('Y-m-d')) ?>" required>
                </div>
                <div class="mb-3">
                    <label for="descripcion" class="form-label fw-semibold">Descripción</label>
                    <textarea name="descripcion" id="descripcion" class="form-control" rows="3" maxlength="1000"></textarea>
                </div>
                <div class="mb-3">
                    <label for="liga_facebook" class="form-label fw-semibold">Álbum completo en Facebook (opcional)</label>
                    <input type="url" name="liga_facebook" id="liga_facebook" class="form-control" maxlength="500"
                           placeholder="https://www.facebook.com/..." aria-describedby="ayuda-liga">
                    <div id="ayuda-liga" class="form-text">Sube aquí solo las mejores fotos y pega la liga del álbum de Facebook:
                        en el sitio aparecerá el botón «Ver todas las fotos en Facebook».</div>
                </div>
                <?php
                $sp_valorActual = null;
                require BASE_PATH . '/shared/views/parciales/selector_pastoral.php';
                ?>
            </div>
            <div class="card-footer bg-white border-top-0 pb-4 px-4">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check-lg me-1"></i>Crear álbum
                </button>
            </div>
        </form>
    </div>
</div>
