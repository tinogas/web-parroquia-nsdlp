<div class="calendario-semana">
    <?php foreach (Calendario::diasDelPeriodo('semana', $desde, $hasta, $porDia) as $d): ?>
    <div class="calendario-semana-dia <?= $d['hoy'] ? 'es-hoy' : '' ?>">
        <div class="calendario-semana-cabecera">
            <span class="nombre-dia"><?= e(ucfirst($d['nombreDia'])) ?></span>
            <span class="numero-dia-grande"><?= (int) $d['dia'] ?></span>
        </div>
        <?php if (!$d['eventos']): ?>
        <p class="calendario-semana-vacio">—</p>
        <?php endif; ?>
        <?php foreach ($d['eventos'] as $it): ?>
        <a href="<?= e($irA('dia', new DateTimeImmutable($d['fecha']))) ?>" class="ds-chip" style="background:<?= e($it['color']) ?>">
            <strong><?= e($it['titulo']) ?></strong>
            <?php foreach ($integrantes[(int) $it['equipo_id']] ?? [] as $p): ?>
            <span class="d-block"><?= e($p['nombre']) ?></span>
            <?php endforeach; ?>
            <?php if ($it['nota']): ?><em class="d-block"><?= e($it['nota']) ?></em><?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
</div>
