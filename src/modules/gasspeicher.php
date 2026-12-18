<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/GasStorageData.php';

$today = new DateTimeImmutable('today', new DateTimeZone('Europe/Berlin'));
$currentYear = (int) $today->format('Y');
$firstDay = $today->setDate(2011, 1, 1);
$intervals = ['year' => 'Jahr', 'all' => 'Gesamt'];
$requestedInterval = $_GET['interval'] ?? null;
$interval = is_string($requestedInterval) && isset($intervals[$requestedInterval]) ? $requestedInterval : 'year';
$showAll = $interval === 'all';
$views = ['fill' => 'Füllstand', 'flow' => 'Zufluss & Entnahme'];
$requestedView = $_GET['view'] ?? null;
$chartView = is_string($requestedView) && isset($views[$requestedView]) ? $requestedView : 'fill';
$showFlow = $chartView === 'flow';
$firstYear = (int) $firstDay->format('Y');
$requestedYear = $_GET['year'] ?? (string) $currentYear;
$validYear = is_string($requestedYear) && preg_match('/\A[0-9]{4}\z/', $requestedYear) === 1
    && (int) $requestedYear >= $firstYear && (int) $requestedYear <= $currentYear;
$flowYear = $validYear ? (int) $requestedYear : $currentYear;
$selectedYear = $showFlow ? $flowYear : $currentYear;
$yearReference = $today->setDate($selectedYear, 1, 1);
$maxComparisonYears = 5;
$availableYears = [];
$comparisonYears = [];
$readingsByYear = [];
$error = null;
if ($showFlow && !$showAll && !$validYear) {
    http_response_code(400);
    $error = "Bitte wähle ein Kalenderjahr zwischen $firstYear und $currentYear.";
}

try {
    $storage = new GasStorageData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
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
        $yearsToPlot = $showAll ? ['all'] : ($showFlow ? [$flowYear] : [$currentYear, ...$comparisonYears]);
        foreach ($yearsToPlot as $year) {
            $start = $showAll ? $firstDay : $today->setDate($year, 1, 1);
            $end = $showAll ? $today : min($today->setDate($year, 12, 31), $today);
            $readingsByYear[$year] = $showFlow
                ? $storage->dailyChangesForPeriod($start, $end)
                : $storage->forPeriod($start, $end);
        }
    }
} catch (RuntimeException $exception) {
    error_log('Energiemix: Gasspeicherwerte konnten nicht aus MariaDB gelesen werden (' . get_class($exception) . ').');
    http_response_code(503);
    $error = 'Die gespeicherten Gasspeicherfüllstände sind vorübergehend nicht verfügbar.';
}

$currentReadings = $readingsByYear[$showAll ? 'all' : $selectedYear] ?? [];
$latestDate = array_key_last($currentReadings);
$route = ['modul' => 'gasspeicher'];
$flowYearQuery = $flowYear === $currentYear ? [] : ['year' => $flowYear];
$selectionQuery = ['years' => $comparisonYears] + $flowYearQuery;
$periodLabel = $showAll ? "seit $firstYear" : (string) $selectedYear;
$heading = ($showFlow ? 'Zufluss & Entnahme pro Tag ' : 'Füllstand ') . $periodLabel;
$metric = $showFlow ? 'Tagesänderungen' : 'Füllstände';
$emptyNotice = $showAll ? "Es liegen noch keine $metric vor." : "Für $selectedYear liegen noch keine $metric vor.";
$unit = $showFlow ? 'Prozentpunkte' : '%';
$formatValue = $showFlow
    ? static fn (float $value): string => ($value > 0 ? '+' : '') . number_format($value, 2, ',', '.')
    : View::decimal(...);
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
if ($showFlow) {
    $targetStep = max(0.01, ($maximum - $minimum) / 6);
    $magnitude = 10 ** floor(log10($targetStep));
    foreach ([1, 2, 2.5, 5, 10] as $factor) {
        $tickStep = $factor * $magnitude;
        if ($tickStep >= $targetStep) {
            break;
        }
    }
    $lowerTick = min(-1, (int) floor($minimum / $tickStep));
    $upperTick = max(1, (int) ceil($maximum / $tickStep));
}
$axisMin = $lowerTick * $tickStep;
$axisRange = ($upperTick - $lowerTick) * $tickStep;
$plotY = static fn (float $value): float => 1000 * (1 - ($value - $axisMin) / $axisRange);
$zeroY = $plotY(0);
$average = $showFlow && $currentReadings !== [] ? array_sum($currentReadings) / count($currentReadings) : null;
$shortMonths = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
$referenceStart = $showAll ? $firstDay : ($showFlow ? $yearReference : $today->setDate(2000, 1, 1));
$referenceEnd = $showAll ? $today : $referenceStart->modify('+1 year -1 day');
$lastOffset = max(1, (int) $referenceStart->diff($referenceEnd)->days);
$dayKeyFormat = $showAll ? 'Y-m-d' : 'm-d';
$dayLabelFormat = $showAll || $showFlow ? 'd.m.Y' : 'd.m.';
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
$barPaths = ['gain' => [], 'loss' => []];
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
        if ($showFlow) {
            if ($fill !== 0.0) {
                $left = max(0, min(1000 - $barWidth, $x - $barWidth / 2));
                $barPaths[$fill > 0 ? 'gain' : 'loss'][] = sprintf('M%.4F %.4F V%.4F h%.4F V%.4F Z',
                    $left, $zeroY, $y, $barWidth, $zeroY);
            }
            continue;
        }
        $startsLine = $date !== $expectedDate;
        $path[] = sprintf('%s%.4F %.4F', $startsLine ? 'M' : 'L', $x, $y);
        $nextDate = $day->modify('+1 day')->format('Y-m-d');
        if ($date === $lastDate || ($startsLine && !isset($readings[$nextDate]))) {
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
$seriesTones = array_combine(array_keys($series), array_slice($seriesPalette, 0, count($series)));
?>
<header class="intro intro-compact">
    <div><h1><?= View::e(Modules::titel($modulKey)) ?></h1></div>
</header>

<section class="panel gas-storage-comparison" aria-labelledby="gas-storage-heading">
    <header>
        <div class="panel-header mix-toolbar">
            <nav class="period-views" aria-label="Diagrammansicht">
                <?php foreach ($views as $key => $label): ?>
                    <?php $query = http_build_query($route + ['interval' => $interval, 'view' => $key] + $selectionQuery); ?>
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
            <?php if (!$showAll && $showFlow): ?>
                <?php
                $dateField = 'year';
                $dateFormat = 'Y';
                $dateReference = $yearReference;
                $dateMinimum = $firstDay;
                $dateLimit = $today;
                $formQuery = $route + ['interval' => 'year', 'view' => 'flow'];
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
                                $query = http_build_query($route + ['interval' => 'year', 'view' => 'fill', 'years' => $nextYears] + $flowYearQuery);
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
            <?php endif; ?>
            <?php if ($latestDate !== null): ?>
                <p class="status">
                    <strong><?= $formatValue($currentReadings[$latestDate]) ?>&nbsp;<?= $unit ?></strong>
                    · Gastag <time datetime="<?= $latestDate ?>"><?= (new DateTimeImmutable($latestDate))->format('d.m.Y') ?></time>
                </p>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php elseif ($tableRows === []): ?>
        <p class="notice"><?= View::e($emptyNotice) ?></p>
    <?php else: ?>
        <?php if ($currentReadings === []): ?>
            <p class="notice"><?= View::e($emptyNotice) ?></p>
        <?php endif; ?>
        <figure class="period-figure">
            <div class="gas-storage-chart" role="img" aria-label="<?= View::e($heading . ' der deutschen Gasspeicher') ?>">
                <div class="period-axis" aria-hidden="true">
                    <?php for ($tick = $lowerTick; $tick <= $upperTick; $tick++): ?>
                        <?php $axisValue = $tick * $tickStep; ?>
                        <?php $axisLabel = $showFlow ? rtrim(rtrim(number_format($axisValue, 3, ',', '.'), '0'), ',') : $axisValue . '&nbsp;%'; ?>
                        <span style="--offset: <?= sprintf('%.4F', 100 * ($axisValue - $axisMin) / $axisRange) ?>%"><?= $axisLabel ?></span>
                    <?php endfor; ?>
                </div>
                <div class="gas-storage-stage">
                    <svg class="gas-storage-plot" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                        <?php for ($tick = $lowerTick; $tick <= $upperTick; $tick++): ?>
                            <?php $axisY = sprintf('%.4F', $plotY($tick * $tickStep)); ?>
                            <line<?= $showFlow && $tick === 0 ? ' class="gas-storage-zero"' : '' ?> x1="0" x2="1000" y1="<?= $axisY ?>" y2="<?= $axisY ?>" />
                        <?php endfor; ?>
                        <?php if ($showFlow): ?>
                            <?php foreach ($barPaths as $direction => $bars): ?>
                                <path class="gas-storage-bars-<?= $direction ?>" d="<?= implode(' ', $bars) ?>" />
                            <?php endforeach; ?>
                            <?php if ($average !== null): ?>
                                <?php $averageY = sprintf('%.4F', $plotY($average)); ?>
                                <line class="gas-storage-average" x1="0" x2="1000" y1="<?= $averageY ?>" y2="<?= $averageY ?>" />
                            <?php endif; ?>
                        <?php else: ?>
                            <?php foreach (array_reverse($series, true) as $year => $line): ?>
                                <?php if ($line['path'] === '') continue; ?>
                                <g data-year="<?= $year ?>"<?= $showAll || $year === $currentYear ? ' class="gas-storage-current-year"' : '' ?> style="--tone: var(<?= $seriesTones[$year] ?>)">
                                    <path d="<?= $line['path'] ?>" />
                                    <?php foreach ($line['markers'] as [$x, $y]): ?>
                                        <circle cx="<?= sprintf('%.4F', $x) ?>" cy="<?= sprintf('%.4F', $y) ?>" r="4" />
                                    <?php endforeach; ?>
                                </g>
                            <?php endforeach; ?>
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
            <?php if ($showFlow): ?>
                <figcaption class="period-caption">
                    <ul class="period-legend" aria-label="Tagesänderung in Prozentpunkten">
                        <li><span class="swatch" aria-hidden="true" style="--tone: var(--gas-storage-gain)"></span>Zufluss</li>
                        <li><span class="swatch" aria-hidden="true" style="--tone: var(--gas-storage-loss)"></span>Entnahme</li>
                        <?php if ($average !== null): ?>
                            <li><span class="gas-storage-average-key" aria-hidden="true"></span>Ø <?= $showAll ? 'Gesamt' : $selectedYear ?> <?= $formatValue($average) ?>&nbsp;Prozentpunkte</li>
                        <?php endif; ?>
                    </ul>
                </figcaption>
            <?php elseif (!$showAll): ?>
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
        ], JSON_THROW_ON_ERROR | JSON_HEX_TAG) ?></script>
        <details class="gas-storage-values">
            <summary><?= $showAll && !$showFlow ? 'Jahresstände' : 'Tageswerte' ?></summary>
            <div class="gas-storage-table" tabindex="0" role="region" aria-label="<?= $showFlow ? 'Tagesänderungen in Prozentpunkten' : ($showAll ? 'Letzter gemeldeter Füllstand je Jahr' : 'Tageswerte im Jahresvergleich') ?>">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Gastag</th>
                            <?php foreach ($series as $year => $_line): ?>
                                <th scope="col"><?= $showFlow ? 'Tagesänderung' : ($showAll ? 'Füllstand' : $year) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $tableDates = $showAll && !$showFlow ? array_values($yearEndDates) : array_keys($tableRows); ?>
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

<footer class="source">Datenquelle <a href="https://agsi.gie.eu/">GIE AGSI+ (Gas Infrastructure Europe)</a></footer>
