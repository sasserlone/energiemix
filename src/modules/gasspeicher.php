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
$maxComparisonYears = 5;
$availableYears = [];
$comparisonYears = [];
$readingsByYear = [];
$maxFill = 0;
$error = false;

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
    if ($showAll) {
        $readingsByYear['all'] = $storage->forPeriod($firstDay, $today);
    } else {
        foreach ([$currentYear, ...$comparisonYears] as $year) {
            $yearStart = $today->setDate($year, 1, 1);
            $yearEnd = min($today->setDate($year, 12, 31), $today);
            $readingsByYear[$year] = $storage->forPeriod($yearStart, $yearEnd);
        }
    }
} catch (RuntimeException $exception) {
    error_log('Energiemix: Gasspeicherwerte konnten nicht aus MariaDB gelesen werden (' . get_class($exception) . ').');
    http_response_code(503);
    $error = true;
}

$currentReadings = $readingsByYear[$showAll ? 'all' : $currentYear] ?? [];
$latestDate = array_key_last($currentReadings);
$route = ['modul' => 'gasspeicher'];
$heading = $showAll ? 'Füllstand seit ' . $firstDay->format('Y') : 'Füllstand ' . $currentYear;
$emptyNotice = $showAll ? 'Es liegen noch keine Füllstände vor.' : "Für $currentYear liegen noch keine Füllstände vor.";
foreach ($readingsByYear as $readings) {
    if ($readings !== []) {
        $maxFill = max($maxFill, max($readings));
    }
}
$axisMax = max(100, (int) ceil($maxFill / 25) * 25);
$shortMonths = ['Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez'];
$referenceStart = $showAll ? $firstDay : $today->setDate(2000, 1, 1); // A leap year aligns month/day positions for comparisons.
$referenceEnd = $showAll ? $today : $referenceStart->setDate(2000, 12, 31);
$lastOffset = max(1, (int) $referenceStart->diff($referenceEnd)->days);
$dayKeyFormat = $showAll ? 'Y-m-d' : 'm-d';
$dayLabelFormat = $showAll ? 'd.m.Y' : 'd.m.';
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
foreach ($readingsByYear as $year => $readings) {
    $path = [];
    $markers = [];
    $expectedDate = null;
    $lastDate = array_key_last($readings);
    foreach ($readings as $date => $fill) {
        $day = new DateTimeImmutable($date, $today->getTimezone());
        $dayKey = $day->format($dayKeyFormat);
        $x = $calendar[$dayKey]['x'];
        $y = 1000 * (1 - $fill / $axisMax);
        $startsLine = $date !== $expectedDate;
        $path[] = sprintf('%s%.4F %.4F', $startsLine ? 'M' : 'L', $x, $y);
        $nextDate = $day->modify('+1 day')->format('Y-m-d');
        if ($date === $lastDate || ($startsLine && !isset($readings[$nextDate]))) {
            $markers[] = [$x, $y];
        }
        $expectedDate = $nextDate;
        $tableRows[$dayKey][$year] = $fill;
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
    <header class="panel-header mix-toolbar">
        <div>
            <span class="mix-toolbar-label" id="gas-storage-interval-label">Intervall</span>
            <nav class="period-views" aria-labelledby="gas-storage-interval-label">
                <?php foreach ($intervals as $key => $label): ?>
                    <?php $query = http_build_query($route + ['interval' => $key, 'years' => $comparisonYears]); ?>
                    <a href="?<?= View::e($query) ?>"<?= $key === $interval ? ' aria-current="page"' : '' ?>><?= $label ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <?php if (!$showAll && $availableYears !== []): ?>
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
                            $query = http_build_query($route + ['interval' => 'year', 'years' => $nextYears]);
                            ?>
                            <a href="?<?= View::e($query) ?>" title="<?= $year ?> <?= $selected ? 'ausblenden' : 'einblenden' ?>"<?= $selected ? ' aria-current="true"' : '' ?>><?= $year ?></a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            </div>
        <?php endif; ?>
    </header>
    <div class="panel-header">
        <div>
            <h2 id="gas-storage-heading"><?= View::e($heading) ?></h2>
            <?php if ($latestDate !== null): ?>
                <p class="status">
                    <strong><?= View::decimal($currentReadings[$latestDate]) ?>&nbsp;%</strong>
                    · Gastag <time datetime="<?= $latestDate ?>"><?= (new DateTimeImmutable($latestDate))->format('d.m.Y') ?></time>
                </p>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($error): ?>
        <p class="notice" role="alert">Die gespeicherten Gasspeicherfüllstände sind vorübergehend nicht verfügbar.</p>
    <?php elseif ($tableRows === []): ?>
        <p class="notice"><?= View::e($emptyNotice) ?></p>
    <?php else: ?>
        <?php if ($currentReadings === []): ?>
            <p class="notice"><?= View::e($emptyNotice) ?></p>
        <?php endif; ?>
        <figure class="period-figure">
            <div class="gas-storage-chart" role="img" aria-label="Füllstand der deutschen Gasspeicher <?= $showAll ? 'seit ' . $firstDay->format('Y') : 'im Jahresvergleich' ?> in Prozent">
                <div class="period-axis" aria-hidden="true">
                    <?php for ($tick = 0; $tick <= $axisMax; $tick += 25): ?>
                        <span style="--offset: <?= sprintf('%.4F', 100 * $tick / $axisMax) ?>%"><?= $tick ?>&nbsp;%</span>
                    <?php endfor; ?>
                </div>
                <div class="gas-storage-stage">
                    <svg class="gas-storage-plot" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                        <?php for ($tick = 0; $tick <= $axisMax; $tick += 25): ?>
                            <?php $axisY = sprintf('%.4F', 1000 * (1 - $tick / $axisMax)); ?>
                            <line x1="0" x2="1000" y1="<?= $axisY ?>" y2="<?= $axisY ?>" />
                        <?php endfor; ?>
                        <?php foreach (array_reverse($series, true) as $year => $line): ?>
                            <?php if ($line['path'] === '') continue; ?>
                                <g data-year="<?= $year ?>"<?= $showAll || $year === $currentYear ? ' class="gas-storage-current-year"' : '' ?> style="--tone: var(<?= $seriesTones[$year] ?>)">
                                <path d="<?= $line['path'] ?>" />
                                <?php foreach ($line['markers'] as [$x, $y]): ?>
                                    <circle cx="<?= sprintf('%.4F', $x) ?>" cy="<?= sprintf('%.4F', $y) ?>" r="4" />
                                <?php endforeach; ?>
                            </g>
                        <?php endforeach; ?>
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
            <?php if (!$showAll): ?>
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
        ], JSON_THROW_ON_ERROR | JSON_HEX_TAG) ?></script>
        <details class="gas-storage-values">
            <summary><?= $showAll ? 'Jahresstände' : 'Tageswerte' ?></summary>
            <div class="gas-storage-table" tabindex="0" role="region" aria-label="<?= $showAll ? 'Letzter gemeldeter Füllstand je Jahr' : 'Tageswerte im Jahresvergleich' ?>">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Gastag</th>
                            <?php foreach ($series as $year => $_line): ?>
                                <th scope="col"><?= $showAll ? 'Füllstand' : $year ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $tableDates = $showAll ? array_values($yearEndDates) : array_keys($tableRows); ?>
                        <?php foreach (array_reverse($tableDates) as $dayKey): ?>
                            <tr>
                                <th scope="row"><?= $calendar[$dayKey]['label'] ?></th>
                                <?php foreach ($series as $year => $_line): ?>
                                    <td><?= isset($tableRows[$dayKey][$year]) ? View::decimal($tableRows[$dayKey][$year]) . '&nbsp;%' : '–' ?></td>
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
