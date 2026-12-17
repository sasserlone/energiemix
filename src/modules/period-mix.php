<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/EnergySourceData.php';

$isYear = $period === 'year';
$isAll = $period === 'all';
$berlin = new DateTimeZone('Europe/Berlin');
$now = new DateTimeImmutable('now', $berlin);
$current = $now->setDate((int) $now->format('Y'), $isYear || $isAll ? 1 : (int) $now->format('n'), 1)->setTime(0, 0);
$periodFormat = $isYear || $isAll ? 'Y' : 'Y-m';
$columnFormat = $isAll ? 'Y' : ($isYear ? 'Y-m' : 'Y-m-d');
$columnInterval = $isAll ? '+1 year' : ($isYear ? '+1 month' : '+1 day');
$requested = $_GET[$period] ?? $current->format($periodFormat);
$selected = $isAll ? $current
    : (is_string($requested) ? EnergyMix::parseDay($requested . ($isYear ? '-01-01' : '-01'), $berlin) : null);
$requestedView = $_GET['view'] ?? null;
$chartView = in_array($requestedView, ['pie', 'area'], true) ? $requestedView : 'bars';
$barMetric = ($_GET['unit'] ?? null) === 'percent' ? 'percent' : 'gwh';
$showPrice = ($_GET['price'] ?? null) === '1';
$priceQuery = $showPrice ? ['price' => '1'] : [];
$columnMixes = [];
$sourceGroups = null;
$pieSourceGroups = null;
$periodTotals = [];
$indicatorTotals = [];
$storedIntervals = 0;
$storedDays = 0;
$error = null;

if ($selected === null || $selected > $current) {
    http_response_code(400);
    $error = $isYear
        ? 'Bitte wähle ein gültiges Jahr bis einschließlich des laufenden Jahres.'
        : 'Bitte wähle einen gültigen Monat bis einschließlich des laufenden Monats.';
    $selected = $current;
}

$next = $selected->modify($isYear || $isAll ? '+1 year' : '+1 month');
if ($error === null) {
    try {
        $history = new EnergySourceData($pdo ??= Database::connect(require $projectRoot . '/config/database.php'));
        if ($chartView === 'pie' || $mixResolution !== 'detail') {
            $sourceGroups = $history->sourceGroups($chartView !== 'pie' && $mixResolution === 'group');
        }
        if ($chartView === 'pie' && $mixResolution === 'group') {
            $pieSourceGroups = $history->sourceGroups(true);
        }
        if ($isAll && ($bounds = $history->dateBounds()) !== null) {
            $selected = new DateTimeImmutable(substr($bounds['start_date'], 0, 4) . '-01-01', $berlin);
            $lastYear = new DateTimeImmutable(substr($bounds['end_date'], 0, 4) . '-01-01', $berlin);
            $next = $lastYear->modify('+1 year');
        }
        foreach ($history->findDailySummaries($selected->format('Y-m-d'), $next->format('Y-m-d')) as $date => $summary) {
            $day = new DateTimeImmutable($date, $berlin);
            if ($chartView === 'pie') {
                $minutes = $summary['intervalMinutes'];
                $storedIntervals += intdiv($day->modify('+1 day')->getTimestamp() - $day->getTimestamp(), $minutes * 60);
                EnergyMix::mergeIndicatorStats($indicatorTotals, $summary['indicators'], $minutes);
            }
            $totals = EnergyMix::positiveSourceTotals($summary['totals']);
            if ($totals === []) {
                continue;
            }

            $key = $day->format($columnFormat);
            $columnMixes[$key] ??= ['totals' => [], 'days' => 0];
            $columnMixes[$key]['days']++;
            $storedDays++;

            foreach ($totals as $source => $gwh) {
                $columnMixes[$key]['totals'][$source] = ($columnMixes[$key]['totals'][$source] ?? 0.0) + $gwh;
                $periodTotals[$source] = ($periodTotals[$source] ?? 0.0) + $gwh;
            }
        }
    } catch (Exception $exception) {
        error_log('Energiemix: ' . $modulKey . ' konnte nicht aus MariaDB geladen werden (' . get_class($exception) . ').');
        http_response_code(503);
        $error = 'Die gespeicherten Stromdaten sind vorübergehend nicht verfügbar.';
    }
}

$monthNames = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
$periodValue = $selected->format($periodFormat);
$periodLabel = $isYear ? $periodValue : $monthNames[(int) $selected->format('n') - 1] . ' ' . $selected->format('Y');
if ($isAll) {
    $startYear = $selected->format('Y');
    $endYear = $next->modify('-1 year')->format('Y');
    $periodLabel = $columnMixes === [] ? 'Alle importierten Jahre' : ($startYear === $endYear ? $startYear : $startYear . '–' . $endYear);
}
$periodQuery = $mixRoute;
if (!$isAll) {
    $periodQuery[$period] = $periodValue;
}
$mixChartQuery = $periodQuery + ['view' => $chartView];
$mixReference = $isAll ? $now : $selected;
$daysInPeriod = (int) $selected->diff($next)->format('%a');
$columns = $isAll ? (int) $selected->diff($next)->format('%y') : ($isYear ? 12 : $daysInPeriod);
$periodMix = EnergyMix::summarize($periodTotals, $sourceGroups);
$sources = array_column($periodMix['shares'], null, 'label');
?>
<header class="intro intro-compact">
    <div>
        <h1><?= View::e(Modules::titel($modulKey)) ?></h1>
        <p>Öffentliche Nettostromerzeugung nach Energieträger</p>
    </div>
</header>

<section class="panel" aria-labelledby="mix-period-label">
    <header class="panel-header mix-toolbar">
        <?php require __DIR__ . '/mix-variants.php'; ?>
        <?php if ($error === null && $columnMixes !== []): ?>
            <?php
            $chartQuery = $periodQuery + ['unit' => $barMetric] + $priceQuery + $resolutionQuery;
            require __DIR__ . '/chart-views.php';
            ?>
        <?php endif; ?>
        <?php if (!$isAll): ?>
            <?php
            $dateField = $period;
            $dateFormat = $periodFormat;
            $dateLimit = $current;
            $dateReference = $selected;
            $formQuery = $mixRoute + ['view' => $chartView, 'unit' => $barMetric] + $priceQuery + $resolutionQuery;
            require __DIR__ . '/period-date-form.php';
            ?>
        <?php endif; ?>
    </header>

    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php elseif ($columnMixes === []): ?>
        <?php $emptyMessage = $isAll
            ? 'Es sind noch keine Erzeugungsdaten gespeichert.'
            : 'Für ' . ($isYear ? 'dieses Jahr' : 'diesen Monat') . ' sind keine Erzeugungsdaten gespeichert.'; ?>
        <p class="notice"><?= View::e($emptyMessage) ?></p>
    <?php elseif ($chartView === 'pie'): ?>
        <?php
        $mix = $periodMix + [
            'sourceTotals' => $periodTotals,
            'indicators' => EnergyMix::summarizeIndicators($indicatorTotals),
            'intervals' => $storedIntervals,
            'dayIntervals' => $storedIntervals,
        ];
        $indicatorHeading = $isAll ? 'Weitere Gesamtwerte' : ($isYear ? 'Weitere Jahreswerte' : 'Weitere Monatswerte');
        $mixTotalLabel = $storedDays === $daysInPeriod
            ? ($isAll ? 'Stromerzeugung im gesamten Zeitraum' : ($isYear ? 'Stromerzeugung im Jahr' : 'Stromerzeugung im Monat'))
            : 'Stromerzeugung an den erfassten Tagen';
        require __DIR__ . '/mix-pie.php';
        ?>
    <?php else: ?>
        <?php
        $bars = [];
        $barNotes = [];
        $columnPlural = $isAll ? 'Jahre' : ($isYear ? 'Monate' : 'Tage');
        $detailVariant = $isAll ? 'jahresmix' : ($isYear ? 'monatsmix' : 'tagesmix');
        $detailQuery = ['modul' => 'strommix', 'mix' => $detailVariant];
        if ($chartView === 'area' || $showPrice || $mixResolution !== 'category') {
            $detailQuery += ['view' => $chartView, 'unit' => $barMetric] + $priceQuery + $resolutionQuery;
        }
        if (count($columnMixes) < $columns) {
            $barNotes[] = 'Die grauen Striche markieren ' . $columnPlural . ' ohne gespeicherte Daten.';
        }
        $hasPartialColumns = false;
        for ($column = $selected; $column < $next; $column = $column->modify($columnInterval)) {
            $key = $column->format($columnFormat);
            $columnData = $columnMixes[$key] ?? null;
            $columnMix = $columnData === null ? null : EnergyMix::summarize($columnData['totals'], $sourceGroups);
            $monthName = $monthNames[(int) $column->format('n') - 1];
            $columnLabel = $isAll ? $key : ($isYear ? mb_substr($monthName, 0, 3, 'UTF-8') : $column->format('j'));
            $name = $isAll ? $key : ($isYear ? $monthName . ' ' . $periodValue : $column->format('d.m.Y'));
            $expectedDays = $isAll ? (int) $column->diff($column->modify('+1 year'))->format('%a') : (int) $column->format('t');
            $description = '';
            if ($columnMix !== null) {
                $description = $name . ': ' . View::decimal($columnMix['total']) . ' GWh.';
                if (($isAll || $isYear) && $columnData['days'] < $expectedDays) {
                    $hasPartialColumns = true;
                    $columnLabel .= '*';
                    $description .= ' ' . $columnData['days'] . ' von ' . $expectedDays . ' Tagen mit Daten.';
                }
            }
            $bars[] = [
                'datetime' => $key,
                'label' => $columnLabel,
                'total' => $columnMix['total'] ?? null,
                'shares' => array_column($columnMix['shares'] ?? [], 'gwh', 'label'),
                'href' => '/?' . http_build_query($detailQuery + [$mixVariants[$detailVariant]['period'] => $key]),
                'description' => $description,
            ];
        }
        if ($hasPartialColumns) {
            $barNotes[] = $barMetric === 'percent'
                ? '* Die Anteile dieser ' . $columnPlural . ' beziehen sich auf die gespeicherten Tage.'
                : '* Für diese ' . $columnPlural . ' liegen nur für einen Teil der Tage Daten vor.';
        }

        $axisIncrement = 100;
        $barUnit = $isAll ? 'Jahr' : ($isYear ? 'Monat' : 'Tag');
        $priceStart = $selected;
        $priceEnd = $next;
        $chartLabel = ($isAll ? 'Jahreswerte' : ($isYear ? 'Monatswerte' : 'Tageswerte')) . ' für ' . $periodLabel;
        $missingBarLabel = 'Keine gespeicherten Daten.';
        require __DIR__ . '/mix-bars.php';
        ?>
    <?php endif; ?>
    <p class="status mix-status">
        <span id="mix-period-label"><?= View::e($periodLabel) ?></span>
        <?php if ($error === null && (!$isAll || $columnMixes !== [])): ?>
            · <?= $storedDays ?> von <?= $daysInPeriod ?> Tagen mit Daten
        <?php endif; ?>
    </p>
</section>

<footer class="source">
    Datenquelle <a href="https://api.energy-charts.info/#/">Energy-Charts.info</a> (Fraunhofer ISE),
    aus MariaDB · <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a> · Zeitzone Europe/Berlin
</footer>
