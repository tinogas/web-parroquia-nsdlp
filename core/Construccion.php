<?php
/**
 * Construccion — Página en construcción que cubre el sitio público.
 *
 * Se enciende en Configuración → Página en construcción. No toca el panel, ni
 * a quien ya inició sesión, ni los enlaces personales (/mi/<token>), que los
 * integrantes usan para ver sus turnos.
 */
class Construccion
{
    /** Inauguración, en la hora de la parroquia (config/app.php). */
    public const INICIO = '2027-01-01 00:00:00';

    public static function atender(): void
    {
        if (Router::area() === 'admin' || ($_GET['modulo'] ?? '') === 'mi') {
            return;
        }

        // La vista previa solo la puede pedir quien ya entró: para los demás
        // manda el interruptor.
        $conSesion = Auth::estaAutenticado();
        $previa    = $conSesion && isset($_GET['ver_construccion']);
        if (!$previa && ($conSesion || Config::get('construccion_activa') !== '1')) {
            return;
        }

        // 503 con Retry-After: los buscadores entienden que es pasajero y no
        // registran este aviso como si fuera el contenido del sitio. Sin caché,
        // para que al apagarlo el sitio aparezca de inmediato.
        if (!$previa) {
            http_response_code(503);
            header('Retry-After: 86400');
        }
        header('Cache-Control: no-store');

        // Los segundos que faltan los calcula el servidor, así el contador no
        // depende de que el reloj del celular esté bien puesto.
        $faltan = max(0, strtotime(self::INICIO) - time());

        require BASE_PATH . '/shared/views/en_construccion.php';
        exit;
    }
}
