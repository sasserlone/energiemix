<?php

declare(strict_types=1);

$mixVariants = [
    'tagesmix' => ['label' => 'Tag', 'period' => 'date', 'format' => 'Y-m-d'],
    'monatsmix' => ['label' => 'Monat', 'period' => 'month', 'format' => 'Y-m'],
    'jahresmix' => ['label' => 'Jahr', 'period' => 'year', 'format' => 'Y'],
    'gesamtmix' => ['label' => 'Gesamt', 'period' => 'all', 'format' => null],
];
$requestedModule = $_GET['modul'] ?? null;
$requestedVariant = is_string($requestedModule) && isset($mixVariants[$requestedModule])
    ? $requestedModule : ($_GET['mix'] ?? null);
$mixVariant = is_string($requestedVariant) && isset($mixVariants[$requestedVariant]) ? $requestedVariant : 'tagesmix';
$mixRoute = ['modul' => 'strommix', 'mix' => $mixVariant];
$period = $mixVariants[$mixVariant]['period'];

require __DIR__ . ($period === 'date' ? '/tagesmix.php' : '/period-mix.php');
