<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * ConfiguracionModel — Datos globales de la parroquia en pares clave/valor.
 *
 * La constante CAMPOS es la fuente de verdad del formulario: declara etiqueta,
 * tipo, grupo y texto de ayuda de cada clave. Añadir un dato nuevo al panel es
 * agregar una línea aquí y su semilla en install.sql; no hay que tocar la vista.
 */
class ConfiguracionModel extends Model
{
    /** Secciones del formulario: clave => [título, icono, descripción]. */
    public const GRUPOS = [
        'general'    => ['Identidad',            'bi-house-heart',  'Nombre, logotipo e imágenes de la parroquia.'],
        'contacto'   => ['Contacto y ubicación', 'bi-geo-alt',      'Lo que aparece en el pie del sitio y en la página de contacto.'],
        'redes'      => ['Redes sociales',       'bi-share',        'Se muestran como iconos en el pie. Deja en blanco las que no se usen.'],
        'seo'        => ['Buscadores',           'bi-search',       'Cómo se presenta el sitio en Google y al compartirlo en redes.'],
        'legal'      => ['Legal',                'bi-shield-check', 'Control del aviso de privacidad y de la conservación de datos.'],
        'copyright'  => ['Copyright',            'bi-c-circle',     'La última línea del pie, en todas las páginas del sitio.'],
        'construccion' => ['Página en construcción', 'bi-cone-striped', 'Cubre el sitio público con un aviso y una cuenta regresiva mientras lo terminas.'],
    ];

    /** clave => [etiqueta, tipo, grupo, ayuda] */
    public const CAMPOS = [
        'parroquia_nombre'   => ['Nombre de la parroquia', 'texto',  'general',
                                 'Aparece en el título del navegador, en el pie y al compartir el sitio.'],
        'parroquia_diocesis' => ['Diócesis o decanato',    'texto',  'general', ''],
        'logo'               => ['Logotipo',               'imagen', 'general',
                                 'Se muestra en la barra superior del sitio. Se recomienda PNG con fondo transparente, de unos 200 píxeles de ancho.'],
        'portada_imagen'     => ['Imagen de portada',      'imagen', 'general',
                                 'La foto grande de la página de inicio. Se muestra completa, a todo el ancho. Conviene muy horizontal, de unos 1600 × 600 píxeles, para que no empuje el texto hacia abajo; máximo 4 MB. Si no subes ninguna, se muestra la ilustración del templo. Mientras haya diapositivas activas en el Carrusel, se muestra el carrusel en su lugar.'],
        'favicon'            => ['Icono del navegador',    'imagen', 'general',
                                 'El icono pequeño de la pestaña. Cuadrado, de 64 × 64 píxeles.'],
        'organigrama_imagen' => ['Organigrama en imagen',  'imagen', 'general',
                                 'Opcional. Si subes una imagen, se mostrará en lugar del organigrama construido desde el panel.'],

        'direccion'          => ['Dirección',              'texto',    'contacto', 'Calle y número.'],
        'ciudad'             => ['Ciudad y estado',        'texto',    'contacto', ''],
        'cp'                 => ['Código postal',          'texto',    'contacto', ''],
        'telefono'           => ['Teléfono',               'telefono', 'contacto',
                                 'Se convierte en un enlace para llamar desde el celular. ' . TELEFONO_FORMATO],
        // La ayuda anterior pedía "solo números, con clave de país
        // (526621234567)" y el valor guardado la contradecía: eran diez dígitos
        // sin clave, con lo que el enlace wa.me no abría. Ahora se escribe como
        // se dice y la clave la pone telefono_internacional() al dibujarlo.
        'whatsapp'           => ['WhatsApp',               'telefono', 'contacto',
                                 'Escríbelo como lo dices; la clave de país se agrega sola. ' . TELEFONO_FORMATO],
        'email'              => ['Correo electrónico',     'email',    'contacto', 'Correo de la oficina parroquial.'],
        'horario_oficina'    => ['Horario de oficina',     'parrafo',  'contacto', 'Una línea por cada bloque de horario.'],
        'mapa_embed'         => ['Mapa',                   'mapa',     'contacto',
                                 'En Google Maps: Compartir → Insertar un mapa → Copiar HTML. Pega aquí lo copiado.'],
        'latitud'            => ['Latitud',                'texto',    'contacto', 'Opcional.'],
        'longitud'           => ['Longitud',               'texto',    'contacto', 'Opcional.'],

        'facebook'           => ['Facebook',  'url', 'redes',
                                 'Además del icono del pie, la portada muestra un pequeño recuadro con las últimas publicaciones de esta página.'],
        'instagram'          => ['Instagram', 'url', 'redes', ''],
        'youtube'            => ['YouTube',   'url', 'redes', ''],

        'meta_descripcion'   => ['Descripción del sitio', 'parrafo', 'seo',
                                 'Dos líneas que resuman la parroquia. Es lo que Google muestra debajo del título.'],
        'og_imagen'          => ['Imagen al compartir',   'imagen',  'seo',
                                 'La que aparece cuando alguien comparte el sitio en redes. Horizontal, de 1200 × 630 píxeles.'],

        'aviso_privacidad_version'    => ['Versión del aviso de privacidad', 'solo_lectura', 'legal',
                                          'Se cambia en config/app.php al publicar un aviso nuevo. Cada inscripción y mensaje guarda la versión que aceptó la persona.'],

        'copyright_texto'    => ['Texto de copyright', 'texto', 'copyright',
                                 'Por ejemplo: © {año} Parroquia Nuestra Señora de la Paz. Todos los derechos reservados. Donde escribas {año} sale el año en curso. Vacío, se muestra «©», el año y el nombre de la parroquia.'],
        'copyright_enlace'   => ['Enlace del copyright', 'url', 'copyright',
                                 'Opcional. Si lo llenas, el texto se puede pulsar y abre esta dirección.'],

        'construccion_activa' => ['Activar la página en construcción', 'booleano', 'construccion',
                                  'Los visitantes solo verán el aviso «Página en Creación» con la cuenta regresiva al 1 de enero de 2027. Quien haya iniciado sesión en el panel sigue viendo el sitio completo. Los enlaces personales de los integrantes siguen funcionando.'],
    ];

    /** Claves cuyo valor es una ruta de imagen subida. */
    public const CAMPOS_IMAGEN = ['logo', 'portada_imagen', 'favicon', 'organigrama_imagen', 'og_imagen'];

    public function todas(): array
    {
        $valores = [];
        foreach ($this->fetchAll('SELECT clave, valor FROM configuracion') as $fila) {
            $valores[$fila['clave']] = (string) ($fila['valor'] ?? '');
        }
        return $valores;
    }

    public function valor(string $clave): string
    {
        return (string) ($this->fetchColumn(
            'SELECT valor FROM configuracion WHERE clave = :clave',
            [':clave' => $clave]
        ) ?: '');
    }

    /**
     * Guarda un valor. Solo acepta claves declaradas en CAMPOS: aunque el POST
     * traiga otras, no se escriben.
     */
    public function guardar(string $clave, ?string $valor): void
    {
        if (!isset(self::CAMPOS[$clave])) {
            return;
        }
        // Con alta incluida: una clave nueva se puede guardar en una base que
        // todavía no tiene su renglón, sin correr una migración.
        $this->execute(
            'INSERT INTO configuracion (clave, valor, grupo) VALUES (:clave, :valor, :grupo)
             ON DUPLICATE KEY UPDATE valor = VALUES(valor)',
            [':clave' => $clave, ':valor' => $valor, ':grupo' => self::CAMPOS[$clave][2]]
        );
    }

    /** Campos de un grupo, en el orden en que están declarados. */
    public static function camposDe(string $grupo): array
    {
        return array_filter(
            self::CAMPOS,
            static fn (array $campo): bool => $campo[2] === $grupo
        );
    }
}
