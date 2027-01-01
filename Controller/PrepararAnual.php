<?php

namespace FacturaScripts\Plugins\Anual\Controller;

use FacturaScripts\Core\Base\Controller;
use FacturaScripts\Core\DataSrc\Empresas;
use FacturaScripts\Core\Tools;
use FacturaScripts\Dinamic\Lib\AnualCreator;
use FacturaScripts\Plugins\Anual\Lib\AnualException;
use Throwable;

/**
 * Pantalla «Contabilidad → Preparar año»: muestra lo que falta y lo crea.
 */
class PrepararAnual extends Controller
{
    /** @var array */
    public $companies = [];

    /** @var array */
    public $exercises = [];

    /** @var int */
    public $idempresa;

    /** @var array|null */
    public $preview;

    /** @var string */
    public $source = AnualCreator::SOURCE_AUTO;

    /** @var int */
    public $year;

    public function getPageData(): array
    {
        $data = parent::getPageData();
        $data['menu'] = 'accounting';
        $data['title'] = 'Preparar año';
        $data['icon'] = 'fa-solid fa-calendar-plus';
        return $data;
    }

    public function privateCore(&$response, $user, $permissions)
    {
        parent::privateCore($response, $user, $permissions);

        $this->idempresa = (int)$this->request->input('idempresa', $this->empresa->idempresa);
        $this->year = (int)$this->request->input('year', date('Y'));
        $this->source = (string)$this->request->input('source', AnualCreator::SOURCE_AUTO);
        $this->companies = Empresas::all();

        $creator = new AnualCreator();
        $action = $this->request->input('action', '');
        if (in_array($action, ['preview', 'create'], true) && $this->validateFormToken()) {
            $this->execAction($creator, $action);
        }

        $this->exercises = $creator->exercisesWithPlan();
    }

    protected function execAction(AnualCreator $creator, string $action): void
    {
        if (false === Empresas::get($this->idempresa)->exists()) {
            Tools::log()->warning('La empresa elegida no existe.');
            return;
        }

        try {
            if ($action === 'preview') {
                $this->preview = $creator->analyze($this->idempresa, $this->year, $this->source);
                return;
            }

            if (false === $this->permissions->allowUpdate) {
                Tools::log()->warning('not-allowed-modify');
                return;
            }

            // un plan completo son más de mil registros
            @set_time_limit(0);
            $result = $creator->create($this->idempresa, $this->year, $this->source);
            Tools::log()->notice('Ejercicio ' . $result['exercise']->nombre . ($result['created'] ? ' creado' : ' revisado')
                . ': ' . count($result['accounts']) . ' cuentas y ' . count($result['subaccounts']) . ' subcuentas añadidas.');
        } catch (AnualException $exception) {
            Tools::log()->warning($exception->getMessage());
        } catch (Throwable $exception) {
            Tools::log()->error('No se ha guardado ningún cambio: ' . $exception->getMessage());
        }
    }
}
