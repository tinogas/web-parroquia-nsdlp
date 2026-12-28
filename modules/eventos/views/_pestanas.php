<?php
/**
 * Cabecera común de Eventos: título, botón de nuevo evento y las tres formas
 * de mirarlos —Lista, Calendario, Propuestas—.
 *
 * Variables:
 *   $pestana — 'lista' | 'calendario' | 'propuestas'
 *   $subtitulo — texto bajo el título (opcional)
 */
$pestanas = [
    'lista'      => ['Lista',      'bi-list-ul',        url_admin('eventos')],
    'calendario' => ['Calendario', 'bi-calendar3',      url_admin('eventos', 'calendario')],
    'propuestas' => ['Propuestas Anuales', 'bi-calendar2-range', url_admin('eventos', 'propuestas')],
];

// En papel, en lugar del título de pantalla, el encabezado con el logo.
$rep_titulo = [
    'lista'      => 'Eventos',
    'calendario' => 'Eventos — Calendario',
    'propuestas' => isset($anio, $estado)
        ? 'Propuestas ' . $anio . ' · ' . (['borradores' => 'solo borradores', 'autorizados' => 'solo autorizados', 'todos' => 'todos',
                                            'publicados' => 'solo publicados'][$estado] ?? '')
        : 'Propuestas',
][$pestana] ?? 'Eventos';
$rep_soloImpresion = true;
require BASE_PATH . '/shared/views/parciales/encabezado_reporte.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 d-print-none">
    <div>
        <h1 class="h4 fw-bold mb-1">Eventos</h1>
        <p class="text-muted mb-0 small"><?= e($subtitulo ?? 'Celebraciones y actividades con fecha concreta.') ?></p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url_admin('eventos', 'agenda_impresa')) ?>" target="_blank" rel="noopener"
           class="btn btn-outline-secondary">
            <i class="bi bi-journal-text me-1"></i>Agenda impresa
        </a>
    <?php if (Auth::esAdmin()): ?>
        <a href="<?= e(url_admin('eventos', 'agenda_textos')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-card-text me-1"></i>Actividades semanales
        </a>
    <?php endif; ?>
    <?php if (Auth::tienePermiso('eventos.crear')): ?>
        <?php if (Auth::tienePermiso('eventos.publicar') && Auth::tieneAlcanceGlobal()): ?>
        <a href="<?= e(url_admin('eventos', 'importar')) ?>" class="btn btn-outline-secondary">
            <i class="bi bi-upload me-1"></i>Importar agenda
        </a>
        <?php endif; ?>
        <a href="<?= e(url_admin('eventos', 'nuevo')) ?>" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>Nuevo evento
        </a>
    <?php endif; ?>
    </div>
</div>

<ul class="nav nav-tabs mb-4">
    <?php foreach ($pestanas as $clave => [$etiqueta, $icono, $url]): ?>
    <li class="nav-item">
        <a class="nav-link <?= $pestana === $clave ? 'active fw-semibold' : '' ?>"
           href="<?= e($url) ?>" <?= $pestana === $clave ? 'aria-current="page"' : '' ?>>
            <i class="bi <?= e($icono) ?> me-1"></i><?= e($etiqueta) ?>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
