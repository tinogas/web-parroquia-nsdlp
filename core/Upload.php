<?php
/**
 * Upload — Subida de imágenes y documentos desde el panel.
 *
 * Tres decisiones que importan:
 *
 * 1. El tipo se determina con finfo, leyendo el contenido real del archivo, no
 *    la extensión ni el Content-Type que manda el navegador. La extensión final
 *    se deriva del tipo detectado, así que un script renombrado a .jpg no puede
 *    conservar su nombre original.
 * 2. Los archivos se guardan en subcarpetas por año y mes. En un hosting
 *    compartido, una carpeta con miles de archivos hace inutilizable el gestor
 *    de archivos de cPanel.
 * 3. El redimensionado con GD es opcional: si la extensión no está disponible se
 *    guarda el original en vez de fallar. Nunca se pierde una subida por una
 *    extensión ausente.
 *
 * La protección de fondo no está aquí sino en uploads/.htaccess, que impide que
 * Apache ejecute cualquier cosa dentro de esa carpeta.
 */
class Upload
{
    private const MAX_IMAGEN     = 4194304;   // 4 MB
    private const MAX_DOCUMENTO  = 8388608;   // 8 MB
    private const ANCHO_MAXIMO   = 1600;      // píxeles

    private const TIPOS_IMAGEN = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];

    private const TIPOS_DOCUMENTO = [
        'application/pdf' => 'pdf',
    ];

    /**
     * Sube una imagen y devuelve su ruta relativa, o $actual si no se envió
     * ninguna nueva. Reemplaza y borra la anterior cuando corresponde.
     *
     * @param string $campo   nombre del input file
     * @param string $subdir  carpeta bajo uploads/ (avisos, eventos, personas…)
     * @param string $prefijo prefijo del nombre del archivo
     * @throws RuntimeException con un mensaje presentable al usuario
     */
    public static function imagen(string $campo, string $subdir, string $prefijo, ?string $actual = null): ?string
    {
        $archivo = $_FILES[$campo] ?? null;

        if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $actual;
        }

        $ruta = self::guardar($archivo, $subdir, $prefijo, self::TIPOS_IMAGEN, self::MAX_IMAGEN);
        self::borrar($actual);

        return $ruta;
    }

    // ── Fotos de la galería ─────────────────────────────────────────────

    private const LADO_MINIATURA  = 480;
    private const CALIDAD_FOTO    = 80;         // a 1600 px no se distingue del original en pantalla
    private const PIXELES_MAXIMOS = 40000000;   // más que eso agota la memoria del hosting

    /**
     * Fotos de la galería, de un input con multiple. Con GD se regraba cada una
     * —lo que borra los datos de la cámara, ubicación incluida—, se endereza,
     * se limita a 1600 px por lado, se comprime a WebP (o JPEG, si el GD del
     * servidor no sabe de WebP) y se le hace miniatura. Sin GD se guarda tal
     * como llegó y sin miniatura.
     *
     * @return array<int, array{archivo: string, miniatura: ?string}>
     */
    public static function fotosGaleria(string $campo, array &$errores = []): array
    {
        $archivos = $_FILES[$campo] ?? null;
        if (!$archivos || !is_array($archivos['name'])) {
            return [];
        }

        $fotos = [];
        foreach (array_keys($archivos['name']) as $i) {
            if (($archivos['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            try {
                $ruta = self::guardar([
                    'name'     => $archivos['name'][$i],
                    'tmp_name' => $archivos['tmp_name'][$i],
                    'error'    => $archivos['error'][$i],
                    'size'     => $archivos['size'][$i],
                ], 'galeria', 'galeria', self::TIPOS_IMAGEN, self::MAX_IMAGEN, false);

                $fotos[] = self::prepararFoto($ruta);
            } catch (RuntimeException $e) {
                $errores[] = $archivos['name'][$i] . ': ' . $e->getMessage();
            }
        }
        return $fotos;
    }

    /**
     * Comprime la foto y le hace miniatura. La ruta puede cambiar de extensión.
     *
     * @return array{archivo: string, miniatura: ?string}
     */
    private static function prepararFoto(string $ruta): array
    {
        $absoluta = rtrim(BASE_PATH, '/\\') . '/' . $ruta;
        $info     = @getimagesize($absoluta);
        if (!$info || $info[0] * $info[1] > self::PIXELES_MAXIMOS) {
            self::borrar($ruta);
            throw new RuntimeException($info ? 'La imagen es demasiado grande.' : 'La imagen está dañada.');
        }
        $sinCambios = ['archivo' => $ruta, 'miniatura' => null];
        if (!function_exists('imagecreatetruecolor')) {
            return $sinCambios;
        }

        $mime   = $info['mime'];
        $origen = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($absoluta),
            'image/png'  => @imagecreatefrompng($absoluta),
            'image/gif'  => @imagecreatefromgif($absoluta),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($absoluta) : null,
            default      => null,
        };
        if ($origen === false) {
            self::borrar($ruta);
            throw new RuntimeException('La imagen está dañada.');
        }
        if ($origen === null) {
            return $sinCambios;   // formato que este GD no sabe leer: se queda como llegó
        }

        // La cámara anota el giro aparte; al regrabar se pierde la nota, así que
        // hay que aplicarlo a los píxeles.
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $angulo = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($absoluta)['Orientation'] ?? 1)] ?? 0;
            if ($angulo !== 0) {
                $origen = imagerotate($origen, $angulo, 0);
            }
        }

        // Los GIF pueden estar animados: el original no se toca.
        $final = $ruta;
        if ($mime !== 'image/gif') {
            $destino = function_exists('imagewebp') ? 'image/webp' : $mime;
            if ($destino !== $mime) {
                $final = preg_replace('/\.[a-z]+$/', '.webp', $ruta);
            }
            // Un PNG puede ser transparente: la copia la conserva solo si el
            // formato de salida la admite.
            self::grabar(
                self::reducir($origen, self::ANCHO_MAXIMO, $destino),
                rtrim(BASE_PATH, '/\\') . '/' . $final,
                $destino
            );
            if ($final !== $ruta) {
                self::borrar($ruta);
            }
        }

        $miniatura = preg_replace('/\.[a-z]+$/', '_min.jpg', $ruta);
        self::grabar(
            self::reducir($origen, self::LADO_MINIATURA, 'image/jpeg'),
            rtrim(BASE_PATH, '/\\') . '/' . $miniatura,
            'image/jpeg'
        );
        return ['archivo' => $final, 'miniatura' => $miniatura];
    }

    /** Copia de la imagen con su lado mayor no más largo que $lado. */
    private static function reducir(\GdImage $origen, int $lado, string $mime): \GdImage
    {
        $ancho  = imagesx($origen);
        $alto   = imagesy($origen);
        $escala = min(1, $lado / max($ancho, $alto));
        $nuevoAncho = max(1, (int) round($ancho * $escala));
        $nuevoAlto  = max(1, (int) round($alto * $escala));

        $destino = imagecreatetruecolor($nuevoAncho, $nuevoAlto);
        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($destino, false);
            imagesavealpha($destino, true);
        } else {
            imagefill($destino, 0, 0, imagecolorallocate($destino, 255, 255, 255));
        }
        imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        return $destino;
    }

    private static function grabar(\GdImage $imagen, string $destino, string $mime): void
    {
        if ($mime === 'image/jpeg') {
            imageinterlace($imagen, true);   // progresivo: pesa algo menos
        }
        $grabada = match ($mime) {
            'image/png'  => imagepng($imagen, $destino, 9),
            'image/webp' => imagewebp($imagen, $destino, self::CALIDAD_FOTO),
            default      => imagejpeg($imagen, $destino, self::CALIDAD_FOTO),
        };
        if (!$grabada) {
            throw new RuntimeException('No se pudo guardar la foto en el servidor.');
        }
    }

    /** Documentos PDF: el boletín semanal, principalmente. */
    public static function documento(string $campo, string $subdir, string $prefijo, ?string $actual = null): ?string
    {
        $archivo = $_FILES[$campo] ?? null;

        if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return $actual;
        }

        $ruta = self::guardar($archivo, $subdir, $prefijo, self::TIPOS_DOCUMENTO, self::MAX_DOCUMENTO);
        self::borrar($actual);

        return $ruta;
    }

    /**
     * Copia un archivo ya subido con nombre nuevo, para que otro registro lo
     * use sin compartirlo: al duplicar un evento, si los dos apuntaran al mismo
     * archivo, borrar uno dejaría al otro sin imagen. Devuelve null si el
     * original ya no está en el disco o no se puede copiar.
     */
    public static function copiar(?string $ruta, string $subdir, string $prefijo): ?string
    {
        if (empty($ruta) || !str_starts_with($ruta, 'uploads/') || str_contains($ruta, '..')) {
            return null;
        }
        $origen = rtrim(BASE_PATH, '/\\') . '/' . $ruta;
        if (!is_file($origen)) {
            return null;
        }

        $relativa = 'uploads/' . self::subdirSeguro($subdir) . '/' . date('Y') . '/' . date('m') . '/';
        $absoluta = rtrim(BASE_PATH, '/\\') . '/' . $relativa;
        if (!is_dir($absoluta) && !@mkdir($absoluta, 0775, true) && !is_dir($absoluta)) {
            return null;
        }

        $extension = strtolower(pathinfo($ruta, PATHINFO_EXTENSION));
        $nombre = preg_replace('/[^a-z0-9]/', '', strtolower($prefijo))
                . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4))
                . ($extension !== '' ? '.' . preg_replace('/[^a-z0-9]/', '', $extension) : '');

        return @copy($origen, $absoluta . $nombre) ? $relativa . $nombre : null;
    }

    /** Borra un archivo subido. Solo actúa dentro de uploads/. */
    public static function borrar(?string $ruta): void
    {
        if (empty($ruta) || !str_starts_with($ruta, 'uploads/')) {
            return;
        }
        if (str_contains($ruta, '..')) {
            return;
        }
        $absoluta = rtrim(BASE_PATH, '/\\') . '/' . $ruta;
        if (is_file($absoluta)) {
            @unlink($absoluta);
        }
    }

    // ── Interno ─────────────────────────────────────────────────────────

    private static function guardar(
        array $archivo,
        string $subdir,
        string $prefijo,
        array $tipos,
        int $maximo,
        bool $redimensionar = true
    ): string {
        if ($archivo['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException(self::mensajeError((int) $archivo['error']));
        }

        if ($archivo['size'] > $maximo) {
            throw new RuntimeException('El archivo supera el máximo permitido ('
                . round($maximo / 1048576) . ' MB).');
        }

        if (!is_uploaded_file($archivo['tmp_name'])) {
            throw new RuntimeException('El archivo no se recibió correctamente.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($archivo['tmp_name']);
        if (!isset($tipos[$mime])) {
            throw new RuntimeException('Formato no permitido. Se aceptan: '
                . implode(', ', array_map('strtoupper', array_values($tipos))) . '.');
        }

        $relativa = 'uploads/' . self::subdirSeguro($subdir) . '/' . date('Y') . '/' . date('m') . '/';
        $absoluta = rtrim(BASE_PATH, '/\\') . '/' . $relativa;

        if (!is_dir($absoluta) && !@mkdir($absoluta, 0775, true) && !is_dir($absoluta)) {
            throw new RuntimeException('No se pudo crear la carpeta de destino.');
        }

        $nombre = preg_replace('/[^a-z0-9]/', '', strtolower($prefijo))
                . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4))
                . '.' . $tipos[$mime];

        if (!move_uploaded_file($archivo['tmp_name'], $absoluta . $nombre)) {
            throw new RuntimeException('No se pudo guardar el archivo en el servidor.');
        }

        if ($redimensionar && isset(self::TIPOS_IMAGEN[$mime])) {
            self::redimensionar($absoluta . $nombre, $mime);
        }

        return $relativa . $nombre;
    }

    private static function subdirSeguro(string $subdir): string
    {
        $limpio = preg_replace('/[^a-z0-9_]/', '', strtolower($subdir)) ?? '';
        return $limpio !== '' ? $limpio : 'varios';
    }

    /**
     * Reduce la imagen si excede el ancho máximo. Sin GD no hace nada: la foto
     * queda con su tamaño original, que es preferible a rechazar la subida.
     */
    private static function redimensionar(string $archivo, string $mime): void
    {
        if (!function_exists('imagecreatetruecolor') || $mime === 'image/gif') {
            return;   // Los GIF pueden estar animados: mejor no tocarlos.
        }

        $tamano = @getimagesize($archivo);
        if (!$tamano || $tamano[0] <= self::ANCHO_MAXIMO) {
            return;
        }

        [$ancho, $alto] = $tamano;
        $nuevoAncho = self::ANCHO_MAXIMO;
        $nuevoAlto  = (int) round($alto * ($nuevoAncho / $ancho));

        $origen = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($archivo),
            'image/png'  => @imagecreatefrompng($archivo),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($archivo) : false,
            default      => false,
        };
        if (!$origen) {
            return;
        }

        $destino = imagecreatetruecolor($nuevoAncho, $nuevoAlto);

        // El PNG y el WEBP pueden tener transparencia; sin esto se vuelve negra.
        if ($mime === 'image/png' || $mime === 'image/webp') {
            imagealphablending($destino, false);
            imagesavealpha($destino, true);
        }

        imagecopyresampled($destino, $origen, 0, 0, 0, 0, $nuevoAncho, $nuevoAlto, $ancho, $alto);

        match ($mime) {
            'image/jpeg' => imagejpeg($destino, $archivo, 85),
            'image/png'  => imagepng($destino, $archivo, 8),
            'image/webp' => function_exists('imagewebp') ? imagewebp($destino, $archivo, 85) : null,
            default      => null,
        };

        imagedestroy($origen);
        imagedestroy($destino);
    }

    private static function mensajeError(int $codigo): string
    {
        return match ($codigo) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo es demasiado grande.',
            UPLOAD_ERR_PARTIAL    => 'La subida se interrumpió antes de terminar.',
            UPLOAD_ERR_NO_TMP_DIR => 'El servidor no tiene carpeta temporal configurada.',
            UPLOAD_ERR_CANT_WRITE => 'El servidor no pudo escribir el archivo en disco.',
            UPLOAD_ERR_EXTENSION  => 'Una extensión de PHP detuvo la subida.',
            default               => 'No se pudo subir el archivo (código ' . $codigo . ').',
        };
    }
}
