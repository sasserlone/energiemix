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
$mixResolutions = [
    'category' => ['Kategorie', 'layers-2'],
    'group' => ['Gruppiert', 'group'],
    'detail' => ['Detail', 'list-tree'],
];
$requestedResolution = $_GET['resolution'] ?? null;
$mixResolution = is_string($requestedResolution) && isset($mixResolutions[$requestedResolution]) ? $requestedResolution : 'category';
$resolutionQuery = ['resolution' => $mixResolution];
$chartControlLabel = 'Chart';
$chartViews = ['bars' => ['Balkendiagramm', 'chart-column'], 'area' => ['Flächendiagramm', 'chart-area'], 'pie' => ['Tortendiagramm', 'chart-pie']];

require __DIR__ . ($period === 'date' ? '/tagesmix.php' : '/period-mix.php');
