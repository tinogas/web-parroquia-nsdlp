<?php
/**
 * Tarjeta de un álbum, para /galeria y para la página de cada pastoral.
 * Espera $album, tal como lo dan GaleriaModel::albumesPublicos() y sus gemelos.
 * La etiqueta de pastoral no sale en los álbumes generales.
 */
?>
<a href="<?= e(url_publica('galeria', ['slug' => $album['slug']])) ?>" class="tarjeta-album card border-0 shadow-sm h-100 text-decoration-none">
    <div class="tarjeta-album-foto">
        <img src="<?= e(url_activo($album['portada'])) ?>" alt="" loading="lazy">
        <?php if ($album['pastoral_nombre']): ?>
        <span class="etiqueta-pastoral"><?= e($album['pastoral_nombre']) ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body p-3">
        <h2 class="h6 fw-bold mb-1 text-body"><?= e($album['titulo']) ?></h2>
        <p class="small text-muted mb-0">
            <?= e(fecha_larga($album['fecha'])) ?> · <?= (int) $album['fotos'] ?> <?= (int) $album['fotos'] === 1 ? 'foto' : 'fotos' ?>
        </p>
    </div>
</a>
