<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/src/objects/Modules.php';
require_once $projectRoot . '/src/objects/View.php';

$modulKey = Modules::auswahl($_GET['modul'] ?? null);
require $projectRoot . '/src/modules/' . $modulKey . '.php';
