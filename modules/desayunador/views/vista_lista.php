<?php
$porMes = [];
foreach ($turnos as $turno) {
    $porMes[substr($turno['fecha'], 0, 7)][] = $turno;
}
?>
<p class="small">
    <a href="<?= e(url_admin('desayunador', '', ['vista' => 'lista'] + ($todo ? [] : ['ver' => 'todo']))) ?>">
        <?= $todo ? 'Ver solo desde este mes' : 'Ver también los meses anteriores' ?>
    </a>
</p>
<?php if (!$turnos): ?>
<p class="text-muted mb-0">Todavía no hay sábados en el calendario.</p>
<?php endif; ?>
<?php foreach ($porMes as $mes => $delMes): ?>
<h2 class="h6 fw-bold mt-3"><?= e(ucfirst(Calendario::nombreMes((int) substr($mes, 5, 2))) . ' ' . substr($mes, 0, 4)) ?></h2>
<?php foreach ($delMes as $t) { require __DIR__ . '/_turno.php'; } ?>
<?php endforeach; ?>
