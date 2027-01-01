<?php

namespace FacturaScripts\Plugins\Anual\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\DataSrc\Empresas;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Lib\AnualKpi;

/**
 * Pantalla «Informes → KPI anual»: ventas, gastos y balance del año frente al anterior.
 */
class ReportKpiAnual extends Controller
{
    /** @var array */
    public $companies = [];

    /** @var int */
    public $idempresa;

    /** @var array */
    public $kpi = [];

    /** @var int */
    public $year;

    /** @var int[] */
    public $years = [];

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'reports';
        $data['title'] = 'KPI anual';
        $data['icon'] = 'fa-solid fa-chart-column';
        return $data;
    }

    public function privateCore(&$response, $user, $permissions)
    {
        parent::privateCore($response, $user, $permissions);

        $this->companies = Empresas::all();
        $this->idempresa = (int)$this->request->query('idempresa', $this->empresa->idempresa);
        if (false === Empresas::get($this->idempresa)->exists()) {
            Tools::log()->warning('La empresa elegida no existe.');
            $this->idempresa = (int)$this->empresa->idempresa;
        }

        $this->year = min(2099, max(1971, (int)$this->request->query('year', date('Y'))));

        $report = new AnualKpi();
        $this->kpi = $report->summary($this->idempresa, $this->year);
        $this->years = array_unique(array_merge($report->years($this->idempresa), [(int)date('Y'), $this->year]));
        rsort($this->years);
    }

    public function money(float $amount): string
    {
        return Tools::money($amount);
    }

    /**
     * Importe del eje: sin decimales, salvo que el salto entre marcas los necesite.
     */
    public function axis(float $amount, float $step): string
    {
        return Tools::number($amount, $step < 1 ? 2 : ($step < 10 ? 1 : 0));
    }

    public function scale(array $periods): array
    {
        return AnualKpi::scale($periods);
    }

    /**
     * Variación frente al año anterior, con signo: +12,4 %
     */
    public function variation(float $current, float $previous): string
    {
        $value = AnualKpi::variation($current, $previous);
        return null === $value ? '' : $this->sign($value) . Tools::number(abs($value), 1) . ' %';
    }

    public function difference(float $current, float $previous): string
    {
        $value = $current - $previous;
        return $this->sign($value) . Tools::money(abs($value));
    }

    protected function sign(float $value): string
    {
        return $value > 0 ? '+' : ($value < 0 ? '−' : '');
    }
}
