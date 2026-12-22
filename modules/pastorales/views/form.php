<?php
$esNueva      = $pastoral === null;
$puedeActivar = Auth::tieneAlcanceGlobal();
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-4">
    <div>
        <nav aria-label="Ubicación">
            <ol class="breadcrumb small mb-1">
                <li class="breadcrumb-item">
                    <a href="<?= e(url_admin('pastorales')) ?>" class="text-decoration-none">Pastorales</a>
                </li>
                <li class="breadcrumb-item active" aria-current="page"><?= $esNueva ? 'Nueva' : 'Editar' ?></li>
            </ol>
        </nav>
        <h1 class="h4 fw-bold mb-0"><?= $esNueva ? 'Nueva pastoral' : e($pastoral['nombre']) ?></h1>
    </div>
    <a href="<?= e(url_admin('pastorales')) ?>" class="btn btn-sm btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Volver
    </a>
</div>

<form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'pastorales', 'guardar')) ?>"
      enctype="multipart/form-data">
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="id" value="<?= $esNueva ? 0 : (int) $pastoral['id'] ?>">

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">

                    <div class="row g-3 mb-3">
                        <div class="col-md-8">
                            <label for="nombre" class="form-label fw-semibold">Nombre</label>
                            <input type="text" name="nombre" id="nombre" class="form-control"
                                   value="<?= e($esNueva ? '' : $pastoral['nombre']) ?>" maxlength="120" required>
                        </div>
                        <div class="col-md-4">
                            <label for="icono" class="form-label fw-semibold">Icono</label>
                            <input type="text" name="icono" id="icono" class="form-control"
                                   value="<?= e($esNueva ? 'bi-people' : (string) $pastoral['icono']) ?>">
                            <div class="form-text">Clase de <a href="https://icons.getbootstrap.com/" target="_blank" rel="noopener">Bootstrap Icons</a>.</div>
                        </div>
                    </div>

                    <?php
                    // Las pastorales con módulo propio (MESC, Catequesis, Proclamadores, Coros)
                    // tienen su slug fijado en config/app.php: cambiarlo las desconecta de su módulo.
                    $slugFijo = !$esNueva && array_key_exists($pastoral['slug'], MODULO_POR_PASTORAL);
                    ?>
                    <div class="mb-3">
                        <label for="slug" class="form-label fw-semibold">Dirección (slug)</label>
                        <div class="input-group">
                            <span class="input-group-text small">/pastorales/</span>
                            <input type="text" name="slug" id="slug" class="form-control"
                                   value="<?= e($esNueva ? '' : (string) $pastoral['slug']) ?>" maxlength="120"
                                   pattern="[a-z0-9\-]+" <?= $slugFijo ? 'readonly' : '' ?>>
                        </div>
                        <div class="form-text">
                            <?= $slugFijo
                                ? 'Esta dirección está fijada por el sistema y no se puede cambiar desde aquí.'
                                : 'Solo letras minúsculas, números y guiones. Es la dirección pública de la pastoral: si cambia, los enlaces viejos dejan de funcionar.' ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="centro_id" class="form-label fw-semibold">Sede o centro</label>
                        <select name="centro_id" id="centro_id" class="form-select">
                            <option value="">Sin asignar</option>
                            <?php foreach ($centros as $centro): ?>
                            <option value="<?= (int) $centro['id'] ?>"
                                <?= (!$esNueva && (int) ($pastoral['centro_id'] ?? 0) === (int) $centro['id']) ? 'selected' : '' ?>>
                                <?= e($centro['nombre']) ?> (<?= e(CentroModel::TIPOS[$centro['tipo']] ?? $centro['tipo']) ?>)
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">A qué sede o centro pertenece esta pastoral.</div>
                    </div>

                    <div class="mb-3">
                        <label for="pastoral_padre_id" class="form-label fw-semibold">Comisión padre</label>
                        <?php /* Hasta tres niveles: Comisión → dimensión → grupo (Litúrgica → Piedad
                                 Popular → Rosario Diario). Solo se ofrece lo que no rompe ese límite
                                 (PastoralModel::candidatosPadre()): a una pastoral que ya agrupa a
                                 otras, solo Comisiones, para que sus grupos no bajen a un cuarto
                                 nivel. La ruta completa en cada opción dice a qué nivel quedaría. */ ?>
                        <select name="pastoral_padre_id" id="pastoral_padre_id" class="form-select">
                            <option value="">Ninguna — pastoral suelta o Comisión</option>
                            <?php foreach ($padresDisponibles as $candidato): ?>
                            <option value="<?= (int) $candidato['id'] ?>"
                                <?= (!$esNueva && (int) ($pastoral['pastoral_padre_id'] ?? 0) === (int) $candidato['id']) ? 'selected' : '' ?>>
                                <?= e($candidato['etiqueta']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">
                            Si pertenece a una Comisión (Litúrgica, Profética…), elígela aquí. Elegir una
                            dimensión («Litúrgica › Piedad Popular») la deja como grupo dentro de ella: el
                            tercer y último nivel.
                            <?php if ($tieneHijos): ?>
                            Como esta pastoral ya agrupa a otras, solo puede ir dentro de una Comisión.
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="descripcion_corta" class="form-label fw-semibold">Descripción breve</label>
                        <input type="text" name="descripcion_corta" id="descripcion_corta" class="form-control"
                               value="<?= e($esNueva ? '' : (string) $pastoral['descripcion_corta']) ?>" maxlength="255">
                        <div class="form-text">Aparece en la tarjeta del listado público.</div>
                    </div>

                    <?php
                    $eh_nombre   = 'descripcion';
                    $eh_etiqueta = 'Descripción completa';
                    $eh_valor    = $esNueva ? '' : (string) $pastoral['descripcion'];
                    $eh_ayuda    = '';
                    require BASE_PATH . '/shared/views/parciales/editor_html.php';
                    ?>

                </div>
            </div>

            <?php if (!$esNueva): ?>
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h2 class="h6 fw-bold mb-3">Actividades comunitarias y de apoyo social</h2>

                    <?php if (!$actividades): ?>
                    <p class="text-muted small mb-3">Todavía no hay actividades registradas.</p>
                    <?php else: ?>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle">
                            <thead class="table-light">
                                <tr><th>Actividad</th><th class="d-none d-md-table-cell">Tipo</th><th>&nbsp;</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($actividades as $actividad): ?>
                                <tr class="<?= $actividad['activa'] ? '' : 'text-muted' ?>">
                                    <td><?= e($actividad['titulo']) ?><?= $actividad['activa'] ? '' : ' (oculta)' ?></td>
                                    <td class="d-none d-md-table-cell small">
                                        <?= e(PastoralModel::TIPOS_ACTIVIDAD[$actividad['tipo']] ?? $actividad['tipo']) ?>
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                data-bs-toggle="modal" data-bs-target="#actividad<?= (int) $actividad['id'] ?>">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>

                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                            data-bs-target="#actividadNueva">
                        <i class="bi bi-plus-lg me-1"></i>Agregar actividad
                    </button>
                </div>
            </div>

            <div class="card border-0 shadow-sm mt-4">
                <div class="card-body p-4">
                    <h2 class="h6 fw-bold mb-3">Documentos descargables</h2>

                    <?php if (!$documentos): ?>
                    <p class="text-muted small mb-3">Todavía no hay documentos.</p>
                    <?php else: ?>
                    <ul class="list-group list-group-flush mb-3">
                        <?php foreach ($documentos as $documento): ?>
                        <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                            <a href="<?= e(url_activo($documento['archivo'])) ?>" target="_blank" class="text-decoration-none">
                                <i class="bi bi-file-earmark-pdf text-danger me-1"></i><?= e($documento['titulo']) ?>
                            </a>
                            <form method="POST" accept-charset="UTF-8"
                                  action="<?= e(url_post('admin', 'pastorales', 'documentoEliminar')) ?>" class="m-0"
                                  onsubmit="return confirm('¿Eliminar este documento?');">
                                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                                <input type="hidden" name="id" value="<?= (int) $documento['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php endif; ?>

                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal"
                            data-bs-target="#documentoNuevo">
                        <i class="bi bi-plus-lg me-1"></i>Agregar documento
                    </button>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="col-lg-4">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <?php
                    $ci_nombre   = 'imagen';
                    $ci_etiqueta = 'Imagen';
                    $ci_actual   = $esNueva ? '' : (string) $pastoral['imagen'];
                    $ci_ayuda    = '';
                    require BASE_PATH . '/shared/views/parciales/campo_imagen.php';
                    ?>

                    <?php
                    /* Quién la coordina: un renglón por persona del equipo
                       pastoral, en el orden en que se leerán sus nombres
                       ("Betesaida y Dante"), y "Agregar a alguien más" para el
                       siguiente. Renglones y no una lista de casillas porque el
                       equipo pasa de noventa personas y esta columna es
                       angosta. Ya no hay parejas que elegir: un matrimonio que
                       coordina son sus dos fichas, y el corazón del panel sale
                       solo si en ellas son pareja (PastoralModel::conCoordinacion()). */
                    $renglonCoordinador = static function (?array $elegido) use ($personas): void {
                        $elegidoId = $elegido ? (int) $elegido['id'] : 0;
                        ?>
                        <div class="input-group" data-coordinador>
                            <select name="coordinadores[]" class="form-select" aria-label="Persona que coordina">
                                <option value="">— Elegir del equipo pastoral —</option>
                                <?php if ($elegido && !$elegido['activo']): ?>
                                <?php /* La lista solo trae fichas activas: sin esta opción, guardar
                                         la quitaría de coordinadora sin que nadie lo decidiera. */ ?>
                                <option value="<?= $elegidoId ?>" selected><?= e($elegido['nombre']) ?> (ficha inactiva)</option>
                                <?php endif; ?>
                                <?php foreach ($personas as $persona): ?>
                                <option value="<?= (int) $persona['id'] ?>" <?= (int) $persona['id'] === $elegidoId ? 'selected' : '' ?>>
                                    <?= e($persona['nombre']) ?><?= $persona['cargo'] ? ' — ' . e($persona['cargo']) : '' ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-outline-secondary" data-quitar-coordinador
                                    title="Quitar" aria-label="Quitar a esta persona">
                                <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </button>
                        </div>
                        <?php
                    };
                    $coordinadores = $esNueva ? [] : $pastoral['coordinadores'];
                    ?>
                    <div class="mb-3">
                        <span class="form-label fw-semibold d-block" id="etiquetaCoordinan">Quién la coordina</span>
                        <div class="vstack gap-2 mb-2" id="coordinadores" role="group" aria-labelledby="etiquetaCoordinan">
                            <?php foreach ($coordinadores ?: [null] as $elegido) { $renglonCoordinador($elegido); } ?>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="agregarCoordinador">
                            <i class="bi bi-plus-lg me-1"></i>Agregar a alguien más
                        </button>
                        <template id="plantillaCoordinador"><?php $renglonCoordinador(null); ?></template>
                        <div class="form-text">
                            Una persona o varias, en el orden en que se leerán sus nombres. Si coordina un
                            matrimonio, elige a los dos: si en sus fichas son pareja, el panel lo marca con
                            un corazón.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="responsable_nombre" class="form-label fw-semibold">
                            Alguien más, sin ficha en el equipo pastoral
                        </label>
                        <input type="text" name="responsable_nombre" id="responsable_nombre" class="form-control"
                               value="<?= e($esNueva ? '' : (string) $pastoral['responsable_nombre']) ?>"
                               maxlength="140">
                        <div class="form-text">
                            Su nombre se suma al final de los de arriba. Mejor darle de alta en Equipo
                            pastoral: así su nombre se mantiene al día solo.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="contacto_email" class="form-label fw-semibold">Correo de la pastoral</label>
                        <input type="email" name="contacto_email" id="contacto_email" class="form-control"
                               value="<?= e($esNueva ? '' : (string) $pastoral['contacto_email']) ?>">
                        <div class="form-text">
                            <?php /* Antes esto se copiaba solo del correo de acceso de quien
                                     coordinaba. Se cambió a petición de la parroquia: el correo
                                     es de la pastoral y tiene que sobrevivir a los relevos, en
                                     vez de publicar en el sitio la dirección personal de quien
                                     esté al frente hoy. */ ?>
                            Es el correo de la pastoral, el que se publica en su página. No el
                            personal de quien la coordina: si mañana coordina alguien más, este
                            se queda igual.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="contacto_telefono" class="form-label fw-semibold">Teléfono de contacto</label>
                        <input type="tel" name="contacto_telefono" id="contacto_telefono" class="form-control"
                               maxlength="20" placeholder="662 220 7214"
                               value="<?= e($esNueva ? '' : (string) $pastoral['contacto_telefono']) ?>">
                        <div class="form-text">Se publica en la ficha de la pastoral. <?= e(TELEFONO_FORMATO) ?></div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <h2 class="h6 fw-bold mb-3">Reunión</h2>
                    <div class="mb-3">
                        <label for="dia_reunion" class="form-label fw-semibold">Día</label>
                        <input type="text" name="dia_reunion" id="dia_reunion" class="form-control"
                               value="<?= e($esNueva ? '' : (string) $pastoral['dia_reunion']) ?>" maxlength="60"
                               placeholder="Ej. Sábados">
                    </div>
                    <div class="mb-3">
                        <label for="hora_reunion" class="form-label fw-semibold">Hora</label>
                        <input type="time" name="hora_reunion" id="hora_reunion" class="form-control"
                               value="<?= e($esNueva || !$pastoral['hora_reunion'] ? '' : substr((string) $pastoral['hora_reunion'], 0, 5)) ?>">
                    </div>
                    <div class="mb-2">
                        <label for="lugar_reunion" class="form-label fw-semibold">Lugar</label>
                        <input type="text" name="lugar_reunion" id="lugar_reunion" class="form-control"
                               value="<?= e($esNueva ? '' : (string) $pastoral['lugar_reunion']) ?>" maxlength="140">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch"
                               name="acepta_voluntarios" id="acepta_voluntarios" value="1"
                               <?= ($esNueva || $pastoral['acepta_voluntarios']) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="acepta_voluntarios">Acepta voluntarios</label>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body p-4">
                    <div class="mb-3">
                        <label for="orden" class="form-label fw-semibold">Orden</label>
                        <input type="number" name="orden" id="orden" class="form-control"
                               value="<?= (int) ($esNueva ? 0 : $pastoral['orden']) ?>" min="0" max="999">
                    </div>
                    <?php if ($puedeActivar): ?>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch"
                               name="activa" id="activa" value="1"
                               <?= ($esNueva || $pastoral['activa']) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold" for="activa">Visible en el sitio</label>
                    </div>
                    <?php else: ?>
                    <p class="small text-muted mb-0">
                        <i class="bi bi-info-circle me-1"></i>Solo un administrador o editor puede ocultar o mostrar la pastoral.
                    </p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1">
                    <i class="bi bi-check-lg me-1"></i>Guardar
                </button>
                <a href="<?= e(url_admin('pastorales')) ?>" class="btn btn-outline-secondary">Cancelar</a>
            </div>
        </div>
    </div>
</form>

<script>
(function () {
    var lista     = document.getElementById('coordinadores');
    var plantilla = document.getElementById('plantillaCoordinador');
    var agregar   = document.getElementById('agregarCoordinador');
    if (!lista || !plantilla || !agregar) { return; }

    agregar.addEventListener('click', function () {
        var renglon = plantilla.content.firstElementChild.cloneNode(true);
        lista.appendChild(renglon);
        renglon.querySelector('select').focus();
    });

    // Quitar el único renglón lo vacía en vez de borrarlo: siempre queda dónde
    // elegir. Los renglones vacíos no se guardan.
    lista.addEventListener('click', function (ev) {
        var boton = ev.target.closest('[data-quitar-coordinador]');
        if (!boton) { return; }
        var renglones = lista.querySelectorAll('[data-coordinador]');
        if (renglones.length > 1) {
            boton.closest('[data-coordinador]').remove();
        } else {
            renglones[0].querySelector('select').value = '';
        }
    });
})();
</script>

<?php if (!$esNueva): ?>
<?php
/** Modal para agregar o editar una actividad, reutilizado con datos vacíos o los de la actividad. */
$dibujarModalActividad = static function (string $idModal, ?array $actividad, int $pastoralId, string $csrf) {
    $vacia = $actividad === null;
    ?>
    <div class="modal fade" id="<?= e($idModal) ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" accept-charset="UTF-8"
                  action="<?= e(url_post('admin', 'pastorales', 'actividadGuardar')) ?>" class="modal-content">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="pastoral_id" value="<?= $pastoralId ?>">
                <input type="hidden" name="id" value="<?= $vacia ? 0 : (int) $actividad['id'] ?>">

                <div class="modal-header border-0 pb-0">
                    <h2 class="h6 modal-title fw-bold"><?= $vacia ? 'Nueva actividad' : 'Editar actividad' ?></h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Título</label>
                        <input type="text" name="titulo" class="form-control form-control-sm"
                               value="<?= e($vacia ? '' : $actividad['titulo']) ?>" maxlength="160" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Descripción</label>
                        <textarea name="descripcion" class="form-control form-control-sm" rows="2"><?= e($vacia ? '' : (string) $actividad['descripcion']) ?></textarea>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Tipo</label>
                        <select name="tipo" class="form-select form-select-sm">
                            <?php foreach (PastoralModel::TIPOS_ACTIVIDAD as $valor => $etiqueta): ?>
                            <option value="<?= e($valor) ?>" <?= (!$vacia && $actividad['tipo'] === $valor) ? 'selected' : '' ?>>
                                <?= e($etiqueta) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Orden</label>
                        <input type="number" name="orden" class="form-control form-control-sm"
                               value="<?= $vacia ? 0 : (int) $actividad['orden'] ?>" min="0" max="999">
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" role="switch" name="activa" value="1"
                               id="act<?= e($idModal) ?>" <?= ($vacia || $actividad['activa']) ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="act<?= e($idModal) ?>">Visible</label>
                    </div>
                </div>
                <div class="modal-footer border-0 justify-content-between">
                    <?php if (!$vacia): ?>
                    <button type="submit" formaction="<?= e(url_post('admin', 'pastorales', 'actividadEliminar')) ?>"
                            class="btn btn-outline-danger btn-sm"
                            onclick="return confirm('¿Eliminar esta actividad?');">
                        <i class="bi bi-trash me-1"></i>Eliminar
                    </button>
                    <?php else: ?>
                    <span></span>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-check-lg me-1"></i>Guardar
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php
};

$dibujarModalActividad('actividadNueva', null, (int) $pastoral['id'], $csrf);
foreach ($actividades as $actividad) {
    $dibujarModalActividad('actividad' . (int) $actividad['id'], $actividad, (int) $pastoral['id'], $csrf);
}
?>

<div class="modal fade" id="documentoNuevo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" accept-charset="UTF-8" enctype="multipart/form-data"
              action="<?= e(url_post('admin', 'pastorales', 'documentoGuardar')) ?>" class="modal-content">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="pastoral_id" value="<?= (int) $pastoral['id'] ?>">

            <div class="modal-header border-0 pb-0">
                <h2 class="h6 modal-title fw-bold">Nuevo documento</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Título</label>
                    <input type="text" name="titulo" class="form-control form-control-sm" maxlength="160" required>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Archivo</label>
                    <input type="file" name="archivo" class="form-control form-control-sm" accept="application/pdf" required>
                    <div class="form-text">Solo PDF, hasta 8 MB.</div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Orden</label>
                    <input type="number" name="orden" class="form-control form-control-sm" value="0" min="0" max="999">
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-check-lg me-1"></i>Subir
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
