<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * GaleriaModel — Álbumes de fotografías.
 *
 * Una foto llega al sitio solo si se cumplen las tres cosas a la vez:
 *   - su álbum está publicado (lo decide quien coordina),
 *   - consta la autorización de uso de las personas (autorizacion_imagen), y
 *   - la autorizó el administrador (autorizado).
 * Ver docs/PRIVACIDAD.md
 */
class GaleriaModel extends Model
{
    /** Condición de una foto visible en el sitio, para el alias f. */
    private const VISIBLE = 'f.autorizado = 1 AND f.autorizacion_imagen = 1';

    /** Condición de una foto que espera al administrador, para el alias f. */
    private const PENDIENTE = 'f.autorizado = 0 AND f.motivo_rechazo IS NULL AND f.autorizacion_imagen = 1';

    // ── Panel ───────────────────────────────────────────────────────────

    public function albumes(int $pagina, string $filtro = 'todos', ?array $pastoralesPermitidas = null): array
    {
        $condiciones = [];
        $params      = [];

        if ($filtro === 'publicados') {
            $condiciones[] = 'a.publicado = 1';
        } elseif ($filtro === 'sin_publicar') {
            $condiciones[] = 'a.publicado = 0';
        } elseif ($filtro === 'pendientes') {
            $condiciones[] = 'EXISTS (SELECT 1 FROM galeria_imagenes f WHERE f.album_id = a.id AND ' . self::PENDIENTE . ')';
        }

        [$condicionPastoral, $paramsPastoral] = $this->condicionAlcance($pastoralesPermitidas, 'a.pastoral_id');
        if ($condicionPastoral !== '') {
            $condiciones[] = $condicionPastoral;
            $params += $paramsPastoral;
        }

        $where = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';

        return $this->paginar(
            'SELECT a.*, p.nombre AS pastoral_nombre,
                    (SELECT COUNT(*) FROM galeria_imagenes f WHERE f.album_id = a.id) AS total,
                    (SELECT COUNT(*) FROM galeria_imagenes f WHERE f.album_id = a.id AND ' . self::PENDIENTE . ') AS pendientes,
                    (SELECT COUNT(*) FROM galeria_imagenes f
                      WHERE f.album_id = a.id AND f.motivo_rechazo IS NOT NULL) AS rechazadas,
                    (SELECT COALESCE(f.miniatura, f.archivo) FROM galeria_imagenes f
                      WHERE f.album_id = a.id ORDER BY (f.id = a.portada_id) DESC, f.orden, f.id LIMIT 1) AS portada
               FROM galeria_albumes a
               LEFT JOIN pastorales p ON p.id = a.pastoral_id
               ' . $where . '
              ORDER BY a.fecha DESC, a.id DESC',
            $params,
            $pagina,
            24
        );
    }

    /** Fotos que esperan autorización en toda la galería. */
    public function pendientesTotal(): int
    {
        return (int) $this->fetchColumn('SELECT COUNT(*) FROM galeria_imagenes f WHERE ' . self::PENDIENTE);
    }

    /** Los álbumes con fotos por autorizar, para la campanita del administrador. */
    public function albumesConPendientes(int $limite): array
    {
        return $this->fetchAll(
            'SELECT a.id, a.titulo, p.nombre AS pastoral_nombre, COUNT(*) AS pendientes
               FROM galeria_imagenes f
               JOIN galeria_albumes a ON a.id = f.album_id
               LEFT JOIN pastorales p ON p.id = a.pastoral_id
              WHERE ' . self::PENDIENTE . '
              GROUP BY a.id, a.titulo, p.nombre
              ORDER BY MAX(f.id) DESC
              LIMIT ' . max(1, $limite)
        );
    }

    public function albumPorId(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT a.*, p.nombre AS pastoral_nombre
               FROM galeria_albumes a
               LEFT JOIN pastorales p ON p.id = a.pastoral_id
              WHERE a.id = :id',
            [':id' => $id]
        );
    }

    public function crearAlbum(array $datos): int
    {
        $this->execute(
            'INSERT INTO galeria_albumes (titulo, slug, descripcion, fecha, pastoral_id, usuario_id, liga_facebook)
             VALUES (:titulo, :slug, :descripcion, :fecha, :pastoral, :usuario, :liga)',
            [
                ':titulo'      => $datos['titulo'],
                ':slug'        => $datos['slug'],
                ':descripcion' => $datos['descripcion'],
                ':fecha'       => $datos['fecha'],
                ':pastoral'    => $datos['pastoral_id'],
                ':usuario'     => $datos['usuario_id'],
                ':liga'        => $datos['liga_facebook'],
            ]
        );
        return $this->lastInsertId();
    }

    /** El slug no se toca: cambiarlo rompería las ligas ya compartidas. */
    public function actualizarAlbum(int $id, array $datos): void
    {
        $this->beginTransaction();
        try {
            $this->execute(
                'UPDATE galeria_albumes
                    SET titulo = :titulo, descripcion = :descripcion, fecha = :fecha, pastoral_id = :pastoral,
                        liga_facebook = :liga
                  WHERE id = :id',
                [
                    ':titulo'      => $datos['titulo'],
                    ':descripcion' => $datos['descripcion'],
                    ':fecha'       => $datos['fecha'],
                    ':pastoral'    => $datos['pastoral_id'],
                    ':liga'        => $datos['liga_facebook'],
                    ':id'          => $id,
                ]
            );
            // Las fotos llevan la pastoral de su álbum.
            $this->execute(
                'UPDATE galeria_imagenes SET pastoral_id = :pastoral WHERE album_id = :id',
                [':pastoral' => $datos['pastoral_id'], ':id' => $id]
            );
            $this->commit();
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function publicarAlbum(int $id, bool $publicado): void
    {
        $this->execute(
            'UPDATE galeria_albumes SET publicado = :publicado WHERE id = :id',
            [':publicado' => $publicado ? 1 : 0, ':id' => $id]
        );
    }

    public function ponerPortada(int $albumId, int $fotoId): void
    {
        $this->execute(
            'UPDATE galeria_albumes SET portada_id = :foto WHERE id = :id',
            [':foto' => $fotoId, ':id' => $albumId]
        );
    }

    /** Las fotos se van con el álbum (FK en cascada); los archivos los borra el controlador. */
    public function eliminarAlbum(int $id): void
    {
        $this->execute('DELETE FROM galeria_albumes WHERE id = :id', [':id' => $id]);
    }

    /** Todas las fotos de un álbum, en el estado que estén. */
    public function fotos(int $albumId): array
    {
        return $this->fetchAll(
            'SELECT f.* FROM galeria_imagenes f WHERE f.album_id = :album ORDER BY f.orden, f.id',
            [':album' => $albumId]
        );
    }

    /**
     * Una foto con la pastoral de su álbum, que es la que manda para saber quién
     * puede tocarla.
     */
    public function fotoPorId(int $id): ?array
    {
        return $this->fetchOne(
            'SELECT f.*, a.pastoral_id AS album_pastoral_id, a.publicado AS album_publicado
               FROM galeria_imagenes f
               JOIN galeria_albumes a ON a.id = f.album_id
              WHERE f.id = :id',
            [':id' => $id]
        );
    }

    /** Toda foto nueva nace pendiente. */
    public function agregarFoto(array $album, string $archivo, ?string $miniatura, int $usuarioId): int
    {
        $this->execute(
            'INSERT INTO galeria_imagenes (album_id, archivo, miniatura, pastoral_id, autorizacion_imagen, usuario_id)
             VALUES (:album, :archivo, :miniatura, :pastoral, 1, :usuario)',
            [
                ':album'     => $album['id'],
                ':archivo'   => $archivo,
                ':miniatura' => $miniatura,
                ':pastoral'  => $album['pastoral_id'],
                ':usuario'   => $usuarioId,
            ]
        );
        return $this->lastInsertId();
    }

    /** @param bool $vuelvePendiente quita la autorización o el rechazo que tuviera */
    public function actualizarFoto(int $id, array $datos, bool $vuelvePendiente): void
    {
        $this->execute(
            'UPDATE galeria_imagenes
                SET titulo = :titulo, alt_texto = :alt, autorizacion_imagen = :autorizacion, orden = :orden'
            . ($vuelvePendiente
                ? ', autorizado = 0, autorizado_por = NULL, autorizado_at = NULL, motivo_rechazo = NULL'
                : '')
            . ' WHERE id = :id',
            [
                ':titulo'       => $datos['titulo'],
                ':alt'          => $datos['alt_texto'],
                ':autorizacion' => $datos['autorizacion_imagen'],
                ':orden'        => $datos['orden'],
                ':id'           => $id,
            ]
        );
    }

    /**
     * Huella del texto de una foto. El botón de autorizar la manda de vuelta:
     * si el texto cambió mientras el administrador revisaba, no se autoriza lo
     * que no llegó a ver.
     */
    public static function huella(array $foto): string
    {
        return md5(($foto['titulo'] ?? '') . "\0" . ($foto['alt_texto'] ?? ''));
    }

    public function autorizar(int $id, int $usuarioId): void
    {
        $this->execute(
            'UPDATE galeria_imagenes
                SET autorizado = 1, autorizado_por = :usuario, autorizado_at = NOW(), motivo_rechazo = NULL
              WHERE id = :id',
            [':usuario' => $usuarioId, ':id' => $id]
        );
    }

    public function rechazar(int $id, string $motivo): void
    {
        $this->execute(
            'UPDATE galeria_imagenes
                SET autorizado = 0, autorizado_por = NULL, autorizado_at = NULL, motivo_rechazo = :motivo,
                    rechazado_at = NOW()
              WHERE id = :id',
            [':motivo' => $motivo, ':id' => $id]
        );
    }

    public function eliminarFoto(int $id): void
    {
        $this->execute('DELETE FROM galeria_imagenes WHERE id = :id', [':id' => $id]);
    }

    // ── Sitio público ───────────────────────────────────────────────────

    /** Columnas y condición comunes: álbum publicado y con algo que enseñar. */
    private function sqlAlbumesPublicos(string $condicionExtra = ''): string
    {
        return 'SELECT a.*, p.nombre AS pastoral_nombre,
                       (SELECT COUNT(*) FROM galeria_imagenes f
                         WHERE f.album_id = a.id AND ' . self::VISIBLE . ') AS fotos,
                       (SELECT COALESCE(f.miniatura, f.archivo) FROM galeria_imagenes f
                         WHERE f.album_id = a.id AND ' . self::VISIBLE . '
                         ORDER BY (f.id = a.portada_id) DESC, f.orden, f.id LIMIT 1) AS portada
                  FROM galeria_albumes a
                  LEFT JOIN pastorales p ON p.id = a.pastoral_id
                 WHERE a.publicado = 1
                   AND EXISTS (SELECT 1 FROM galeria_imagenes f WHERE f.album_id = a.id AND ' . self::VISIBLE . ')
                   ' . $condicionExtra . '
                 ORDER BY a.fecha DESC, a.id DESC';
    }

    public function albumesPublicos(int $pagina): array
    {
        return $this->paginar($this->sqlAlbumesPublicos(), [], $pagina, 12);
    }

    /** Los más nuevos por fecha, para la portada. */
    public function albumesRecientes(int $limite): array
    {
        return $this->fetchAll($this->sqlAlbumesPublicos() . ' LIMIT ' . max(1, $limite));
    }

    public function albumesPublicosDePastoral(int $pastoralId): array
    {
        return $this->fetchAll(
            $this->sqlAlbumesPublicos('AND a.pastoral_id = :pastoral'),
            [':pastoral' => $pastoralId]
        );
    }

    public function albumPublicoPorSlug(string $slug): ?array
    {
        return $this->fetchOne($this->sqlAlbumesPublicos('AND a.slug = :slug'), [':slug' => $slug]);
    }

    public function fotosVisibles(int $albumId): array
    {
        return $this->fetchAll(
            'SELECT f.* FROM galeria_imagenes f
              WHERE f.album_id = :album AND ' . self::VISIBLE . '
              ORDER BY f.orden, f.id',
            [':album' => $albumId]
        );
    }
}
