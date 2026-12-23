<?php
/**
 * Ajustes propios de esta máquina. OPCIONAL: sin config/entorno.php, el sitio
 * usa los valores de producción, que son los que tocan en cPanel.
 *
 * En XAMPP conviene copiarlo como entorno.php para ver los errores en pantalla.
 * NUNCA subas entorno.php al repositorio (está en .gitignore).
 */

// Mostrar los errores de PHP en la página. Solo en desarrollo: enseñan rutas del
// servidor y, alguna vez, datos de la consulta que falló.
define('APP_DEBUG', true);

// Solo si el hosting no tiene mod_rewrite:
// define('URLS_AMIGABLES', false);

// En el servidor, guardar los respaldos de la base FUERA de public_html para que
// el .sql no se pueda descargar desde internet. La carpeta debe existir o poder
// crearse, y no debe estar dentro de public_html:
// define('RESPALDOS_DIR', '/home/USUARIO/respaldos_parroquia');
