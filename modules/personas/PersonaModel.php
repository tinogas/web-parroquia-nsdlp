<?php
require_once BASE_PATH . '/core/Model.php';
require_once BASE_PATH . '/modules/usuarios/UsuarioModel.php';
require_once BASE_PATH . '/modules/usuarios/UsuarioPerfilModel.php';

/**
 * PersonaModel — Sacerdote, diáconos, religiosos, laicos y personal.
 *
 * Borrado lógico por defecto (`activo`): quien deja el cargo se desactiva, no
 * se borra, porque `organigrama_nodos.persona_id` puede seguir apuntando a su
 * historial. Un borrado real solo tiene sentido para corregir un alta hecha
 * por error, y la FK de organigrama ya lo deja en NULL sin romper nada
 * (`ON DELETE SET NULL`).
 */
class PersonaModel extends Model
{
    /** tipo => nombre visible, en el orden en que se muestran en "Quiénes somos". */
    public const TIPOS = [
        'parroco'   => 'Párroco',
        'vicario'   => 'Vicario',
        'diacono'   => 'Diácono',
        'religioso' => 'Religioso o religiosa',
        'laico'     => 'Laico',
        'staff'     => 'Personal de oficina',
    ];

    /**
     * @param ?array $pastorales Filtro opcional por pertenencia (persona_pastorales): null = todas, [] = ninguna.
     * @param ?array $centros    Igual, por pertenencia a centro/sede (persona_centros).
     */
    public function todas(?array $pastorales = null, ?array $centros = null): array
    {
        [$condPastoral, $paramsPastoral] = $this->condicionPertenece($pastorales, 'persona_pastorales', 'pastoral_id');
        [$condCentro,   $paramsCentro]   = $this->condicionPertenece($centros, 'persona_centros', 'centro_id');

        $condiciones = array_filter([$condPastoral, $condCentro], static fn (string $c): bool => $c !== '');
        $where = $condiciones ? ('WHERE ' . implode(' AND ', $condiciones)) : '';

        return $this->fetchAll(
            "SELECT p.*,
                    (SELECT GROUP_CONCAT(pa.nombre ORDER BY pa.nombre SEPARATOR ', ')
                       FROM persona_pastorales pp JOIN pastorales pa ON pa.id = pp.pastoral_id
                      WHERE pp.persona_id = p.id) AS pastorales_nombres,
                    (SELECT GROUP_CONCAT(
                              CONCAT(pa.nombre, IF(COALESCE(pp.cargo, '') = '', '', CONCAT(' (', pp.cargo, ')')))
                              ORDER BY pa.nombre SEPARATOR ' · ')
                       FROM persona_pastorales pp JOIN pastorales pa ON pa.id = pp.pastoral_id
                      WHERE pp.persona_id = p.id) AS pastorales_con_cargo,
                    (SELECT GROUP_CONCAT(c.nombre ORDER BY c.nombre SEPARATOR ', ')
                       FROM persona_centros pc JOIN centros c ON c.id = pc.centro_id
                      WHERE pc.persona_id = p.id) AS centros_nombres,
                    (SELECT GROUP_CONCAT(pa2.nombre ORDER BY pa2.nombre SEPARATOR ', ')
                       FROM pastoral_coordinadores pco JOIN pastorales pa2 ON pa2.id = pco.pastoral_id
                      WHERE pco.persona_id = p.id) AS pastorales_coordina,
                    (SELECT o.nombre
                       FROM parejas j JOIN personas o
                         ON o.id = CASE WHEN j.persona_a_id = p.id THEN j.persona_b_id ELSE j.persona_a_id END
                      WHERE j.persona_a_id = p.id OR j.persona_b_id = p.id) AS pareja_nombre
               FROM personas p
               {$where}
              ORDER BY FIELD(p.tipo, " . $this->ordenTipos() . "), p.orden, p.nombre",
            $paramsPastoral + $paramsCentro
        );
    }

    /**
     * Condición EXISTS para acotar `personas` a quienes pertenecen a alguno de estos ids,
     * vía una tabla pivote propia de la ficha (no el alcance de una cuenta). Mismo contrato
     * que Model::condicionAlcance(), pero con EXISTS en vez de columna directa: aquí la
     * pertenencia vive en persona_pastorales/persona_centros, no en personas.pastoral_id.
     *
     * @return array{0: string, 1: array} [condición SQL o cadena vacía, parámetros]
     */
    private function condicionPertenece(?array $ids, string $tabla, string $columna): array
    {
        if ($ids === null) {
            return ['', []];
        }
        if (!$ids) {
            return ['1 = 0', []];
        }

        $marcadores = [];
        $params     = [];
        foreach (array_values($ids) as $i => $id) {
            $clave          = ":{$columna}{$i}";
            $marcadores[]   = $clave;
            $params[$clave] = (int) $id;
        }

        return [
            "EXISTS (SELECT 1 FROM {$tabla} x WHERE x.persona_id = p.id AND x.{$columna} IN (" . implode(',', $marcadores) . '))',
            $params,
        ];
    }

    public function porId(int $id): ?array
    {
        return $this->fetchOne('SELECT * FROM personas WHERE id = :id', [':id' => $id]);
    }

    /**
     * Para "Quiénes somos": solo activos, agrupados por tipo. Cada ficha
     * lleva además `cargos`, todos los suyos ya ordenados para mostrarse
     * juntos: ver cargosParaMostrar().
     */
    public function activasPorTipo(): array
    {
        $filas = $this->fetchAll(
            "SELECT * FROM personas WHERE activo = 1
             ORDER BY FIELD(tipo, " . $this->ordenTipos() . "), orden, nombre"
        );
        $propios = $this->cargosEnPastoralesActivas();
        $porTipo = [];
        foreach ($filas as $fila) {
            $fila['cargos'] = self::cargosParaMostrar($fila['cargo_general'], $propios[(int) $fila['id']] ?? []);
            $porTipo[$fila['tipo']][] = $fila;
        }
        return $porTipo;
    }

    /**
     * persona_id => sus cargos propios en pastorales activas, cada uno con
     * su pastoral (nombre y slug, para enlazarla). Las pastorales que no
     * están activas no se publican, y su cargo tampoco.
     *
     * @return array<int, list<array{cargo: string, pastoral: string, slug: string}>>
     */
    private function cargosEnPastoralesActivas(): array
    {
        $porPersona = [];
        foreach ($this->fetchAll(
            "SELECT pp.persona_id, TRIM(pp.cargo) AS cargo, pa.nombre AS pastoral, pa.slug
               FROM persona_pastorales pp
               JOIN pastorales pa ON pa.id = pp.pastoral_id AND pa.activa = 1
              WHERE COALESCE(TRIM(pp.cargo), '') <> ''
              ORDER BY pa.nombre"
        ) as $fila) {
            $porPersona[(int) $fila['persona_id']][] = [
                'cargo'    => $fila['cargo'],
                'pastoral' => $fila['pastoral'],
                'slug'     => (string) $fila['slug'],
            ];
        }
        return $porPersona;
    }

    /**
     * Todos los cargos de una persona en una sola lista: el de cada pastoral
     * donde tiene uno propio, con el nombre de la pastoral, y el general, que
     * va sin pastoral y solo si no repite alguno de esos. Casi siempre es el
     * resumen de uno de ellos, y entonces sobra: «Coordinadora General» o
     * «Coordinadora General de Profética» junto a «Coordinadora General ·
     * Profética» dirían lo mismo dos veces. Se compara sin mayúsculas ni
     * acentos, con el cargo solo y con «cargo de/en pastoral».
     *
     * Orden: primero quien coordina en general, luego quien coordina, luego
     * el resto (ver rangoCargo()); dentro de cada grupo, el general primero y
     * luego por nombre de la pastoral.
     *
     * @param  list<array{cargo: string, pastoral: string, slug: string}> $propios Por nombre de la pastoral.
     * @return list<array{cargo: string, pastoral: ?string, slug: ?string}>
     */
    public static function cargosParaMostrar(?string $general, array $propios): array
    {
        $comparable = static fn (string $texto): string => strtr(
            mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($texto)), 'UTF-8'),
            ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']
        );
        $repetidos = [];
        foreach ($propios as $propio) {
            $repetidos[] = $comparable($propio['cargo']);
            $repetidos[] = $comparable($propio['cargo'] . ' de ' . $propio['pastoral']);
            $repetidos[] = $comparable($propio['cargo'] . ' en ' . $propio['pastoral']);
        }

        $cargos  = [];
        $general = trim((string) $general);
        if ($general !== '' && !in_array($comparable($general), $repetidos, true)) {
            $cargos[] = ['cargo' => $general, 'pastoral' => null, 'slug' => null];
        }
        foreach ($propios as $propio) {
            $cargos[] = $propio;
        }

        // usort es estable desde PHP 8.0: a igual rango se queda el orden de
        // arriba (el general, luego por pastoral).
        usort($cargos, static fn (array $a, array $b): int
            => self::rangoCargo($a['cargo']) <=> self::rangoCargo($b['cargo']));
        return $cargos;
    }

    /**
     * Para ordenar cargos por lo que dicen: 0 coordinación general
     * («Coordinadora General de Profética», «Coordinador General de Coros»),
     * 1 coordinación de algo («Coordinadora», «Coordinador de MAE»), 2 el
     * resto («Ministro», «Proclamador», «Encargada»). Por el texto y no por
     * pastoral_coordinadores, porque lo que se ordena es lo que se lee. Acepta
     * los errores de dedo que ya hay en la base («Cordinadora»,
     * «Coordiandora»): basta con que la palabra empiece en «co» y tenga «rd»
     * y luego «dor» o «aci».
     */
    public static function rangoCargo(string $cargo): int
    {
        $texto = mb_strtolower($cargo, 'UTF-8');
        if (!preg_match('/\bco\pL*rd\pL*(?:dor|aci)/u', $texto)) {
            return 2;
        }
        return preg_match('/\bco\pL*rd\pL*(?:dor|aci)\pL*\s+general/u', $texto) ? 0 : 1;
    }

    /**
     * Quien está marcada para el directorio telefónico impreso —altos mandos
     * y cargos importantes del organigrama, no todo el equipo—, agrupada por
     * pastoral y ordenada dentro de cada una por jerarquía: primero quien
     * coordina la Comisión entera ("Coordinador general"), luego quien
     * coordina esa pastoral en concreto ("Coordinador"), luego quien tiene
     * "Encargad-" en su cargo, y el resto por nombre. Ver
     * PersonaController::directorioImprimir() y
     * docs/migraciones/2026-09-13-directorio-telefonico.sql
     *
     * Pertenecer a una pastoral aquí es "estar en persona_pastorales, O
     * coordinarla": un coordinador puede estar elegido en su pastoral sin que
     * además tenga la palomita de pertenencia marcada en su propia ficha, y
     * aun así tiene que aparecer en el directorio de esa pastoral — no solo
     * en la lista general.
     *
     * @param  array $pastorales Filas planas de pastorales activas (id,
     *                            pastoral_padre_id, coordinadores) — ver
     *                            PastoralModel::activas().
     * @return array{por_pastoral: array<int, array>, sin_pastoral: array}
     *         `por_pastoral`: pastoral_id => fichas de personas, ya
     *         ordenadas. `sin_pastoral`: quien está marcada para el
     *         directorio pero no pertenece —ni coordina— ninguna pastoral.
     */
    public function paraDirectorioPorPastoral(array $pastorales): array
    {
        $personas = [];
        foreach ($this->fetchAll(
            "SELECT p.*,
                    (SELECT GROUP_CONCAT(c.nombre ORDER BY c.nombre SEPARATOR ', ')
                       FROM persona_centros pc JOIN centros c ON c.id = pc.centro_id
                      WHERE pc.persona_id = p.id) AS centros_nombres
               FROM personas p
              WHERE p.activo = 1 AND p.en_directorio = 1
              ORDER BY p.nombre"
        ) as $persona) {
            $personas[(int) $persona['id']] = $persona;
        }
        if (!$personas) {
            return ['por_pastoral' => [], 'sin_pastoral' => []];
        }

        // pastoral => persona => su cargo ahí ('' si no tiene uno propio).
        $miembros = [];
        foreach ($this->fetchAll('SELECT persona_id, pastoral_id, cargo FROM persona_pastorales') as $fila) {
            $miembros[(int) $fila['pastoral_id']][(int) $fila['persona_id']] = trim((string) $fila['cargo']);
        }

        $vistos    = [];
        $resultado = [];
        foreach ($pastorales as $pastoral) {
            $pastoralId   = (int) $pastoral['id'];
            $esComision   = $pastoral['pastoral_padre_id'] === null;
            $responsables = array_column($pastoral['coordinadores'] ?? [], 'id');

            $idsAqui = array_unique(array_merge(array_keys($miembros[$pastoralId] ?? []), $responsables));
            $fichas  = [];
            foreach ($idsAqui as $personaId) {
                if (!isset($personas[$personaId])) {
                    continue; // no está marcada para el directorio, o está inactiva
                }
                $ficha          = $personas[$personaId];
                // En cada pastoral, el cargo que tiene ahí; si no tiene uno
                // propio, el general de su ficha. Con eso Zulema sale de
                // Ministro bajo MESC y de Coordinadora General bajo Profética,
                // y "Encargad-" se busca en el cargo de esta pastoral.
                $ficha['cargo'] = ($miembros[$pastoralId][$personaId] ?? '') ?: $ficha['cargo'];
                $esResponsable  = in_array($personaId, $responsables, true);
                $ficha['rango'] = $esResponsable
                    ? ($esComision ? 0 : 1)
                    : (stripos((string) $ficha['cargo'], 'ncargad') !== false ? 2 : 3);
                $fichas[]       = $ficha;
                $vistos[$personaId] = true;
            }
            usort($fichas, static fn (array $a, array $b): int => $a['rango'] <=> $b['rango'] ?: strcmp($a['nombre'], $b['nombre']));

            if ($fichas) {
                $resultado[$pastoralId] = $fichas;
            }
        }

        // Quien no pertenece —ni coordina— ninguna pastoral: normalmente el
        // párroco, el vicario y el personal de oficina, que no se organizan
        // por pastoral. Va siempre arriba de todo el directorio (ver
        // PersonaController::directorioImprimir()) y en este orden fijo, no
        // alfabético: párroco, luego vicario, luego personal de oficina, y
        // hasta el final los laicos —el que pida el puesto, no el nombre—.
        $ordenSinPastoral = ['parroco' => 0, 'vicario' => 1, 'diacono' => 2, 'religioso' => 3, 'staff' => 4, 'laico' => 5];
        $sinPastoral = array_values(array_filter(
            $personas,
            static fn (array $p): bool => !isset($vistos[(int) $p['id']])
        ));
        usort($sinPastoral, static function (array $a, array $b) use ($ordenSinPastoral): int {
            return ($ordenSinPastoral[$a['tipo']] ?? 99) <=> ($ordenSinPastoral[$b['tipo']] ?? 99)
                ?: strcmp($a['nombre'], $b['nombre']);
        });

        return ['por_pastoral' => $resultado, 'sin_pastoral' => $sinPastoral];
    }

    /** id => nombre de las personas activas, para el selector del organigrama. */
    public function paraSelector(): array
    {
        return $this->fetchAll('SELECT id, nombre, cargo FROM personas WHERE activo = 1 ORDER BY nombre');
    }

    /** IDs de pastoral asignadas, para marcar las casillas del formulario. */
    public function pastoralesDe(int $id): array
    {
        $filas = $this->fetchAll(
            'SELECT pastoral_id FROM persona_pastorales WHERE persona_id = :id',
            [':id' => $id]
        );
        return array_map(static fn (array $f): int => (int) $f['pastoral_id'], $filas);
    }

    // ── El cargo en cada pastoral ───────────────────────────────────────
    // persona_pastorales.cargo: el de esta persona EN ESA pastoral, opcional;
    // vacío, vale personas.cargo, que es el cargo general. Se captura en la
    // ficha y, desde el panel de cada pastoral, lo pone quien la coordina
    // (PastoralController::cargoGuardar()). Es un título: quién coordina sigue
    // en pastoral_coordinadores. Ver
    // docs/migraciones/2026-11-16-cargo-por-pastoral.sql

    /** pastoral_id => cargo propio de esta persona ahí, solo las que lo tienen. */
    public function cargosDe(int $personaId): array
    {
        $cargos = [];
        foreach ($this->fetchAll(
            "SELECT pastoral_id, cargo FROM persona_pastorales WHERE persona_id = :id AND COALESCE(cargo, '') <> ''",
            [':id' => $personaId]
        ) as $fila) {
            $cargos[(int) $fila['pastoral_id']] = $fila['cargo'];
        }
        return $cargos;
    }

    /** persona_id => cargo propio en esta pastoral, solo quienes lo tienen. Para el panel de la pastoral. */
    public function cargosEnPastoral(int $pastoralId): array
    {
        $cargos = [];
        foreach ($this->fetchAll(
            "SELECT persona_id, cargo FROM persona_pastorales WHERE pastoral_id = :id AND COALESCE(cargo, '') <> ''",
            [':id' => $pastoralId]
        ) as $fila) {
            $cargos[(int) $fila['persona_id']] = $fila['cargo'];
        }
        return $cargos;
    }

    /**
     * Pone (o quita, con null) el cargo de esta persona en esta pastoral. No
     * la marca en la pastoral: si no está marcada no hace nada y devuelve
     * false, para que quien llama lo diga.
     */
    public function guardarCargoEnPastoral(int $personaId, int $pastoralId, ?string $cargo): bool
    {
        if (!in_array($pastoralId, $this->pastoralesDe($personaId), true)) {
            return false;
        }
        $this->execute(
            'UPDATE persona_pastorales SET cargo = :cargo WHERE persona_id = :persona AND pastoral_id = :pastoral',
            [':cargo' => self::normalizarCargo($cargo), ':persona' => $personaId, ':pastoral' => $pastoralId]
        );
        $this->recalcularCargo($personaId);
        return true;
    }

    /**
     * Recalcula `personas.cargo`, el cargo que SE MUESTRA de esta persona en
     * las listas para elegir personas, el organigrama, las cuentas y, donde
     * no tiene uno propio, en el panel y el directorio de cada pastoral. Es su
     * cargo general (`cargo_general`, el que se escribe en la ficha) y, si no
     * tiene, el más alto de los que tiene en sus pastorales: así quien ya
     * tiene su cargo en cada pastoral no necesita repetirlo arriba.
     *
     * Se guarda en vez de calcularse al leer porque lo leen muchas pantallas,
     * y así ninguna tiene que saberlo. Se llama cada vez que cambia la ficha
     * o un cargo por pastoral. Ver
     * docs/migraciones/2026-11-20-cargo-general-aparte.sql, que hace la misma
     * cuenta en SQL para los datos que ya había.
     */
    public function recalcularCargo(int $personaId): void
    {
        $cargo = self::normalizarCargo(
            (string) $this->fetchColumn('SELECT cargo_general FROM personas WHERE id = :id', [':id' => $personaId])
        );
        if ($cargo === null) {
            // Por nombre de la pastoral, para que a igual rango gane el mismo
            // que en la migración (ORDER BY rango, pa.nombre).
            $propios = $this->fetchAll(
                "SELECT TRIM(pp.cargo) AS cargo
                   FROM persona_pastorales pp
                   JOIN pastorales pa ON pa.id = pp.pastoral_id
                  WHERE pp.persona_id = :id AND COALESCE(TRIM(pp.cargo), '') <> ''
                  ORDER BY pa.nombre",
                [':id' => $personaId]
            );
            $cargo = self::cargoMasAlto(array_column($propios, 'cargo'));
        }
        $this->execute('UPDATE personas SET cargo = :cargo WHERE id = :id', [':cargo' => $cargo, ':id' => $personaId]);
    }

    /**
     * persona_id => el cargo que se le mostraría en esta pastoral si aquí no
     * tuviera uno propio: su general o, si no tiene, el más alto de los de sus
     * OTRAS pastorales. Para el cuadro del panel, que avisa qué pasa al dejar
     * vacío el cargo de aquí. Null si no le quedaría ninguno.
     *
     * @param  int[] $personaIds
     * @return array<int, ?string>
     */
    public function cargosSinPastoral(int $pastoralId, array $personaIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $personaIds)));
        if (!$ids) {
            return [];
        }
        $lista = implode(',', $ids); // enteros: no hace falta parámetro
        $propios = [];
        foreach ($this->fetchAll(
            "SELECT pp.persona_id, TRIM(pp.cargo) AS cargo
               FROM persona_pastorales pp
               JOIN pastorales pa ON pa.id = pp.pastoral_id
              WHERE pp.persona_id IN ($lista) AND pp.pastoral_id <> :pastoral
                AND COALESCE(TRIM(pp.cargo), '') <> ''
              ORDER BY pa.nombre",
            [':pastoral' => $pastoralId]
        ) as $fila) {
            $propios[(int) $fila['persona_id']][] = $fila['cargo'];
        }
        $resultado = [];
        foreach ($this->fetchAll("SELECT id, cargo_general FROM personas WHERE id IN ($lista)") as $fila) {
            $id = (int) $fila['id'];
            $resultado[$id] = self::normalizarCargo($fila['cargo_general']) ?? self::cargoMasAlto($propios[$id] ?? []);
        }
        return $resultado;
    }

    /** El de menor rango (ver rangoCargo()); a igual rango, el primero de la lista. Null si no hay ninguno. */
    public static function cargoMasAlto(array $cargos): ?string
    {
        $elegido = null;
        $mejor   = PHP_INT_MAX;
        foreach ($cargos as $cargo) {
            $rango = self::rangoCargo((string) $cargo);
            if ($rango < $mejor) {
                $elegido = (string) $cargo;
                $mejor   = $rango;
            }
        }
        return $elegido;
    }

    /**
     * Los cargos que ya se usan, generales y por pastoral, sin repetir, para
     * las sugerencias de los campos de cargo: así «Coordinadora» no termina
     * escrito de tres formas. Primero los más usados.
     */
    public function cargosUsados(): array
    {
        $filas = $this->fetchAll(
            "SELECT cargo, COUNT(*) AS veces FROM (
                SELECT TRIM(cargo_general) AS cargo FROM personas WHERE activo = 1 AND COALESCE(TRIM(cargo_general), '') <> ''
                UNION ALL
                SELECT TRIM(cargo) FROM persona_pastorales WHERE COALESCE(TRIM(cargo), '') <> ''
             ) x
             GROUP BY cargo
             ORDER BY veces DESC, cargo
             LIMIT 80"
        );
        return array_column($filas, 'cargo');
    }

    /** Sin espacios de sobra, cortado a lo que cabe en la columna; vacío es null. */
    public static function normalizarCargo(?string $cargo): ?string
    {
        $cargo = trim(preg_replace('/\s+/u', ' ', (string) $cargo));
        return $cargo === '' ? null : mb_substr($cargo, 0, 100);
    }

    /** IDs de centro/sede asignados, para marcar las casillas del formulario. */
    public function centrosDe(int $id): array
    {
        $filas = $this->fetchAll(
            'SELECT centro_id FROM persona_centros WHERE persona_id = :id',
            [':id' => $id]
        );
        return array_map(static fn (array $f): int => (int) $f['centro_id'], $filas);
    }

    public function crear(array $datos): int
    {
        $this->beginTransaction();
        try {
            $this->execute(
                'INSERT INTO personas
                    (nombre, cargo_general, tipo, semblanza, foto, email, telefono, fecha_nacimiento, orden, activo, en_directorio)
                 VALUES
                    (:nombre, :cargo, :tipo, :semblanza, :foto, :email, :telefono, :fechaNacimiento, :orden, :activo, :enDirectorio)',
                $this->parametros($datos)
            );
            $id = $this->lastInsertId();
            $this->sincronizarPastorales($id, $datos['pastorales'], $datos['cargos'] ?? null);
            $this->recalcularCargo($id);
            $this->sincronizarCentros($id, $datos['centros']);
            $this->commit();
            return $id;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function actualizar(int $id, array $datos): int
    {
        $this->beginTransaction();
        try {
            $filas = $this->execute(
                'UPDATE personas
                    SET nombre = :nombre, cargo_general = :cargo, tipo = :tipo, semblanza = :semblanza,
                        foto = :foto, email = :email, telefono = :telefono,
                        fecha_nacimiento = :fechaNacimiento, orden = :orden, activo = :activo,
                        en_directorio = :enDirectorio
                  WHERE id = :id',
                $this->parametros($datos) + [':id' => $id]
            );
            $this->sincronizarPastorales($id, $datos['pastorales'], $datos['cargos'] ?? null);
            $this->recalcularCargo($id);
            $this->sincronizarCentros($id, $datos['centros']);
            $this->sincronizarCuenta($id, $datos);
            $this->sincronizarCuentaAlcance($id, $datos['pastorales'], $datos['centros']);
            // Lo que coordina no se toca: el nombre de quien coordina una
            // pastoral se lee de esta ficha cada vez (PastoralModel::conCoordinacion()).
            $this->sincronizarPersonal($id, $datos);
            $this->commit();
            return $filas;
        } catch (Throwable $e) {
            $this->rollback();
            throw $e;
        }
    }

    public function eliminar(int $id): int
    {
        return $this->execute('DELETE FROM personas WHERE id = :id', [':id' => $id]);
    }

    /**
     * Si esta persona tiene cuenta en el panel, su nombre, teléfono y foto van
     * detrás: la ficha es el registro principal y la cuenta no guarda una
     * versión propia que pueda quedarse vieja. Lo que NO se toca son sus
     * permisos —rol, pastorales y sedes de la cuenta—, que se deciden aparte:
     * figurar en una pastoral no es administrarla. Ver docs/ARQUITECTURA.md
     */
    private function sincronizarCuenta(int $personaId, array $datos): void
    {
        $this->execute(
            'UPDATE usuarios SET nombre = :nombre, telefono = :telefono, foto = :foto
              WHERE persona_id = :persona',
            [
                ':nombre'   => $datos['nombre'],
                ':telefono' => $datos['telefono'],
                ':foto'     => $datos['foto'],
                ':persona'  => $personaId,
            ]
        );
    }

    /**
     * Si esta persona ya tiene cuenta vinculada y esa cuenta usa alcance por
     * pastoral (Coordinador, Coordinador general o Consulta), su alcance se
     * sincroniza aquí mismo con lo recién guardado en la ficha —para que
     * agregar o quitar una pastoral en el equipo pastoral no exija además
     * volver a abrir "Editar" en Usuarios—. Con un rol sin alcance
     * (Administrador, Editor, Secretaría) no se toca nada: esa cuenta no usa
     * usuarios_pastorales/usuarios_centros para nada.
     *
     * Límite conocido y aceptado: si esa persona tiene sesión abierta en este
     * momento, no lo verá hasta volver a iniciar sesión —
     * Auth::pastoralesPermitidas() se cachea en sesión al iniciar sesión.
     */
    private function sincronizarCuentaAlcance(int $personaId, array $pastoralIds, array $centroIds): void
    {
        $cuenta = (new UsuarioModel())->porPersona($personaId);
        if (!$cuenta || !in_array($cuenta['rol'], ROLES_CON_ALCANCE_PASTORAL, true)) {
            return;
        }
        // Una pastoral cubierta por un perfil adicional ya tiene su propio
        // rol (ver docs/ARQUITECTURA.md, "Perfiles adicionales"): pertenecer
        // a ella en la ficha no debe pisar ese alcance con el rol principal
        // de la cuenta —el caso real es Zulema en MESC: pertenece ahí como
        // ministro, pero solo debe administrarlo vía su perfil de Consulta,
        // nunca con el rol de Coordinador de su cuenta principal—.
        $reservadas  = (new UsuarioPerfilModel())->pastoralesReservadas((int) $cuenta['id']);
        $pastoralIds = array_values(array_diff($pastoralIds, $reservadas));
        (new UsuarioModel())->sincronizarAlcance((int) $cuenta['id'], $pastoralIds, $centroIds);
    }

    /**
     * Recalcula y sincroniza el alcance de la cuenta vinculada a esta
     * persona, leyendo su ficha y sus perfiles adicionales activos de cero.
     * A diferencia de sincronizarCuentaAlcance() —que reutiliza los datos
     * recién guardados de un formulario de ficha—, esta consulta todo desde
     * la base: para cuando el cambio se origina en los PERFILES mismos
     * (crear, editar o eliminar uno), que no pasan por guardar la ficha ni
     * la cuenta. Sin esto, quitar un perfil "libera" esa pastoral pero el
     * rol principal no la recupera hasta que alguien vuelva a guardar algo
     * aparte —justo el bug reportado con el perfil de Misión de Zulema—.
     */
    public function resincronizarCuenta(int $personaId): void
    {
        $this->sincronizarCuentaAlcance($personaId, $this->pastoralesDe($personaId), $this->centrosDe($personaId));
    }

    // ── Parejas: quién está con quién ───────────────────────────────────
    // Un matrimonio es el mismo en toda la parroquia, así que la liga se
    // captura una vez, en la ficha, y la usan todas las pastorales: el panel de
    // cada una dice con quién está su gente, y cuando dos personas coordinan
    // juntas y son pareja, la pastoral lo marca con un corazón
    // (PastoralModel::conCoordinacion()). Ver
    // docs/migraciones/2026-09-05-parejas-de-la-parroquia.sql y
    // docs/migraciones/2026-11-16-varios-coordinadores.sql

    /** La pareja de esta persona: la fila, con el id y el nombre del otro. Null si no tiene. */
    public function parejaDe(int $personaId): ?array
    {
        return $this->fetchOne(
            'SELECT j.id, j.persona_a_id, j.persona_b_id,
                    CASE WHEN j.persona_a_id = :personaCaso THEN j.persona_b_id ELSE j.persona_a_id END AS otro_id,
                    o.nombre AS otro_nombre
               FROM parejas j
               JOIN personas o
                 ON o.id = CASE WHEN j.persona_a_id = :personaOtro THEN j.persona_b_id ELSE j.persona_a_id END
              WHERE j.persona_a_id = :personaA OR j.persona_b_id = :personaB',
            [':personaCaso' => $personaId, ':personaOtro' => $personaId,
             ':personaA' => $personaId, ':personaB' => $personaId]
        );
    }

    /**
     * Deja a esta persona con quien se indique, o sin pareja si llega null.
     * Borra primero la que tuviera cada uno de los dos: cambiar de pareja es
     * deshacer la anterior, no acumular filas que las UNIQUE rechazarían.
     */
    public function guardarPareja(int $personaId, ?int $otroId): void
    {
        $this->execute(
            'DELETE FROM parejas WHERE persona_a_id = :personaA OR persona_b_id = :personaB',
            [':personaA' => $personaId, ':personaB' => $personaId]
        );
        if ($otroId === null || $otroId === $personaId) {
            return;
        }
        $this->execute(
            'DELETE FROM parejas WHERE persona_a_id = :otroA OR persona_b_id = :otroB',
            [':otroA' => $otroId, ':otroB' => $otroId]
        );
        // El id menor siempre primero, para que "él con ella" y "ella con él"
        // no puedan ser dos filas distintas.
        $this->execute(
            'INSERT INTO parejas (persona_a_id, persona_b_id) VALUES (:a, :b)',
            [':a' => min($personaId, $otroId), ':b' => max($personaId, $otroId)]
        );
    }

    /**
     * Si esta persona está registrada como ministro de MESC, catequista,
     * proclamador o corista —`mesc_ministros`/`catequesis_catequistas`/
     * `proclamadores`/`coristas`, cualquiera de las cuatro, incluso más de una
     * a la vez—, sus datos de contacto van detrás, igual que en
     * `sincronizarCuenta()`. Corrige de raíz
     * el mismo problema que ya se vio con los responsables de pastoral: antes
     * de este vínculo, Zulema estaba escrita como "Zulema" en
     * `mesc_ministros`, "Zulema Alvarez" en `catequesis_catequistas` y con su
     * nombre completo aquí en `personas` — tres grafías de la misma persona,
     * sin nada que las mantuviera iguales.
     *
     * El `nombre` sí se sincroniza en catequistas, proclamadores y coristas,
     * pero NO en ministros de MESC: ahí es el nombre corto del calendario de
     * turnos, un dato propio (ver abajo).
     */
    private function sincronizarPersonal(int $personaId, array $datos): void
    {
        // MESC es la excepción: su `nombre` es el nombre CORTO del ministro
        // —el que cabe en una casilla del calendario de turnos y con el que se
        // le reconoce al capturar uno de fuera—, un dato propio del módulo que
        // la ficha no debe pisar. Ver MescController::ministroGuardar().
        $this->execute(
            'UPDATE mesc_ministros SET telefono = :telefono WHERE persona_id = :persona',
            [':telefono' => $datos['telefono'], ':persona' => $personaId]
        );
        $this->execute(
            'UPDATE catequesis_catequistas SET nombre = :nombre, telefono = :telefono, email = :email WHERE persona_id = :persona',
            [':nombre' => $datos['nombre'], ':telefono' => $datos['telefono'], ':email' => $datos['email'], ':persona' => $personaId]
        );
        $this->execute(
            'UPDATE cefycap_maestros SET nombre = :nombre, telefono = :telefono, email = :email WHERE persona_id = :persona',
            [':nombre' => $datos['nombre'], ':telefono' => $datos['telefono'], ':email' => $datos['email'], ':persona' => $personaId]
        );
        $this->execute(
            'UPDATE proclamadores SET nombre = :nombre, telefono = :telefono, email = :email WHERE persona_id = :persona',
            [':nombre' => $datos['nombre'], ':telefono' => $datos['telefono'], ':email' => $datos['email'], ':persona' => $personaId]
        );
        $this->execute(
            'UPDATE coristas SET nombre = :nombre, telefono = :telefono, email = :email WHERE persona_id = :persona',
            [':nombre' => $datos['nombre'], ':telefono' => $datos['telefono'], ':email' => $datos['email'], ':persona' => $personaId]
        );
    }

    /**
     * Deja a esta persona en estas pastorales, cada una con su cargo.
     *
     * $cargos (pastoral_id => texto) es lo que trajo el formulario de la
     * ficha; solo cuenta para las pastorales marcadas. Si no llega (null),
     * cada pastoral que se queda conserva el cargo que ya tenía: quien guarda
     * la ficha sin esos campos no los borra. Una pastoral desmarcada se va
     * con su cargo.
     */
    private function sincronizarPastorales(int $personaId, array $pastoralIds, ?array $cargos = null): void
    {
        $anteriores = $this->cargosDe($personaId);
        $this->execute('DELETE FROM persona_pastorales WHERE persona_id = :id', [':id' => $personaId]);
        foreach (array_unique($pastoralIds) as $pid) {
            $cargo = $cargos !== null ? ($cargos[(int) $pid] ?? null) : ($anteriores[(int) $pid] ?? null);
            $this->execute(
                'INSERT INTO persona_pastorales (persona_id, pastoral_id, cargo) VALUES (:pid, :pastoral, :cargo)',
                [':pid' => $personaId, ':pastoral' => $pid, ':cargo' => self::normalizarCargo($cargo)]
            );
        }
    }

    private function sincronizarCentros(int $personaId, array $centroIds): void
    {
        $this->execute('DELETE FROM persona_centros WHERE persona_id = :id', [':id' => $personaId]);
        foreach (array_unique($centroIds) as $cid) {
            $this->execute(
                'INSERT INTO persona_centros (persona_id, centro_id) VALUES (:pid, :centro)',
                [':pid' => $personaId, ':centro' => $cid]
            );
        }
    }

    private function parametros(array $datos): array
    {
        return [
            ':nombre'          => $datos['nombre'],
            ':cargo'           => $datos['cargo'],
            ':tipo'            => $datos['tipo'],
            ':semblanza'       => $datos['semblanza'],
            ':foto'            => $datos['foto'],
            ':email'           => $datos['email'],
            ':telefono'        => $datos['telefono'],
            ':fechaNacimiento' => $datos['fecha_nacimiento'],
            ':orden'           => $datos['orden'],
            ':activo'          => $datos['activo'],
            ':enDirectorio'    => $datos['en_directorio'],
        ];
    }

    /**
     * Personas activas que cumplen años en el mes dado (el actual si no se
     * especifica), ordenadas por día — para "Cumpleaños del mes" en el panel
     * de inicio. Solo mes y día importan: no se calcula ni se expone edad, y
     * por eso el año 1900 de las fichas que solo tienen día y mes no molesta
     * aquí (ver la convención en docs/BASE-DE-DATOS.md).
     *
     * `pastorales_nombres` viene de la misma subconsulta que usa todas(): en
     * el panel se muestra debajo del nombre, porque media parroquia no se
     * conoce entre sí y "Ana Laura" sin más no le dice a nadie de dónde es.
     * Puede traer varias separadas por coma —hay quien está marcada en cinco,
     * Comisiones incluidas—, y de recortarlas se encarga la vista.
     */
    public function cumpleanerosDelMes(?int $mes = null): array
    {
        $mes ??= (int) date('n');
        return $this->fetchAll(
            'SELECT p.id, p.nombre, p.foto, DAY(p.fecha_nacimiento) AS dia,
                    (SELECT GROUP_CONCAT(pa.nombre ORDER BY pa.nombre SEPARATOR ", ")
                       FROM persona_pastorales pp JOIN pastorales pa ON pa.id = pp.pastoral_id
                      WHERE pp.persona_id = p.id) AS pastorales_nombres
               FROM personas p
              WHERE p.activo = 1 AND p.fecha_nacimiento IS NOT NULL AND MONTH(p.fecha_nacimiento) = :mes
              ORDER BY DAY(p.fecha_nacimiento), p.nombre',
            [':mes' => $mes]
        );
    }

    private function ordenTipos(): string
    {
        return implode(',', array_map(
            static fn (string $t): string => "'" . $t . "'",
            array_keys(self::TIPOS)
        ));
    }
}
