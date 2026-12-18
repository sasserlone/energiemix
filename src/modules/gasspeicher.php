<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/GasStorageData.php';
require_once __DIR__ . '/../objects/EnergySourceData.php';

$today = new DateTimeImmutable('today', new DateTimeZone('Europe/Berlin'));
$currentYear = (int) $today->format('Y');
$intervals = ['year' => 'Jahr', 'all' => 'Gesamt'];
$requestedInterval = $_GET['interval'] ?? null;
$interval = is_string($requestedInterval) && isset($intervals[$requestedInterval]) ? $requestedInterval : 'year';
$showAll = $interval === 'all';
$views = ['fill' => 'Füllstand', 'flow' => 'Zufluss & Entnahme', 'generation' => 'Stromerzeugung', 'price' => 'EU-Gaspreis'];
$requestedView = $_GET['view'] ?? null;
$chartView = is_string($requestedView) && isset($views[$requestedView]) ? $requestedView : 'fill';
$showFlow = $chartView === 'flow';
$showGeneration = $chartView === 'generation';
$showPrice = $chartView === 'price';
$showBars = $showFlow || $showGeneration;
$firstYears = ['fill' => 2011, 'flow' => 2011, 'generation' => 2015, 'price' => 2023];
$firstYear = $firstYears[$chartView];
$firstDay = $today->setDate($firstYear, 1, 1);
$singleYearView = $showBars || $showPrice;
$requestedYear = $_GET['year'] ?? (string) $currentYear;
$validYear = is_string($requestedYear) && preg_match('/\A[0-9]{4}\z/', $requestedYear) === 1
    && (int) $requestedYear >= $firstYear && (int) $requestedYear <= $currentYear;
$requestedChartYear = $validYear ? (int) $requestedYear : $currentYear;
$selectedYear = $singleYearView ? $requestedChartYear : $currentYear;
$yearReference = $today->setDate($selectedYear, 1, 1);
$maxComparisonYears = 5;
$availableYears = [];
$comparisonYears = [];
$readingsByYear = [];
$error = null;
if ($singleYearView && !$showAll && !$validYear) {
    http_response_code(400);
    $error = "Bitte wähle ein Kalenderjahr zwischen $firstYear und $currentYear.";
}

try {
    $connection = $pdo ?? Database::connect(require $projectRoot . '/config/database.php');
    $storage = new GasStorageData($connection);
    $availableYears = $storage->previousYears($currentYear);
    $requested = $_GET['years'] ?? [];
    if (is_array($requested)) {
        foreach ($requested as $value) {
            if (is_string($value) && preg_match('/\A[0-9]{4}\z/', $value) === 1) {
                $year = (int) $value;
                if (in_array($year, $availableYears, true) && !in_array($year, $comparisonYears, true)) {
                    $comparisonYears[] = $year;
                    if (count($comparisonYears) === $maxComparisonYears) {
                        break;
                    }
                }
            }
        }
        rsort($comparisonYears, SORT_NUMERIC);
    }
    if ($error === null) {
        if ($showPrice) {
            $start = $showAll ? $firstDay : $yearReference;
            $end = $showAll ? $today : min($today, $yearReference->setDate($selectedYear, 12, 31));
            $readingsByYear[$showAll ? 'all' : $selectedYear] = $storage->euLngPrices($start, $end);
        } elseif ($showGeneration) {
            $start = $showAll ? $firstDay : $yearReference;
            $end = min($today->modify('-1 day'), $showAll ? $today : $yearReference->setDate($selectedYear, 12, 31));
            $readingsByYear = (new EnergySourceData($connection))->gasGeneration($start, $end);
            $readingsByYear['estimated'] = array_map(static fn (float $gwh): float => 1.9 * $gwh, $readingsByYear['total']);
        } else {
            $yearsToPlot = $showAll ? ['all'] : ($showFlow ? [$selectedYear] : [$currentYear, ...$comparisonYears]);
            foreach ($yearsToPlot as $year) {
                $start = $showAll ? $firstDay : $today->setDate($year, 1, 1);
                $end = $showAll ? $today : min($today->setDate($year, 12, 31), $today);
                $readingsByYear[$year] = $showFlow
                    ? $storage->dailyChangesForPeriod($start, $end)
                    : $storage->forPeriod($start, $end);
            }
        }
    }
} catch (RuntimeException $exception) {
    error_log('Energiemix: Gasspeicherwerte konnten nicht aus MariaDB gelesen werden (' . get_class($exception) . ').');
    http_response_code(503);
    $error = match ($chartView) {
        'price' => 'Die EU-LNG-Preise sind vorübergehend nicht verfügbar.',
        'generation' => 'Die Erzeugungsdaten sind vorübergehend nicht verfügbar.',
        default => 'Die gespeicherten Gasspeicherfüllstände sind vorübergehend nicht verfügbar.',
    };
}

$currentReadings = $readingsByYear[$showGeneration ? 'total' : ($showAll ? 'all' : $selectedYear)] ?? [];
$latestDate = array_key_last($currentReadings);
$route = ['modul' => 'gasspeicher'];
$yearQuery = $requestedChartYear === $currentYear ? [] : ['year' => $requestedChartYear];
$selectionQuery = ['years' => $comparisonYears] + $yearQuery;
$periodLabel = $showAll ? "seit $firstYear" : (string) $selectedYear;
$heading = match ($chartView) {
    'price' => 'Europäischer Gaspreisindikator ',
    'generation' => 'Stromerzeugung aus Erdgas ',
    'flow' => 'Zufluss & Entnahme pro Tag ',
    default => 'Füllstand ',
} . $periodLabel;
$metric = match ($chartView) {
    'price' => 'EU-LNG-Preise',
    'generation' => 'Erzeugungsdaten',
    'flow' => 'Tagesänderungen',
    default => 'Füllstände',
};
$emptyNotice = $showAll ? "Es liegen noch keine $metric vor." : "Für $selectedYear liegen noch keine $metric vor.";
$unit = match ($chartView) {
    'price' => '€/MWh',
    'generation' => 'GWh',
    'flow' => 'Prozentpunkte',
    default => '%',
};
$formatValue = match ($chartView) {
    'price' => static fn (float $value): string => number_format($value, 3, ',', '.'),
    'flow' => static fn (float $value): string => ($value > 0 ? '+' : '') . number_format($value, 2, ',', '.'),
    default => View::decimal(...),
};
$minimum = 0;
$maximum = 0;
foreach ($readingsByYear as $readings) {
    if ($readings !== []) {
        $minimum = min($minimum, min($readings));
        $maximum = max($maximum, max($readings));
    }
}
$tickStep = 25;
$lowerTick = 0;
$upperTick = max(4, (int) ceil($maximum / $tickStep));
if ($singleYearView) {
    $targetStep = max(0.01, ($maximum - $minimum) / 6);
    $magnitude = 10 ** floor(log10($targetStep));
    foreach ([1, 2, 2.5, 5, 10] as $factor) {
        $tickStep = $factor * $magnitude;
        if ($tickStep >= $targetStep) {
            break;
        }
    }
    $lowerTick = $showFlow ? min(-1, (int) floor($minimum / $tickStep)) : (int) floor($minimum / $tickStep);
    $upperTick = max(1, (int) ceil($maximum / $tickStep));
}
$axisMin = $lowerTick * $tickStep;
$axisRange = ($upperTick - $lowerTick) * $tickStep;
$plotY = static fn (float $value): float => 1000 * (1 - ($value - $axisMin) / $axisRange);
$zeroY = $plotY(0);
$average = $singleYearView && $currentReadings !== [] ? array_sum($currentReadings) / count($currentReadings) : null;
$shortMonths = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
$referenceStart = $showAll ? $firstDay : ($singleYearView ? $yearReference : $today->setDate(2000, 1, 1));
$referenceEnd = $showAll ? $today : $referenceStart->modify('+1 year -1 day');
$lastOffset = max(1, (int) $referenceStart->diff($referenceEnd)->days);
$dayKeyFormat = $showAll ? 'Y-m-d' : 'm-d';
$dayLabelFormat = $showAll || $singleYearView ? 'd.m.Y' : 'd.m.';
$calendar = [];
$axisLabels = [];
for ($day = $referenceStart, $offset = 0; $day <= $referenceEnd; $day = $day->modify('+1 day'), $offset++) {
    $calendar[$day->format($dayKeyFormat)] = ['x' => $offset / $lastOffset * 1000, 'label' => $day->format($dayLabelFormat)];
    if ($showAll && $day->format('m-d') === '01-01') {
        $axisLabels[$offset] = $day->format('Y');
    } elseif (!$showAll && $day->format('d') === '01') {
        $axisLabels[$offset] = $shortMonths[(int) $day->format('n') - 1];
    }
}

$series = [];
$tableRows = [];
$yearEndDates = [];
$generationLabels = ['public' => 'Öffentlich', 'total' => 'Gesamte Nettoerzeugung', 'estimated' => 'Erdgaseinsatz (geschätzt)'];
$generationWidths = ['public' => 0.65, 'total' => 0.82, 'estimated' => 1.0];
$barPaths = $showGeneration ? ['estimated' => [], 'total' => [], 'public' => []] : ['gain' => [], 'loss' => []];
$barWidth = 860 / count($calendar);
foreach ($readingsByYear as $year => $readings) {
    $path = [];
    $markers = [];
    $expectedDate = null;
    $lastDate = array_key_last($readings);
    foreach ($readings as $date => $fill) {
        $day = new DateTimeImmutable($date, $today->getTimezone());
        $dayKey = $day->format($dayKeyFormat);
        $x = $calendar[$dayKey]['x'];
        $y = $plotY($fill);
        $tableRows[$dayKey][$year] = $fill;
        if ($showBars) {
            if ($fill !== 0.0) {
                $width = $showGeneration ? $barWidth * $generationWidths[$year] : $barWidth;
                $left = max(0, min(1000 - $width, $x - $width / 2));
                $barKey = $showGeneration ? $year : ($fill > 0 ? 'gain' : 'loss');
                $barPaths[$barKey][] = sprintf('M%.4F %.4F V%.4F h%.4F V%.4F Z',
                    $left, $zeroY, $y, $width, $zeroY);
            }
            continue;
        }
        // The EU price series contains publication days. Join consecutive published prices.
        $startsLine = $showPrice ? $path === [] : $date !== $expectedDate;
        $path[] = sprintf('%s%.4F %.4F', $startsLine ? 'M' : 'L', $x, $y);
        $nextDate = $day->modify('+1 day')->format('Y-m-d');
        if ($date === $lastDate || (!$showPrice && $startsLine && !isset($readings[$nextDate]))) {
            $markers[] = [$x, $y];
        }
        $expectedDate = $nextDate;
        if ($showAll) {
            $yearEndDates[$day->format('Y')] = $dayKey;
        }
    }
    $series[$year] = ['path' => implode(' ', $path), 'markers' => $markers];
}
ksort($tableRows);
$seriesPalette = ['--green', '--gas-storage-blue', '--gas-storage-orange', '--gas-storage-purple',
    '--gas-storage-red', '--gas-storage-olive'];
$seriesTones = $showGeneration
    ? ['public' => '--gas-storage-loss', 'total' => '--gas-storage-purple', 'estimated' => '--gas-power-estimated']
    : array_combine(array_keys($series), array_slice($seriesPalette, 0, count($series)));
?>
<header class="intro intro-compact">
    <div><h1><?= View::e(Modules::titel($modulKey)) ?></h1></div>
</header>

<section class="panel gas-storage-comparison" aria-labelledby="gas-storage-heading">
    <header>
        <div class="panel-header mix-toolbar">
            <nav class="period-views" aria-label="Diagrammansicht">
                <?php foreach ($views as $key => $label): ?>
                    <?php
                    $tabSelection = $selectionQuery;
                    if ($requestedChartYear < $firstYears[$key]) {
                        unset($tabSelection['year']);
                    }
                    $query = http_build_query($route + ['interval' => $interval, 'view' => $key] + $tabSelection);
                    ?>
                    <a href="?<?= View::e($query) ?>"<?= $key === $chartView ? ' aria-current="page"' : '' ?>><?= View::e($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <div class="panel-header mix-toolbar">
            <div>
                <span class="mix-toolbar-label" id="gas-storage-interval-label">Intervall</span>
                <nav class="period-views" aria-labelledby="gas-storage-interval-label">
                    <?php foreach ($intervals as $key => $label): ?>
                        <?php $query = http_build_query($route + ['interval' => $key, 'view' => $chartView] + $selectionQuery); ?>
                        <a href="?<?= View::e($query) ?>"<?= $key === $interval ? ' aria-current="page"' : '' ?>><?= $label ?></a>
                    <?php endforeach; ?>
                </nav>
            </div>
            <?php if (!$showAll && $singleYearView): ?>
                <?php
                $dateField = 'year';
                $dateFormat = 'Y';
                $dateReference = $yearReference;
                $dateMinimum = $firstDay;
                $dateLimit = $today;
                $formQuery = $route + ['interval' => 'year', 'view' => $chartView];
                foreach ($comparisonYears as $index => $year) {
                    $formQuery["years[$index]"] = (string) $year;
                }
                require __DIR__ . '/period-date-form.php';
                ?>
            <?php elseif (!$showAll && $availableYears !== []): ?>
                <div>
                    <span class="mix-toolbar-label" id="gas-storage-comparison-label">Bis zu <?= $maxComparisonYears ?> Vergleichsjahre</span>
                    <nav class="period-views gas-storage-years" aria-labelledby="gas-storage-comparison-label">
                        <?php foreach ($availableYears as $year): ?>
                            <?php $selected = in_array($year, $comparisonYears, true); ?>
                            <?php if (!$selected && count($comparisonYears) >= $maxComparisonYears): ?>
                                <a role="link" aria-disabled="true" title="Zuerst ein Vergleichsjahr abwählen"><?= $year ?></a>
                            <?php else: ?>
                                <?php
                                $nextYears = $selected ? array_values(array_diff($comparisonYears, [$year])) : [...$comparisonYears, $year];
                                $query = http_build_query($route + ['interval' => 'year', 'view' => 'fill', 'years' => $nextYears] + $yearQuery);
                                ?>
                                <a href="?<?= View::e($query) ?>" title="<?= $year ?> <?= $selected ? 'ausblenden' : 'einblenden' ?>"<?= $selected ? ' aria-current="true"' : '' ?>><?= $year ?></a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </nav>
                </div>
            <?php endif; ?>
        </div>
    </header>
    <div class="panel-header">
        <div>
            <h2 id="gas-storage-heading"><?= View::e($heading) ?></h2>
            <?php if ($showFlow): ?>
                <p class="status">Änderung zum vorherigen Gastag in Prozentpunkten der Gesamtkapazität</p>
            <?php elseif ($showGeneration): ?>
                <p class="status">Öffentliche und gesamte Nettostromerzeugung aus Erdgas in GWh pro Tag</p>
                <p class="status">Geschätzter Erdgaseinsatz: gesamte Nettoerzeugung × 1,9</p>
            <?php elseif ($showPrice): ?>
                <p class="status">ACER-Preisbewertung für Flüssigerdgas (LNG) in der EU in €/MWh</p>
            <?php endif; ?>
            <?php if ($latestDate !== null): ?>
                <p class="status">
                    <strong><?= $formatValue($currentReadings[$latestDate]) ?>&nbsp;<?= $unit ?></strong>
                    · <?= match ($chartView) { 'generation' => 'Gesamte Nettoerzeugung am', 'price' => 'Veröffentlicht am', default => 'Gastag' } ?>
                    <time datetime="<?= $latestDate ?>"><?= (new DateTimeImmutable($latestDate))->format('d.m.Y') ?></time>
                </p>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php elseif ($tableRows === []): ?>
        <p class="notice"><?= View::e($emptyNotice) ?></p>
    <?php else: ?>
        <?php if (!$showGeneration && $currentReadings === []): ?>
            <p class="notice"><?= View::e($emptyNotice) ?></p>
        <?php endif; ?>
        <figure class="period-figure">
            <div class="gas-storage-chart" role="img" aria-label="<?= View::e($heading . ($showPrice ? ' in €/MWh' : ($showGeneration ? ' in Deutschland' : ' der deutschen Gasspeicher'))) ?>">
                <div class="period-axis" aria-hidden="true">
                    <?php for ($tick = $lowerTick; $tick <= $upperTick; $tick++): ?>
                        <?php $axisValue = $tick * $tickStep; ?>
                        <?php $axisLabel = $singleYearView ? rtrim(rtrim(number_format($axisValue, 3, ',', '.'), '0'), ',') : $axisValue . '&nbsp;%'; ?>
                        <span style="--offset: <?= sprintf('%.4F', 100 * ($axisValue - $axisMin) / $axisRange) ?>%"><?= $axisLabel ?></span>
                    <?php endfor; ?>
                </div>
                <div class="gas-storage-stage">
                    <svg class="gas-storage-plot" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                        <?php for ($tick = $lowerTick; $tick <= $upperTick; $tick++): ?>
                            <?php $axisY = sprintf('%.4F', $plotY($tick * $tickStep)); ?>
                            <line<?= $showFlow && $tick === 0 ? ' class="gas-storage-zero"' : '' ?> x1="0" x2="1000" y1="<?= $axisY ?>" y2="<?= $axisY ?>" />
                        <?php endfor; ?>
                        <?php if ($showBars): ?>
                            <?php foreach ($barPaths as $direction => $bars): ?>
                                <path class="gas-storage-bars-<?= $direction ?>"<?php if ($showGeneration): ?> fill="var(<?= $seriesTones[$direction] ?>)"<?php endif; ?> d="<?= implode(' ', $bars) ?>" />
                            <?php endforeach; ?>
                        <?php else: ?>
                            <?php foreach (array_reverse($series, true) as $year => $line): ?>
                                <?php if ($line['path'] === '') continue; ?>
                                <g data-year="<?= $year ?>"<?= $showPrice || $showAll || $year === $currentYear ? ' class="gas-storage-current-year"' : '' ?> style="--tone: var(<?= $seriesTones[$year] ?>)">
                                    <path d="<?= $line['path'] ?>" />
                                    <?php foreach ($line['markers'] as [$x, $y]): ?>
                                        <circle cx="<?= sprintf('%.4F', $x) ?>" cy="<?= sprintf('%.4F', $y) ?>" r="4" />
                                    <?php endforeach; ?>
                                </g>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <?php if ($average !== null): ?>
                            <?php $averageY = sprintf('%.4F', $plotY($average)); ?>
                            <line class="gas-storage-average" x1="0" x2="1000" y1="<?= $averageY ?>" y2="<?= $averageY ?>" />
                        <?php endif; ?>
                    </svg>
                    <span class="gas-storage-guide" aria-hidden="true" hidden></span>
                    <div class="gas-storage-tooltip" aria-hidden="true" hidden>
                        <strong></strong>
                        <ul></ul>
                    </div>
                </div>
                <div class="gas-storage-dates<?= $showAll ? ' gas-storage-dates-all' : '' ?>" aria-hidden="true">
                    <?php foreach ($axisLabels as $offset => $label): ?>
                        <?php $axisPosition = $offset / $lastOffset * 100; ?>
                        <span<?php if ($offset === 0): ?> class="axis-start"<?php elseif ($axisPosition > 98): ?> class="axis-end"<?php endif; ?> style="left: <?= sprintf('%.4F', $axisPosition) ?>%"><?= $label ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if ($showGeneration): ?>
                <figcaption class="period-caption">
                    <ul class="period-legend" aria-label="Stromerzeugung aus Erdgas">
                        <?php foreach ($generationLabels as $key => $label): ?>
                            <li><span class="swatch" aria-hidden="true" style="--tone: var(<?= $seriesTones[$key] ?>)"></span><?= $label ?></li>
                        <?php endforeach; ?>
                        <?php if ($average !== null): ?>
                            <li><span class="gas-storage-average-key" aria-hidden="true"></span>Ø Gesamte Nettoerzeugung <?= $formatValue($average) ?>&nbsp;GWh/Tag</li>
                        <?php endif; ?>
                    </ul>
                </figcaption>
            <?php elseif ($showFlow): ?>
                <figcaption class="period-caption">
                    <ul class="period-legend" aria-label="Tagesänderung in Prozentpunkten">
                        <li><span class="swatch" aria-hidden="true" style="--tone: var(--gas-storage-gain)"></span>Zufluss</li>
                        <li><span class="swatch" aria-hidden="true" style="--tone: var(--gas-storage-loss)"></span>Entnahme</li>
                        <?php if ($average !== null): ?>
                            <li><span class="gas-storage-average-key" aria-hidden="true"></span>Ø <?= $showAll ? 'Gesamt' : $selectedYear ?> <?= $formatValue($average) ?>&nbsp;Prozentpunkte</li>
                        <?php endif; ?>
                    </ul>
                </figcaption>
            <?php elseif ($showPrice && $average !== null): ?>
                <figcaption class="period-caption">
                    <ul class="period-legend" aria-label="EU-LNG-Preis">
                        <li><span class="swatch" aria-hidden="true" style="--tone: var(--green)"></span>EU-LNG-Preis</li>
                        <li><span class="gas-storage-average-key" aria-hidden="true"></span>Ø <?= $formatValue($average) ?>&nbsp;€/MWh</li>
                    </ul>
                </figcaption>
            <?php elseif (!$showAll && !$showPrice): ?>
                <figcaption class="period-caption">
                    <ul class="period-legend" aria-label="Dargestellte Kalenderjahre">
                        <?php foreach ($seriesTones as $year => $tone): ?>
                            <li><span class="swatch" aria-hidden="true" style="--tone: var(<?= $tone ?>)"></span><?= $year ?><?= $year === $currentYear ? ' (laufendes Jahr)' : '' ?></li>
                        <?php endforeach; ?>
                    </ul>
                </figcaption>
            <?php endif; ?>
        </figure>
        <script id="gas-storage-chart-data" type="application/json"><?= json_encode([
            'days' => array_values(array_map(
                static fn (string $dayKey): array => [$calendar[$dayKey]['label'], $tableRows[$dayKey] ?? []],
                array_keys($calendar)
            )),
            'tones' => $seriesTones,
            'showFlow' => $showFlow,
            'showPrice' => $showPrice,
            'generationLabels' => $showGeneration ? $generationLabels : null,
        ], JSON_THROW_ON_ERROR | JSON_HEX_TAG) ?></script>
        <details class="gas-storage-values">
            <summary><?= $showAll && !$singleYearView ? 'Jahresstände' : 'Tageswerte' ?></summary>
            <div class="gas-storage-table" tabindex="0" role="region" aria-label="<?= $showPrice ? 'EU-LNG-Preise in €/MWh' : ($showGeneration ? 'Stromerzeugung in GWh pro Tag' : ($showFlow ? 'Tagesänderungen in Prozentpunkten' : ($showAll ? 'Letzter gemeldeter Füllstand je Jahr' : 'Tageswerte im Jahresvergleich'))) ?>">
                <table>
                    <thead>
                        <tr>
                            <th scope="col"><?= $showPrice ? 'Veröffentlichungsdatum' : ($showGeneration ? 'Kalendertag' : 'Gastag') ?></th>
                            <?php foreach ($series as $year => $_line): ?>
                                <th scope="col"><?= $showPrice ? 'EU-LNG-Preis' : ($showGeneration ? $generationLabels[$year] : ($showFlow ? 'Tagesänderung' : ($showAll ? 'Füllstand' : $year))) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $tableDates = $showAll && !$singleYearView ? array_values($yearEndDates) : array_keys($tableRows); ?>
                        <?php foreach (array_reverse($tableDates) as $dayKey): ?>
                            <tr>
                                <th scope="row"><?= $calendar[$dayKey]['label'] ?></th>
                                <?php foreach ($series as $year => $_line): ?>
                                    <td><?= isset($tableRows[$dayKey][$year]) ? $formatValue($tableRows[$dayKey][$year]) . '&nbsp;' . $unit : '–' ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    <?php endif; ?>
</section>

<footer class="source">
    Datenquelle
    <?php if ($showPrice): ?>
        <a href="https://aegis.acer.europa.eu/terminal/price_assessments">ACER · LNG Price Assessment</a>
    <?php elseif ($showGeneration): ?>
        <a href="https://www.energy-charts.info/">Energy-Charts.info (Fraunhofer ISE)</a>
    <?php else: ?>
        <a href="https://agsi.gie.eu/">GIE AGSI+ (Gas Infrastructure Europe)</a>
    <?php endif; ?>
</footer>
