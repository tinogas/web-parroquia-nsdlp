<?php
/**
 * Reproductor de un video de Facebook (plugin oficial, un iframe sin SDK).
 *
 * Variables esperadas:
 *   $vf_url       dirección completa del video
 *   $vf_vertical  true si se grabó con el celular de pie
 *   $vf_titulo    para quien usa lector de pantalla
 */
$vf_src = 'https://www.facebook.com/plugins/video.php?' . http_build_query([
    'href'      => $vf_url,
    'show_text' => 'false',
]);
?>
<div class="video-facebook <?= $vf_vertical ? 'video-vertical' : '' ?>">
    <iframe src="<?= e($vf_src) ?>" title="<?= e($vf_titulo) ?>" loading="lazy" scrolling="no"
            allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share"
            allowfullscreen></iframe>
</div>
<?php /* Si el navegador bloquea lo de Facebook, queda la liga. */ ?>
<p class="small text-center mt-2 mb-0">
    <a href="<?= e($vf_url) ?>" target="_blank" rel="noopener">
        <i class="bi bi-facebook me-1"></i>Ver en Facebook
    </a>
</p>
