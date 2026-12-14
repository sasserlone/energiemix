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
        $sourceGroups = $history->sourceGroups();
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
$mixReference = $isAll ? $now : $selected;
$daysInPeriod = (int) $selected->diff($next)->format('%a');
$columns = $isAll ? (int) $selected->diff($next)->format('%y') : ($isYear ? 12 : $daysInPeriod);
$periodMix = EnergyMix::summarize($periodTotals, $sourceGroups);
$sources = array_column($periodMix['shares'], null, 'label');
?>
<header class="intro">
    <div>
        <h1><?= View::e($mixVariants[$mixVariant]['label']) ?> Deutschland</h1>
        <p>Öffentliche Nettostromerzeugung nach Energieträger</p>
    </div>
</header>

<section class="panel" aria-labelledby="mix-period-label">
    <?php require __DIR__ . '/mix-variants.php'; ?>
    <header class="panel-header">
        <div class="mix-header-controls">
            <?php if ($error === null && $columnMixes !== []): ?>
                <?php
                $chartQuery = $periodQuery + ['unit' => $barMetric] + $priceQuery;
                require __DIR__ . '/mix-views.php';
                ?>
            <?php endif; ?>
            <?php if (!$isAll): ?>
                <form method="get" class="date-form">
                    <input type="hidden" name="modul" value="strommix">
                    <input type="hidden" name="mix" value="<?= View::e($mixVariant) ?>">
                    <input type="hidden" name="view" value="<?= $chartView ?>">
                    <input type="hidden" name="unit" value="<?= $barMetric ?>">
                    <?php if ($showPrice): ?><input type="hidden" name="price" value="1"><?php endif; ?>
                    <label for="<?= $period ?>"><?= $isYear ? 'Kalenderjahr' : 'Kalendermonat' ?></label>
                    <div class="date-controls">
                        <?php if ($isYear): ?>
                            <input type="text" inputmode="numeric" id="year" name="year" value="<?= $periodValue ?>"
                                placeholder="JJJJ" pattern="[0-9]{4}" maxlength="4" size="6" required>
                        <?php else: ?>
                            <input type="month" id="month" name="month" value="<?= $periodValue ?>"
                                max="<?= $current->format('Y-m') ?>" placeholder="JJJJ-MM" pattern="[0-9]{4}-[0-9]{2}" required>
                        <?php endif; ?>
                        <button type="submit">Anzeigen</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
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
        if ($chartView === 'area' || $showPrice) {
            $detailQuery += ['view' => $chartView, 'unit' => $barMetric] + $priceQuery;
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
                $description .= $isAll ? ' Jahresmix öffnen' : ($isYear ? ' Monatsmix öffnen' : ' Tagesmix öffnen');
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
        $barUnitQuery = $periodQuery + ['view' => $chartView];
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
