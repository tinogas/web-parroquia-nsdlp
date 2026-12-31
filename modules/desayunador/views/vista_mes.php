<div class="table-responsive">
    <table class="table table-bordered calendario-tabla mb-0">
        <thead>
            <tr class="text-center small text-uppercase">
                <?php foreach (['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'] as $inicial): ?>
                <th><?= $inicial ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach (Calendario::cuadriculaDelMes($ancla, $porDia) as $semana): ?>
            <tr>
                <?php foreach ($semana as $celda): ?>
                <td class="<?= $celda && $celda['hoy'] ? 'dia-hoy' : '' ?>">
                    <?php if ($celda): ?>
                    <div class="numero-dia"><?= (int) $celda['dia'] ?></div>
                    <?php foreach ($celda['eventos'] as $it): ?>
                    <a href="<?= e($irA('dia', new DateTimeImmutable($celda['fecha']))) ?>" class="ds-chip"
                       style="background:<?= e($it['color']) ?>"
                       title="<?= e($it['titulo'] . ': ' . implode(', ', array_column($integrantes[(int) $it['equipo_id']] ?? [], 'nombre'))) ?>">
                        <?= e($it['titulo']) ?>
                    </a>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
