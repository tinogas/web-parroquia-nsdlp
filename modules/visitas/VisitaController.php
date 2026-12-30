<?php
require_once BASE_PATH . '/core/Controller.php';
require_once BASE_PATH . '/modules/visitas/VisitaModel.php';

/** Panel de visitas: por día, semana, mes y año. Solo administrador. */
class VisitaController extends Controller
{
    /** Cuántos periodos se ven en cada vista. */
    private const VISTAS = [
        'dia'    => ['Día', 30, 'Últimos 30 días'],
        'semana' => ['Semana', 12, 'Últimas 12 semanas'],
        'mes'    => ['Mes', 12, 'Últimos 12 meses'],
        'anio'   => ['Año', 20, 'Por año'],
    ];

    public function index(): void
    {
        $this->requirePermiso('visitas.ver');

        $vista = isset(self::VISTAS[$this->getStr('vista')]) ? $this->getStr('vista') : 'dia';
        try {
            $dias = (new VisitaModel())->dias();
        } catch (PDOException $e) {
            Session::flash('error', 'Falta aplicar la migración docs/migraciones/2026-12-29-visitas.sql.');
            $this->redirect(url_admin('panel'));
            return;
        }

        // Los cuatro totales de arriba: el periodo en curso de cada vista.
        $resumen = [];
        foreach (['dia' => ['Hoy', 'Y-m-d'], 'semana' => ['Esta semana', 'o-W'],
                  'mes' => ['Este mes', 'Y-m'], 'anio' => ['Este año', 'Y']] as $por => [$nombre, $formato]) {
            $periodos = VisitaModel::agrupar($dias, $por);
            $ultimo   = $periodos ? end($periodos) : null;
            $actual   = $ultimo && $ultimo['clave'] === date($formato) ? $ultimo : null;
            $resumen[] = [$nombre, $actual['personas'] ?? 0, $actual['vistas'] ?? 0];
        }

        $this->render('visitas/panel', [
            'titulo'   => 'Visitas',
            'vista'    => $vista,
            'vistas'   => self::VISTAS,
            'resumen'  => $resumen,
            'periodos' => array_slice(VisitaModel::agrupar($dias, $vista), -self::VISTAS[$vista][1]),
            'total'    => array_sum(array_column($dias, 'personas')),
        ]);
    }
}
