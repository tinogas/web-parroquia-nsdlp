<?php
/**
 * Título y botones de navegación de las pantallas de CEFyCAP.
 * Variables: $cf_titulo, $cf_texto y $cf_actual (clave de la pantalla).
 */
$cf_secciones = [
    'maestros'    => ['Maestros',           'bi-person-badge',     url_admin('cefycap')],
    'alumnos'     => ['Alumnos',            'bi-people',           url_admin('cefycap', 'alumnos')],
    'plan'        => ['Grados y materias',  'bi-journal-bookmark', url_admin('cefycap', 'plan')],
    'periodos'    => ['Ciclos y boletas',   'bi-calendar-range',   url_admin('cefycap', 'periodos')],
    'actividades' => ['Actividades',        'bi-calendar3',        url_admin('cefycap', 'actividades')],
    'documentos'  => ['Documentos',         'bi-file-earmark-pdf', url_admin('cefycap', 'documentos')],
];
?>
<div class="mb-4">
    <h1 class="h4 fw-bold mb-1">CEFyCAP — <?= e($cf_titulo) ?></h1>
    <p class="text-muted small mb-3"><?= e($cf_texto) ?></p>
    <div class="d-flex gap-2 flex-wrap">
        <?php foreach ($cf_secciones as $clave => [$etiqueta, $icono, $url]): ?>
        <a href="<?= e($url) ?>" class="btn btn-sm <?= $clave === $cf_actual ? 'btn-secondary' : 'btn-outline-secondary' ?>"
           <?= $clave === $cf_actual ? 'aria-current="page"' : '' ?>>
            <i class="bi <?= e($icono) ?> me-1"></i><?= e($etiqueta) ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>
