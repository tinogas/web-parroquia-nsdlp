<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * CefycapModel — La escuela CEFyCAP: maestros, alumnos, grados y materias,
 * ciclos, inscripciones y calificaciones.
 *
 * Todas las consultas de lectura de un registro piden la pastoral: así un id
 * de otra escuela o inventado no devuelve nada.
 */
class CefycapModel extends Model
{
    /** Lo que dura cada curso. */
    public const DURACION_MESES = 6;

    /** clave => nombre, de mayor a menor. */
    public const CALIFICACIONES = [
        'E'  => 'Excelente',
        'MB' => 'Muy bien',
        'B'  => 'Bien',
        'R'  => 'Regular',
        'NA' => 'No acreditado',
    ];

    public function pastoralId(): ?int
    {
        return $this->fetchColumn(
            'SELECT id FROM pastorales WHERE slug = :slug',
            [':slug' => PASTORAL_CEFYCAP]
        ) ?: null;
    }

    // ── Maestros ────────────────────────────────────────────────────────

    public function maestros(int $pastoralId): array
    {
        return $this->fetchAll(
            'SELECT * FROM cefycap_maestros WHERE pastoral_id = :p ORDER BY nombre',
            [':p' => $pastoralId]
        );
    }

    public function maestro(int $id, int $pastoralId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM cefycap_maestros WHERE id = :id AND pastoral_id = :p',
            [':id' => $id, ':p' => $pastoralId]
        );
    }

    /** maestro_id => ['Materia (Grado)', …] de los ciclos vigentes. */
    public function materiasPorMaestro(int $pastoralId): array
    {
        $porMaestro = [];
        foreach ($this->fetchAll(
            'SELECT pm.maestro_id, m.nombre AS materia, g.nombre AS grado
               FROM cefycap_periodo_materias pm
               JOIN cefycap_periodos p ON p.id = pm.periodo_id AND p.activo = 1
               JOIN cefycap_materias m ON m.id = pm.materia_id
               JOIN cefycap_grados g ON g.id = m.grado_id
              WHERE p.pastoral_id = :p
              ORDER BY g.orden, g.nombre, m.orden, m.nombre',
            [':p' => $pastoralId]
        ) as $f) {
            $porMaestro[(int) $f['maestro_id']][] = $f['materia'] . ' (' . $f['grado'] . ')';
        }
        return $porMaestro;
    }

    /** Guarda (id > 0) o crea un maestro; devuelve su id. */
    public function guardarMaestro(int $id, int $pastoralId, array $d): int
    {
        $params = [
            ':p'        => $pastoralId,
            ':persona'  => $d['persona_id'],
            ':nombre'   => $d['nombre'],
            ':telefono' => $d['telefono'],
            ':email'    => $d['email'],
            ':activo'   => $d['activo'],
        ];
        if ($id) {
            $this->execute(
                'UPDATE cefycap_maestros SET persona_id = :persona, nombre = :nombre, telefono = :telefono,
                        email = :email, activo = :activo WHERE id = :id AND pastoral_id = :p',
                $params + [':id' => $id]
            );
            return $id;
        }
        $this->execute(
            'INSERT INTO cefycap_maestros (pastoral_id, persona_id, nombre, telefono, email, activo)
             VALUES (:p, :persona, :nombre, :telefono, :email, :activo)',
            $params
        );
        return $this->lastInsertId();
    }

    public function maestroTieneMaterias(int $id): bool
    {
        return (bool) $this->fetchColumn('SELECT 1 FROM cefycap_periodo_materias WHERE maestro_id = :id LIMIT 1', [':id' => $id]);
    }

    public function eliminarMaestro(int $id): void
    {
        $this->execute('DELETE FROM cefycap_maestros WHERE id = :id', [':id' => $id]);
    }

    // ── Alumnos ─────────────────────────────────────────────────────────

    public function alumnos(int $pastoralId): array
    {
        return $this->fetchAll(
            'SELECT * FROM cefycap_alumnos WHERE pastoral_id = :p ORDER BY nombre',
            [':p' => $pastoralId]
        );
    }

    public function alumno(int $id, int $pastoralId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM cefycap_alumnos WHERE id = :id AND pastoral_id = :p',
            [':id' => $id, ':p' => $pastoralId]
        );
    }

    /** alumno_id => sus inscripciones (una boleta por cada una), la más reciente primero. */
    public function boletasPorAlumno(int $pastoralId): array
    {
        $porAlumno = [];
        foreach ($this->fetchAll(
            'SELECT i.id, i.alumno_id, p.nombre AS periodo, g.nombre AS grado
               FROM cefycap_inscripciones i
               JOIN cefycap_periodos p ON p.id = i.periodo_id
               JOIN cefycap_grados g ON g.id = i.grado_id
              WHERE p.pastoral_id = :p
              ORDER BY p.fecha_inicio DESC, g.orden, g.nombre',
            [':p' => $pastoralId]
        ) as $f) {
            $porAlumno[(int) $f['alumno_id']][] = $f;
        }
        return $porAlumno;
    }

    public function guardarAlumno(int $id, int $pastoralId, array $d): int
    {
        $params = [
            ':p'        => $pastoralId,
            ':nombre'   => $d['nombre'],
            ':telefono' => $d['telefono'],
            ':email'    => $d['email'],
            ':activo'   => $d['activo'],
        ];
        if ($id) {
            $this->execute(
                'UPDATE cefycap_alumnos SET nombre = :nombre, telefono = :telefono, email = :email, activo = :activo
                  WHERE id = :id AND pastoral_id = :p',
                $params + [':id' => $id]
            );
            return $id;
        }
        $this->execute(
            'INSERT INTO cefycap_alumnos (pastoral_id, nombre, telefono, email, activo)
             VALUES (:p, :nombre, :telefono, :email, :activo)',
            $params
        );
        return $this->lastInsertId();
    }

    public function alumnoTieneCalificaciones(int $id): bool
    {
        return (bool) $this->fetchColumn(
            'SELECT 1 FROM cefycap_calificaciones c JOIN cefycap_inscripciones i ON i.id = c.inscripcion_id
              WHERE i.alumno_id = :id AND c.calificacion IS NOT NULL LIMIT 1',
            [':id' => $id]
        );
    }

    public function eliminarAlumno(int $id): void
    {
        $this->execute('DELETE FROM cefycap_alumnos WHERE id = :id', [':id' => $id]);
    }

    // ── Grados y materias ───────────────────────────────────────────────

    /** Los grados en su orden, cada uno con sus materias en 'materias'. */
    public function plan(int $pastoralId): array
    {
        $grados = [];
        foreach ($this->fetchAll(
            'SELECT * FROM cefycap_grados WHERE pastoral_id = :p ORDER BY orden, nombre',
            [':p' => $pastoralId]
        ) as $g) {
            $grados[(int) $g['id']] = $g + ['materias' => []];
        }
        foreach ($this->fetchAll(
            'SELECT m.* FROM cefycap_materias m JOIN cefycap_grados g ON g.id = m.grado_id
              WHERE g.pastoral_id = :p ORDER BY m.orden, m.nombre',
            [':p' => $pastoralId]
        ) as $m) {
            $grados[(int) $m['grado_id']]['materias'][] = $m;
        }
        return $grados;
    }

    public function grado(int $id, int $pastoralId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM cefycap_grados WHERE id = :id AND pastoral_id = :p',
            [':id' => $id, ':p' => $pastoralId]
        );
    }

    public function guardarGrado(int $id, int $pastoralId, string $nombre, int $orden): int
    {
        if ($id) {
            $this->execute(
                'UPDATE cefycap_grados SET nombre = :n, orden = :o WHERE id = :id AND pastoral_id = :p',
                [':n' => $nombre, ':o' => $orden, ':id' => $id, ':p' => $pastoralId]
            );
            return $id;
        }
        $this->execute(
            'INSERT INTO cefycap_grados (pastoral_id, nombre, orden) VALUES (:p, :n, :o)',
            [':p' => $pastoralId, ':n' => $nombre, ':o' => $orden]
        );
        return $this->lastInsertId();
    }

    /** Un grado con materias o con alumnos inscritos no se borra. */
    public function gradoEnUso(int $id): bool
    {
        return (bool) $this->fetchColumn(
            'SELECT EXISTS(SELECT 1 FROM cefycap_materias WHERE grado_id = :a)
                 OR EXISTS(SELECT 1 FROM cefycap_inscripciones WHERE grado_id = :b)',
            [':a' => $id, ':b' => $id]
        );
    }

    public function eliminarGrado(int $id): void
    {
        $this->execute('DELETE FROM cefycap_grados WHERE id = :id', [':id' => $id]);
    }

    public function materia(int $id, int $pastoralId): ?array
    {
        return $this->fetchOne(
            'SELECT m.*, g.nombre AS grado FROM cefycap_materias m JOIN cefycap_grados g ON g.id = m.grado_id
              WHERE m.id = :id AND g.pastoral_id = :p',
            [':id' => $id, ':p' => $pastoralId]
        );
    }

    /**
     * Guarda o crea una materia. La nueva se agrega también a quienes ya están
     * inscritos en ese grado en un ciclo vigente.
     */
    public function guardarMateria(int $id, int $gradoId, string $nombre, int $orden, int $activo): int
    {
        if ($id) {
            $this->execute(
                'UPDATE cefycap_materias SET nombre = :n, orden = :o, activo = :a WHERE id = :id',
                [':n' => $nombre, ':o' => $orden, ':a' => $activo, ':id' => $id]
            );
            return $id;
        }
        $this->execute(
            'INSERT INTO cefycap_materias (grado_id, nombre, orden, activo) VALUES (:g, :n, :o, :a)',
            [':g' => $gradoId, ':n' => $nombre, ':o' => $orden, ':a' => $activo]
        );
        $id = $this->lastInsertId();
        if ($activo) {
            $this->execute(
                'INSERT INTO cefycap_calificaciones (inscripcion_id, materia_id)
                 SELECT i.id, :m FROM cefycap_inscripciones i
                   JOIN cefycap_periodos p ON p.id = i.periodo_id
                  WHERE i.grado_id = :g AND p.activo = 1',
                [':m' => $id, ':g' => $gradoId]
            );
        }
        return $id;
    }

    public function materiaTieneCalificaciones(int $id): bool
    {
        return (bool) $this->fetchColumn(
            'SELECT 1 FROM cefycap_calificaciones WHERE materia_id = :id AND calificacion IS NOT NULL LIMIT 1',
            [':id' => $id]
        );
    }

    /** Solo se llama si no tiene calificaciones: se quita de las boletas y se borra. */
    public function eliminarMateria(int $id): void
    {
        $this->execute('DELETE FROM cefycap_calificaciones WHERE materia_id = :id AND calificacion IS NULL', [':id' => $id]);
        $this->execute('DELETE FROM cefycap_materias WHERE id = :id', [':id' => $id]);
    }

    // ── Ciclos ──────────────────────────────────────────────────────────

    /** El término de un curso que empieza ese día, o '' si la fecha no sirve. */
    public static function terminoDe(string $inicio): string
    {
        $fecha = DateTimeImmutable::createFromFormat('!Y-m-d', $inicio);
        if (!$fecha) {
            return '';
        }
        $mes = $fecha->modify('first day of this month')->modify('+' . self::DURACION_MESES . ' months');
        $dia = min((int) $fecha->format('j'), (int) $mes->format('t'));
        return $mes->setDate((int) $mes->format('Y'), (int) $mes->format('n'), $dia)->modify('-1 day')->format('Y-m-d');
    }

    public function periodos(int $pastoralId): array
    {
        return $this->fetchAll(
            'SELECT p.*, (SELECT COUNT(DISTINCT alumno_id) FROM cefycap_inscripciones i WHERE i.periodo_id = p.id) AS alumnos
               FROM cefycap_periodos p WHERE p.pastoral_id = :p ORDER BY p.fecha_inicio DESC',
            [':p' => $pastoralId]
        );
    }

    public function periodo(int $id, int $pastoralId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM cefycap_periodos WHERE id = :id AND pastoral_id = :p',
            [':id' => $id, ':p' => $pastoralId]
        );
    }

    public function guardarPeriodo(int $id, int $pastoralId, array $d): int
    {
        $params = [
            ':p'      => $pastoralId,
            ':n'      => $d['nombre'],
            ':ini'    => $d['fecha_inicio'],
            ':fin'    => $d['fecha_fin'],
            ':activo' => $d['activo'],
        ];
        if ($id) {
            $this->execute(
                'UPDATE cefycap_periodos SET nombre = :n, fecha_inicio = :ini, fecha_fin = :fin, activo = :activo
                  WHERE id = :id AND pastoral_id = :p',
                $params + [':id' => $id]
            );
            return $id;
        }
        $this->execute(
            'INSERT INTO cefycap_periodos (pastoral_id, nombre, fecha_inicio, fecha_fin, activo)
             VALUES (:p, :n, :ini, :fin, :activo)',
            $params
        );
        return $this->lastInsertId();
    }

    public function periodoTieneCalificaciones(int $id): bool
    {
        return (bool) $this->fetchColumn(
            'SELECT 1 FROM cefycap_calificaciones c JOIN cefycap_inscripciones i ON i.id = c.inscripcion_id
              WHERE i.periodo_id = :id AND c.calificacion IS NOT NULL LIMIT 1',
            [':id' => $id]
        );
    }

    public function eliminarPeriodo(int $id): void
    {
        $this->execute('DELETE FROM cefycap_periodos WHERE id = :id', [':id' => $id]);
    }

    /** materia_id => maestro_id de ese ciclo. */
    public function maestrosDelPeriodo(int $periodoId): array
    {
        $mapa = [];
        foreach ($this->fetchAll(
            'SELECT materia_id, maestro_id FROM cefycap_periodo_materias WHERE periodo_id = :p',
            [':p' => $periodoId]
        ) as $f) {
            $mapa[(int) $f['materia_id']] = (int) $f['maestro_id'];
        }
        return $mapa;
    }

    public function asignarMaestro(int $periodoId, int $materiaId, ?int $maestroId): void
    {
        if ($maestroId === null) {
            $this->execute(
                'DELETE FROM cefycap_periodo_materias WHERE periodo_id = :p AND materia_id = :m',
                [':p' => $periodoId, ':m' => $materiaId]
            );
            return;
        }
        $this->execute(
            'INSERT INTO cefycap_periodo_materias (periodo_id, materia_id, maestro_id) VALUES (:p, :m, :a)
             ON DUPLICATE KEY UPDATE maestro_id = VALUES(maestro_id)',
            [':p' => $periodoId, ':m' => $materiaId, ':a' => $maestroId]
        );
    }

    // ── Inscripciones ───────────────────────────────────────────────────

    /** grado_id => sus inscritos en ese ciclo, con cuántas materias llevan y cuántas ya tienen calificación. */
    public function inscritos(int $periodoId): array
    {
        $porGrado = [];
        foreach ($this->fetchAll(
            'SELECT i.id, i.grado_id, i.alumno_id, a.nombre,
                    COUNT(c.materia_id) AS materias, COUNT(c.calificacion) AS calificadas
               FROM cefycap_inscripciones i
               JOIN cefycap_alumnos a ON a.id = i.alumno_id
               LEFT JOIN cefycap_calificaciones c ON c.inscripcion_id = i.id
              WHERE i.periodo_id = :p
              GROUP BY i.id, i.grado_id, i.alumno_id, a.nombre
              ORDER BY a.nombre',
            [':p' => $periodoId]
        ) as $f) {
            $porGrado[(int) $f['grado_id']][] = $f;
        }
        return $porGrado;
    }

    /**
     * Inscribe a varios alumnos en un grado; cada uno recibe las materias
     * activas del grado. Quien ya estaba no cambia. Devuelve cuántos entraron.
     */
    public function inscribir(int $periodoId, int $gradoId, array $alumnoIds): int
    {
        $nuevos = 0;
        $this->beginTransaction();
        foreach (array_unique($alumnoIds) as $alumnoId) {
            $ya = $this->fetchColumn(
                'SELECT 1 FROM cefycap_inscripciones WHERE periodo_id = :p AND alumno_id = :a AND grado_id = :g',
                [':p' => $periodoId, ':a' => $alumnoId, ':g' => $gradoId]
            );
            if ($ya) {
                continue;
            }
            $this->execute(
                'INSERT INTO cefycap_inscripciones (periodo_id, alumno_id, grado_id) VALUES (:p, :a, :g)',
                [':p' => $periodoId, ':a' => $alumnoId, ':g' => $gradoId]
            );
            $this->execute(
                'INSERT INTO cefycap_calificaciones (inscripcion_id, materia_id)
                 SELECT :i, id FROM cefycap_materias WHERE grado_id = :g AND activo = 1',
                [':i' => $this->lastInsertId(), ':g' => $gradoId]
            );
            $nuevos++;
        }
        $this->commit();
        return $nuevos;
    }

    public function inscripcion(int $id, int $pastoralId): ?array
    {
        return $this->fetchOne(
            'SELECT i.*, a.nombre AS alumno, g.nombre AS grado, p.nombre AS periodo
               FROM cefycap_inscripciones i
               JOIN cefycap_alumnos a ON a.id = i.alumno_id
               JOIN cefycap_grados g ON g.id = i.grado_id
               JOIN cefycap_periodos p ON p.id = i.periodo_id
              WHERE i.id = :id AND p.pastoral_id = :p',
            [':id' => $id, ':p' => $pastoralId]
        );
    }

    public function eliminarInscripcion(int $id): void
    {
        $this->execute('DELETE FROM cefycap_inscripciones WHERE id = :id', [':id' => $id]);
    }

    // ── Calificaciones ──────────────────────────────────────────────────

    /** Los renglones de una boleta: materia, maestro del ciclo y calificación. */
    public function renglonesBoleta(int $inscripcionId): array
    {
        return $this->fetchAll(
            'SELECT c.materia_id, c.calificacion, m.nombre AS materia, m.grado_id, g.nombre AS grado,
                    mt.nombre AS maestro
               FROM cefycap_calificaciones c
               JOIN cefycap_inscripciones i ON i.id = c.inscripcion_id
               JOIN cefycap_materias m ON m.id = c.materia_id
               JOIN cefycap_grados g ON g.id = m.grado_id
               LEFT JOIN cefycap_periodo_materias pm ON pm.periodo_id = i.periodo_id AND pm.materia_id = c.materia_id
               LEFT JOIN cefycap_maestros mt ON mt.id = pm.maestro_id
              WHERE c.inscripcion_id = :id
              ORDER BY g.orden, m.orden, m.nombre',
            [':id' => $inscripcionId]
        );
    }

    public function calificar(int $inscripcionId, int $materiaId, ?string $calificacion): void
    {
        $this->execute(
            'UPDATE cefycap_calificaciones SET calificacion = :c WHERE inscripcion_id = :i AND materia_id = :m',
            [':c' => $calificacion, ':i' => $inscripcionId, ':m' => $materiaId]
        );
    }

    public function guardarObservaciones(int $inscripcionId, ?string $texto): void
    {
        $this->execute(
            'UPDATE cefycap_inscripciones SET observaciones = :o WHERE id = :id',
            [':o' => $texto, ':id' => $inscripcionId]
        );
    }

    public function agregarMateria(int $inscripcionId, int $materiaId): void
    {
        $this->execute(
            'INSERT IGNORE INTO cefycap_calificaciones (inscripcion_id, materia_id) VALUES (:i, :m)',
            [':i' => $inscripcionId, ':m' => $materiaId]
        );
    }

    public function quitarMateria(int $inscripcionId, int $materiaId): void
    {
        $this->execute(
            'DELETE FROM cefycap_calificaciones WHERE inscripcion_id = :i AND materia_id = :m',
            [':i' => $inscripcionId, ':m' => $materiaId]
        );
    }

    /** Quienes llevan una materia en un ciclo, para calificarlos de una vez. */
    public function alumnosDeMateria(int $periodoId, int $materiaId): array
    {
        return $this->fetchAll(
            'SELECT i.id AS inscripcion_id, a.nombre, c.calificacion
               FROM cefycap_calificaciones c
               JOIN cefycap_inscripciones i ON i.id = c.inscripcion_id
               JOIN cefycap_alumnos a ON a.id = i.alumno_id
              WHERE i.periodo_id = :p AND c.materia_id = :m
              ORDER BY a.nombre',
            [':p' => $periodoId, ':m' => $materiaId]
        );
    }
}
