<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title><?= isset($titulo) ? e($titulo) . ' — ' : '' ?>Panel · <?= e($appName) ?></title>
    <link rel="preload" href="<?= e(url_activo('assets/fonts/inter-latin-wght-normal.woff2')) ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(url_activo_versionado('assets/css/app.css')) ?>">
</head>
<body<?= Auth::estaImpersonando() ? ' class="impersonando"' : '' ?>>

<nav class="navbar navbar-dark barra-panel px-3 fixed-top" style="z-index:1040">
    <div class="d-flex align-items-center gap-2">
        <button class="boton-menu" id="sidebarToggle" aria-label="Mostrar u ocultar el menú">
            <i class="bi bi-list fs-4"></i>
        </button>
        <?php /* El logo y el nombre de la parroquia, como en el sitio; "Panel"
                 encima, en dorado, para que nunca se confunda con él. */ ?>
        <a class="marca-panel" href="<?= e(url_admin('panel')) ?>">
            <?php if (Config::tiene('logo')): ?>
            <img src="<?= e(url_activo(Config::get('logo'))) ?>" alt="">
            <?php else: ?>
            <i class="bi bi-house-heart text-dorado fs-4"></i>
            <?php endif; ?>
            <span class="lineas">
                <span class="linea1">Panel</span>
                <span class="linea2 d-none d-sm-inline"><?= e(preg_replace('/^Parroquia\s+/iu', '', Config::get('parroquia_nombre', APP_NAME))) ?></span>
            </span>
        </a>
    </div>

    <div class="d-flex align-items-center gap-3">
        <a href="<?= e(url_publica('inicio')) ?>" class="enlace-barra" target="_blank"
           title="Abrir el sitio en una pestaña nueva">
            <i class="bi bi-box-arrow-up-right me-1"></i><span class="d-none d-md-inline">Ver el sitio</span>
        </a>

        <?php
        /* La campana: lo que esta persona tiene sin abrir, de las dos cosas que
           llegan solas al panel —los mensajes del formulario del sitio y los
           avisos publicados hacia dentro—.

           Una sola campana y no un icono por cosa: lo que se quiere saber al
           entrar es «¿hay algo?», y son dos números pequeños. La lista que
           despliega es la que resuelve el problema de una campana que suma dos
           orígenes: cada línea lleva a lo suyo, así que no hay que elegir un
           único destino para el clic.

           Se cuenta aquí, una vez por página, y admin_sidebar.php —que se
           incluye más abajo, en este mismo archivo— reusa las variables para
           sus insignias en vez de repetir las consultas.

           Cada mitad se cuenta solo si la cuenta puede abrirla: anunciarle a un
           coordinador que hay tres mensajes de contacto esperando sería
           enseñarle un dato personal a medias y darle una campana que no lleva
           a ninguna parte. */
        $mensajesSinLeer = 0;
        $mensajesUltimos = [];
        if (Auth::tienePermiso('mensajes.ver')) {
            require_once BASE_PATH . '/modules/contacto/ContactoModel.php';
            $contactoModel   = new ContactoModel();
            $mensajesSinLeer = $contactoModel->noLeidos();
            $mensajesUltimos = $mensajesSinLeer ? $contactoModel->ultimosNoLeidos(5) : [];
        }

        $avisosSinLeer = 0;
        $avisosUltimos = [];
        if (Auth::tienePermiso('avisos.ver') && Auth::estaAutenticado()) {
            require_once BASE_PATH . '/modules/avisos/AvisoModel.php';
            $avisoModel      = new AvisoModel();
            $audienciaAvisos = Auth::tieneAlcanceGlobal()
                ? null
                : array_merge([null], Auth::pastoralesAudiencia());
            $avisosSinLeer = $avisoModel->contarSinLeer($audienciaAvisos, (int) $usuario['id']);
            $avisosUltimos = $avisosSinLeer
                ? $avisoModel->sinLeer($audienciaAvisos, (int) $usuario['id'], 5)
                : [];
        }

        // Cambios de turno de MESC y Proclamadores: a quien coordina, las
        // solicitudes por aprobar de su pastoral; al laico que pidió, las
        // respuestas que no ha visto. Ver CambiosTurno::paraCampana(). Si la
        // migración de esas tablas todavía no se aplica, la campanita sigue
        // como antes en vez de tumbar el panel entero.
        $campanaCambios = ['total' => 0, 'grupos' => []];
        if (Auth::estaAutenticado()) {
            try {
                require_once BASE_PATH . '/core/CambiosTurno.php';
                $campanaCambios = CambiosTurno::paraCampana((int) $usuario['id']);
            } catch (PDOException $e) {
                $campanaCambios = ['total' => 0, 'grupos' => []];
            }
        }

        // Eventos subidos (al administrador), autorizados y publicados (a su
        // pastoral). Ver NotificacionModel. Sin la migración, la campana sigue.
        $eventosSinLeer = 0;
        $eventosUltimos = [];
        if (Auth::estaAutenticado() && Auth::tienePermiso('eventos.ver')) {
            try {
                require_once BASE_PATH . '/modules/eventos/NotificacionModel.php';
                $notificacionModel = new NotificacionModel();
                $eventosSinLeer = $notificacionModel->contarSinLeer((int) $usuario['id']);
                $eventosUltimos = $eventosSinLeer ? $notificacionModel->sinLeer((int) $usuario['id'], 5) : [];
            } catch (PDOException $e) {
                $eventosSinLeer = 0;
            }
        }

        // Fotos de la galería que esperan autorización, solo al administrador,
        // que es el único que puede darla. No se marcan como leídas: siguen
        // contando hasta que se autorizan o rechazan. Sin la migración de
        // álbumes, la campana sigue como antes.
        // De paso, las fotos rechazadas que ya cumplieron su plazo se borran.
        if (Auth::estaAutenticado()) {
            try {
                require_once BASE_PATH . '/modules/galeria/GaleriaLimpieza.php';
                (new GaleriaLimpieza())->purgarVencidas();
            } catch (PDOException $e) {
                // Sin su migración no se borra nada.
            }
        }

        $fotosPendientes = 0;
        $fotosAlbumes = [];
        if (Auth::estaAutenticado() && Auth::esAdmin()) {
            try {
                require_once BASE_PATH . '/modules/galeria/GaleriaModel.php';
                $galeriaModel = new GaleriaModel();
                $fotosPendientes = $galeriaModel->pendientesTotal();
                $fotosAlbumes = $fotosPendientes ? $galeriaModel->albumesConPendientes(5) : [];
            } catch (PDOException $e) {
                $fotosPendientes = 0;
            }
        }

        $sinLeerTotal = $mensajesSinLeer + $avisosSinLeer + $campanaCambios['total'] + $eventosSinLeer
                      + $fotosPendientes;
        $puedeVerCampana = Auth::tienePermiso('mensajes.ver') || Auth::tienePermiso('avisos.ver')
                        || Auth::tienePermiso('eventos.ver') || $campanaCambios['total'] > 0;
        ?>
        <?php if ($puedeVerCampana): ?>
        <div class="dropdown">
            <button type="button"
                    class="btn btn-sm border-0 position-relative p-1 <?= $sinLeerTotal ? 'text-warning' : 'text-white-50' ?>"
                    data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                    title="<?= $sinLeerTotal
                        ? e($sinLeerTotal === 1 ? '1 cosa sin leer' : $sinLeerTotal . ' cosas sin leer')
                        : 'No hay nada sin leer' ?>">
                <i class="bi bi-bell<?= $sinLeerTotal ? '-fill' : '' ?> fs-5"></i>
                <?php if ($sinLeerTotal): ?>
                <?php /* El globo cuenta hasta 99: con más, el número no cabe en
                         la campana y el dato exacto tampoco aporta nada. */ ?>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger">
                    <?= $sinLeerTotal > 99 ? '99+' : (int) $sinLeerTotal ?>
                </span>
                <?php endif; ?>
                <span class="visually-hidden">
                    <?= $sinLeerTotal
                        ? e($sinLeerTotal . ' sin leer')
                        : 'Avisos y mensajes, nada sin leer' ?>
                </span>
            </button>

            <div class="dropdown-menu dropdown-menu-end shadow t-dropdown" data-origin="top-right"
                 style="min-width:20rem;max-width:24rem">
                <?php if (!$sinLeerTotal): ?>
                <span class="dropdown-item-text text-muted small mb-0">
                    <i class="bi bi-check2-circle me-1"></i>Nada sin leer.
                </span>
                <?php endif; ?>

                <?php if ($fotosAlbumes): ?>
                <h6 class="dropdown-header">
                    Fotos por autorizar
                    <span class="badge rounded-pill bg-danger"><?= (int) $fotosPendientes ?></span>
                </h6>
                <?php foreach ($fotosAlbumes as $fa): ?>
                <a class="dropdown-item d-flex gap-2 align-items-start py-2"
                   href="<?= e(url_admin('galeria', 'album', ['id' => $fa['id']])) ?>">
                    <i class="bi bi-images text-dorado mt-1"></i>
                    <span class="flex-grow-1" style="white-space:normal">
                        <span class="d-block small fw-semibold"><?= e($fa['titulo']) ?></span>
                        <span class="d-block small text-muted">
                            <?= (int) $fa['pendientes'] ?> por autorizar · <?= e($fa['pastoral_nombre'] ?? 'General') ?>
                        </span>
                    </span>
                </a>
                <?php endforeach; ?>
                <a class="dropdown-item small text-muted"
                   href="<?= e(url_admin('galeria', '', ['filtro' => 'pendientes'])) ?>">Ver todos</a>
                <?php if ($eventosUltimos || $campanaCambios['grupos'] || $avisosUltimos || $mensajesUltimos): ?>
                <hr class="dropdown-divider">
                <?php endif; ?>
                <?php endif; ?>

                <?php if ($eventosUltimos): ?>
                <h6 class="dropdown-header">
                    Eventos
                    <span class="badge rounded-pill bg-danger"><?= (int) $eventosSinLeer ?></span>
                </h6>
                <?php foreach ($eventosUltimos as $nt): ?>
                <a class="dropdown-item d-flex gap-2 align-items-start py-2"
                   href="<?= e(url_admin('eventos', 'notificacion', ['id' => $nt['id']])) ?>">
                    <i class="bi <?= e(NotificacionModel::icono($nt['tipo'])) ?> text-dorado mt-1"></i>
                    <span class="flex-grow-1" style="white-space:normal">
                        <span class="d-block small fw-semibold"><?= e($nt['titulo']) ?></span>
                        <span class="d-block small text-muted"><?= e(resumen($nt['detalle'], 110)) ?></span>
                    </span>
                </a>
                <?php endforeach; ?>
                <a class="dropdown-item small text-muted" href="<?= e(url_admin('eventos', 'notificaciones')) ?>">
                    <?= $eventosSinLeer > count($eventosUltimos)
                        ? 'y ' . (int) ($eventosSinLeer - count($eventosUltimos)) . ' más…' : 'Ver todos' ?>
                </a>
                <?php if ($campanaCambios['grupos'] || $avisosUltimos || $mensajesUltimos): ?>
                <hr class="dropdown-divider">
                <?php endif; ?>
                <?php endif; ?>

                <?php foreach ($campanaCambios['grupos'] as $grupoCambios): ?>
                <h6 class="dropdown-header">
                    <?= e($grupoCambios['titulo']) ?>
                    <span class="badge rounded-pill bg-danger"><?= (int) $grupoCambios['total'] ?></span>
                </h6>
                <?php foreach ($grupoCambios['items'] as $itemCambio): ?>
                <a class="dropdown-item d-flex gap-2 align-items-start py-2" href="<?= e($grupoCambios['url']) ?>">
                    <i class="bi <?= e($itemCambio['icono']) ?> text-dorado mt-1"></i>
                    <span class="flex-grow-1" style="white-space:normal">
                        <span class="d-block small fw-semibold"><?= e($itemCambio['texto']) ?></span>
                        <span class="d-block small text-muted"><?= e(resumen($itemCambio['detalle'], 110)) ?></span>
                    </span>
                </a>
                <?php endforeach; ?>
                <?php if ($grupoCambios['total'] > count($grupoCambios['items'])): ?>
                <a class="dropdown-item small text-muted" href="<?= e($grupoCambios['url']) ?>">
                    y <?= (int) ($grupoCambios['total'] - count($grupoCambios['items'])) ?> más…
                </a>
                <?php endif; ?>
                <?php endforeach; ?>

                <?php if ($campanaCambios['grupos'] && ($avisosUltimos || $mensajesUltimos)): ?>
                <hr class="dropdown-divider">
                <?php endif; ?>

                <?php if ($avisosUltimos): ?>
                <h6 class="dropdown-header">
                    Avisos sin leer
                    <span class="badge rounded-pill bg-danger"><?= (int) $avisosSinLeer ?></span>
                </h6>
                <?php foreach ($avisosUltimos as $av): ?>
                <a class="dropdown-item d-flex gap-2 align-items-start py-2"
                   href="<?= e(url_admin('avisos', 'ver', ['id' => $av['id']])) ?>">
                    <i class="bi <?= e(AvisoModel::icono($av['tipo'])) ?> text-dorado mt-1"></i>
                    <span class="flex-grow-1" style="white-space:normal">
                        <span class="d-block small fw-semibold"><?= e($av['titulo']) ?></span>
                        <?php if (!empty($av['resumen'])): ?>
                        <span class="d-block small text-muted"><?= e(resumen($av['resumen'], 90)) ?></span>
                        <?php endif; ?>
                        <span class="d-block text-muted" style="font-size:.75rem">
                            <?= e(AvisoModel::TIPOS[$av['tipo']] ?? $av['tipo']) ?>
                            · <?= e($av['pastoral_nombre'] ?? 'Toda la parroquia') ?>
                        </span>
                    </span>
                </a>
                <?php endforeach; ?>
                <?php if ($avisosSinLeer > count($avisosUltimos)): ?>
                <a class="dropdown-item small text-muted" href="<?= e(url_admin('avisos')) ?>">
                    y <?= (int) ($avisosSinLeer - count($avisosUltimos)) ?> más…
                </a>
                <?php endif; ?>
                <?php endif; ?>

                <?php if ($avisosUltimos && $mensajesUltimos): ?>
                <hr class="dropdown-divider">
                <?php endif; ?>

                <?php if ($mensajesUltimos): ?>
                <h6 class="dropdown-header">
                    Mensajes sin leer
                    <span class="badge rounded-pill bg-danger"><?= (int) $mensajesSinLeer ?></span>
                </h6>
                <?php foreach ($mensajesUltimos as $ms): ?>
                <a class="dropdown-item d-flex gap-2 align-items-start py-2"
                   href="<?= e(url_admin('mensajes', 'ver', ['id' => $ms['id']])) ?>">
                    <i class="bi bi-envelope text-dorado mt-1"></i>
                    <span class="flex-grow-1" style="white-space:normal">
                        <span class="d-block small fw-semibold"><?= e($ms['nombre']) ?></span>
                        <?php if (!empty($ms['asunto'])): ?>
                        <span class="d-block small text-muted"><?= e(resumen($ms['asunto'], 90)) ?></span>
                        <?php endif; ?>
                    </span>
                </a>
                <?php endforeach; ?>
                <?php if ($mensajesSinLeer > count($mensajesUltimos)): ?>
                <a class="dropdown-item small text-muted" href="<?= e(url_admin('mensajes')) ?>">
                    y <?= (int) ($mensajesSinLeer - count($mensajesUltimos)) ?> más…
                </a>
                <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <?php
        // Perfiles adicionales propios: no aplica mientras se impersona -eso
        // sigue entrando siempre con el principal, ver AuthController::
        // cambiarPerfil()-. cuentaBase trae el rol REAL de usuarios.rol, no
        // el del perfil activo en sesión, para poder ofrecerlo como opción
        // cuando no es el que ya está en uso.
        $perfilesPropios = [];
        $cuentaBase      = null;
        if (Auth::estaAutenticado() && !Auth::estaImpersonando()) {
            require_once BASE_PATH . '/modules/usuarios/UsuarioPerfilModel.php';
            $perfilesPropios = (new UsuarioPerfilModel())->activosDeUsuario((int) $usuario['id']);
            if ($perfilesPropios) {
                require_once BASE_PATH . '/modules/usuarios/UsuarioModel.php';
                $cuentaBase = (new UsuarioModel())->porId((int) $usuario['id']);
            }
        }
        ?>
        <div class="dropdown">
            <button class="btn btn-sm boton-usuario dropdown-toggle"
                    data-bs-toggle="dropdown" aria-expanded="false">
                <img src="<?= e(foto_o_avatar($usuario['foto'] ?? null, $usuario['nombre'] ?? '', 52)) ?>" alt=""
                     class="rounded-circle" style="width:26px;height:26px;object-fit:cover">
                <span class="d-none d-sm-inline"><?= e($usuario['nombre'] ?? '') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end t-dropdown" data-origin="top-right">
                <li><span class="dropdown-item-text text-muted small"><?= e($usuario['email'] ?? '') ?></span></li>
                <li><span class="dropdown-item-text text-muted small"><?= e(Auth::nombreRol()) ?></span></li>
                <?php if (!empty($usuario['perfil_nombre'])): ?>
                <?php /* Con cuál de sus perfiles adicionales entró hoy — ver
                         docs/ARQUITECTURA.md, "Perfiles adicionales". */ ?>
                <li>
                    <span class="dropdown-item-text small">
                        <span class="badge bg-info-subtle text-info-emphasis">
                            <i class="bi bi-person-badge me-1"></i><?= e($usuario['perfil_nombre']) ?>
                        </span>
                    </span>
                </li>
                <?php endif; ?>
                <?php if ($perfilesPropios): ?>
                <li>
                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalCambiarPerfil">
                        <i class="bi bi-arrow-left-right me-1"></i> Cambiar de perfil
                    </button>
                </li>
                <?php endif; ?>
                <li><hr class="dropdown-divider"></li>
                <?php if (Auth::estaImpersonando()): ?>
                <li>
                    <form method="POST" accept-charset="UTF-8"
                          action="<?= e(url_post('admin', 'auth', 'terminar_impersonacion')) ?>" class="m-0">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <button type="submit" class="dropdown-item">
                            <i class="bi bi-arrow-return-left me-1"></i> Volver a Admin
                        </button>
                    </form>
                </li>
                <?php elseif (Auth::tienePermiso('usuarios.impersonar')): ?>
                <li>
                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#modalUsarComo">
                        <i class="bi bi-people me-1"></i> Usar como…
                    </button>
                </li>
                <?php endif; ?>
                <li>
                    <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'auth', 'logout')) ?>" class="m-0">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <button type="submit" class="dropdown-item text-danger">
                            <i class="bi bi-box-arrow-right me-1"></i> Cerrar sesión
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</nav>

<?php if (Auth::estaImpersonando()): ?>
<div class="banner-impersonando">
    <i class="bi bi-person-badge me-1"></i>
    Actuando como <strong><?= e($usuario['nombre'] ?? '') ?></strong>
    <span class="badge bg-dark ms-1"><?= e(Auth::nombreRol()) ?></span>
    <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'auth', 'terminar_impersonacion')) ?>"
          class="d-inline m-0 ms-2">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <button type="submit" class="btn btn-sm btn-dark">Volver a Admin</button>
    </form>
</div>
<?php endif; ?>

<?php require BASE_PATH . '/shared/views/parciales/admin_sidebar.php'; ?>

<div id="main-content" class="main-content">
    <?php require BASE_PATH . '/shared/views/parciales/flash.php'; ?>
    <?php require $vistaPath; ?>
</div>

<?php if ($perfilesPropios): ?>
<div class="modal fade" id="modalCambiarPerfil" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h2 class="h6 modal-title fw-bold">Cambiar de perfil</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">Elige con cuál sigues, sin cerrar sesión.</p>
                <div class="list-group">
                    <?php if ($usuario['perfil_id'] !== null && Auth::rolPrincipalTieneAlcance($cuentaBase)): ?>
                    <?php /* El principal no está activo ahora mismo y sí tiene alguna
                             pastoral asignada: se ofrece de vuelta. Sin pastorales, no
                             lleva a nada -Auth::rolPrincipalTieneAlcance()-, así que no
                             se ofrece. */ ?>
                    <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'auth', 'cambiar_perfil')) ?>"
                          class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 py-2">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="perfil_id" value="">
                        <span class="fw-semibold"><?= e(ROLES_NOMBRES[$cuentaBase['rol']] ?? $cuentaBase['rol']) ?></span>
                        <button type="submit" class="btn btn-sm btn-outline-primary flex-shrink-0">Usar</button>
                    </form>
                    <?php endif; ?>
                    <?php foreach ($perfilesPropios as $perfil): ?>
                        <?php if ((int) $perfil['id'] === (int) ($usuario['perfil_id'] ?? 0)) continue; ?>
                        <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'auth', 'cambiar_perfil')) ?>"
                              class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2 py-2">
                            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                            <input type="hidden" name="perfil_id" value="<?= (int) $perfil['id'] ?>">
                            <span>
                                <span class="fw-semibold"><?= e($perfil['nombre']) ?></span>
                                <span class="text-muted small d-block">
                                    <?= e(ROLES_NOMBRES[$perfil['rol']] ?? $perfil['rol']) ?> de
                                    <?= e($perfil['pastoral_nombre']) ?>
                                </span>
                            </span>
                            <button type="submit" class="btn btn-sm btn-outline-primary flex-shrink-0">Usar</button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if (Auth::tienePermiso('usuarios.impersonar') && !Auth::estaImpersonando()): ?>
<?php
require_once BASE_PATH . '/modules/usuarios/UsuarioModel.php';
$candidatosImpersonar = (new UsuarioModel())->paraImpersonar();
?>
<div class="modal fade" id="modalUsarComo" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <h2 class="h6 modal-title fw-bold">Usar como…</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small">
                    Vas a operar el panel con la sesión de esa cuenta, sin conocer su contraseña. Queda
                    registrado en la auditoría quién eres tú en realidad.
                </p>
                <input type="text" class="form-control form-control-sm mb-3" id="buscarUsarComo"
                       placeholder="Buscar por nombre o correo…" autocomplete="off">
                <?php if (!$candidatosImpersonar): ?>
                <p class="text-muted small mb-0">No hay otras cuentas activas.</p>
                <?php else: ?>
                <div class="list-group">
                    <?php foreach ($candidatosImpersonar as $candidato): ?>
                    <form method="POST" accept-charset="UTF-8" action="<?= e(url_post('admin', 'auth', 'impersonar')) ?>"
                          class="list-group-item list-group-item-action d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 py-2 fila-usar-como"
                          data-texto="<?= e(mb_strtolower($candidato['nombre'] . ' ' . $candidato['email'])) ?>">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="usuario_id" value="<?= (int) $candidato['id'] ?>">
                        <span class="fila-usar-como-nombre">
                            <?= e($candidato['nombre']) ?>
                            <span class="text-muted small d-block"><?= e($candidato['email']) ?></span>
                        </span>
                        <span class="d-flex align-items-center gap-2 flex-shrink-0">
                            <span class="badge bg-secondary-subtle text-secondary-emphasis"><?= e(ROLES_NOMBRES[$candidato['rol']] ?? $candidato['rol']) ?></span>
                            <button type="submit" class="btn btn-sm btn-outline-primary">Usar</button>
                        </span>
                    </form>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var buscador = document.getElementById('buscarUsarComo');
    if (!buscador) { return; }
    buscador.addEventListener('input', function () {
        var texto = this.value.trim().toLowerCase();
        document.querySelectorAll('.fila-usar-como').forEach(function (fila) {
            fila.style.display = fila.dataset.texto.includes(texto) ? '' : 'none';
        });
    });
})();
</script>
<?php endif; ?>

<script>const APP_URL = <?= json_encode(url_base(), JSON_UNESCAPED_SLASHES) ?>;</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url_activo_versionado('assets/js/app.js')) ?>"></script>
<?php if (isset($scriptExtra)) { echo $scriptExtra; } ?>
</body>
</html>
