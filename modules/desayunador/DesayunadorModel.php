<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * DesayunadorModel — Equipos que llevan el desayuno al catecismo de San Pío y
 * el calendario de sábados. Todo se lee filtrado por la pastoral del módulo.
 */
class DesayunadorModel extends Model
{
    public function pastoralId(): ?int
    {
        $fila = $this->fetchOne('SELECT id FROM pastorales WHERE slug = :slug', [':slug' => PASTORAL_DESAYUNADOR]);
        return $fila ? (int) $fila['id'] : null;
    }

    // ── Equipos ─────────────────────────────────────────────────────────

    /** Todos los equipos, en el orden en que rotan. */
    public function equipos(int $pastoralId): array
    {
        return $this->fetchAll(
            'SELECT id, nombre, orden, activo FROM desayunador_equipos
              WHERE pastoral_id = :p ORDER BY orden, nombre, id',
            [':p' => $pastoralId]
        );
    }

    public function equipo(int $id, int $pastoralId): ?array
    {
        return $this->fetchOne(
            'SELECT id, nombre, orden, activo FROM desayunador_equipos WHERE id = :id AND pastoral_id = :p',
            [':id' => $id, ':p' => $pastoralId]
        ) ?: null;
    }

    /** equipo_id → [['id' => persona, 'nombre' => …], …], solo fichas activas. */
    public function integrantes(int $pastoralId): array
    {
        $filas = $this->fetchAll(
            'SELECT i.equipo_id, pe.id, pe.nombre
               FROM desayunador_integrantes i
               JOIN desayunador_equipos e ON e.id = i.equipo_id
               JOIN personas pe ON pe.id = i.persona_id
              WHERE e.pastoral_id = :p AND pe.activo = 1
              ORDER BY pe.nombre',
            [':p' => $pastoralId]
        );
        $porEquipo = [];
        foreach ($filas as $f) {
            $porEquipo[(int) $f['equipo_id']][] = $f;
        }
        return $porEquipo;
    }

    /** El equipo pastoral activo, primero quienes ya están en esta pastoral. */
    public function candidatos(int $pastoralId): array
    {
        return $this->fetchAll(
            'SELECT pe.id, pe.nombre, pp.persona_id IS NOT NULL AS de_la_pastoral
               FROM personas pe
               LEFT JOIN persona_pastorales pp ON pp.persona_id = pe.id AND pp.pastoral_id = :p
              WHERE pe.activo = 1
              ORDER BY de_la_pastoral DESC, pe.nombre',
            [':p' => $pastoralId]
        );
    }

    /** Crea o actualiza el equipo con su lista de integrantes; devuelve su id. */
    public function guardarEquipo(int $id, int $pastoralId, string $nombre, int $activo, array $personaIds): int
    {
        if ($id) {
            $this->execute(
                'UPDATE desayunador_equipos SET nombre = :n, activo = :a WHERE id = :id AND pastoral_id = :p',
                [':n' => $nombre, ':a' => $activo, ':id' => $id, ':p' => $pastoralId]
            );
        } else {
            $orden = $this->fetchOne(
                'SELECT COALESCE(MAX(orden), 0) + 1 AS orden FROM desayunador_equipos WHERE pastoral_id = :p',
                [':p' => $pastoralId]
            );
            $this->execute(
                'INSERT INTO desayunador_equipos (pastoral_id, nombre, orden, activo) VALUES (:p, :n, :o, :a)',
                [':p' => $pastoralId, ':n' => $nombre, ':o' => (int) $orden['orden'], ':a' => $activo]
            );
            $id = (int) Database::getInstance()->lastInsertId();
        }

        $this->execute('DELETE FROM desayunador_integrantes WHERE equipo_id = :e', [':e' => $id]);
        foreach ($personaIds as $personaId) {
            // INSERT … SELECT: un id que no sea de una ficha activa no entra.
            $this->execute(
                'INSERT IGNORE INTO desayunador_integrantes (equipo_id, persona_id)
                 SELECT :e, id FROM personas WHERE id = :pe AND activo = 1',
                [':e' => $id, ':pe' => (int) $personaId]
            );
        }
        return $id;
    }

    /** Sube (-1) o baja (+1) un equipo en el orden de la rotación. */
    public function moverEquipo(int $id, int $pastoralId, int $paso): void
    {
        $ids = array_map('intval', array_column($this->equipos($pastoralId), 'id'));
        $de  = array_search($id, $ids, true);
        $a   = $de === false ? -1 : $de + $paso;
        if ($de === false || $a < 0 || $a >= count($ids)) {
            return;
        }
        [$ids[$de], $ids[$a]] = [$ids[$a], $ids[$de]];
        // Se renumeran todos: así no quedan huecos ni empates.
        foreach ($ids as $i => $equipoId) {
            $this->execute('UPDATE desayunador_equipos SET orden = :o WHERE id = :id', [':o' => $i + 1, ':id' => $equipoId]);
        }
    }

    public function equipoTieneSabados(int $id): bool
    {
        return (bool) $this->fetchOne('SELECT 1 FROM desayunador_turnos WHERE equipo_id = :e LIMIT 1', [':e' => $id]);
    }

    public function eliminarEquipo(int $id): void
    {
        $this->execute('DELETE FROM desayunador_equipos WHERE id = :id', [':id' => $id]);
    }

    // ── Calendario ──────────────────────────────────────────────────────

    public function turnos(int $pastoralId, string $desde, string $hasta = '9999-12-31'): array
    {
        return $this->fetchAll(
            'SELECT t.id, t.fecha, t.equipo_id, t.nota, e.nombre AS equipo
               FROM desayunador_turnos t
               LEFT JOIN desayunador_equipos e ON e.id = t.equipo_id
              WHERE t.pastoral_id = :p AND t.fecha BETWEEN :d AND :h
              ORDER BY t.fecha',
            [':p' => $pastoralId, ':d' => $desde, ':h' => $hasta]
        );
    }

    public function turno(int $id, int $pastoralId): ?array
    {
        return $this->fetchOne(
            'SELECT id, fecha, equipo_id, nota FROM desayunador_turnos WHERE id = :id AND pastoral_id = :p',
            [':id' => $id, ':p' => $pastoralId]
        ) ?: null;
    }

    /** El equipo del último sábado con equipo antes de $fecha, o null. */
    public function ultimoEquipoAntesDe(int $pastoralId, string $fecha): ?int
    {
        $fila = $this->fetchOne(
            'SELECT equipo_id FROM desayunador_turnos
              WHERE pastoral_id = :p AND fecha < :f AND equipo_id IS NOT NULL
              ORDER BY fecha DESC LIMIT 1',
            [':p' => $pastoralId, ':f' => $fecha]
        );
        return $fila ? (int) $fila['equipo_id'] : null;
    }

    public function ponerTurno(int $pastoralId, string $fecha, ?int $equipoId, ?string $nota = null): void
    {
        $this->execute(
            'INSERT INTO desayunador_turnos (pastoral_id, fecha, equipo_id, nota) VALUES (:p, :f, :e, :n)
             ON DUPLICATE KEY UPDATE equipo_id = VALUES(equipo_id), nota = VALUES(nota)',
            [':p' => $pastoralId, ':f' => $fecha, ':e' => $equipoId, ':n' => $nota]
        );
    }

    public function actualizarTurno(int $id, ?int $equipoId, ?string $nota): void
    {
        $this->execute(
            'UPDATE desayunador_turnos SET equipo_id = :e, nota = :n WHERE id = :id',
            [':e' => $equipoId, ':n' => $nota, ':id' => $id]
        );
    }

    public function eliminarTurno(int $id): void
    {
        $this->execute('DELETE FROM desayunador_turnos WHERE id = :id', [':id' => $id]);
    }
}
