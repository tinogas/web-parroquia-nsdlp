<div class="calendario-anio-marco">
<div class="calendario-anio">
    <?php foreach (Calendario::cuadriculaDelAnio($ancla, $porDia) as $m): ?>
    <div class="calendario-anio-mes">
        <a class="calendario-anio-titulo text-decoration-none"
           href="<?= e($irA('mes', new DateTimeImmutable(sprintf('%s-%02d-01', $ancla->format('Y'), $m['mes'])))) ?>">
            <?= e($m['nombre']) ?>
        </a>
        <table class="calendario-mini">
            <thead>
                <tr><?php foreach (['D', 'L', 'M', 'M', 'J', 'V', 'S'] as $inicial): ?><th><?= $inicial ?></th><?php endforeach; ?></tr>
            </thead>
            <tbody>
            <?php foreach ($m['semanas'] as $semana): ?>
                <tr>
                    <?php foreach ($semana as $celda): ?>
                    <td>
                        <?php if ($celda && $celda['cuantos']): ?>
                        <a href="<?= e($irA('dia', new DateTimeImmutable($celda['fecha']))) ?>"
                           class="mini-dia ds-mini <?= $celda['hoy'] ? 'es-hoy' : '' ?>" style="background:<?= e($celda['color']) ?>"
                           title="<?= e($porDia[$celda['fecha']][0]['titulo']) ?>"><?= (int) $celda['dia'] ?></a>
                        <?php elseif ($celda): ?>
                        <span class="mini-dia <?= $celda['hoy'] ? 'es-hoy' : '' ?>"><?= (int) $celda['dia'] ?></span>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endforeach; ?>
</div>
</div>
