<?php

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\DbQuery;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Lib\AnualKpi;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\FormaPago;
use FacturaScripts\Dinamic\Model\Almacen;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Serie;
use PHPUnit\Framework\TestCase;

/**
 * Inserta las facturas directamente: aquí solo importan la fecha, el neto y el cambio.
 */
final class AnualKpiTest extends TestCase
{
    /** @var Empresa */
    private $company;

    /** @var int */
    private $number = 0;

    protected function setUp(): void
    {
        $this->company = new Empresa();
        $this->company->nombre = 'Pruebas KPI';
        $this->company->nombrecorto = 'KPI';
        $this->assertTrue($this->company->save());
        new AnualKpi();
    }

    protected function tearDown(): void
    {
        foreach ([AnualKpi::SALES, AnualKpi::EXPENSES] as $table) {
            DbQuery::table($table)->whereEq('idempresa', $this->company->idempresa)->delete();
        }
        foreach (Ejercicio::all([Where::eq('idempresa', $this->company->idempresa)]) as $exercise) {
            $exercise->delete();
        }
        $this->company->delete();
    }

    public function testTotalsMonthsAndQuarters(): void
    {
        $this->invoice(AnualKpi::SALES, '2050-01-01', 1000);
        $this->invoice(AnualKpi::SALES, '2050-12-31', 500);
        $this->invoice(AnualKpi::SALES, '2050-12-31', -100); // rectificativa
        $this->invoice(AnualKpi::EXPENSES, '2050-04-10', 600);
        $this->invoice(AnualKpi::SALES, '2049-12-31', 700);
        $this->invoice(AnualKpi::SALES, '2051-01-01', 9999);

        $kpi = (new AnualKpi('2052-05-05'))->summary($this->company->idempresa, 2050);

        $this->assertEquals(['sales' => 1400, 'expenses' => 600, 'balance' => 800], $kpi['total']['current']);
        $this->assertEquals(['sales' => 700, 'expenses' => 0, 'balance' => 700], $kpi['total']['previous']);
        $this->assertEquals([1000, 0, 0, 400], array_map(fn($item) => $item['current']['sales'], $kpi['quarters']));
        $this->assertEquals(-600, $kpi['months'][3]['current']['balance']);
        $this->assertEquals(700, $kpi['months'][11]['previous']['sales']);
        $this->assertFalse($kpi['partial']);
        $this->assertSame([2051, 2050, 2049], (new AnualKpi())->years($this->company->idempresa));
    }

    public function testCurrentYearComparesSameDates(): void
    {
        $this->invoice(AnualKpi::SALES, '2050-02-01', 300);
        $this->invoice(AnualKpi::SALES, '2049-03-15', 200);
        $this->invoice(AnualKpi::SALES, '2049-03-16', 5000);

        $kpi = (new AnualKpi('2050-03-15'))->summary($this->company->idempresa, 2050);

        $this->assertTrue($kpi['partial']);
        $this->assertEquals(200, $kpi['total']['previous']['sales']);
        $this->assertEquals(5200, $kpi['quarters'][0]['previous']['sales']);
        $this->assertTrue($kpi['months'][1]['finished']);
        $this->assertFalse($kpi['months'][2]['finished']);
    }

    public function testLeapDay(): void
    {
        $this->invoice(AnualKpi::SALES, '2051-02-28', 50);
        $kpi = (new AnualKpi('2052-02-29'))->summary($this->company->idempresa, 2052);
        $this->assertEquals(50, $kpi['total']['previous']['sales']);
    }

    public function testConvertsCurrencyAndIgnoresOtherCompanies(): void
    {
        $this->invoice(AnualKpi::SALES, '2050-06-01', 200, 2);
        $report = new AnualKpi('2052-01-01');
        $this->assertEquals(100, $report->summary($this->company->idempresa, 2050)['total']['current']['sales']);
        $this->assertFalse($report->summary($this->company->idempresa + 1, 2050)['hasCurrent']);
    }

    public function testScaleAndVariation(): void
    {
        $period = fn($sales, $expenses) => [
            'current' => ['sales' => $sales, 'expenses' => $expenses],
            'previous' => ['sales' => 0, 'expenses' => 0]
        ];

        $scale = AnualKpi::scale([$period(980, -150)]);
        $this->assertSame([-250.0, 0.0, 250.0, 500.0, 750.0, 1000.0], array_column($scale['ticks'], 'value'));
        $this->assertEquals(20, $scale['zero']);
        $this->assertGreaterThan(0, AnualKpi::scale([$period(0, 0)])['size']);

        $this->assertSame(25.0, AnualKpi::variation(125, 100));
        $this->assertNull(AnualKpi::variation(125, 0));
        $this->assertNull(AnualKpi::variation(125, -10));
    }

    private function invoice(string $table, string $date, float $net, float $rate = 1): void
    {
        $code = 'KPI' . $this->company->idempresa . '-' . ++$this->number;
        $this->assertTrue(DbQuery::table($table)->insert([
            'idempresa' => $this->company->idempresa,
            'codigo' => $code,
            'numero' => $this->number,
            'fecha' => $date,
            'hora' => '10:00:00',
            'neto' => $net,
            'total' => $net,
            'tasaconv' => $rate,
            'coddivisa' => 'EUR',
            'cifnif' => '',
            ($table === AnualKpi::SALES ? 'nombrecliente' : 'nombre') => 'Prueba',
            'codejercicio' => $this->exercise($date),
            'codserie' => Serie::all()[0]->codserie,
            'codpago' => FormaPago::all()[0]->codpago,
            'codalmacen' => Almacen::all()[0]->codalmacen
        ]));
    }

    private function exercise(string $date): string
    {
        $exercise = new Ejercicio();
        $exercise->idempresa = $this->company->idempresa;
        $this->assertTrue($exercise->loadFromDate($date, true, true));
        return $exercise->codejercicio;
    }
}
