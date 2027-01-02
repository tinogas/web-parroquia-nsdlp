<?php
/**
 * Recuadro de fotos de la cabecera de la portada: los álbumes más recientes,
 * debajo del de avisos y con su mismo aspecto. El renglón entero abre el álbum.
 *
 * Lo usan las dos cabeceras. Espera $albumesPortada (GaleriaModel::albumesRecientes).
 */
?>
<aside class="avisos-portada" aria-labelledby="albumes-portada-titulo">
    <div class="avisos-portada-cabecera">
        <h2 id="albumes-portada-titulo" class="avisos-portada-titulo">
            <i class="bi bi-images" aria-hidden="true"></i> Fotos
        </h2>
        <a href="<?= e(url_publica('galeria')) ?>" class="enlace-flecha small">Ver todas <i class="bi bi-arrow-right"></i></a>
    </div>
    <ul class="avisos-portada-lista">
        <?php foreach ($albumesPortada as $album): ?>
        <li>
            <a href="<?= e(url_publica('galeria', ['slug' => $album['slug']])) ?>" class="aviso-mini">
                <img src="<?= e(url_activo($album['portada'])) ?>" alt="" class="aviso-mini-foto"
                     width="64" height="64" decoding="async">
                <span class="aviso-mini-texto">
                    <span class="aviso-mini-fecha"><?= e(fecha_larga($album['fecha'])) ?></span>
                    <span class="aviso-mini-titulo"><?= e($album['titulo']) ?></span>
                </span>
            </a>
        </li>
        <?php endforeach; ?>
    </ul>
</aside>
