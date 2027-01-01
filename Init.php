<?php

namespace FacturaScripts\Plugins\Anual;

use FacturaScripts\Core\Template\InitClass;

final class Init extends InitClass
{
    public function init(): void
    {
    }

    public function update(): void
    {
    }

    public function uninstall(): void
    {
        // no se borra nada: los ejercicios y las cuentas creadas son datos contables del usuario
    }
}
