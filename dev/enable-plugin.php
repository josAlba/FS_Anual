<?php
// activa el plugin Anual y lo despliega en la instalación local
const FS_FOLDER = '/var/www/html';
chdir(FS_FOLDER);
require 'vendor/autoload.php';
require 'config.php';

use FacturaScripts\Core\Base\DataBase;
use FacturaScripts\Core\Cache;
use FacturaScripts\Core\Kernel;
use FacturaScripts\Core\Plugins;
use FacturaScripts\Core\Tools;

(new DataBase())->connect();
Cache::clear();
Kernel::init();
Plugins::isEnabled('Anual') || Plugins::enable('Anual');
Plugins::deploy(true, true);
foreach (Tools::log()->read() as $line) {
    echo $line['level'] . ': ' . $line['message'] . PHP_EOL;
}
echo 'Plugin Anual: ' . (Plugins::isEnabled('Anual') ? 'activo' : 'NO activo') . PHP_EOL;
