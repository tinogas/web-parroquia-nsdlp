<?php
require_once BASE_PATH . '/core/ControllerPublico.php';
require_once BASE_PATH . '/modules/visitas/VisitaModel.php';

/**
 * Recibe el aviso de «alguien abrió una página» que manda assets/js/publico.js.
 *
 * Es GET a propósito: un POST abriría sesión y le pondría cookie a cada
 * visitante (Session::iniciarSiNecesario).
 */
class VisitaPublicoController extends ControllerPublico
{
    public function registrar(): void
    {
        header('Cache-Control: no-store');
        $navegador = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');

        // La cabecera solo la pone nuestro script: quien pide la dirección a
        // secas no cuenta. Tampoco los robots que se anuncian como tales.
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch'
            || $navegador === ''
            || preg_match('/bot|crawl|spider|slurp|preview|lighthouse|headless/i', $navegador)) {
            http_response_code(204);
            exit;
        }

        try {
            $modelo = new VisitaModel();
            $modelo->registrar((string) ($_SERVER['REMOTE_ADDR'] ?? ''), $navegador);
            $this->json(['total' => $modelo->total()]);
        } catch (PDOException $e) {
            // Sin la migración no se cuenta, y el sitio sigue igual.
            http_response_code(204);
            exit;
        }
    }
}
