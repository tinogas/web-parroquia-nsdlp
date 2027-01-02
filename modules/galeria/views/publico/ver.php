<nav aria-label="Ubicación" class="mb-3 small">
    <a href="<?= e(url_publica('galeria')) ?>" class="text-decoration-none">
        <i class="bi bi-arrow-left me-1"></i>Todos los álbumes
    </a>
</nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
    <h1 class="titulo-pagina mb-0"><?= e($album['titulo']) ?></h1>
    <?php if ($album['pastoral_nombre']): ?>
    <span class="etiqueta-pastoral etiqueta-pastoral-suelta"><?= e($album['pastoral_nombre']) ?></span>
    <?php endif; ?>
</div>
<p class="text-muted small"><?= e(fecha_larga($album['fecha'])) ?></p>
<?php if ($album['descripcion']): ?>
<p class="mb-4"><?= nl2br(e($album['descripcion'])) ?></p>
<?php endif; ?>

<div class="row g-3">
    <?php foreach ($fotos as $foto): ?>
    <div class="col-6 col-md-4 col-lg-3">
        <?php
        // El enlace apunta directo al archivo y funciona sin JavaScript —abre la
        // foto en una pestaña nueva—; lightbox_galeria.js lo intercepta para
        // mostrarla sin recortar, en la misma página. data-titulo va aparte de
        // title (el tooltip nativo) porque solo debe convertirse en pie de foto
        // cuando de verdad hay uno, no con el texto de ayuda por defecto.
        ?>
        <a href="<?= e(url_activo($foto['archivo'])) ?>" target="_blank" rel="noopener"
           class="d-block tarjeta-galeria" title="<?= e($foto['titulo'] ?: 'Ver en tamaño completo') ?>"
           <?php if ($foto['titulo']): ?>data-titulo="<?= e($foto['titulo']) ?>"<?php endif; ?>>
            <img src="<?= e(url_activo($foto['miniatura'] ?: $foto['archivo'])) ?>"
                 alt="<?= e($foto['alt_texto'] ?: $foto['titulo'] ?: 'Fotografía de ' . $album['titulo']) ?>"
                 loading="lazy">
        </a>
    </div>
    <?php endforeach; ?>
</div>

<?php if (!empty($album['liga_facebook'])): ?>
<p class="text-center mt-4 mb-0">
    <a href="<?= e($album['liga_facebook']) ?>" class="btn btn-primary" target="_blank" rel="noopener">
        <i class="bi bi-facebook me-1"></i>Ver todas las fotos en Facebook
    </a>
</p>
<?php endif; ?>

<?php if (seccion_visible('contacto')): ?>
<p class="mt-4 small">
    <a href="<?= e(url_publica('contacto')) ?>" class="text-muted">
        <i class="bi bi-shield-check me-1"></i>Pedir que se quite una foto
    </a>
</p>
<?php endif; ?>

<div class="lightbox-galeria" id="lightboxGaleria" role="dialog" aria-modal="true" aria-label="Visor de fotografías" hidden>
    <button type="button" class="lightbox-cerrar" aria-label="Cerrar">
        <i class="bi bi-x-lg"></i>
    </button>
    <button type="button" class="lightbox-nav lightbox-anterior" aria-label="Foto anterior">
        <i class="bi bi-chevron-left"></i>
    </button>
    <figure class="lightbox-contenido">
        <img src="" alt="">
        <figcaption hidden></figcaption>
    </figure>
    <button type="button" class="lightbox-nav lightbox-siguiente" aria-label="Foto siguiente">
        <i class="bi bi-chevron-right"></i>
    </button>
    <div class="lightbox-contador"></div>
</div>
