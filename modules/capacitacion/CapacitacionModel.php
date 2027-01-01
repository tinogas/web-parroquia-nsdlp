<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * CapacitacionModel — La lista de videos de Capacitación: su título, de qué
 * trata y su liga.
 */
class CapacitacionModel extends Model
{
    public function todos(bool $soloActivos = false): array
    {
        return $this->fetchAll(
            'SELECT * FROM capacitacion ' . ($soloActivos ? 'WHERE activo = 1 ' : '') . 'ORDER BY orden, id'
        );
    }

    public function porId(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM capacitacion WHERE id = :id', [':id' => $id]);
    }

    /** Guarda uno; con id 0 lo agrega al final. Devuelve su id. */
    public function guardar(int $id, array $datos): int
    {
        $p = [
            ':titulo' => $datos['titulo'],
            ':descripcion' => $datos['descripcion'],
            ':video' => $datos['video_url'],
            ':activo' => $datos['activo'],
        ];
        if ($id > 0) {
            $this->execute(
                'UPDATE capacitacion SET titulo = :titulo, descripcion = :descripcion,
                        video_url = :video, activo = :activo WHERE id = :id',
                $p + [':id' => $id]
            );
            return $id;
        }
        $p[':orden'] = (int) $this->fetchColumn('SELECT COALESCE(MAX(orden), 0) + 10 FROM capacitacion');
        $this->execute(
            'INSERT INTO capacitacion (orden, titulo, descripcion, video_url, activo)
             VALUES (:orden, :titulo, :descripcion, :video, :activo)',
            $p
        );
        return $this->lastInsertId();
    }

    public function guardarVideo(int $id, ?string $url): void
    {
        $this->execute('UPDATE capacitacion SET video_url = :v WHERE id = :id', [':v' => $url, ':id' => $id]);
    }

    /** Lo cambia de lugar con su vecino y renumera de diez en diez. */
    public function mover(int $id, int $paso): void
    {
        $ids = array_map('intval', array_column($this->todos(), 'id'));
        $i   = array_search($id, $ids, true);
        if ($i === false || !isset($ids[$i + $paso])) {
            return;
        }
        [$ids[$i], $ids[$i + $paso]] = [$ids[$i + $paso], $ids[$i]];

        $this->beginTransaction();
        foreach ($ids as $n => $cada) {
            $this->execute('UPDATE capacitacion SET orden = :o WHERE id = :id', [':o' => ($n + 1) * 10, ':id' => $cada]);
        }
        $this->commit();
    }

    public function eliminar(int $id): void
    {
        $this->execute('DELETE FROM capacitacion WHERE id = :id', [':id' => $id]);
    }
}
