<?php
$albumId    = (int) $album['id'];
$esAdmin    = Auth::esAdmin();
$editar     = Auth::tienePermiso('galeria.editar');
$eliminar   = Auth::tienePermiso('galeria.eliminar');
$textoFijo  = $album['publicado'] && !$esAdmin;
$pendientes = array_values(array_filter($fotos, static fn (array $f): bool =>
    !$f['autorizado'] && $f['motivo_rechazo'] === null && $f['autorizacion_imagen']));
$visibles   = count(array_filter($fotos, static fn (array $f): bool => $f['autorizado'] && $f['autorizacion_imagen']));
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <nav aria-label="Ubicación">
            <ol class="breadcrumb small mb-1">
                <li class="breadcrumb-item">
                    <a href="<?= e(url_admin('galeria')) ?>" class="text-decoration-none">Galería</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= e($album['titulo']) ?></li>
            </ol>
        </nav>
        <h1 class="h4 fw-bold mb-1"><?= e($album['titulo']) ?></h1>
        <p class="small text-muted mb-0">
            <?= e(fecha_larga($album['fecha'])) ?> · <?= e($album['pastoral_nombre'] ?? 'General') ?>
            · <?= count($fotos) ?> foto(s), <?= $visibles ?> autorizada(s)
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($album['publicado'] && $visibles): ?>
        <a href="<?= e(url_publica('galeria', ['slug' => $album['slug']])) ?>" target="_blank"
           class="btn btn-sm btn-outline-secondary"><i class="bi bi-box-arrow-up-right me-1"></i>Ver en el sitio</a>
        <?php endif; ?>
        <?php if (Auth::tienePermiso('galeria.publicar')): ?>
        <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'galeria', 'publicar')) ?>">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $albumId ?>">
            <input type="hidden" name="publicar" value="<?= $album['publicado'] ? 0 : 1 ?>">
            <button type="submit" class="btn btn-sm <?= $album['publicado'] ? 'btn-outline-secondary' : 'btn-success' ?>">
                <i class="bi <?= $album['publicado'] ? 'bi-eye-slash' : 'bi-globe' ?> me-1"></i><?=
                    $album['publicado'] ? 'Quitar del sitio' : 'Publicar álbum' ?>
            </button>
        </form>
        <?php endif; ?>
    </div>
</div>

<p class="mb-3">
    <?php if ($album['publicado']): ?>
    <span class="badge bg-success-subtle text-success-emphasis">Publicado</span>
    <?php if (!$visibles): ?>
    <span class="small text-muted">Aparecerá en el sitio cuando tenga al menos una foto autorizada.</span>
    <?php endif; ?>
    <?php else: ?>
    <span class="badge bg-secondary-subtle text-secondary-emphasis">Sin publicar</span>
    <?php endif; ?>
</p>

<?php if ($subidas): ?>
<div class="alert alert-success">
    <?= (int) $subidas ?> fotografía(s) subidas. Esperan la autorización del administrador.
</div>
<?php endif; ?>

<?php if ($esAdmin && $pendientes): ?>
<form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'galeria', 'autorizar')) ?>"
      class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="album_id" value="<?= $albumId ?>">
    <?php foreach ($pendientes as $foto): ?>
    <input type="hidden" name="fotos[<?= (int) $foto['id'] ?>]" value="<?= e(GaleriaModel::huella($foto)) ?>">
    <?php endforeach; ?>
    <span><strong><?= count($pendientes) ?></strong> fotografía(s) esperan autorización. Revísalas abajo;
        las que no deban salir, recházalas antes.</span>
    <button type="submit" class="btn btn-sm btn-warning">
        <i class="bi bi-check2-all me-1"></i>Autorizar las <?= count($pendientes) ?>
    </button>
</form>
<?php endif; ?>

<div class="row g-3 mb-4">
    <?php if (Auth::tienePermiso('galeria.crear')): ?>
    <div class="col-lg-6">
        <form id="formSubirFotos" method="POST" accept-charset="UTF-8" enctype="multipart/form-data"
              action="<?= e(url_post('admin', 'galeria', 'subir')) ?>"
              data-destino="<?= e(url_admin('galeria', 'album', ['id' => $albumId])) ?>"
              class="card border-0 shadow-sm h-100">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="album_id" value="<?= $albumId ?>">
            <div class="card-body">
                <h2 class="h6 fw-bold">Subir fotografías</h2>
                <input type="file" name="fotos[]" class="form-control mb-2" multiple required
                       accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Fotografías">
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="autorizacion_imagen" value="1"
                           id="autorizacion_imagen" required>
                    <label class="form-check-label small fw-semibold" for="autorizacion_imagen">
                        Tengo permiso de las personas que salen en las fotos, o de sus padres o tutores si son menores
                    </label>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-cloud-upload me-1"></i>Subir
                </button>
                <div class="avance-subida mt-3" hidden>
                    <div class="progress" role="progressbar" aria-label="Avance de la subida">
                        <div class="progress-bar" style="width:0"></div>
                    </div>
                    <p class="estado-subida small text-muted mb-0 mt-1" aria-live="polite"></p>
                </div>
                <ul class="fallos-subida small text-danger mb-0 mt-2"></ul>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <?php if ($editar): ?>
    <div class="col-lg-6">
        <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'galeria', 'guardar_album')) ?>"
              class="card border-0 shadow-sm h-100">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $albumId ?>">
            <div class="card-body">
                <h2 class="h6 fw-bold">Datos del álbum</h2>
                <?php if ($textoFijo): ?>
                <p class="small text-muted">El nombre, la descripción y la liga de un álbum publicado solo los cambia el administrador.</p>
                <?php endif; ?>
                <div class="mb-2">
                    <label for="titulo" class="form-label small fw-semibold">Nombre</label>
                    <input type="text" name="titulo" id="titulo" class="form-control form-control-sm" maxlength="140"
                           value="<?= e($album['titulo']) ?>" <?= $textoFijo ? 'readonly' : 'required' ?>>
                </div>
                <div class="mb-2">
                    <label for="descripcion" class="form-label small fw-semibold">Descripción</label>
                    <textarea name="descripcion" id="descripcion" class="form-control form-control-sm" rows="2"
                              maxlength="1000" <?= $textoFijo ? 'readonly' : '' ?>><?= e((string) $album['descripcion']) ?></textarea>
                </div>
                <div class="mb-2">
                    <label for="fecha" class="form-label small fw-semibold">Fecha</label>
                    <input type="date" name="fecha" id="fecha" class="form-control form-control-sm"
                           value="<?= e($album['fecha']) ?>" required>
                </div>
                <div class="mb-2">
                    <label for="liga_facebook" class="form-label small fw-semibold">Álbum completo en Facebook (opcional)</label>
                    <input type="url" name="liga_facebook" id="liga_facebook" class="form-control form-control-sm" maxlength="500"
                           placeholder="https://www.facebook.com/..."
                           value="<?= e((string) $album['liga_facebook']) ?>" <?= $textoFijo ? 'readonly' : '' ?>>
                </div>
                <?php
                if ($esAdmin) {
                    $sp_valorActual = $album['pastoral_id'];
                    require BASE_PATH . '/shared/views/parciales/selector_pastoral.php';
                }
                ?>
                <div class="d-flex justify-content-between gap-2 mt-2">
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-check-lg me-1"></i>Guardar
                    </button>
                    <?php if ($eliminar): ?>
                    <button type="submit" formaction="<?= e(url_post('admin', 'galeria', 'eliminar_album')) ?>"
                            formnovalidate class="btn btn-outline-danger btn-sm"
                            onclick="return confirm('¿Eliminar el álbum y sus <?= count($fotos) ?> fotografías? No se puede deshacer.');">
                        <i class="bi bi-trash me-1"></i>Eliminar álbum
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>

<?php if (!$fotos): ?>
<div class="card border-0 shadow-sm">
    <div class="card-body text-center py-5">
        <div class="display-6 text-body-tertiary mb-2"><i class="bi bi-images"></i></div>
        <p class="text-muted mb-0">Este álbum todavía no tiene fotografías.</p>
    </div>
</div>
<?php else: ?>
<div class="row g-3">
    <?php foreach ($fotos as $foto): ?>
    <?php $fotoId = (int) $foto['id']; ?>
    <div class="col-6 col-md-4 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <a href="<?= e(url_activo($foto['archivo'])) ?>" target="_blank" rel="noopener"
               class="d-block tarjeta-galeria" title="<?= e($foto['titulo'] ?: 'Ver en tamaño completo') ?>"
               <?php if ($foto['titulo']): ?>data-titulo="<?= e($foto['titulo']) ?>"<?php endif; ?>>
                <img src="<?= e(url_activo($foto['miniatura'] ?: $foto['archivo'])) ?>" class="card-img-top"
                     alt="<?= e($foto['alt_texto'] ?: $foto['titulo'] ?: 'Fotografía ' . $fotoId) ?>"
                     loading="lazy" style="height:140px;object-fit:cover">
            </a>
            <div class="card-body p-2">
                <div class="d-flex flex-wrap gap-1 mb-2">
                    <?php if (!$foto['autorizacion_imagen']): ?>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis">Sin permiso de las personas</span>
                    <?php elseif ($foto['autorizado']): ?>
                    <span class="badge bg-success-subtle text-success-emphasis">Autorizada</span>
                    <?php elseif ($foto['motivo_rechazo'] !== null): ?>
                    <span class="badge bg-danger">Rechazada</span>
                    <?php else: ?>
                    <span class="badge bg-warning text-dark">Pendiente</span>
                    <?php endif; ?>
                    <?php if ((int) $album['portada_id'] === $fotoId): ?>
                    <span class="badge bg-info-subtle text-info-emphasis">Portada</span>
                    <?php endif; ?>
                </div>
                <?php if ($foto['motivo_rechazo'] !== null): ?>
                <p class="small text-danger mb-2"><?= e($foto['motivo_rechazo']) ?></p>
                <?php if (!empty($foto['rechazado_at'])): ?>
                <p class="small text-muted mb-2">
                    Se borrará sola el <?= e(fecha_larga(date('Y-m-d', strtotime($foto['rechazado_at'] . ' +' . GaleriaLimpieza::DIAS_RECHAZADA . ' days')))) ?>.
                </p>
                <?php endif; ?>
                <?php endif; ?>

                <div class="d-flex flex-wrap gap-1 align-items-start">
                    <?php if ($esAdmin && !$foto['autorizado'] && $foto['autorizacion_imagen']): ?>
                    <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'galeria', 'autorizar')) ?>">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="album_id" value="<?= $albumId ?>">
                        <input type="hidden" name="fotos[<?= $fotoId ?>]" value="<?= e(GaleriaModel::huella($foto)) ?>">
                        <button type="submit" class="btn btn-sm btn-success">Autorizar</button>
                    </form>
                    <?php endif; ?>
                    <?php if ($editar): ?>
                    <button type="button" class="btn btn-sm btn-outline-primary"
                            data-bs-toggle="modal" data-bs-target="#editar<?= $fotoId ?>">
                        <i class="bi bi-pencil me-1"></i>Editar
                    </button>
                    <?php endif; ?>
                    <?php if ($esAdmin && $foto['motivo_rechazo'] === null): ?>
                    <details>
                        <summary class="btn btn-sm btn-outline-danger">Rechazar</summary>
                        <form method="POST" accept-charset="UTF-8" class="mt-2"
                              action="<?= e(url_post('admin', 'galeria', 'rechazar')) ?>">
                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="id" value="<?= $fotoId ?>">
                            <input type="text" name="motivo" class="form-control form-control-sm mb-1"
                                   maxlength="300" placeholder="Motivo" aria-label="Motivo del rechazo" required>
                            <button type="submit" class="btn btn-sm btn-danger">Rechazar foto</button>
                        </form>
                    </details>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="lightbox-galeria" id="lightboxGaleria" role="dialog" aria-modal="true" aria-label="Visor de fotografías" hidden>
    <button type="button" class="lightbox-cerrar" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>
    <button type="button" class="lightbox-nav lightbox-anterior" aria-label="Foto anterior"><i class="bi bi-chevron-left"></i></button>
    <figure class="lightbox-contenido">
        <img src="" alt="">
        <figcaption hidden></figcaption>
    </figure>
    <button type="button" class="lightbox-nav lightbox-siguiente" aria-label="Foto siguiente"><i class="bi bi-chevron-right"></i></button>
    <div class="lightbox-contador"></div>
</div>
<?php endif; ?>

<?php if ($editar): foreach ($fotos as $foto): $fotoId = (int) $foto['id']; ?>
<div class="modal fade" id="editar<?= $fotoId ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'galeria', 'guardar')) ?>" class="modal-content">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $fotoId ?>">

            <div class="modal-header border-0 pb-0">
                <h2 class="h6 modal-title fw-bold">Editar fotografía</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <img src="<?= e(url_activo($foto['miniatura'] ?: $foto['archivo'])) ?>" class="img-fluid rounded mb-3"
                     alt="" loading="lazy">
                <?php if (!$esAdmin && $foto['autorizado']): ?>
                <div class="alert alert-light border small py-2">
                    Ya está autorizada: si cambias el título o la descripción, vuelve a esperar autorización.
                </div>
                <?php endif; ?>
                <div class="mb-2">
                    <label class="form-label small fw-semibold" for="tit<?= $fotoId ?>">Título</label>
                    <input type="text" name="titulo" id="tit<?= $fotoId ?>" class="form-control form-control-sm"
                           value="<?= e((string) $foto['titulo']) ?>" maxlength="140">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold" for="alt<?= $fotoId ?>">Texto alternativo</label>
                    <input type="text" name="alt_texto" id="alt<?= $fotoId ?>" class="form-control form-control-sm"
                           value="<?= e((string) $foto['alt_texto']) ?>" maxlength="160">
                    <div class="form-text">Describe la foto para quien usa lector de pantalla.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold" for="ord<?= $fotoId ?>">Orden</label>
                    <input type="number" name="orden" id="ord<?= $fotoId ?>" class="form-control form-control-sm"
                           value="<?= (int) $foto['orden'] ?>" min="0" max="999">
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" name="autorizacion_imagen" value="1"
                           id="aut<?= $fotoId ?>" <?= $foto['autorizacion_imagen'] ? 'checked' : '' ?>>
                    <label class="form-check-label small fw-semibold" for="aut<?= $fotoId ?>">
                        Hay permiso de las personas que salen
                    </label>
                </div>
            </div>
            <div class="modal-footer border-0 justify-content-between">
                <button type="submit" class="btn btn-primary btn-sm order-last">
                    <i class="bi bi-check-lg me-1"></i>Guardar
                </button>
                <button type="submit" formaction="<?= e(url_post('admin', 'galeria', 'portada')) ?>"
                        class="btn btn-outline-secondary btn-sm">Usar de portada</button>
                <?php if ($eliminar): ?>
                <button type="submit" formaction="<?= e(url_post('admin', 'galeria', 'eliminar')) ?>"
                        class="btn btn-outline-danger btn-sm order-first"
                        onclick="return confirm('¿Eliminar esta fotografía? No se puede deshacer.');">
                    <i class="bi bi-trash me-1"></i>Eliminar
                </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>
<?php endforeach; endif; ?>
