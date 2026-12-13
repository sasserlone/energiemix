<?php

declare(strict_types=1);

$bars = [];
$sources = [];
$barNotes = [];
$showPercent = $barMetric === 'percent';
$hasMissingHours = false;
$hasPartialHours = false;
$hasRepeatedHour = false;
$midnight = $day->getTimestamp();
$endOfDay = $day->modify('+1 day')->getTimestamp();
$interval = $mix['intervalMinutes'] * 60;

for ($hour = $midnight; $hour < $endOfDay; $hour += 3600) {
    $time = $day->setTimestamp($hour);
    $hourMix = $mix['hours'][$hour] ?? null;
    $label = $time->format('H');
    if ($day->setTimestamp($hour + 3600)->format('H') === $label) {
        $label .= 'a';
        $hasRepeatedHour = true;
    } elseif ($day->setTimestamp($hour - 3600)->format('H') === $label) {
        $label .= 'b';
    }

    $description = '';
    if ($hourMix === null) {
        $hasMissingHours = true;
    } else {
        $zone = $time->format('I') === '1' ? 'MESZ' : 'MEZ';
        $description = $time->format('H:i') . ' Uhr ' . $zone . ': ' . View::decimal($hourMix['total']) . ' GWh.';
        $expected = (int) ceil(($hour + 3600 - $midnight) / $interval) - (int) ceil(($hour - $midnight) / $interval);
        if ($hourMix['intervals'] < $expected) {
            $label .= '*';
            $hasPartialHours = true;
            $description .= ' ' . $hourMix['intervals'] . ' von ' . $expected . ' Intervallen mit Daten.';
        }
        foreach ($hourMix['shares'] as $share) {
            $source = $share['label'];
            $sources[$source] ??= ['color' => $share['color'], 'gwh' => 0.0];
            $sources[$source]['gwh'] += $share['gwh'];
        }
    }

    $bars[] = [
        'datetime' => $time->format(DATE_ATOM),
        'label' => $label,
        'total' => $hourMix['total'] ?? null,
        'shares' => array_column($hourMix['shares'] ?? [], 'gwh', 'label'),
        'href' => null,
        'description' => $description,
    ];
}

uasort($sources, static fn (array $a, array $b): int => $b['gwh'] <=> $a['gwh']);
if ($hasMissingHours) {
    $barNotes[] = 'Die grauen Striche markieren Stunden ohne Messwerte.';
}
if ($hasPartialHours) {
    $barNotes[] = $showPercent
        ? '* Die Anteile dieser Stunden beziehen sich auf die verfügbaren Messwerte.'
        : '* Für diese Stunden liegt nur ein Teil der Messwerte vor.';
}
if ($hasRepeatedHour) {
    $barNotes[] = '02a und 02b sind die beiden 02-Uhr-Stunden der Zeitumstellung.';
}

$axisIncrement = 5;
$barUnit = 'Stunde';
$barUnitQuery = ['modul' => 'tagesmix', 'date' => $day->format('Y-m-d'), 'view' => $chartView];
$priceStart = $day;
$priceEnd = $day->modify('+1 day');
$chartLabel = 'Stundenwerte für ' . $day->format('d.m.Y');
$missingBarLabel = 'Keine Messwerte.';
require __DIR__ . '/mix-bars.php';
