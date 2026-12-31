<?php
/**
 * Página en construcción. Va suelta, sin el layout público: no debe mostrar
 * menú ni enlaces a un sitio que todavía no se abre. Ver core/Construccion.php.
 *
 * Variables: $faltan (segundos para la inauguración).
 */
$nombreSitio = Config::get('parroquia_nombre', APP_NAME);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#002A80">
    <title>Página en Creación — <?= e($nombreSitio) ?></title>
    <?php if (Config::tiene('favicon')): ?>
    <link rel="icon" href="<?= e(url_activo(Config::get('favicon'))) ?>">
    <?php endif; ?>
    <style>
        @font-face { font-family: 'Fraunces'; font-weight: 100 900; font-display: swap;
            src: url('<?= e(url_activo('assets/fonts/fraunces-latin-wght-normal.woff2')) ?>') format('woff2-variations'); }
        @font-face { font-family: 'Inter'; font-weight: 100 900; font-display: swap;
            src: url('<?= e(url_activo('assets/fonts/inter-latin-wght-normal.woff2')) ?>') format('woff2-variations'); }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { min-height: 100%; }
        body {
            min-height: 100vh; min-height: 100dvh;
            display: flex; flex-direction: column; align-items: center;
            padding: clamp(2rem, 7vh, 5rem) 1.25rem 2rem;
            background: #002A80; color: #fff; text-align: center;
            font-family: 'Inter', system-ui, -apple-system, 'Segoe UI', sans-serif;
        }
        .logo { width: min(72vw, 340px); max-height: 30vh; object-fit: contain; }
        .nombre { font-family: 'Fraunces', Georgia, serif; font-size: 1.5rem; }
        main { flex: 1; width: 100%; display: flex; flex-direction: column;
               align-items: center; justify-content: center; gap: 2.5rem; padding: 2rem 0; }
        h1 { font-family: 'Fraunces', Georgia, serif; font-weight: 600; line-height: 1.25;
             font-size: clamp(1.8rem, 5.5vw, 3.2rem); }
        h1 span { display: block; text-wrap: balance; }
        h1 .fecha { margin-top: .5rem; font-size: .7em; font-weight: 400; color: #e8cf7a; }
        .contador { display: grid; grid-template-columns: repeat(4, 1fr); gap: clamp(.4rem, 2vw, 1rem);
                    width: 100%; max-width: 560px; }
        .contador div { background: rgba(255, 255, 255, .12); border-radius: .75rem; padding: 1rem .25rem; }
        .contador b { display: block; font-size: clamp(1.8rem, 8vw, 3.2rem); font-variant-numeric: tabular-nums; }
        .contador small { font-size: clamp(.65rem, 2.6vw, .85rem); text-transform: uppercase;
                          letter-spacing: .06em; opacity: .85; }
    </style>
</head>
<body>
    <header>
        <?php if (Config::tiene('logo')): ?>
        <img class="logo" src="<?= e(url_activo(Config::get('logo'))) ?>" alt="<?= e($nombreSitio) ?>">
        <?php else: ?>
        <p class="nombre"><?= e($nombreSitio) ?></p>
        <?php endif; ?>
    </header>

    <main>
        <h1>
            <span>Página en Creación.</span>
            <span class="fecha">Iniciamos el 1ro. de Enero del 2027.</span>
        </h1>

        <div class="contador" role="timer" aria-label="Tiempo que falta para el inicio">
            <div><b id="dias">00</b><small>Días</small></div>
            <div><b id="horas">00</b><small>Horas</small></div>
            <div><b id="minutos">00</b><small>Minutos</small></div>
            <div><b id="segundos">00</b><small>Segundos</small></div>
        </div>
    </main>

    <script>
    (function () {
        var fin = Date.now() + <?= (int) $faltan ?> * 1000;
        function pon(id, n) {
            document.getElementById(id).textContent = (n < 10 ? '0' : '') + n;
        }
        function pinta() {
            var s = Math.max(0, Math.round((fin - Date.now()) / 1000));
            pon('dias', Math.floor(s / 86400));
            pon('horas', Math.floor(s / 3600) % 24);
            pon('minutos', Math.floor(s / 60) % 60);
            pon('segundos', s % 60);
        }
        pinta();
        setInterval(pinta, 1000);
    })();
    </script>
</body>
</html>
