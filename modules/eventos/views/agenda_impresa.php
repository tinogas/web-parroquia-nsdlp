<?php
/**
 * El cuadernillo de la agenda, en hojas tabloide (17 × 11 in) de dos páginas
 * carta: la izquierda de un mes es domingo a miércoles y la derecha, jueves a
 * sábado. Con un mes elegido, la hoja lo muestra abierto, para revisarlo; con
 * el libro, las páginas van cruzadas como se doblan y engrapan. Sale como PDF
 * con «Guardar como PDF» del navegador.
 *
 * Variables: $meses (número => semanas de AgendaImpresa::mes()), $anio, $mes
 * (0 = libro), $papel ('tabloide' o 'carta', para la prueba), $conBorradores,
 * $semanal (AgendaTextos::tandas), $paginas (AgendaTextos::paginas) y
 * $puedeEditar (marcar negritas con un clic).
 */
$dias = ['DOMINGO', 'LUNES', 'MARTES', 'MIERCOLES', 'JUEVES', 'VIERNES', 'SABADO'];

$bloques = static function (array $lista): void {
    foreach ($lista as $b): ?>
        <p class="<?= $b['resaltar'] ? 'fuerte' : '' ?>" data-ids="<?= e(implode(',', $b['ids'])) ?>"><?= nl2br(e($b['titulo'])) ?><?php
            if ($b['detalle'] !== ''): ?><span><?= e($b['detalle']) ?></span><?php endif; ?></p>
    <?php endforeach;
};

// Cada hoja es [página izquierda, página derecha]: la mitad de un mes (número y
// lado) o una página fija. En el libro van de dos en dos, frente y vuelta del
// mismo papel, desde el centro (junio) hacia afuera hasta los forros.
$hojas = $mes ? [[[$mes, 'izquierda'], [$mes, 'derecha']]] : [
    [[6, 'izquierda'],  [6, 'derecha']],   [[7, 'izquierda'],  [5, 'derecha']],
    [[5, 'izquierda'],  [7, 'derecha']],   [[8, 'izquierda'],  [4, 'derecha']],
    [[4, 'izquierda'],  [8, 'derecha']],   [[9, 'izquierda'],  [3, 'derecha']],
    [[3, 'izquierda'],  [9, 'derecha']],   [[10, 'izquierda'], [2, 'derecha']],
    [[2, 'izquierda'],  [10, 'derecha']],  [[11, 'izquierda'], [1, 'derecha']],
    [[1, 'izquierda'],  [11, 'derecha']],  [[12, 'izquierda'], 'anunciar'],
    ['mision',          [12, 'derecha']],
    ['contraportada',   'portada'],
];
$enCarta   = $papel === 'carta';

// Un formulario GET pierde la consulta de su action: va como campos ocultos.
$destino = url_admin('eventos', 'agenda_impresa');
parse_str((string) parse_url($destino, PHP_URL_QUERY), $ocultos);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title>Agenda <?= (int) $anio ?><?= $mes ? ' — ' . e(mb_convert_case(Calendario::nombreMes($mes), MB_CASE_TITLE)) : '' ?></title>
<style>
  @page { size: <?= $enCarta ? '11in 8.5in' : '17in 11in' ?>; margin: 0; }
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { background: #777; color: #000; font-family: 'Arial Narrow', 'Roboto Condensed', Arial, sans-serif;
         -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .barra-herramientas { position: sticky; top: 0; z-index: 9; display: flex; flex-wrap: wrap; gap: 12px; align-items: center;
         background: #16233a; color: #fff; padding: 10px 16px; font: 14px system-ui, sans-serif; }
  .barra-herramientas select, .barra-herramientas button, .barra-herramientas a { font: inherit; padding: 4px 10px; }
  .barra-herramientas a { color: #fff; }
  #aviso-desborde { color: #ffd45c; }
  .hoja { width: 17in; height: 11in; display: flex; background: #fff; margin: 12px auto; overflow: hidden; }
  /* Prueba en carta: la misma hoja tabloide, reducida a 11/17 y centrada. */
  .papel { width: 11in; height: 8.5in; display: flex; flex-direction: column; justify-content: center; overflow: hidden; background: #fff; margin: 12px auto; }
  .papel .hoja { flex: none; margin: 0; zoom: .647059; }
  .lema { font: 34pt 'Great Vibes', 'Segoe Script', cursive; text-align: center; }
  .pagina { width: 8.5in; height: 11in; padding: .4in; display: flex; flex-direction: column; }
  .pagina.izquierda, .pagina.derecha { flex-direction: row; gap: .1in; }
  .principal { display: flex; flex-direction: column; flex: none; min-height: 0; }
  .izquierda .principal { width: 7.7in; }
  .derecha .principal { width: 5.775in; }
  h1, h2, .nombre-dia, .fuerte, .barra-evento, .semanal h3 {
      font-family: 'Berlin Sans FB Demi', 'Berlin Sans FB', 'Arial Black', Arial, sans-serif; font-weight: normal; }
  h1::first-letter { text-transform: uppercase; }
  h1 { font-size: 40pt; line-height: 1; border-bottom: 2px solid #000; }
  h2 { font-size: 19pt; font-family: 'Berlin Sans FB Demi', Georgia, serif; }
  .encabezado { height: .95in; flex: none; }
  /* La raya va a la altura de la del lado izquierdo (bajo su h1 de 40pt): el mes
     queda debajo, a la par del nombre de la parroquia. */
  .derecha h1 { font-size: 24pt; line-height: .9; padding-top: 0; margin-top: 40pt; border-bottom: 0; border-top: 2px solid #000; text-align: right; }
  .cuerpo { flex: 1; display: flex; min-height: 0; }
  .rejilla { flex: none; display: flex; flex-direction: column; }
  .izquierda .rejilla { width: 7.7in; }
  .derecha .rejilla { width: 5.775in; }
  .nombres { display: flex; height: .3in; border: 1px solid #000; }
  .nombre-dia { width: 1.925in; text-align: center; line-height: .28in; font-size: 11pt; border-right: 1px solid #000; }
  .nombre-dia:last-child { border-right: 0; }
  .semana { flex: 1; display: flex; position: relative; min-height: 0; border-left: 1px solid #000; }
  .celda { width: 1.925in; position: relative; border-right: 1px solid #000; border-bottom: 1px solid #000;
           padding-top: calc(var(--carriles) * .23in); display: flex; flex-direction: column; min-height: 0; }
  .celda > .texto { flex: 1; min-height: 0; overflow: hidden; display: flex; flex-direction: column;
           justify-content: center; text-align: center; padding: 2px 4px; font-size: 10pt; line-height: 1.08; }
  .texto p { margin: 0 0 .5em; }
  .texto p:last-child { margin-bottom: 0; }
  .texto p span { display: block; font-family: 'Arial Narrow', 'Roboto Condensed', Arial, sans-serif; }
  .numero { position: absolute; right: 4px; bottom: 1px; font: bold 14pt Arial, sans-serif; }
  .partida { background: linear-gradient(to bottom right, transparent calc(50% - .6px), #000 50%, transparent calc(50% + .6px)); }
  .partida > .texto { flex: none; height: 50%; width: 66%; font-size: 8pt; padding: 20px 2px 0 4px; justify-content: flex-start; text-align: left; }
  .partida > .texto.abajo { align-self: flex-end; justify-content: flex-end; padding: 0 4px 20px 2px; text-align: right; }
  .partida .texto p { margin-bottom: .25em; }
  .partida .numero.arriba { left: 4px; right: auto; top: 1px; bottom: auto; }
  .barra-evento { position: absolute; height: .22in; background: #000; color: #fff; font-size: 10pt; line-height: .22in;
           text-align: center; white-space: nowrap; overflow: hidden; z-index: 1; }
  .barra-evento.gris { background: #bbb; color: #000; }
  .semanal { flex: 1; min-width: 0; min-height: 0; text-align: center; display: flex; flex-direction: column; align-items: center; }
  .lista-semanal { flex: 1; min-height: 0; width: 100%; overflow: hidden; font-size: 12pt; line-height: 1.12;
           display: flex; flex-direction: column; justify-content: space-between; }
  .lista-semanal p { margin-top: .6em; }
  .lista-semanal span { display: block; }
  .lista-semanal .dia { font-family: 'Berlin Sans FB Demi', 'Berlin Sans FB', 'Arial Black', Arial, sans-serif; }
  .cuerpo-fijo { font-size: 16pt; line-height: 1.35; text-align: center; margin-top: .2in; }
  .semanal img { flex: none; width: 1.5in; height: 1.35in; object-fit: contain; filter: grayscale(1); }
  .texto-fijo { justify-content: center; }
  .texto-fijo img { width: 100%; }
  .semanal h3 { font-size: 12pt; margin-top: .08in; }
  /* En pantalla la hoja entera cabe a lo ancho de la ventana; al imprimir, tamaño real. */
  @media screen { .papel, body > .hoja { zoom: var(--ajuste, 1); } }
  @media screen { .desborde { outline: 2px solid #e00; outline-offset: -2px; }
  <?php if ($puedeEditar): ?>.texto p[data-ids] { cursor: pointer; } .texto p[data-ids]:hover { background: #ffe58a; }<?php endif; ?> }
  @media print {
      body { background: #fff; }
      .barra-herramientas { display: none; }
      .hoja { margin: 0; break-after: page; }
      .hoja:last-child { break-after: auto; }
      .papel { margin: 0; break-after: page; }
      .papel:last-child { break-after: auto; }
  }
</style>
</head>
<body>

<form class="barra-herramientas" method="get" action="<?= e(strtok($destino, '?')) ?>">
    <?php foreach ($ocultos as $k => $v): ?><input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>"><?php endforeach; ?>
    <label>Año
        <select name="anio">
            <?php for ($a = min($anio, (int) date('Y')); $a <= max($anio, (int) date('Y') + 2); $a++): ?>
            <option <?= $a === $anio ? 'selected' : '' ?>><?= $a ?></option>
            <?php endfor; ?>
        </select>
    </label>
    <label>Mostrar
        <select name="mes">
            <option value="0" <?= $mes === 0 ? 'selected' : '' ?>>Libro completo (para imprimir)</option>
            <?php for ($m = 1; $m <= 12; $m++): ?>
            <option value="<?= $m ?>" <?= $mes === $m ? 'selected' : '' ?>><?= e(mb_convert_case(Calendario::nombreMes($m), MB_CASE_TITLE)) ?></option>
            <?php endfor; ?>
        </select>
    </label>
    <?php if ($mes): ?><button type="submit" name="mes" value="0">Libro completo</button><?php endif; ?>
    <label>Papel
        <select name="papel" onchange="this.form.submit()">
            <option value="tabloide">Tabloide (imprenta)</option>
            <option value="carta" <?= $enCarta ? 'selected' : '' ?>>Carta (prueba)</option>
        </select>
    </label>
    <label><input type="checkbox" name="borradores" value="1" <?= $conBorradores ? 'checked' : '' ?>> Incluir borradores</label>
    <button type="submit">Ver</button>
    <button type="button" onclick="window.print()">Imprimir o guardar PDF</button>
    <span>En el diálogo: tamaño <?= $enCarta ? 'carta' : 'tabloide (11 × 17)' ?>, horizontal, márgenes «Ninguno»<?php
        if (!$mes): ?>; a doble cara, voltear por el lado corto<?php endif; ?>.</span>
    <?php if ($puedeEditar): ?>
    <a href="<?= e(url_admin('eventos', 'agenda_textos', ['anio' => $anio])) ?>">Actividades semanales y portada</a>
    <span>Clic en una actividad: pone o quita las negritas.</span>
    <?php endif; ?>
    <strong id="aviso-desborde" hidden></strong>
</form>

<?php foreach ($hojas as $hoja): ?>
<?php if ($enCarta): ?><div class="papel"><?php endif; ?>
<section class="hoja">
    <?php foreach ($hoja as $pagina): ?>
    <?php if (is_string($pagina)): ?>
    <?php $fija = $paginas[$pagina]; ?>
    <div class="pagina texto-fijo">
        <?php if ($fija['imagen'] !== ''): ?>
        <img src="<?= e(url_activo($fija['imagen'])) ?>" alt="">
        <?php elseif ($fija['texto'] !== ''): ?>
        <?php [$titulo, $resto] = explode("\n", $fija['texto'], 2) + [1 => '']; ?>
        <p class="lema"><?= e(trim($titulo)) ?></p>
        <?php if (trim($resto) !== ''): ?><p class="cuerpo-fijo"><?= nl2br(e(trim($resto))) ?></p><?php endif; ?>
        <?php endif; ?>
    </div>
    <?php continue; endif; ?>
    <?php
    [$numero, $lado]       = $pagina;
    [$primera, $columnas]  = $lado === 'izquierda' ? [0, 4] : [4, 3];
    $semanas               = $meses[$numero];
    ?>
    <div class="pagina <?= $lado ?>">
        <div class="principal">
        <div class="encabezado">
            <h1><?= e(Calendario::nombreMes($numero)) ?></h1>
            <?php if ($lado === 'izquierda'): ?><h2>Parroquia Nuestra Señora de la Paz</h2><?php endif; ?>
        </div>
        <div class="cuerpo">
            <div class="rejilla">
                <div class="nombres">
                    <?php foreach (array_slice($dias, $primera, $columnas) as $d): ?><div class="nombre-dia"><?= $d ?></div><?php endforeach; ?>
                </div>
                <?php foreach ($semanas as $semana): ?>
                <div class="semana">
                    <?php for ($c = $primera; $c < $primera + $columnas; $c++): ?>
                        <?php $celda = $semana['celdas'][$c]; $extra = $celda['extra'] ?? null; ?>
                        <div class="celda <?= $extra ? 'partida' : '' ?>" style="--carriles: <?= (int) $semana['carriles'][$c] ?>">
                            <?php if ($extra): ?>
                                <div class="texto"><?php $bloques($extra['bloques']); ?></div>
                                <div class="texto abajo"><?php $bloques($celda['bloques']); ?></div>
                                <span class="numero arriba"><?= (int) $extra['dia'] ?></span>
                                <span class="numero"><?= (int) $celda['dia'] ?></span>
                            <?php elseif ($celda): ?>
                                <div class="texto"><?php $bloques($celda['bloques']); ?></div>
                                <span class="numero"><?= (int) $celda['dia'] ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endfor; ?>
                    <?php foreach ($semana['barras'] as $b): ?>
                        <?php if ($b['desde'] >= $primera && $b['desde'] < $primera + $columnas): ?>
                        <div class="barra-evento <?= $b['gris'] ? 'gris' : '' ?>"
                             style="left: <?= ($b['desde'] - $primera) * 1.925 ?>in; width: <?= ($b['hasta'] - $b['desde'] + 1) * 1.925 ?>in; top: <?= $b['carril'] * .23 ?>in"><?= e($b['texto']) ?></div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        </div>
        <?php // La columna semanal va junto a todo: de la orilla de arriba a la de abajo. ?>
        <?php if ($lado === 'derecha'): ?>
        <aside class="semanal">
            <?php // Se alternan: la Virgen en los meses nones, el logo en los pares. ?>
            <img src="<?= e(url_activo($numero % 2 ? 'assets/img/agenda/virgen.png' : 'assets/img/logo-nsdlp-negro.png')) ?>" alt="">
            <h3>ACTIVIDADES<br>SEMANALES</h3>
            <div class="lista-semanal">
                <?php foreach ($semanal as $tanda): ?>
                <p><?php foreach ($tanda as [$linea, $encabezado]): ?><span<?= $encabezado ? ' class="dia"' : '' ?>><?= e($linea) ?></span><?php endforeach; ?></p>
                <?php endforeach; ?>
            </div>
        </aside>
        <?php endif; ?>
    </div>
    <?php endforeach; ?>
</section>
<?php if ($enCarta): ?></div><?php endif; ?>
<?php endforeach; ?>

<script>
(function () {
    function ajustaAncho() {
        var hoja = document.querySelector('.papel, body > .hoja');
        if (!hoja) { return; }
        var ancho = <?= $enCarta ? 11 : 17 ?> * 96;
        var disponible = document.documentElement.clientWidth - 24;
        document.body.style.setProperty('--ajuste', Math.min(1, disponible / ancho));
    }
    ajustaAncho();
    window.addEventListener('resize', ajustaAncho);
})();

// Encoge la letra de lo que no cabe; lo que ni así cabe se marca en pantalla.
document.fonts.ready.then(function () {
    var faltan = 0;
    function ajusta(el, minimo, sobra) {
        var t = parseFloat(getComputedStyle(el).fontSize);
        while (sobra(el) && t > minimo) {
            t -= 0.5;
            el.style.fontSize = t + 'px';
        }
        if (sobra(el)) { el.classList.add('desborde'); faltan++; }
    }
    document.querySelectorAll('.celda > .texto').forEach(function (el) {
        // Con el texto centrado, lo que sobra se sale por arriba y no cuenta en scrollHeight.
        var partida = el.parentNode.classList.contains('partida');
        ajusta(el, partida ? 7 : 8, function (e) {
            var alto = Array.prototype.reduce.call(e.children, function (s, p) {
                return s + p.offsetHeight + parseFloat(getComputedStyle(p).marginBottom);
            }, 0);
            var estilo = getComputedStyle(e);
            alto += parseFloat(estilo.paddingTop) + parseFloat(estilo.paddingBottom);
            return alto > e.clientHeight || e.scrollWidth > e.clientWidth;
        });
    });
    document.querySelectorAll('.barra-evento').forEach(function (el) {
        ajusta(el, 7, function (e) { return e.scrollWidth > e.clientWidth; });
    });
    document.querySelectorAll('.lista-semanal').forEach(function (el) {
        ajusta(el, 9, function (e) { return e.scrollHeight > e.clientHeight; });
    });
    if (faltan) {
        var aviso = document.getElementById('aviso-desborde');
        aviso.textContent = faltan + ' cuadro(s) no caben: están marcados en rojo.';
        aviso.hidden = false;
    }
});
</script>
<?php if ($puedeEditar): ?>
<script>
document.addEventListener('click', function (ev) {
    var p = ev.target.closest('.texto p[data-ids]');
    if (!p) { return; }
    var valor = p.classList.contains('fuerte') ? 0 : 1;
    var datos = new FormData();
    datos.append('_csrf', <?= json_encode(Session::getCsrfToken()) ?>);
    datos.append('ids', p.dataset.ids);
    datos.append('valor', valor);
    fetch(<?= json_encode(url_post('admin', 'eventos', 'resaltar_impreso')) ?>, {method: 'POST', body: datos, credentials: 'same-origin'})
        .then(function (r) { return r.json(); })
        .then(function (r) {
            if (!r.ok) { throw new Error(); }
            // El mismo evento puede salir en más de una hoja.
            document.querySelectorAll('.texto p[data-ids="' + p.dataset.ids + '"]').forEach(function (q) {
                q.classList.toggle('fuerte', valor === 1);
            });
        })
        .catch(function () { alert('No se pudo guardar. Recarga la página e inténtalo de nuevo.'); });
});
</script>
<?php endif; ?>
</body>
</html>
