<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Boletas CEFyCAP</title>
<style>
    @page { size: letter; margin: 1.6cm; }
    body { font-family: Georgia, 'Times New Roman', serif; color: #111; margin: 0 auto; max-width: 18cm; padding: 1rem; }
    .boleta { break-after: page; padding-bottom: 2rem; }
    .boleta:last-of-type { break-after: auto; }
    header { display: flex; align-items: center; gap: 1rem; border-bottom: 2px solid #111; padding-bottom: .6rem; }
    header img { height: 64px; }
    header h1 { font-size: 1.15rem; margin: 0; }
    header p { margin: .15rem 0 0; font-size: .95rem; }
    dl { display: grid; grid-template-columns: auto 1fr; gap: .25rem 1rem; margin: 1rem 0; }
    dt { font-weight: bold; }
    dd { margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    th, td { border: 1px solid #555; padding: .4rem .6rem; text-align: left; }
    th:last-child, td:last-child { text-align: center; width: 6rem; }
    .escala { font-size: .8rem; margin: .6rem 0 0; }
    .firmas { display: flex; justify-content: space-around; gap: 2rem; margin-top: 4rem; }
    .firmas div { border-top: 1px solid #111; padding-top: .3rem; flex: 1; text-align: center; font-size: .9rem; }
    .imprimir { position: fixed; top: .8rem; right: .8rem; padding: .5rem 1rem; cursor: pointer; }
    @media print { .imprimir { display: none; } body { padding: 0; } }
</style>
</head>
<body>
<button type="button" class="imprimir" onclick="window.print()">Imprimir / Guardar como PDF</button>

<?php foreach ($boletas as $b): ?>
<section class="boleta">
    <header>
        <img src="<?= e(url_activo_versionado('assets/img/logo-nsdlp-negro.png')) ?>" alt="">
        <div>
            <h1><?= e(APP_NAME) ?></h1>
            <p>CEFyCAP — Boleta de calificaciones</p>
        </div>
    </header>
    <dl>
        <dt>Alumno</dt><dd><?= e($b['alumno']) ?></dd>
        <dt>Grado</dt><dd><?= e($b['grado']) ?></dd>
        <dt>Ciclo</dt><dd><?= e($b['periodo']) ?></dd>
    </dl>
    <table>
        <thead><tr><th>Materia</th><th>Maestro</th><th>Calificación</th></tr></thead>
        <tbody>
        <?php foreach ($b['renglones'] as $r): ?>
            <tr>
                <td><?= e($r['materia']) ?><?= (int) $r['grado_id'] !== (int) $b['grado_id'] ? ' (' . e($r['grado']) . ')' : '' ?></td>
                <td><?= e((string) $r['maestro']) ?></td>
                <td><?= e((string) $r['calificacion']) ?: '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <p class="escala">
        <?= e(implode(' · ', array_map(
            static fn (string $k, string $v): string => "{$k}: {$v}",
            array_keys(CefycapModel::CALIFICACIONES), CefycapModel::CALIFICACIONES
        ))) ?>
    </p>
    <?php if ($b['observaciones']): ?>
    <p><strong>Observaciones:</strong> <?= nl2br(e($b['observaciones'])) ?></p>
    <?php endif; ?>
    <div class="firmas">
        <div>Coordinación de CEFyCAP</div>
        <div>Párroco</div>
    </div>
</section>
<?php endforeach; ?>
</body>
</html>
