<?php

namespace FacturaScripts\Plugins\Anual\Lib;

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\DataSrc\Ejercicios;
use FacturaScripts\Core\Tools;
use FacturaScripts\Core\Where;
use FacturaScripts\Dinamic\Lib\Import\CSVImport;
use FacturaScripts\Dinamic\Model\Cuenta;
use FacturaScripts\Dinamic\Model\CuentaEspecial;
use FacturaScripts\Dinamic\Model\Ejercicio;
use FacturaScripts\Dinamic\Model\Subcuenta;
use ParseCsv\Csv;
use Throwable;

/**
 * Prepara el año contable de una empresa: crea el ejercicio si no existe y añade las
 * cuentas y subcuentas que le falten. Nunca modifica ni borra las que ya existen.
 */
class AnualCreator
{
    /** Copia el último ejercicio anterior con plan contable o, si no hay, el plan del país. */
    const SOURCE_AUTO = 'auto';

    /** Plan contable por defecto del país. */
    const SOURCE_DEFAULT = 'plan';

    /** Prefijo para elegir un ejercicio concreto: ejercicio:2026 */
    const SOURCE_EXERCISE = 'ejercicio:';

    /**
     * Calcula lo que falta, sin guardar nada.
     *
     * @throws AnualException
     */
    public function analyze(int $idempresa, int $year, string $source = self::SOURCE_AUTO): array
    {
        if ($year < 1971 || $year > 2099) {
            throw new AnualException('El año debe estar entre 1971 y 2099.');
        }

        $exercise = $this->findExercise($idempresa, $year);
        if ($exercise && false === $exercise->isOpened()) {
            throw new AnualException('El ejercicio ' . $exercise->nombre . ' está cerrado. Ábrelo antes de añadir cuentas.');
        }

        $plan = $this->loadSource($idempresa, $year, $source);
        $code = $exercise ? $exercise->codejercicio : null;
        $currentAccounts = $code ? $this->loadAccounts($code) : [];
        $currentSubaccounts = $code ? $this->loadSubaccounts($code) : [];

        // las subcuentas existentes mandan: no se puede mezclar longitudes en un ejercicio
        if ($currentSubaccounts && $exercise->longsubcuenta != $plan['length']) {
            throw new AnualException('El ejercicio ' . $exercise->nombre . ' usa subcuentas de ' . $exercise->longsubcuenta
                . ' dígitos y el origen elegido, de ' . $plan['length'] . '. Elige otro origen.');
        }

        return [
            'exercise' => $exercise,
            'year' => $year,
            'source' => $plan['name'],
            'length' => $plan['length'],
            'accounts' => array_diff_key($plan['accounts'], $currentAccounts),
            'subaccounts' => array_diff_key($plan['subaccounts'], $currentSubaccounts),
            'existingAccounts' => count($currentAccounts),
            'existingSubaccounts' => count($currentSubaccounts)
        ];
    }

    /**
     * Crea todo lo que falta en una única transacción: o se guarda entero o no se guarda nada.
     *
     * @throws AnualException
     */
    public function create(int $idempresa, int $year, string $source = self::SOURCE_AUTO): array
    {
        // crea las tablas si no existen: en MySQL no puede hacerse dentro de la transacción
        new CuentaEspecial();
        new Ejercicio();
        new Cuenta();
        new Subcuenta();

        $result = $this->analyze($idempresa, $year, $source);

        $dataBase = new DataBase();
        $dataBase->beginTransaction();
        try {
            $this->updateSpecialAccounts($dataBase);
            $result['created'] = null === $result['exercise'];
            $result['exercise'] = $this->saveExercise($result, $idempresa);
            $this->saveAccounts($result['accounts'], $result['exercise']->codejercicio);
            $this->saveSubaccounts($result['subaccounts'], $result['exercise']->codejercicio);
            $dataBase->commit();
        } catch (Throwable $exception) {
            $dataBase->rollback();
            Ejercicios::clear();
            throw $exception;
        }

        return $result;
    }

    /**
     * Ejercicios que se pueden copiar, del más reciente al más antiguo.
     *
     * @return Ejercicio[]
     */
    public function exercisesWithPlan(): array
    {
        return array_values(array_filter(
            Ejercicio::all([], ['fechainicio' => 'DESC']),
            fn($exercise) => $exercise->hasAccountingPlan()
        ));
    }

    /**
     * Ejercicio de la empresa que empieza en el año indicado.
     */
    protected function findExercise(int $idempresa, int $year): ?Ejercicio
    {
        return Ejercicio::findWhere([
            Where::eq('idempresa', $idempresa),
            Where::gte('fechainicio', $year . '-01-01'),
            Where::lte('fechainicio', $year . '-12-31')
        ], ['fechainicio' => 'DESC']);
    }

    protected function loadSource(int $idempresa, int $year, string $source): array
    {
        if ($source === self::SOURCE_DEFAULT) {
            return $this->loadDefaultPlan();
        }

        if ($source === self::SOURCE_AUTO) {
            $where = [Where::eq('idempresa', $idempresa), Where::lt('fechainicio', $year . '-01-01')];
            foreach (Ejercicio::all($where, ['fechainicio' => 'DESC']) as $exercise) {
                if ($exercise->hasAccountingPlan()) {
                    return $this->loadExercisePlan($exercise);
                }
            }
            return $this->loadDefaultPlan();
        }

        $exercise = new Ejercicio();
        if (str_starts_with($source, self::SOURCE_EXERCISE)
            && $exercise->load(substr($source, strlen(self::SOURCE_EXERCISE)))
            && $exercise->hasAccountingPlan()) {
            return $this->loadExercisePlan($exercise);
        }

        throw new AnualException('El origen elegido no existe o no tiene plan contable.');
    }

    protected function loadExercisePlan(Ejercicio $exercise): array
    {
        return [
            'name' => 'Ejercicio ' . $exercise->nombre,
            'length' => (int)$exercise->longsubcuenta,
            'accounts' => $this->loadAccounts($exercise->codejercicio),
            'subaccounts' => $this->loadSubaccounts($exercise->codejercicio)
        ];
    }

    /**
     * Lee el mismo CSV que usa FacturaScripts al importar el plan contable por defecto:
     * los códigos más largos son las subcuentas y el resto, las cuentas.
     */
    protected function loadDefaultPlan(): array
    {
        $country = Tools::settings('default', 'codpais');
        $filePath = Tools::folder('Dinamic', 'Data', 'Lang', Tools::config('lang'), 'defaultPlan.csv');
        if (false === file_exists($filePath)) {
            $filePath = Tools::folder('Dinamic', 'Data', 'Codpais', $country, 'defaultPlan.csv');
        }
        if (false === file_exists($filePath)) {
            throw new AnualException('FacturaScripts no incluye plan contable para el país ' . $country . '.');
        }

        $csv = new Csv();
        $csv->auto($filePath);
        $rows = [];
        foreach ($csv->data as $line) {
            $values = array_values($line);
            if (($values[0] ?? '') !== '') {
                $rows[$values[0]] = ['name' => $values[1] ?? '', 'special' => ($values[2] ?? '') ?: null];
            }
        }

        $lengths = array_unique(array_map(fn($code) => strlen((string)$code), array_keys($rows)));
        if (count($lengths) < 2) {
            throw new AnualException('El plan contable por defecto no es válido.');
        }

        $length = max($lengths);
        $plan = ['name' => 'Plan contable por defecto (' . $country . ')', 'length' => $length, 'accounts' => [], 'subaccounts' => []];
        foreach ($rows as $code => $row) {
            $row['parent'] = $this->findParent((string)$code, $rows);
            $plan[strlen((string)$code) === $length ? 'subaccounts' : 'accounts'][$code] = $row;
        }

        return $plan;
    }

    /**
     * El prefijo más largo del código que también esté en el plan.
     */
    protected function findParent(string $code, array $rows): ?string
    {
        for ($size = strlen($code) - 1; $size > 0; $size--) {
            $parent = substr($code, 0, $size);
            if (isset($rows[$parent])) {
                return $parent;
            }
        }

        return null;
    }

    protected function loadAccounts(string $codejercicio): array
    {
        $rows = [];
        foreach (Cuenta::all([Where::eq('codejercicio', $codejercicio)], ['codcuenta' => 'ASC']) as $account) {
            $rows[$account->codcuenta] = [
                'name' => $account->descripcion,
                'special' => $account->codcuentaesp,
                'parent' => $account->parent_codcuenta
            ];
        }

        return $rows;
    }

    protected function loadSubaccounts(string $codejercicio): array
    {
        $rows = [];
        foreach (Subcuenta::all([Where::eq('codejercicio', $codejercicio)], ['codsubcuenta' => 'ASC']) as $subaccount) {
            $rows[$subaccount->codsubcuenta] = [
                'name' => $subaccount->descripcion,
                'special' => $subaccount->codcuentaesp,
                'parent' => $subaccount->codcuenta
            ];
        }

        return $rows;
    }

    protected function saveExercise(array $result, int $idempresa): Ejercicio
    {
        $exercise = $result['exercise'];
        if (null === $exercise) {
            // el core elige el código y el nombre, también con varias empresas
            $exercise = new Ejercicio();
            $exercise->idempresa = $idempresa;
            $exercise->longsubcuenta = $result['length'];
            if (false === $exercise->loadFromDate('01-01-' . $result['year'])) {
                throw new AnualException('No se ha podido crear el ejercicio ' . $result['year']
                    . '. Si la empresa no usa años naturales, créalo a mano y vuelve a intentarlo.');
            }
            if ($exercise->year() != $result['year']) {
                throw new AnualException('El ejercicio ' . $exercise->nombre . ' ya incluye el 1 de enero de ' . $result['year']
                    . '. Crea a mano el siguiente ejercicio y vuelve a intentarlo.');
            }
            return $exercise;
        }

        if ($exercise->longsubcuenta != $result['length']) {
            $exercise->longsubcuenta = $result['length'];
            if (false === $exercise->save()) {
                throw new AnualException('No se ha podido cambiar la longitud de las subcuentas del ejercicio.');
            }
        }

        return $exercise;
    }

    protected function saveAccounts(array $rows, string $codejercicio): void
    {
        // primero los códigos cortos, para que la cuenta padre ya exista
        uksort($rows, fn($a, $b) => [strlen((string)$a), (string)$a] <=> [strlen((string)$b), (string)$b]);

        foreach ($rows as $code => $row) {
            $account = new Cuenta();
            $account->codcuenta = (string)$code;
            $account->codcuentaesp = $row['special'];
            $account->codejercicio = $codejercicio;
            $account->descripcion = $row['name'];
            $account->parent_codcuenta = $row['parent'];
            if (false === $account->save()) {
                throw new AnualException('No se ha podido crear la cuenta ' . $code . '. No se ha guardado ningún cambio.');
            }
        }
    }

    protected function saveSubaccounts(array $rows, string $codejercicio): void
    {
        foreach ($rows as $code => $row) {
            $subaccount = new Subcuenta();
            $subaccount->codcuenta = $row['parent'];
            $subaccount->codcuentaesp = $row['special'];
            $subaccount->codejercicio = $codejercicio;
            $subaccount->codsubcuenta = (string)$code;
            $subaccount->descripcion = $row['name'];
            if (false === $subaccount->save()) {
                throw new AnualException('No se ha podido crear la subcuenta ' . $code . '. No se ha guardado ningún cambio.');
            }
        }
    }

    /**
     * Igual que el core al importar un plan: las cuentas hacen referencia a estas.
     */
    protected function updateSpecialAccounts(DataBase $dataBase): void
    {
        $sql = CSVImport::updateTableSQL(CuentaEspecial::tableName());
        if (!empty($sql) && false === $dataBase->exec($sql)) {
            throw new AnualException('No se han podido actualizar las cuentas especiales.');
        }
    }
}
