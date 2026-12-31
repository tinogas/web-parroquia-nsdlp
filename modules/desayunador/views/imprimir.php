<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Calendario de desayunos</title>
<style>
    @page { size: letter; margin: 1.6cm; }
    body { font-family: Georgia, 'Times New Roman', serif; color: #111; margin: 0 auto; max-width: 18cm; padding: 1rem; }
    header { display: flex; align-items: center; gap: 1rem; border-bottom: 2px solid #111; padding-bottom: .6rem; margin-bottom: 1rem; }
    header img { height: 64px; }
    header h1 { font-size: 1.15rem; margin: 0; }
    header p { margin: .15rem 0 0; font-size: .95rem; }
    table { width: 100%; border-collapse: collapse; font-size: .9rem; }
    th, td { border: 1px solid #555; padding: .4rem .6rem; text-align: left; vertical-align: top; }
    tr { break-inside: avoid; }
    .imprimir { position: fixed; top: .8rem; right: .8rem; padding: .5rem 1rem; cursor: pointer; }
    @media print { .imprimir { display: none; } body { padding: 0; } }
</style>
</head>
<body>
<button type="button" class="imprimir" onclick="window.print()">Imprimir / Guardar como PDF</button>
<header>
    <img src="<?= e(url_activo_versionado('assets/img/logo-nsdlp-negro.png')) ?>" alt="">
    <div>
        <h1><?= e(APP_NAME) ?></h1>
        <p>Cáritas Desayunador — Desayuno de los sábados, catecismo de San Pío</p>
    </div>
</header>
<?php if (!$turnos): ?>
<p>No hay sábados en el calendario.</p>
<?php else: ?>
<table>
    <thead><tr><th>Sábado</th><th>Equipo</th><th>Integrantes</th></tr></thead>
    <tbody>
    <?php foreach ($turnos as $t): ?>
        <tr>
            <td><?= e(fecha_larga($t['fecha'])) ?></td>
            <td><?= $t['equipo_id'] === null ? 'No hay desayuno' : e($t['equipo']) ?></td>
            <td>
                <?= e(implode(', ', array_column($integrantes[(int) $t['equipo_id']] ?? [], 'nombre'))) ?>
                <?php if ($t['nota']): ?><div><em><?= e($t['nota']) ?></em></div><?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>
</body>
</html>
