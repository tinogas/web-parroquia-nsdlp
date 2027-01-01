<?php
/**
 * Panel — accesos rápidos según permiso, no una lista de etapas fija: así
 * nunca vuelve a quedar desactualizado según avance el proyecto (a
 * diferencia de la versión anterior, un texto "sitio en construcción" con
 * una lista de etapas hardcodeada desde la etapa 1, que nunca se actualizó).
 * Mismo cruce de permiso + pastoral que ya usa shared/views/parciales/admin_sidebar.php:
 * mesc.ver/catequesis.ver/proclamadores.ver los llevan todos los coordinadores a
 * propósito (para que cada controlador decida el alcance real), así que la
 * tarjeta solo se ofrece si además se administra la pastoral de ese módulo.
 */
$secciones = [
    ['bloques',       'Textos del sitio',   'bi-file-richtext',       'bloques.ver'],
    ['paginas',       'Páginas',            'bi-file-earmark-text',  'paginas.ver'],
    ['menu',          'Menú del sitio',     'bi-list-ul',            'menu.ver'],
    ['portada',       'Portada',            'bi-layout-text-window',  'menu.ver'],
    ['evangelio',     'Evangelio del día',  'bi-book-half',          'evangelio.ver'],
    ['horarios',      'Horarios',           'bi-clock',              'horarios.ver'],
    ['centros',       'Sede y centros',     'bi-buildings',          'centros.ver'],
    ['personas',      'Equipo pastoral',    'bi-person-badge',       'personas.ver'],
    ['organigrama',   'Organigrama',        'bi-diagram-3',          'organigrama.ver'],
    ['pastorales',    'Pastorales',         'bi-people',             'pastorales.ver'],
    ['mesc',          'MESC',               'bi-heart-pulse',        'mesc.ver'],
    ['catequesis',    'Catequesis',         'bi-book',               'catequesis.ver'],
    ['proclamadores',  'Proclamadores',      'bi-mic',                'proclamadores.ver'],
    ['coros',         'Coros',              'bi-music-note-list',    'coros.ver'],
    ['cefycap',       'CEFyCAP',            'bi-mortarboard',        'cefycap.ver'],
    ['desayunador',   'Cáritas Desayunador', 'bi-cup-hot',           'desayunador.ver'],
    ['sacramentos',   'Sacramentos',        null,                    'sacramentos.ver'],
    ['cursos',        'Cursos',             'bi-mortarboard',        'cursos.ver'],
    ['inscripciones', 'Inscripciones',      'bi-pencil-square',      'inscripciones.ver'],
    ['avisos',        'Avisos',             'bi-megaphone',          'avisos.ver'],
    ['eventos',       'Eventos',            'bi-calendar-event',     'eventos.ver'],
    ['galeria',       'Galería',            'bi-images',             'galeria.ver'],
    ['carrusel',      'Carrusel',           'bi-collection-play',    'carrusel.ver'],
    ['mensajes',      'Mensajes',           'bi-envelope',           'mensajes.ver'],
    ['visitas',       'Visitas',            'bi-graph-up',           'visitas.ver'],
    ['configuracion', 'Configuración',      'bi-gear',               'configuracion.ver'],
    ['usuarios',      'Usuarios',           'bi-person-gear',        'usuarios.ver'],
    ['auditoria',     'Auditoría',          'bi-journal-text',       'auditoria.ver'],
    ['respaldos',     'Respaldos',          'bi-database-fill-gear', 'respaldos.ver'],
    ['capacitacion',  'Capacitación',       'bi-play-btn',           'panel.ver'],
];
// Los cuatro módulos dedicados también exigen administrar la pastoral que les
// corresponde, no solo llevar el permiso — ver el comentario de arriba.
$pastoralPorModulo = [
    'mesc'          => PASTORAL_MESC,
    'catequesis'    => PASTORAL_CATEQUESIS,
    'proclamadores' => PASTORAL_PROCLAMADORES,
    'coros'         => PASTORAL_COROS,
    'cefycap'       => PASTORAL_CEFYCAP,
    'desayunador'   => PASTORAL_DESAYUNADOR,
];
$disponibles = array_values(array_filter(
    $secciones,
    static function (array $s) use ($pastoralPorModulo): bool {
        if (!Auth::tienePermiso($s[3])) {
            return false;
        }
        $slug = $pastoralPorModulo[$s[0]] ?? null;
        return $slug === null || Auth::administraPastoral($slug);
    }
));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1">Hola, <?= e($usuario['nombre']) ?></h1>
        <p class="text-muted mb-0 small"><?= e(Auth::nombreRol()) ?></p>
    </div>
    <a href="<?= e(url_publica('inicio')) ?>" class="btn btn-outline-secondary btn-sm" target="_blank">
        <i class="bi bi-box-arrow-up-right me-1"></i>Ver el sitio
    </a>
</div>

<?php
// Lo usan la tarjeta de cumpleaños y el tablón de novedades, las dos «del mes».
$meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
          'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
$mesActual = $meses[(int) date('n') - 1];
?>

<?php if ($cumpleanerosMes): ?>
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-3">
        <h2 class="h6 fw-bold mb-3">
            <i class="bi bi-balloon-heart-fill text-dorado me-1"></i>Cumpleaños de <?= e($mesActual) ?>
        </h2>
        <div class="d-flex flex-wrap gap-3">
            <?php foreach ($cumpleanerosMes as $persona): ?>
            <?php
            /* La pastoral debajo del nombre: media parroquia no se conoce entre
               sí, y "Ana Laura" a secas no dice de dónde es.

               Se recortan a dos porque hay quien está marcada en cinco
               —Comisiones incluidas— y una de las pastorales se llama "Ministro
               Extraordinario de la Sagrada Comunión": puestas todas en línea,
               una sola persona desborda la tarjeta y empuja a las demás. Las que
               no caben se cuentan en el "+N", y el título del elemento lleva la
               lista completa para quien pase el ratón. */
            $pastorales = array_filter(array_map('trim', explode(',', (string) ($persona['pastorales_nombres'] ?? ''))));
            $visibles   = array_slice($pastorales, 0, 2);
            $ocultas    = count($pastorales) - count($visibles);
            ?>
            <div class="d-flex align-items-center gap-2">
                <?php /* El día en una hoja de calendario en vez de "· día 18" al
                         final del nombre: puesto delante, la columna de fechas se
                         lee de un vistazo sin tener que rastrear cada línea hasta
                         el final. La clase la dibuja assets/css/app.css. */ ?>
                <span class="hoja-calendario"><span class="visually-hidden">día </span><?= (int) $persona['dia'] ?></span>
                <img src="<?= e(foto_o_avatar($persona['foto'], $persona['nombre'], 32)) ?>"
                     class="rounded-circle" style="width:28px;height:28px;object-fit:cover" alt="">
                <div class="small">
                    <div><?= e($persona['nombre']) ?></div>
                    <?php if ($visibles): ?>
                    <div class="small text-muted" title="<?= e(implode(', ', $pastorales)) ?>">
                        <i class="bi bi-people me-1"></i><?= e(implode(', ', $visibles)) ?><?php
                            echo $ocultas > 0 ? ' +' . $ocultas : ''; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php
/**
 * Todo lo publicado a sus pastorales este mes, avisos y cursos mezclados y
 * ordenados juntos por el momento real de publicación: a quien entra le
 * importa qué se ha anunciado, no de qué sección viene. Sin recorte — el mes
 * ya acota cuánto es, y esconder parte de lo que la pastoral anunció sería
 * justo lo contrario de para lo que está este tablón.
 *
 * «Nuevo» se decide contra el ingreso anterior de esta persona
 * (usuario_acceso_anterior, sellado al iniciar sesión), no contra una tabla de
 * lecturas: no hace falta saber si abrió cada cosa, basta con no volver a
 * señalarle lo que ya estaba ahí la última vez que entró.
 */
$novedades = [];
foreach ($avisosInternos as $fila) {
    // Icono por tipo, no el megáfono para los tres: un comunicado es lo que
    // hay que leer hoy y una noticia puede esperar, y el icono lo dice antes
    // que el texto. Ver AvisoModel::ICONOS.
    $novedades[] = $fila + [
        '_modulo' => 'avisos',
        '_icono'  => AvisoModel::icono($fila['tipo'] ?? null),
        '_texto'  => $fila['resumen'],
    ];
}
foreach ($cursosInternos as $fila) {
    $novedades[] = $fila + ['_modulo' => 'cursos', '_icono' => 'bi-mortarboard', '_texto' => $fila['dirigido_a']];
}
usort($novedades, static fn (array $a, array $b): int => strcmp(
    (string) $b['publicado_interno_at'],
    (string) $a['publicado_interno_at']
));
?>

<?php if ($novedades): ?>
<h2 class="h6 fw-bold text-uppercase text-muted mb-3">
    De tus pastorales en <?= e($mesActual) ?>
    <span class="badge bg-secondary-subtle text-secondary-emphasis ms-1"><?= count($novedades) ?></span>
</h2>
<div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3 mb-4">
    <?php foreach ($novedades as $item): ?>
    <?php $esNuevo = $accesoAnterior !== null && $item['publicado_interno_at'] > $accesoAnterior; ?>
    <div class="col">
        <a href="<?= e(url_admin($item['_modulo'], 'ver', ['id' => $item['id']])) ?>"
           class="card border-0 shadow-sm h-100 text-decoration-none text-body">
            <?php if ($item['imagen']): ?>
            <img src="<?= e(url_activo($item['imagen'])) ?>" class="card-img-top" alt=""
                 style="height:120px;object-fit:cover">
            <?php endif; ?>
            <div class="card-body p-3">
                <div class="d-flex align-items-center gap-2 mb-1">
                    <i class="bi <?= e($item['_icono']) ?> text-dorado"></i>
                    <span class="small text-muted"><?= e($item['pastoral_nombre'] ?? 'Toda la parroquia') ?></span>
                    <?php if ($esNuevo): ?>
                    <span class="badge bg-danger-subtle text-danger-emphasis ms-auto">Nuevo</span>
                    <?php endif; ?>
                </div>
                <div class="fw-semibold small"><?= e($item['titulo']) ?></div>
                <?php if (!empty($item['_texto'])): ?>
                <p class="small text-muted mb-0 mt-1"><?= e($item['_texto']) ?></p>
                <?php endif; ?>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (!$disponibles): ?>
<div class="card border-0 shadow-sm">
    <div class="card-body text-center py-5">
        <p class="text-muted mb-0">
            Tu cuenta todavía no tiene ninguna sección asignada. Pide a un administrador
            que te asigne una pastoral o revise tus permisos.
        </p>
    </div>
</div>
<?php else: ?>
<div class="row row-cols-2 row-cols-sm-3 row-cols-lg-4 g-3">
    <?php foreach ($disponibles as [$modulo, $etiqueta, $icono, ]): ?>
    <div class="col">
        <a href="<?= e(url_admin($modulo)) ?>" class="card border-0 shadow-sm h-100 text-decoration-none text-body">
            <div class="card-body p-3 text-center">
                <div class="fs-3 text-dorado mb-2">
                    <?= $icono !== null ? '<i class="bi ' . e($icono) . '"></i>' : icono_cruz() ?>
                </div>
                <div class="small fw-semibold"><?= e($etiqueta) ?></div>
            </div>
        </a>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($comisionesMenu || $sueltasMenu): ?>
<?php
/** Misma tarjeta que el grid de arriba, apuntando al panel básico de la pastoral. */
$dibujarTarjetaMenu = static function (array $pastoral): void {
    ?>
    <div class="col">
        <a href="<?= e(url_admin('pastorales', 'panel', ['id' => $pastoral['id']])) ?>"
           class="card border-0 shadow-sm h-100 text-decoration-none text-body">
            <div class="card-body p-3 text-center">
                <div class="fs-3 text-dorado mb-2"><i class="bi <?= e($pastoral['icono'] ?: 'bi-people') ?>"></i></div>
                <div class="small fw-semibold"><?= e($pastoral['nombre']) ?></div>
                <?php /* Un grupo (tercer nivel) va entre las dimensiones de su Comisión; esto dice de cuál es. */ ?>
                <?php if (($pastoral['profundidad'] ?? 2) > 2): ?>
                <div class="small text-muted">en <?= e($pastoral['padre_nombre']) ?></div>
                <?php endif; ?>
            </div>
        </a>
    </div>
    <?php
};
?>
<h2 class="h6 fw-bold text-uppercase text-muted mb-3 mt-4">Pastorales y comisiones</h2>

<?php foreach ($comisionesMenu as $grupo): ?>
<div class="mb-3">
    <div class="small fw-semibold text-muted mb-2">
        <i class="bi <?= e($grupo['padre']['icono'] ?: 'bi-people') ?> me-1"></i>
        <?php if ($grupo['padre']['visible_en_menu']): ?>
        <a href="<?= e(url_admin('pastorales', 'panel', ['id' => $grupo['padre']['id']])) ?>" class="text-decoration-none text-muted">
            <?= e($grupo['padre']['nombre']) ?>
        </a>
        <?php else: ?>
        <?= e($grupo['padre']['nombre']) ?>
        <?php endif; ?>
    </div>
    <div class="row row-cols-2 row-cols-sm-3 row-cols-lg-4 g-3">
        <?php foreach ($grupo['hijas'] as $pastoral): ?>
        <?php $dibujarTarjetaMenu($pastoral); ?>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>

<?php if ($sueltasMenu): ?>
<div class="row row-cols-2 row-cols-sm-3 row-cols-lg-4 g-3 mb-3">
    <?php foreach ($sueltasMenu as $pastoral): ?>
    <?php $dibujarTarjetaMenu($pastoral); ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<?php endif; ?>
