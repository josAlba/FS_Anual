<?php

namespace FacturaScripts\Plugins\Anual\Lib;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Model\FacturaCliente;
use FacturaScripts\Dinamic\Model\FacturaProveedor;

/**
 * Ventas, gastos y balance de un año, por meses y trimestres, comparados con el año anterior.
 * Suma el neto (sin impuestos) de las facturas, en la divisa predeterminada.
 */
class AnualKpi
{
    const SALES = 'facturascli';
    const EXPENSES = 'facturasprov';

    /** @var DataBase */
    protected $dataBase;

    /** @var string Fecha de hoy, AAAA-MM-DD */
    protected $today;

    public function __construct(?string $today = null)
    {
        // crea las tablas si no existen
        new FacturaCliente();
        new FacturaProveedor();

        $this->dataBase = new DataBase();
        $this->today = $today ?? date('Y-m-d');
    }

    public function summary(int $idempresa, int $year): array
    {
        $sales = $this->sumByMonth(self::SALES, $idempresa, $year);
        $expenses = $this->sumByMonth(self::EXPENSES, $idempresa, $year);

        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $months[] = $this->period(
                Tools::trans(strtolower(date('F', mktime(0, 0, 0, $month, 1, 2001)))),
                date('Y-m-t', mktime(0, 0, 0, $month, 1, $year)),
                [$sales[$year][$month] ?? 0.0, $expenses[$year][$month] ?? 0.0],
                [$sales[$year - 1][$month] ?? 0.0, $expenses[$year - 1][$month] ?? 0.0]
            );
        }

        $quarters = [];
        foreach (array_chunk($months, 3) as $num => $chunk) {
            $quarters[] = $this->merge('T' . ($num + 1), $chunk);
        }

        $total = $this->merge((string)$year, $months);

        // con el año en curso a medias, lo justo es comparar con las mismas fechas del año anterior
        $partial = $year === (int)substr($this->today, 0, 4) && false === $total['finished'];
        if ($partial) {
            $until = ($year - 1) . substr($this->today, 4);
            $total['previous'] = $this->amounts(
                $this->sumUntil(self::SALES, $idempresa, $year - 1, $until),
                $this->sumUntil(self::EXPENSES, $idempresa, $year - 1, $until)
            );
        }

        return [
            'year' => $year,
            'partial' => $partial,
            'total' => $total,
            'months' => $months,
            'quarters' => $quarters,
            'hasCurrent' => isset($sales[$year]) || isset($expenses[$year]),
            'hasPrevious' => isset($sales[$year - 1]) || isset($expenses[$year - 1])
        ];
    }

    /**
     * Años con facturas de la empresa, del más reciente al más antiguo.
     *
     * @return int[]
     */
    public function years(int $idempresa): array
    {
        $years = [];
        foreach ([self::SALES, self::EXPENSES] as $table) {
            $sql = 'SELECT DISTINCT EXTRACT(YEAR FROM fecha) AS anyo FROM ' . $table
                . ' WHERE idempresa = ' . $this->dataBase->var2str($idempresa) . ';';
            foreach ($this->dataBase->select($sql) as $row) {
                $years[(int)$row['anyo']] = (int)$row['anyo'];
            }
        }

        rsort($years);
        return $years;
    }

    /**
     * Variación en porcentaje, o null si no hay una base positiva con la que comparar.
     */
    public static function variation(float $current, float $previous): ?float
    {
        return $previous > 0 ? round(($current - $previous) * 100 / $previous, 1) : null;
    }

    /**
     * Escala de una gráfica de barras: posición del cero y marcas del eje, en porcentaje de la altura.
     */
    public static function scale(array $periods): array
    {
        $values = [0.0];
        foreach ($periods as $period) {
            foreach (['current', 'previous'] as $key) {
                $values[] = $period[$key]['sales'];
                $values[] = $period[$key]['expenses'];
            }
        }

        $range = max($values) - min($values);
        $step = 1.0;
        if ($range > 0) {
            // redondea el salto a 1, 2, 2,5 o 5 por una potencia de diez
            $power = 10 ** floor(log10($range / 5));
            foreach ([1, 2, 2.5, 5, 10] as $factor) {
                $step = $factor * $power;
                if ($step >= $range / 5) {
                    break;
                }
            }
        }

        $first = (int)floor(min($values) / $step);
        $last = max($first + 1, (int)ceil(max($values) / $step));
        $size = ($last - $first) * $step;
        $ticks = [];
        for ($num = $first; $num <= $last; $num++) {
            $ticks[] = ['value' => $num * $step, 'position' => ($num - $first) * 100 / ($last - $first)];
        }

        return ['size' => $size, 'zero' => -$first * 100 / ($last - $first), 'ticks' => $ticks, 'step' => $step];
    }

    protected function amounts(float $sales, float $expenses): array
    {
        return [
            'sales' => Tools::round($sales),
            'expenses' => Tools::round($expenses),
            'balance' => Tools::round($sales - $expenses)
        ];
    }

    protected function period(string $name, string $end, array $current, array $previous): array
    {
        return [
            'name' => $name,
            'finished' => $end < $this->today,
            'current' => $this->amounts(...$current),
            'previous' => $this->amounts(...$previous)
        ];
    }

    protected function merge(string $name, array $periods): array
    {
        $sum = fn($key, $field) => array_sum(array_map(fn($period) => $period[$key][$field], $periods));
        return [
            'name' => $name,
            'finished' => end($periods)['finished'],
            'current' => $this->amounts($sum('current', 'sales'), $sum('current', 'expenses')),
            'previous' => $this->amounts($sum('previous', 'sales'), $sum('previous', 'expenses'))
        ];
    }

    /**
     * Totales del año y del anterior: [año => [mes => neto]]
     */
    protected function sumByMonth(string $table, int $idempresa, int $year): array
    {
        $sql = 'SELECT EXTRACT(YEAR FROM fecha) AS anyo, EXTRACT(MONTH FROM fecha) AS mes, ' . $this->sumSql() . ' AS neto'
            . ' FROM ' . $table . $this->whereSql($idempresa, ($year - 1) . '-01-01', $year . '-12-31')
            . ' GROUP BY EXTRACT(YEAR FROM fecha), EXTRACT(MONTH FROM fecha);';

        $result = [];
        foreach ($this->dataBase->select($sql) as $row) {
            $result[(int)$row['anyo']][(int)$row['mes']] = (float)$row['neto'];
        }

        return $result;
    }

    protected function sumUntil(string $table, int $idempresa, int $year, string $until): float
    {
        // el 29 de febrero no existe el año anterior
        if (str_ends_with($until, '-02-29')) {
            $until = $year . '-02-28';
        }

        $sql = 'SELECT ' . $this->sumSql() . ' AS neto FROM ' . $table . $this->whereSql($idempresa, $year . '-01-01', $until) . ';';
        return (float)($this->dataBase->select($sql)[0]['neto'] ?? 0);
    }

    protected function sumSql(): string
    {
        // tasaconv son las unidades de la divisa de la factura por cada unidad de la predeterminada
        return 'SUM(neto / COALESCE(NULLIF(tasaconv, 0), 1))';
    }

    protected function whereSql(int $idempresa, string $from, string $until): string
    {
        return ' WHERE idempresa = ' . $this->dataBase->var2str($idempresa)
            . ' AND fecha >= ' . $this->dataBase->var2str($from)
            . ' AND fecha <= ' . $this->dataBase->var2str($until);
    }
}
