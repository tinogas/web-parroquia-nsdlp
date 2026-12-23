<?php
$resultado = $resultado ?? null;
$hayRevision = $resultado !== null && $resultado['error_archivo'] === null;
$puedeGuardar = $hayRevision && $resultado['errores'] === 0 && $resultado['nuevos'] > 0;
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <nav aria-label="Ubicación">
            <ol class="breadcrumb small mb-1">
                <li class="breadcrumb-item"><a href="<?= e(url_admin('mesc')) ?>" class="text-decoration-none">MESC</a></li>
                <li class="breadcrumb-item"><a href="<?= e(url_admin('mesc', 'turnos')) ?>" class="text-decoration-none">Turnos</a></li>
                <li class="breadcrumb-item active" aria-current="page">Importar</li>
            </ol>
        </nav>
        <h1 class="h4 fw-bold mb-0">Importar turnos desde CSV</h1>
    </div>
    <a href="<?= e(url_admin('mesc', 'turnos')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Volver
    </a>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <p class="mb-2">Sube un archivo CSV con estas columnas. El orden no importa:</p>
        <ul class="small mb-3">
            <li><strong>fecha</strong> (obligatoria): AAAA-MM-DD, por ejemplo 2026-12-24</li>
            <li><strong>hora</strong>: HH:MM, por ejemplo 17:00. Puede quedar vacía</li>
            <li><strong>descripcion</strong> (obligatoria): por ejemplo «Misa» o «Misa San Pío»</li>
            <li><strong>etiqueta</strong>: texto que se agrega a la descripción, sin asignar a nadie</li>
            <li><strong>ministros</strong> (obligatoria, puede ir vacía): nombres de la lista de MESC, separados por «;»</li>
        </ul>
        <p class="small text-body-secondary mb-3">
            Primero se revisa el archivo: no se guarda nada hasta que confirmes. Los turnos que ya están en el calendario
            se omiten.
        </p>

        <form method="POST" enctype="multipart/form-data" accept-charset="UTF-8"
              action="<?= e(url_post('admin', 'mesc', 'turnos_importar')) ?>" class="row g-3 align-items-end">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <div class="col-md-8">
                <label for="archivo" class="form-label fw-semibold">Archivo CSV</label>
                <input type="file" name="archivo" id="archivo" class="form-control" accept=".csv,.txt" required>
            </div>
            <div class="col-md-4">
                <button type="submit" class="btn btn-outline-primary w-100">
                    <i class="bi bi-eye me-1"></i>Revisar archivo
                </button>
            </div>
        </form>
    </div>
</div>

<?php if ($hayRevision): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <h2 class="h6 fw-bold mb-3">Revisión</h2>

        <p class="mb-3">
            <span class="badge text-bg-success"><?= (int) $resultado['nuevos'] ?> nuevos</span>
            <span class="badge text-bg-secondary"><?= (int) $resultado['existentes'] ?> ya existen</span>
            <?php if ($resultado['errores'] > 0): ?>
            <span class="badge text-bg-danger"><?= (int) $resultado['errores'] ?> con error</span>
            <?php endif; ?>
        </p>

        <?php if ($resultado['errores'] > 0): ?>
        <div class="alert alert-danger small">
            Hay filas con error. Corrígelas en el archivo y súbelo otra vez: no se guarda nada mientras haya errores.
        </div>
        <?php elseif ($resultado['nuevos'] === 0): ?>
        <div class="alert alert-info small">Todos los turnos del archivo ya están en el calendario.</div>
        <?php endif; ?>

        <div class="table-responsive">
            <table class="table table-sm align-middle small">
                <thead>
                    <tr>
                        <th>Línea</th>
                        <th>Fecha</th>
                        <th>Hora</th>
                        <th>Descripción</th>
                        <th>Ministros</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($resultado['filas'] as $fila): ?>
                    <tr class="<?= $fila['estado'] === 'error' ? 'table-danger' : ($fila['estado'] === 'existe' ? 'text-body-secondary' : '') ?>">
                        <td><?= (int) $fila['linea'] ?></td>
                        <td><?= e($fila['fecha']) ?></td>
                        <td><?= $fila['hora'] !== null ? e(substr($fila['hora'], 0, 5)) : '—' ?></td>
                        <td><?= e($fila['descripcion']) ?></td>
                        <td><?= $fila['ministros'] ? e(implode(', ', $fila['ministros'])) : '—' ?></td>
                        <td><?= e($fila['mensaje']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($puedeGuardar): ?>
        <form method="POST" accept-charset="UTF-8"
              action="<?= e(url_post('admin', 'mesc', 'turnos_importar_confirmar')) ?>" class="mt-3">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <button type="submit" class="btn btn-primary"
                    onclick="return confirm('¿Guardar <?= (int) $resultado['nuevos'] ?> turnos nuevos?');">
                <i class="bi bi-check2-circle me-1"></i>Guardar <?= (int) $resultado['nuevos'] ?> turnos
            </button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php elseif ($resultado !== null): ?>
<div class="alert alert-danger"><?= e($resultado['error_archivo']) ?></div>
<?php endif; ?>
