<?php

namespace FacturaScripts\Test\Plugins;

use FacturaScripts\Core\Lib\Accounting\AccountingPlanImport;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Lib\AnualCreator;
use FacturaScripts\Dinamic\Model\Cuenta;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Empresa;
use FacturaScripts\Dinamic\Model\Subcuenta;
use FacturaScripts\Plugins\Anual\Lib\AnualException;
use PHPUnit\Framework\TestCase;

/**
 * Cada test usa una empresa propia, que se borra al terminar.
 */
final class AnualCreatorTest extends TestCase
{
    /** @var AnualCreator */
    private $creator;

    /** @var Empresa */
    private $company;

    protected function setUp(): void
    {
        Tools::settingsSet('default', 'codpais', 'ESP');
        $this->creator = new AnualCreator();
        $this->company = new Empresa();
        $this->company->nombre = 'Pruebas Anual';
        $this->company->nombrecorto = 'Anual';
        $this->assertTrue($this->company->save());
    }

    protected function tearDown(): void
    {
        foreach (Ejercicio::all([Where::eq('idempresa', $this->company->idempresa)]) as $exercise) {
            $exercise->delete();
        }
        $this->company->delete();
    }

    public function testDefaultPlanMatchesCoreImport(): void
    {
        $ours = $this->creator->create($this->company->idempresa, 2050)['exercise'];
        $core = $this->exercise(2051);
        $file = FS_FOLDER . '/Core/Data/Codpais/ESP/defaultPlan.csv';
        $this->assertTrue((new AccountingPlanImport())->importCSV($file, $core->codejercicio));

        $this->assertGreaterThan(500, count($this->accounts($ours)));
        $this->assertSame($this->accounts($core), $this->accounts($ours));
        $this->assertSame($this->subaccounts($core), $this->subaccounts($ours));
    }

    public function testCopiesPreviousYear(): void
    {
        $old = $this->smallPlan(2050, 8);
        $this->account($old, '430', 'Clientes', '43', 'CLIENT');
        $this->subaccount($old, '43000007', 'Cliente «Ñ» & hijos <S.L.>', '430');
        $this->subaccount($old, '57000001', 'Caja principal', '57', 'CAJA', 99.5);

        $result = $this->creator->create($this->company->idempresa, 2051);
        $new = $result['exercise'];
        $this->assertTrue($result['created']);
        $this->assertSame(8, (int)$new->longsubcuenta);
        $this->assertSame('01-01-2051', date('d-m-Y', strtotime($new->fechainicio)));
        $this->assertSame('31-12-2051', date('d-m-Y', strtotime($new->fechafin)));
        $this->assertSame($this->accounts($old), $this->accounts($new));
        $this->assertSame($this->subaccounts($old), $this->subaccounts($new));

        // los saldos no se copian
        foreach (Subcuenta::all([Where::eq('codejercicio', $new->codejercicio)]) as $subaccount) {
            $this->assertEquals(0, $subaccount->saldo);
        }
    }

    public function testOnlyAddsWhatIsMissing(): void
    {
        $this->smallPlan(2050, 10);
        $new = $this->exercise(2051);
        $this->account($new, '5', 'Nombre propio');

        $preview = $this->creator->analyze($this->company->idempresa, 2051);
        $this->assertArrayNotHasKey('5', $preview['accounts']);
        $this->assertCount(1, $this->accounts($new), 'analizar no guarda nada');

        $result = $this->creator->create($this->company->idempresa, 2051);
        $this->assertFalse($result['created']);
        $this->assertSame('Nombre propio', $this->accounts($new)['5'][0]);

        $again = $this->creator->create($this->company->idempresa, 2051);
        $this->assertCount(0, $again['accounts']);
        $this->assertCount(0, $again['subaccounts']);
    }

    public function testClosedExerciseIsRejected(): void
    {
        $exercise = $this->exercise(2051);
        $exercise->estado = Ejercicio::EXERCISE_STATUS_CLOSED;
        $this->assertTrue($exercise->save());

        $this->expectException(AnualException::class);
        $this->creator->create($this->company->idempresa, 2051);
    }

    public function testDifferentLengthIsRejected(): void
    {
        $this->smallPlan(2050, 8);
        $this->expectException(AnualException::class);
        $this->creator->create($this->company->idempresa, 2050, AnualCreator::SOURCE_DEFAULT);
    }

    public function testFiscalYearOverlapIsRejected(): void
    {
        $this->exercise(2050, '01-07-2050', '30-06-2051');
        try {
            $this->creator->create($this->company->idempresa, 2051);
            $this->fail('debía rechazarse');
        } catch (AnualException $exception) {
            $this->assertSame(1, Ejercicio::count([Where::eq('idempresa', $this->company->idempresa)]));
        }
    }

    public function testErrorSavesNothing(): void
    {
        $creator = new class extends AnualCreator {
            protected function saveSubaccounts(array $rows, string $codejercicio): void
            {
                throw new AnualException('fallo');
            }
        };

        try {
            $creator->create($this->company->idempresa, 2050);
            $this->fail('debía fallar');
        } catch (AnualException $exception) {
            $this->assertSame(0, Ejercicio::count([Where::eq('idempresa', $this->company->idempresa)]));
        }
    }

    private function exercise(int $year, string $start = '', string $end = '', int $length = 10): Ejercicio
    {
        $exercise = new Ejercicio();
        $exercise->codejercicio = 'T' . substr((string)$year, 1);
        $exercise->nombre = 'Prueba ' . $year;
        $exercise->idempresa = $this->company->idempresa;
        $exercise->fechainicio = $start ?: '01-01-' . $year;
        $exercise->fechafin = $end ?: '31-12-' . $year;
        $exercise->longsubcuenta = $length;
        $this->assertTrue($exercise->save());
        return $exercise;
    }

    private function smallPlan(int $year, int $length): Ejercicio
    {
        $exercise = $this->exercise($year, '', '', $length);
        $this->account($exercise, '4', 'Acreedores y deudores');
        $this->account($exercise, '43', 'Clientes', '4');
        $this->account($exercise, '5', 'Cuentas financieras');
        $this->account($exercise, '57', 'Tesorería', '5');
        $this->subaccount($exercise, str_pad('57', $length, '0'), 'Caja', '57');
        return $exercise;
    }

    private function account(Ejercicio $exercise, string $code, string $name, ?string $parent = null, ?string $special = null): void
    {
        $account = new Cuenta();
        $account->codcuenta = $code;
        $account->codcuentaesp = $special;
        $account->codejercicio = $exercise->codejercicio;
        $account->descripcion = $name;
        $account->parent_codcuenta = $parent;
        $this->assertTrue($account->save());
    }

    private function subaccount(Ejercicio $exercise, string $code, string $name, string $parent, ?string $special = null, float $debit = 0.0): void
    {
        $subaccount = new Subcuenta();
        $subaccount->codcuenta = $parent;
        $subaccount->codcuentaesp = $special;
        $subaccount->codejercicio = $exercise->codejercicio;
        $subaccount->codsubcuenta = $code;
        $subaccount->debe = $debit;
        $subaccount->descripcion = $name;
        $this->assertTrue($subaccount->save());
    }

    private function accounts(Ejercicio $exercise): array
    {
        $rows = [];
        foreach (Cuenta::all([Where::eq('codejercicio', $exercise->codejercicio)], ['codcuenta' => 'ASC']) as $item) {
            $rows[$item->codcuenta] = [$item->descripcion, $item->codcuentaesp, $item->getParent()->codcuenta];
        }
        return $rows;
    }

    private function subaccounts(Ejercicio $exercise): array
    {
        $rows = [];
        foreach (Subcuenta::all([Where::eq('codejercicio', $exercise->codejercicio)], ['codsubcuenta' => 'ASC']) as $item) {
            $rows[$item->codsubcuenta] = [$item->descripcion, $item->codcuentaesp, $item->getAccount()->codcuenta];
        }
        return $rows;
    }
}
