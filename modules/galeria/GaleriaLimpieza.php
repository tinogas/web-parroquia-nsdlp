<?php
require_once BASE_PATH . '/core/Model.php';
require_once BASE_PATH . '/core/Upload.php';

/**
 * GaleriaLimpieza — Que la galería no ocupe el servidor con lo que ya no sirve.
 *
 * Tres cosas: cuánto pesa, borrar las fotos rechazadas (a mano o solas a los
 * DIAS_RECHAZADA días) y encontrar imágenes de uploads/galeria que ya no están
 * en ningún álbum. Las fotos autorizadas nunca se borran solas.
 */
class GaleriaLimpieza extends Model
{
    public const DIAS_RECHAZADA = 30;

    /** Lo recién subido no cuenta como suelto: puede estar a medio registrar. */
    private const GRACIA_SUELTO = 3600;

    private const RECHAZADA = 'autorizado = 0 AND motivo_rechazo IS NOT NULL';

    // ── Fotos rechazadas ────────────────────────────────────────────────

    public function rechazadas(): array
    {
        return $this->fetchAll('SELECT id, archivo, miniatura, rechazado_at FROM galeria_imagenes WHERE ' . self::RECHAZADA);
    }

    /**
     * Borra las rechazadas con sus archivos. Con $soloVencidas, las que ya
     * cumplieron el plazo. Devuelve cuántas borró.
     */
    public function borrarRechazadas(bool $soloVencidas = false): int
    {
        // La fecha límite la calcula MySQL, con el mismo reloj que la anotó.
        $condicion = self::RECHAZADA
            . ($soloVencidas ? ' AND rechazado_at <= NOW() - INTERVAL ' . self::DIAS_RECHAZADA . ' DAY' : '');

        $borradas = 0;
        foreach ($this->fetchAll('SELECT id, archivo, miniatura FROM galeria_imagenes WHERE ' . $condicion) as $foto) {
            // La condición se repite: entre leerla y borrarla pudieron autorizarla.
            if ($this->execute('DELETE FROM galeria_imagenes WHERE id = :id AND ' . $condicion, [':id' => $foto['id']])) {
                Upload::borrar($foto['archivo']);
                Upload::borrar($foto['miniatura']);
                $borradas++;
            }
        }
        return $borradas;
    }

    /**
     * El borrado automático. No hay cron: lo dispara cualquier pantalla del
     * panel (shared/views/layout_admin.php), y queda en la auditoría sin usuario.
     */
    public function purgarVencidas(): void
    {
        $borradas = $this->borrarRechazadas(true);
        if ($borradas) {
            $this->execute(
                "INSERT INTO auditoria (accion, tabla_ref, descripcion) VALUES ('eliminar', 'galeria_imagenes', :d)",
                [':d' => $borradas . ' foto(s) rechazadas hace más de ' . self::DIAS_RECHAZADA . ' días (automático)']
            );
        }
    }

    // ── Espacio ─────────────────────────────────────────────────────────

    /** Todas las imágenes de uploads/galeria: ruta relativa => [bytes, fecha]. */
    public function enDisco(): array
    {
        $base = rtrim(str_replace('\\', '/', BASE_PATH), '/') . '/';
        if (!is_dir($base . 'uploads/galeria')) {
            return [];
        }

        $archivos = [];
        $recorrido = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($base . 'uploads/galeria', FilesystemIterator::SKIP_DOTS)
        );
        foreach ($recorrido as $archivo) {
            if ($archivo->isFile() && preg_match('/\.(jpe?g|png|webp|gif)$/i', $archivo->getFilename())) {
                $ruta = substr(str_replace('\\', '/', $archivo->getPathname()), strlen($base));
                $archivos[$ruta] = [$archivo->getSize(), $archivo->getMTime()];
            }
        }
        return $archivos;
    }

    /**
     * @param  array $disco El de enDisco()
     * @return array<int, array> Álbumes con fotos, rechazadas y bytes, del más pesado al más ligero
     */
    public function espacioPorAlbum(array $disco): array
    {
        $albumes = [];
        $filas = $this->fetchAll(
            'SELECT a.id, a.titulo, p.nombre AS pastoral_nombre, f.archivo, f.miniatura,
                    (f.autorizado = 0 AND f.motivo_rechazo IS NOT NULL) AS rechazada
               FROM galeria_albumes a
               LEFT JOIN pastorales p ON p.id = a.pastoral_id
               LEFT JOIN galeria_imagenes f ON f.album_id = a.id'
        );
        foreach ($filas as $f) {
            $albumes[$f['id']] ??= ['id' => (int) $f['id'], 'titulo' => $f['titulo'], 'pastoral' => $f['pastoral_nombre'],
                                    'fotos' => 0, 'rechazadas' => 0, 'bytes' => 0];
            if ($f['archivo'] !== null) {
                $albumes[$f['id']]['fotos']++;
                $albumes[$f['id']]['rechazadas'] += (int) $f['rechazada'];
                $albumes[$f['id']]['bytes'] += ($disco[$f['archivo']][0] ?? 0) + ($disco[$f['miniatura'] ?? ''][0] ?? 0);
            }
        }
        usort($albumes, static fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
        return $albumes;
    }

    // ── Archivos sueltos ────────────────────────────────────────────────

    /**
     * Imágenes en disco que nada usa: ni la galería, ni un texto del sitio que
     * las haya enlazado a mano.
     *
     * @param  array $disco El de enDisco()
     * @return array<string, int> ruta => bytes
     */
    public function sueltos(array $disco): array
    {
        $usadas = [];
        foreach ($this->fetchAll('SELECT archivo, miniatura FROM galeria_imagenes') as $f) {
            $usadas[$f['archivo']] = true;
            $usadas[$f['miniatura'] ?? ''] = true;
        }

        // Alguien pudo pegar la dirección de una foto en una página, un aviso o
        // la configuración: se busca en todas las columnas de texto de la base.
        $columnas = $this->fetchAll(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME NOT IN ('galeria_imagenes', 'auditoria')
                AND DATA_TYPE IN ('char', 'varchar', 'text', 'mediumtext', 'longtext', 'json')"
        );
        $textos = '';
        foreach ($columnas as $col) {
            $textos .= implode("\n", array_column($this->fetchAll(
                "SELECT `{$col['c']}` AS v FROM `{$col['t']}` WHERE `{$col['c']}` LIKE '%uploads/galeria/%'"
            ), 'v')) . "\n";
        }

        $sueltos = [];
        foreach ($disco as $ruta => [$bytes, $fecha]) {
            if (!isset($usadas[$ruta]) && !str_contains($textos, $ruta) && $fecha < time() - self::GRACIA_SUELTO) {
                $sueltos[$ruta] = $bytes;
            }
        }
        ksort($sueltos);
        return $sueltos;
    }
}
