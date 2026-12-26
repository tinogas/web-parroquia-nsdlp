<?php
require_once BASE_PATH . '/core/Model.php';

/**
 * NotificacionModel — Los avisos de la campanita sobre eventos.
 *
 * Al administrador, cuando se sube un evento (o uno autorizado vuelve a
 * borrador). A quien lo subió y a quien coordina su pastoral, cuando se
 * autoriza y cuando se publica. Nadie recibe aviso de lo que hizo él mismo.
 *
 * Lo que se hace de un golpe —autorizar cincuenta, importar la agenda— deja un
 * solo aviso por pastoral y persona, no uno por evento.
 */
class NotificacionModel extends Model
{
    private const ICONOS = [
        'nuevo'      => 'bi-calendar-plus',
        'revision'   => 'bi-arrow-counterclockwise',
        'autorizado' => 'bi-check-circle',
        'publicado'  => 'bi-globe',
    ];

    public static function icono(string $tipo): string
    {
        return self::ICONOS[$tipo] ?? 'bi-bell';
    }

    /**
     * Avisa de lo que pasó con estos eventos. Si falla, no tumba el guardado:
     * el evento ya quedó, y lo más probable es que falte la migración.
     *
     * @param string $tipo 'nuevo', 'revision', 'autorizado' o 'publicado'
     * @param int[]  $ids
     */
    public function avisar(string $tipo, array $ids, int $actorId): void
    {
        if (!$ids) {
            return;
        }
        try {
            $this->repartir($tipo, $ids, $actorId);
        } catch (PDOException $e) {
            error_log('Notificaciones de eventos: ' . $e->getMessage());
        }
    }

    public function contarSinLeer(int $usuarioId): int
    {
        return (int) $this->fetchColumn(
            'SELECT COUNT(*) FROM notificaciones WHERE usuario_id = :usuario AND leida_at IS NULL',
            [':usuario' => $usuarioId]
        );
    }

    public function sinLeer(int $usuarioId, int $limite): array
    {
        return $this->fetchAll(
            'SELECT * FROM notificaciones WHERE usuario_id = :usuario AND leida_at IS NULL
              ORDER BY id DESC LIMIT ' . max(1, $limite),
            [':usuario' => $usuarioId]
        );
    }

    /** Las últimas, leídas o no, para la página de «todas». */
    public function recientes(int $usuarioId, int $limite = 100): array
    {
        return $this->fetchAll(
            'SELECT * FROM notificaciones WHERE usuario_id = :usuario
              ORDER BY id DESC LIMIT ' . max(1, $limite),
            [':usuario' => $usuarioId]
        );
    }

    /** La notificación, solo si es de esta cuenta. */
    public function de(int $id, int $usuarioId): ?array
    {
        return $this->fetchOne(
            'SELECT * FROM notificaciones WHERE id = :id AND usuario_id = :usuario',
            [':id' => $id, ':usuario' => $usuarioId]
        );
    }

    public function marcarLeida(int $id, int $usuarioId): void
    {
        $this->execute(
            'UPDATE notificaciones SET leida_at = NOW()
              WHERE id = :id AND usuario_id = :usuario AND leida_at IS NULL',
            [':id' => $id, ':usuario' => $usuarioId]
        );
    }

    public function marcarTodas(int $usuarioId): void
    {
        $this->execute(
            'UPDATE notificaciones SET leida_at = NOW() WHERE usuario_id = :usuario AND leida_at IS NULL',
            [':usuario' => $usuarioId]
        );
    }

    private function repartir(string $tipo, array $ids, int $actorId): void
    {
        $marcas = [];
        $params = [];
        foreach (array_values($ids) as $i => $id) {
            $marcas[]        = ":e{$i}";
            $params[":e{$i}"] = (int) $id;
        }
        $eventos = $this->fetchAll(
            'SELECT e.id, e.titulo, e.fecha_inicio, e.todo_el_dia, e.pastoral_id, e.centro_id,
                    e.usuario_id, p.nombre AS pastoral_nombre
               FROM eventos e LEFT JOIN pastorales p ON p.id = e.pastoral_id
              WHERE e.id IN (' . implode(',', $marcas) . ')
              ORDER BY e.fecha_inicio',
            $params
        );

        // Al administrador se le avisa de lo que hay que revisar; a la
        // pastoral, de lo que se resolvió.
        $paraAdmin = in_array($tipo, ['nuevo', 'revision'], true);
        $admins    = $paraAdmin ? array_column($this->fetchAll(
            'SELECT id FROM usuarios WHERE rol = :rol AND activo = 1', [':rol' => ROL_ADMIN]
        ), 'id') : [];
        $autor = (string) $this->fetchColumn('SELECT nombre FROM usuarios WHERE id = :id', [':id' => $actorId]);

        // [usuario][pastoral_id o 0] => eventos
        $grupos = [];
        foreach ($eventos as $ev) {
            $quienes = $paraAdmin ? $admins : $this->deLaPastoral($ev);
            foreach (array_unique(array_map('intval', $quienes)) as $usuarioId) {
                if ($usuarioId !== $actorId) {
                    $grupos[$usuarioId][(int) $ev['pastoral_id']][] = $ev;
                }
            }
        }

        foreach ($grupos as $usuarioId => $porPastoral) {
            foreach ($porPastoral as $pastoralId => $lista) {
                $this->insertar($usuarioId, $tipo, $pastoralId ?: null, $lista, $autor);
            }
        }
    }

    /** Quien lo subió y las cuentas que coordinan su pastoral en esa sede. */
    private function deLaPastoral(array $evento): array
    {
        $ids = [];
        if ($evento['usuario_id']) {
            $ids = array_column($this->fetchAll(
                'SELECT id FROM usuarios WHERE id = :id AND activo = 1', [':id' => $evento['usuario_id']]
            ), 'id');
        }
        if (!$evento['pastoral_id']) {
            return $ids;
        }

        // Sin sedes asignadas la cuenta trabaja en todas; lo mismo un perfil
        // adicional sin sede.
        $filas = $this->fetchAll(
            "SELECT u.id FROM usuarios u
               JOIN usuarios_pastorales up ON up.usuario_id = u.id
              WHERE up.pastoral_id = :pastoral AND u.activo = 1
                AND u.rol IN ('coordinador', 'coordinador_general')
                AND (:centro IS NULL
                     OR NOT EXISTS (SELECT 1 FROM usuarios_centros uc WHERE uc.usuario_id = u.id)
                     OR EXISTS (SELECT 1 FROM usuarios_centros uc
                                 WHERE uc.usuario_id = u.id AND uc.centro_id = :centro2))
             UNION
             SELECT u.id FROM usuarios u
               JOIN usuarios_perfiles pf ON pf.usuario_id = u.id
              WHERE pf.pastoral_id = :pastoral2 AND pf.activo = 1 AND u.activo = 1
                AND pf.rol IN ('coordinador', 'coordinador_general')
                AND (pf.centro_id IS NULL OR :centro3 IS NULL OR pf.centro_id = :centro4)",
            [
                ':pastoral'  => $evento['pastoral_id'],
                ':pastoral2' => $evento['pastoral_id'],
                ':centro'    => $evento['centro_id'],
                ':centro2'   => $evento['centro_id'],
                ':centro3'   => $evento['centro_id'],
                ':centro4'   => $evento['centro_id'],
            ]
        );

        return array_merge($ids, array_column($filas, 'id'));
    }

    private function insertar(int $usuarioId, string $tipo, ?int $pastoralId, array $eventos, string $autor): void
    {
        $n        = count($eventos);
        $primero  = $eventos[0];
        $pastoral = $primero['pastoral_nombre'] ?? 'Toda la parroquia';

        $titulo = match ($tipo) {
            'nuevo'      => $n === 1 ? 'Evento nuevo' : "{$n} eventos nuevos",
            'revision'   => $n === 1 ? 'Evento por autorizar otra vez' : "{$n} eventos por autorizar otra vez",
            'autorizado' => $n === 1 ? 'Evento autorizado' : "{$n} eventos autorizados",
            'publicado'  => $n === 1 ? 'Evento publicado' : "{$n} eventos publicados",
        } . ' · ' . $pastoral;

        $fecha = static fn (array $e): string => fecha_larga(substr($e['fecha_inicio'], 0, 10));
        if ($n === 1) {
            $detalle = '«' . $primero['titulo'] . '», ' . $fecha($primero)
                . ($primero['todo_el_dia'] ? '' : ' a las ' . substr($primero['fecha_inicio'], 11, 5));
        } else {
            $detalle = 'Del ' . $fecha($primero) . ' al ' . $fecha($eventos[$n - 1]);
        }
        if (in_array($tipo, ['nuevo', 'revision'], true) && $autor !== '') {
            $detalle .= ($tipo === 'nuevo' ? ' · Lo subió ' : ' · Lo cambió ') . $autor;
        }

        $this->execute(
            'INSERT INTO notificaciones (usuario_id, tipo, evento_id, pastoral_id, titulo, detalle)
             VALUES (:usuario, :tipo, :evento, :pastoral, :titulo, :detalle)',
            [
                ':usuario'  => $usuarioId,
                ':tipo'     => $tipo,
                ':evento'   => $n === 1 ? $primero['id'] : null,
                ':pastoral' => $pastoralId,
                ':titulo'   => mb_substr($titulo, 0, 200),
                ':detalle'  => mb_substr($detalle, 0, 300),
            ]
        );
    }
}
