<?php
/**
 * Título y botones de navegación del módulo.
 * Variables: $ds_texto y $ds_actual (clave de la pantalla).
 */
$ds_secciones = [
    'calendario' => ['Calendario', 'bi-calendar-week', url_admin('desayunador')],
    'equipos'    => ['Equipos',    'bi-people',        url_admin('desayunador', 'equipos')],
];
?>
<div class="mb-4">
    <h1 class="h4 fw-bold mb-1">Cáritas Desayunador</h1>
    <p class="text-muted small mb-3"><?= e($ds_texto) ?></p>
    <div class="d-flex gap-2 flex-wrap">
        <?php foreach ($ds_secciones as $clave => [$etiqueta, $icono, $url]): ?>
        <a href="<?= e($url) ?>" class="btn btn-sm <?= $clave === $ds_actual ? 'btn-secondary' : 'btn-outline-secondary' ?>"
           <?= $clave === $ds_actual ? 'aria-current="page"' : '' ?>>
            <i class="bi <?= e($icono) ?> me-1"></i><?= e($etiqueta) ?>
        </a>
        <?php endforeach; ?>
    </div>
</div>
