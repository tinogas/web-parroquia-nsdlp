<?php
$maximo = $periodos ? max(1, max(array_column($periodos, 'personas'))) : 1;
// Tope del eje: el siguiente número redondo, para que las líneas se lean.
$paso = 10 ** max(0, (int) floor(log10($maximo)));
$tope = (int) (ceil($maximo / $paso) * $paso);
$tope += $tope % 2;
$cuantos = count($periodos);
$cadaCuanto = max(1, (int) ceil($cuantos / 8));
?>
<div class="mb-4">
    <h1 class="h4 fw-bold mb-1">Visitas al sitio</h1>
    <p class="text-muted mb-0 small">
        <strong>Personas</strong> son visitantes distintos en un día; en semanas, meses y años se suman los días.
        <strong>Páginas</strong> son todas las que se abrieron.
    </p>
</div>

<?php if (date('Y-m-d') < VISITAS_INICIO): ?>
<div class="alert alert-info small">
    <i class="bi bi-info-circle me-1"></i>Estas son visitas de prueba. El <?= e(fecha_larga(VISITAS_INICIO)) ?>
    el contador arranca en cero solo.
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <?php foreach ($resumen as [$nombre, $personas, $paginas]): ?>
    <div class="col-6 col-lg-3">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body p-3">
                <p class="small text-muted mb-1"><?= e($nombre) ?></p>
                <p class="h3 fw-bold mb-0"><?= number_format($personas) ?></p>
                <p class="small text-muted mb-0"><?= $personas === 1 ? 'persona' : 'personas' ?> · <?= number_format($paginas) ?> páginas</p>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="btn-group btn-group-sm mb-3" role="group" aria-label="Agrupar por">
    <?php foreach ($vistas as $clave => [$etiqueta]): ?>
    <a href="<?= e(url_admin('visitas', '', $clave !== 'dia' ? ['vista' => $clave] : [])) ?>"
       class="btn <?= $vista === $clave ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= e($etiqueta) ?></a>
    <?php endforeach; ?>
</div>

<?php if (!$periodos): ?>
<div class="card border-0 shadow-sm">
    <div class="card-body text-center py-5">
        <div class="display-6 text-body-tertiary mb-2"><i class="bi bi-graph-up"></i></div>
        <p class="text-muted mb-0">Todavía no hay visitas que mostrar.</p>
    </div>
</div>
<?php else: ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h2 class="h6 fw-bold mb-4"><?= e($vistas[$vista][2]) ?> · personas</h2>
        <div class="grafica-visitas">
            <div class="grafica-eje" aria-hidden="true">
                <span><?= number_format($tope) ?></span><span><?= number_format($tope / 2) ?></span><span>0</span>
            </div>
            <div class="grafica-barras">
                <?php foreach ($periodos as $i => $p): ?>
                <?php $detalle = $p['largo'] . ': ' . number_format($p['personas']) . ' personas, ' . number_format($p['vistas']) . ' páginas'; ?>
                <div class="grafica-columna<?= $i > $cuantos / 2 ? ' a-la-izquierda' : '' ?>" tabindex="0"
                     aria-label="<?= e($detalle) ?>">
                    <div class="grafica-barra" style="height:<?= round($p['personas'] * 100 / $tope, 2) ?>%">
                        <?php if ($p['personas'] === $maximo || $i === $cuantos - 1): ?>
                        <span class="grafica-valor"><?= number_format($p['personas']) ?></span>
                        <?php endif; ?>
                    </div>
                    <span class="grafica-detalle" aria-hidden="true">
                        <strong><?= number_format($p['personas']) ?></strong> personas · <?= number_format($p['vistas']) ?> páginas<br>
                        <?= e($p['largo']) ?>
                    </span>
                    <?php /* Contando desde el último, que siempre lleva su fecha. */ ?>
                    <span class="grafica-fecha" aria-hidden="true"><?= ($cuantos - 1 - $i) % $cadaCuanto === 0 ? e($p['corto']) : '' ?></span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead><tr><th class="ps-3">Periodo</th><th class="text-end">Personas</th><th class="text-end pe-3">Páginas</th></tr></thead>
            <tbody>
                <?php foreach (array_reverse($periodos) as $p): ?>
                <tr>
                    <td class="ps-3"><?= e($p['largo']) ?></td>
                    <td class="text-end"><?= number_format($p['personas']) ?></td>
                    <td class="text-end pe-3"><?= number_format($p['vistas']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<p class="small text-muted mt-2">Total desde que se cuenta: <strong><?= number_format($total) ?></strong> visitas.</p>
<?php endif; ?>
