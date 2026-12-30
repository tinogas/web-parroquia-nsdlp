<?php
/**
 * Pie del sitio. Todo lo que muestra sale de la tabla de configuración, así
 * que se administra desde el panel sin tocar esta plantilla.
 *
 * El enlace al aviso de privacidad es obligatorio y debe aparecer en todas las
 * páginas. Ver docs/PRIVACIDAD.md
 */
$redes = array_filter([
    'facebook'  => ['bi-facebook',  Config::get('facebook')],
    'instagram' => ['bi-instagram', Config::get('instagram')],
    'youtube'   => ['bi-youtube',   Config::get('youtube')],
], static fn (array $red): bool => $red[1] !== '');

// Configuración → Copyright. {año} se cambia solo cada enero.
$copyright = str_replace(
    '{año}',
    date('Y'),
    Config::get('copyright_texto') ?: '© {año} ' . Config::get('parroquia_nombre', APP_NAME)
);
$copyrightEnlace = Config::get('copyright_enlace');

// El contador. Sin su migración no se muestra ni se cuenta.
try {
    require_once BASE_PATH . '/modules/visitas/VisitaModel.php';
    $visitas = (new VisitaModel())->total();
} catch (PDOException $e) {
    $visitas = null;
}
?>
<footer class="pie-sitio mt-auto">
    <div class="container py-5">
        <div class="row g-4">

            <div class="col-lg-4">
                <div class="d-flex align-items-start gap-3 mb-3">
                    <?php if (Config::tiene('logo')): ?>
                    <img src="<?= e(url_activo(Config::get('logo'))) ?>" alt="" height="44" class="flex-shrink-0">
                    <?php endif; ?>
                    <div>
                        <p class="pie-nombre mb-1"><?= e(Config::get('parroquia_nombre', APP_NAME)) ?></p>
                        <?php if (Config::tiene('parroquia_diocesis')): ?>
                        <p class="small mb-0"><?= e(Config::get('parroquia_diocesis')) ?></p>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($redes): ?>
                <div class="d-flex gap-2">
                    <?php foreach ($redes as $nombre => [$icono, $enlace]): ?>
                    <a href="<?= e($enlace) ?>" class="enlace-red" target="_blank" rel="noopener"
                       aria-label="<?= e(ucfirst($nombre)) ?>">
                        <i class="bi <?= e($icono) ?>"></i>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="col-sm-6 col-lg-4">
                <h2 class="pie-etiqueta mb-3">Dónde estamos</h2>
                <ul class="list-unstyled small mb-0 lista-pie">
                    <?php if (Config::tiene('direccion')): ?>
                    <li>
                        <i class="bi bi-geo-alt"></i>
                        <span>
                            <?= e(Config::get('direccion')) ?>
                            <?php if (Config::tiene('ciudad')): ?><br><?= e(Config::get('ciudad')) ?><?php endif; ?>
                        </span>
                    </li>
                    <?php endif; ?>
                    <?php if ($telPie = tel_enlace(Config::get('telefono'))): ?>
                    <li>
                        <i class="bi bi-telephone"></i>
                        <a href="<?= e($telPie) ?>">
                            <?= e(Config::get('telefono')) ?>
                        </a>
                    </li>
                    <?php endif; ?>
                    <?php if (Config::tiene('email')): ?>
                    <li>
                        <i class="bi bi-envelope"></i>
                        <a href="mailto:<?= e(Config::get('email')) ?>"><?= e(Config::get('email')) ?></a>
                    </li>
                    <?php endif; ?>
                    <?php if (!Config::tiene('direccion') && !Config::tiene('telefono') && !Config::tiene('email')): ?>
                    <li class="text-white-50 fst-italic">Datos de contacto pendientes de capturar.</li>
                    <?php endif; ?>
                </ul>
            </div>

            <div class="col-sm-6 col-lg-4">
                <h2 class="pie-etiqueta mb-3">Oficina parroquial</h2>
                <?php if (Config::tiene('horario_oficina')): ?>
                <p class="small mb-0 lh-lg"><?= nl2br(e(Config::get('horario_oficina'))) ?></p>
                <?php else: ?>
                <p class="small text-white-50 fst-italic mb-0">Horario pendiente de capturar.</p>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <div class="pie-legal">
        <div class="container py-3 d-flex flex-wrap justify-content-between align-items-center gap-2 small">
            <span>
                <?php if ($copyrightEnlace !== ''): ?>
                <a href="<?= e($copyrightEnlace) ?>" target="_blank" rel="noopener"><?= e($copyright) ?></a>
                <?php else: ?>
                <?= e($copyright) ?>
                <?php endif; ?>
            </span>
            <?php if ($visitas !== null): ?>
            <?php /* publico.js registra la visita en esta dirección y actualiza el número. */ ?>
            <span class="contador-visitas" data-registrar="<?= e(url_post('publico', 'visita', 'registrar')) ?>">
                <span aria-hidden="true">Hermanos que nos han visitado</span>
                <span class="tablero-visitas" aria-hidden="true">
                    <?php foreach (str_split(str_pad((string) $visitas, 5, '0', STR_PAD_LEFT)) as $cifra): ?>
                    <span><?= e($cifra) ?></span>
                    <?php endforeach; ?>
                </span>
                <span class="visually-hidden contador-lectura">Visitas al sitio: <?= number_format($visitas) ?></span>
            </span>
            <?php endif; ?>
            <span class="d-flex gap-3">
                <?php if (Router::existeRutaPublica('pagina') && pagina_publicada('aviso-de-privacidad')): ?>
                <a href="<?= e(url_publica('pagina', ['slug' => 'aviso-de-privacidad'])) ?>">Aviso de privacidad</a>
                <?php endif; ?>
                <a href="<?= e(url_admin('auth', 'login')) ?>">Acceso</a>
            </span>
        </div>
    </div>
</footer>
