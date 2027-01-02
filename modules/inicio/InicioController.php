<?php
require_once BASE_PATH . '/core/ControllerPublico.php';
require_once BASE_PATH . '/modules/bloques/BloqueModel.php';
require_once BASE_PATH . '/modules/evangelio/EvangelioModel.php';
require_once BASE_PATH . '/modules/horarios/HorarioModel.php';
require_once BASE_PATH . '/modules/carrusel/CarruselModel.php';
require_once BASE_PATH . '/modules/galeria/GaleriaModel.php';
require_once BASE_PATH . '/modules/avisos/AvisoModel.php';
require_once BASE_PATH . '/modules/eventos/EventoModel.php';
require_once BASE_PATH . '/modules/cursos/CursoModel.php';
require_once BASE_PATH . '/modules/centros/CentroModel.php';
require_once BASE_PATH . '/modules/sacramentos/SacramentoModel.php';
require_once BASE_PATH . '/modules/pastorales/PastoralModel.php';

class InicioController extends ControllerPublico
{
    /**
     * Desde cuántos días antes puede salir la franja con cuenta regresiva de un
     * evento marcado. Es la misma cifra que usa la fiesta patronal.
     */
    private const DIAS_CUENTA_REGRESIVA = 60;

    /**
     * Si hay varias franjas, la más próxima sale siempre y las demás solo
     * cuando les faltan estos días o menos: así la portada no se llena de
     * franjas de cosas que todavía están a dos meses.
     */
    private const DIAS_FRANJAS_EXTRA = 30;

    /**
     * Los destacados que se suman a la agenda de la portada aunque no estén
     * entre los próximos nueve.
     */
    private const DIAS_DESTACADOS = 60;

    /**
     * La portada sigue, sección por sección, la propuesta de rediseño: la
     * cabecera editorial con las próximas misas, los horarios de la semana,
     * la fiesta patronal cuando se acerca, sacramentos, pastorales, la agenda,
     * quiénes somos y contacto. Antes de los horarios va el evangelio del día
     * con la reflexión del párroco, y entre la agenda y quiénes somos, lo
     * demás que publica el panel y la propuesta no tenía: avisos, cursos y
     * Facebook.
     *
     * Las secciones van a todo el ancho, con su propio fondo, así que la
     * vista no se mete en el contenedor del layout (sinContenedor).
     */
    public function index(): void
    {
        $bloques       = (new BloqueModel())->porZona('inicio');
        $diapositivas  = (new CarruselModel())->activas();
        $horarios      = (new HorarioModel())->vigentesDeLaSemana();
        $centros       = (new CentroModel())->activosCompletos();
        $cortos        = CentroModel::nombresCortos($centros, $horarios);
        // Lo que sea de una sección apagada en Menú del sitio llega vacío, y
        // su franja se va sola.
        $proximasMisas = seccion_visible('horarios')
            ? $this->conCuando((new HorarioModel())->proximasMisas(3))
            : [];
        $eventos       = new EventoModel();
        $conEventos    = seccion_visible('eventos');
        $fiesta        = $conEventos ? $eventos->fiestaPatronalProxima(self::DIAS_CUENTA_REGRESIVA) : null;
        // Los avisos van arriba, en un recuadro de la cabecera: es lo primero
        // que la parroquia quiere que se lea al entrar.
        $conAvisos     = seccion_visible('avisos');
        $avisosPortada = $conAvisos ? (new AvisoModel())->recientes(4) : [];

        $albumesPortada = seccion_visible('galeria') ? (new GaleriaModel())->albumesRecientes(3) : [];

        $this->render('inicio/publico/index', [
            'metaTitulo'      => '',
            'metaDescripcion' => Config::get(
                'meta_descripcion',
                'Horarios de misas, sacramentos, pastorales y avisos de la Parroquia Nuestra Señora de la Paz.'
            ),
            'urlCanonica'      => url_publica('inicio'),
            'sinContenedor'    => true,
            'hero'             => $diapositivas
                ? $this->heroCarrusel($diapositivas)
                : $this->heroEditorial($bloques, $centros, $cortos, $proximasMisas, $avisosPortada, $albumesPortada),
            'portadaEditorial' => !$diapositivas,
            'bloques'          => $bloques,
            'bloquesNosotros'  => (new BloqueModel())->porZona('nosotros'),
            'horarios'         => $horarios,
            'centros'          => $centros,
            'nombresCortos'    => $cortos,
            'proximasMisas'    => $proximasMisas,
            'fiesta'           => $fiesta,
            'franjas'          => $conEventos ? $this->franjasCuentaRegresiva(
                $fiesta,
                $eventos->cuentasRegresivas(self::DIAS_CUENTA_REGRESIVA)
            ) : [],
            'sacramentos'      => seccion_visible('sacramentos') ? (new SacramentoModel())->activos() : [],
            'pastorales'       => seccion_visible('pastorales')
                ? (new PastoralModel())->activasAgrupadas()
                : ['comisiones' => [], 'sueltas' => []],
            'agenda'           => $conEventos ? $this->agendaConDestacados(
                $eventos->proximos(9),
                $eventos->destacadosProximos(self::DIAS_DESTACADOS)
            ) : [],
            'evangelioHoy'     => (new EvangelioModel())->deHoy(),
            'avisosPortada'    => $avisosPortada,
            'albumesPortada'   => $albumesPortada,
            'videoPortada'     => $conAvisos ? (new AvisoModel())->videoDestacado() : null,
            'proximosCursos'   => seccion_visible('cursos') ? (new CursoModel())->proximos(3) : [],
            'jsonLd'           => $this->datosEstructurados(),
        ]);
    }

    /**
     * Las franjas con cuenta regresiva: la de la fiesta patronal, si se acerca,
     * y las de los eventos marcados con "Cuenta regresiva en la portada", por
     * fecha. La más próxima se queda siempre; las demás, solo si les faltan
     * DIAS_FRANJAS_EXTRA o menos. Si alguien marcó también el evento de la
     * fiesta, cuenta una vez, como fiesta, que tiene su propio texto.
     *
     * @return list<array{tipo: string, evento: array, dias: int, fiesta?: array}>
     */
    private function franjasCuentaRegresiva(?array $fiesta, array $marcados): array
    {
        $hoy  = new DateTimeImmutable('today');
        $dias = static fn (array $ev): int =>
            (int) $hoy->diff(new DateTimeImmutable(substr($ev['fecha_inicio'], 0, 10)))->days;

        $franjas  = [];
        $idFiesta = 0;
        if ($fiesta) {
            $idFiesta  = (int) $fiesta['fiesta']['id'];
            $franjas[] = ['tipo' => 'fiesta', 'evento' => $fiesta['fiesta'], 'dias' => $dias($fiesta['fiesta']), 'fiesta' => $fiesta];
        }
        foreach ($marcados as $ev) {
            if ((int) $ev['id'] !== $idFiesta) {
                $franjas[] = ['tipo' => 'evento', 'evento' => $ev, 'dias' => $dias($ev)];
            }
        }
        // usort es estable: con la misma hora, la fiesta va primero.
        usort($franjas, static fn (array $a, array $b): int =>
            strcmp($a['evento']['fecha_inicio'], $b['evento']['fecha_inicio']));

        return array_values(array_filter(
            $franjas,
            static fn (array $franja, int $i): bool => $i === 0 || $franja['dias'] <= self::DIAS_FRANJAS_EXTRA,
            ARRAY_FILTER_USE_BOTH
        ));
    }

    /**
     * Los próximos eventos de la agenda más los destacados que no alcanzaron a
     * entrar entre ellos, cada uno en su lugar por fecha y sin repetir.
     */
    private function agendaConDestacados(array $proximos, array $destacados): array
    {
        $porId = [];
        foreach (array_merge($proximos, $destacados) as $ev) {
            $porId[(int) $ev['id']] = $ev;
        }
        $agenda = array_values($porId);
        usort($agenda, static fn (array $a, array $b): int => strcmp($a['fecha_inicio'], $b['fecha_inicio']));
        return $agenda;
    }

    /**
     * Datos estructurados schema.org/Church para la portada. Solo se incluyen
     * los campos que de verdad están capturados en configuración: un
     * "telephone": "" vacío se lee como dato de mala calidad, no como ausente.
     */
    private function datosEstructurados(): array
    {
        $datos = [
            '@context' => 'https://schema.org',
            '@type'    => 'Church',
            'name'     => Config::get('parroquia_nombre', APP_NAME),
            'url'      => url_absoluta(url_publica('inicio')),
        ];

        if (Config::tiene('logo')) {
            $datos['logo'] = url_absoluta(url_activo(Config::get('logo')));
        }
        // schema.org espera el teléfono en E.164, no como se escribe en la
        // papeleta: '+526622207214', no '(662) 220 7214'.
        if ($telefonoE164 = telefono_internacional(Config::get('telefono'))) {
            $datos['telephone'] = '+' . $telefonoE164;
        }
        if (Config::tiene('email')) {
            $datos['email'] = Config::get('email');
        }

        if (Config::tiene('direccion') || Config::tiene('ciudad')) {
            $datos['address'] = array_filter([
                '@type'           => 'PostalAddress',
                'streetAddress'   => Config::get('direccion') ?: null,
                'addressLocality' => Config::get('ciudad') ?: null,
                'postalCode'      => Config::get('cp') ?: null,
                'addressCountry'  => 'MX',
            ]);
        }

        if (Config::tiene('latitud') && Config::tiene('longitud')) {
            $datos['geo'] = [
                '@type'     => 'GeoCoordinates',
                'latitude'  => (float) Config::get('latitud'),
                'longitude' => (float) Config::get('longitud'),
            ];
        }

        $redes = array_filter([
            Config::get('facebook') ?: null,
            Config::get('instagram') ?: null,
            Config::get('youtube') ?: null,
        ]);
        if ($redes) {
            $datos['sameAs'] = array_values($redes);
        }

        return $datos;
    }

    /**
     * A cada misa le pone 'cuando': "En 25 min", "Hoy", "Mañana" o el nombre
     * del día. proximasMisas() ya las trae en orden a partir de ahora.
     */
    private function conCuando(array $misas): array
    {
        $ahora   = new DateTimeImmutable();
        $diaHoy  = (int) $ahora->format('w');
        $minHoy  = (int) $ahora->format('G') * 60 + (int) $ahora->format('i');

        foreach ($misas as &$misa) {
            [$h, $m]   = array_map('intval', explode(':', $misa['hora']));
            $diasHasta = ((int) $misa['dia_semana'] - $diaHoy + 7) % 7;
            $faltan    = $diasHasta * 1440 + $h * 60 + $m - $minHoy;
            if ($faltan < 0) {
                $faltan += 7 * 1440;   // Ya pasó hoy: es la de la semana entrante.
            }

            $misa['cuando'] = match (true) {
                $faltan < 60                       => 'En ' . max(1, $faltan) . ' min',
                $faltan < 1440 && $diasHasta === 0 => 'Hoy',
                $diasHasta === 1                   => 'Mañana',
                default                            => ucfirst(nombre_dia((int) $misa['dia_semana'])),
            };
        }
        unset($misa);

        return $misas;
    }

    /**
     * Portada editorial, como en la propuesta: ilustración apaisada que se
     * funde con el fondo; debajo, el lema a la izquierda y el título, la
     * presentación y los dos botones a la derecha; al pie, las próximas misas.
     *
     * La imagen es la que se suba en Configuración → Identidad; sin ella, la
     * ilustración de assets/img/portada.svg. La presentación
     * sale del bloque "Presentación" del panel si se captura; mientras esté
     * vacío, va el texto de la propuesta.
     */
    private function heroEditorial(array $bloques, array $centros, array $cortos, array $proximasMisas, array $avisosPortada, array $albumesPortada): string
    {
        // La sede parroquial se nombra como la parroquia y lo demás como sus
        // centros, según el «tipo» de cada uno.
        $sedes = $filiales = [];
        foreach ($centros as $c) {
            if ($c['tipo'] === 'sede') {
                $sedes[] = $cortos[(int) $c['id']];
            } else {
                $filiales[] = $cortos[(int) $c['id']];
            }
        }
        $enLista = static function (array $nombres): string {
            $ultimo = array_pop($nombres);
            return $nombres ? implode(', ', $nombres) . ' y ' . $ultimo : (string) $ultimo;
        };

        // La parroquia pertenece a la Arquidiócesis de Hermosillo; no hay un
        // campo de configuración para la arquidiócesis, solo para el decanato.
        $lema = implode(' · ', array_filter([rtrim(Config::get('parroquia_diocesis'), '. '), 'Arquidiócesis de Hermosillo'])) . '.';
        if ($sedes && $filiales) {
            $lema .= ' Una parroquia: ' . $enLista($sedes) . ' y ' . count($filiales)
                   . (count($filiales) === 1 ? ' Centro: ' : ' Centros: ') . $enLista($filiales) . '.';
        }

        $presentacion = $bloques['inicio_intro']['contenido'] ?? '';
        // El editor deja un «<br>» al vaciar el campo: sin texto real, cuenta
        // como vacío y sale el saludo fijo en lugar de un hueco.
        if (trim(html_entity_decode(strip_tags($presentacion))) === '') {
            $presentacion = '';
        }

        $foto = Config::get('portada_imagen');

        ob_start(); ?>
        <section class="portada-editorial">
            <div class="portada-imagen <?= $foto !== '' ? 'portada-foto' : '' ?> aparece">
                <img src="<?= e(url_activo($foto !== '' ? $foto : 'assets/img/portada.svg')) ?>"
                     alt="<?= $foto !== '' ? e(Config::get('parroquia_nombre', APP_NAME)) : 'Ilustración del templo al atardecer, con el Cerro de la Campana al fondo' ?>"
                     width="1800" height="800" decoding="async">
            </div>
            <div class="container portada-texto">
                <h1 class="portada-titulo aparece aparece-2">Una comunidad en camino hacia la santidad</h1>
                <?php
                // Con avisos o álbumes la cabecera se parte en tres: lema,
                // presentación y sus recuadros. Sin ninguno queda como
                // siempre, en dos, sin un recuadro vacío.
                $conRecuadros = !empty($avisosPortada) || !empty($albumesPortada);
                ?>
                <div class="row g-4">
                    <div class="<?= $conRecuadros ? 'col-lg-3' : 'col-lg-4' ?> aparece aparece-2">
                        <p class="portada-lema"><?= e($lema) ?></p>
                    </div>
                    <div class="<?= $conRecuadros ? 'col-md-7 col-lg-5' : 'col-lg-7 offset-lg-1' ?> aparece aparece-3">
                        <?php if ($presentacion !== ''): ?>
                        <?php /* Contenido ya saneado con lista blanca al guardarse. */ ?>
                        <div class="portada-descripcion contenido-editorial"><?= $presentacion ?></div>
                        <?php else: ?>
                        <p class="portada-descripcion">
                            Bienvenidos, hermanos. Aquí encuentras los horarios de misa y confesiones, lo que
                            necesitas para cada sacramento y cómo sumarte a alguna de nuestras pastorales.
                        </p>
                        <?php endif; ?>
                        <div class="portada-acciones">
                            <?php if (seccion_visible('horarios')): ?>
                            <a href="<?= e(enlace_de_portada('horarios', 'horarios')) ?>" class="btn btn-primary btn-lg px-4 fs-6">Ver horarios de misa</a>
                            <?php endif; ?>
                            <?php if (seccion_visible('sacramentos')): ?>
                            <a href="<?= e(enlace_de_portada('sacramentos', 'sacramentos')) ?>" class="enlace-flecha">
                                Requisitos de sacramentos <i class="bi bi-arrow-right"></i>
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($conRecuadros): ?>
                    <div class="col-md-5 col-lg-4 aparece aparece-3 d-flex flex-column gap-3">
                        <?php if ($avisosPortada) { require BASE_PATH . '/modules/inicio/views/publico/avisos_portada.php'; } ?>
                        <?php if ($albumesPortada) { require BASE_PATH . '/modules/inicio/views/publico/albumes_portada.php'; } ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if ($proximasMisas): ?>
                <div class="mt-5 aparece aparece-3">
                    <?php require BASE_PATH . '/modules/inicio/views/publico/proximas_misas.php'; ?>
                </div>
                <?php endif; ?>
            </div>
        </section>
        <?php
        return (string) ob_get_clean();
    }

    private function heroCarrusel(array $diapositivas): string
    {
        ob_start(); ?>
        <div id="carruselInicio" class="carousel slide carrusel-inicio" data-bs-ride="carousel" data-bs-touch="true">
            <div class="carousel-indicators">
                <?php foreach ($diapositivas as $indice => $diapositiva): ?>
                <button type="button" data-bs-target="#carruselInicio" data-bs-slide-to="<?= $indice ?>"
                        class="<?= $indice === 0 ? 'active' : '' ?>"
                        aria-current="<?= $indice === 0 ? 'true' : 'false' ?>"
                        aria-label="Diapositiva <?= $indice + 1 ?>"></button>
                <?php endforeach; ?>
            </div>
            <div class="carousel-inner">
                <?php foreach ($diapositivas as $indice => $diapositiva): ?>
                <div class="carousel-item <?= $indice === 0 ? 'active' : '' ?>">
                    <img src="<?= e(url_activo($diapositiva['imagen'])) ?>" class="d-block w-100" alt="">
                    <?php if ($diapositiva['titulo'] || $diapositiva['subtitulo']): ?>
                    <div class="carousel-caption">
                        <?php if ($diapositiva['titulo']): ?>
                        <h2 class="fw-bold"><?= e($diapositiva['titulo']) ?></h2>
                        <?php endif; ?>
                        <?php if ($diapositiva['subtitulo']): ?>
                        <p><?= e($diapositiva['subtitulo']) ?></p>
                        <?php endif; ?>
                        <?php if ($diapositiva['enlace']): ?>
                        <a href="<?= e($diapositiva['enlace']) ?>" class="btn btn-dorado btn-sm mt-2">Ver más</a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($diapositivas) > 1): ?>
            <button class="carousel-control-prev" type="button" data-bs-target="#carruselInicio" data-bs-slide="prev">
                <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                <span class="visually-hidden">Anterior</span>
            </button>
            <button class="carousel-control-next" type="button" data-bs-target="#carruselInicio" data-bs-slide="next">
                <span class="carousel-control-next-icon" aria-hidden="true"></span>
                <span class="visually-hidden">Siguiente</span>
            </button>
            <?php endif; ?>
        </div>
        <?php
        return (string) ob_get_clean();
    }
}
