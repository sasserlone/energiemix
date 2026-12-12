<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/HistoricalData.php';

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
$chartView = ($_GET['view'] ?? null) === 'pie' ? 'pie' : 'bars';
$barMetric = ($_GET['unit'] ?? null) === 'percent' ? 'percent' : 'gwh';
$columnMixes = [];
$sources = [];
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
        $history = new HistoricalData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
        if ($isAll && ($bounds = $history->dateBounds()) !== null) {
            $selected = new DateTimeImmutable(substr($bounds['start_date'], 0, 4) . '-01-01', $berlin);
            $lastYear = new DateTimeImmutable(substr($bounds['end_date'], 0, 4) . '-01-01', $berlin);
            $next = $lastYear->modify('+1 year');
        }
        foreach ($history->findRange($selected->format('Y-m-d'), $next->format('Y-m-d')) as $date => $power) {
            $day = new DateTimeImmutable($date, $berlin);
            $dailyMix = EnergyMix::calculateDailyMix($power, $day, $now);
            if (!EnergyMix::isComplete($dailyMix)) {
                continue;
            }

            $key = $day->format($columnFormat);
            $columnMixes[$key] ??= ['total' => 0.0, 'shares' => [], 'days' => 0];
            $columnMixes[$key]['total'] += $dailyMix['total'];
            $columnMixes[$key]['days']++;
            $storedDays++;

            foreach ($dailyMix['shares'] as $share) {
                $label = $share['label'];
                $columnMixes[$key]['shares'][$label] = ($columnMixes[$key]['shares'][$label] ?? 0.0) + $share['gwh'];
                $sources[$label] ??= ['color' => $share['color'], 'gwh' => 0.0];
                $sources[$label]['gwh'] += $share['gwh'];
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
$periodQuery = ['modul' => $modulKey];
if (!$isAll) {
    $periodQuery[$period] = $periodValue;
}
$daysInPeriod = (int) $selected->diff($next)->format('%a');
$columns = $isAll ? (int) $selected->diff($next)->format('%y') : ($isYear ? 12 : $daysInPeriod);
uasort($sources, static fn (array $a, array $b): int => $b['gwh'] <=> $a['gwh']);
?>
<header class="intro">
    <div>
        <h1><?= View::e(Modules::titel($modulKey)) ?></h1>
        <p>Öffentliche Nettostromerzeugung nach Energieträger</p>
    </div>
    <?php if (!$isAll): ?>
        <form method="get" class="date-form">
            <input type="hidden" name="modul" value="<?= View::e($modulKey) ?>">
            <input type="hidden" name="view" value="<?= $chartView ?>">
            <input type="hidden" name="unit" value="<?= $barMetric ?>">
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
</header>

<section class="panel" aria-labelledby="period-heading">
    <header class="panel-header">
        <div>
            <h2 id="period-heading"><?= View::e($periodLabel) ?></h2>
            <?php if ($error === null && (!$isAll || $columnMixes !== [])): ?>
                <p class="status"><?= $storedDays ?> von <?= $daysInPeriod ?> Tagen mit Daten</p>
            <?php endif; ?>
        </div>
        <?php if ($error === null && $columnMixes !== []): ?>
            <?php
            $chartQuery = $periodQuery + ['unit' => $barMetric];
            require __DIR__ . '/mix-views.php';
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
        $periodTotal = array_sum(array_column($sources, 'gwh'));
        $shares = [];
        foreach ($sources as $label => $source) {
            $shares[] = $source + ['label' => $label, 'percent' => $source['gwh'] / $periodTotal * 100];
        }
        $mix = ['total' => $periodTotal, 'shares' => $shares];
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
        if (count($columnMixes) < $columns) {
            $barNotes[] = 'Die grauen Striche markieren ' . $columnPlural . ' ohne gespeicherte Daten.';
        }
        $hasPartialColumns = false;
        for ($column = $selected; $column < $next; $column = $column->modify($columnInterval)) {
            $key = $column->format($columnFormat);
            $columnMix = $columnMixes[$key] ?? null;
            $monthName = $monthNames[(int) $column->format('n') - 1];
            $columnLabel = $isAll ? $key : ($isYear ? mb_substr($monthName, 0, 3, 'UTF-8') : $column->format('j'));
            $name = $isAll ? $key : ($isYear ? $monthName . ' ' . $periodValue : $column->format('d.m.Y'));
            $expectedDays = $isAll ? (int) $column->diff($column->modify('+1 year'))->format('%a') : (int) $column->format('t');
            $description = '';
            if ($columnMix !== null) {
                $description = $name . ': ' . View::decimal($columnMix['total']) . ' GWh.';
                if (($isAll || $isYear) && $columnMix['days'] < $expectedDays) {
                    $hasPartialColumns = true;
                    $columnLabel .= '*';
                    $description .= ' ' . $columnMix['days'] . ' von ' . $expectedDays . ' Tagen mit Daten.';
                }
                $description .= $isAll ? ' Jahresmix öffnen' : ($isYear ? ' Monatsmix öffnen' : ' Tagesmix öffnen');
            }
            $bars[] = [
                'datetime' => $key,
                'label' => $columnLabel,
                'total' => $columnMix['total'] ?? null,
                'shares' => $columnMix['shares'] ?? [],
                'href' => '/?' . ($isAll ? 'modul=jahresmix&year=' : ($isYear ? 'modul=monatsmix&month=' : 'date=')) . $key,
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
        $barUnitQuery = $periodQuery + ['view' => 'bars'];
        $chartLabel = ($isAll ? 'Jahresbalken' : ($isYear ? 'Monatsbalken' : 'Tagesbalken')) . ' für ' . $periodLabel;
        $missingBarLabel = 'Keine gespeicherten Daten.';
        require __DIR__ . '/mix-bars.php';
        ?>
    <?php endif; ?>
</section>

<footer class="source">
    Datenquelle <a href="https://api.energy-charts.info/#/">Energy-Charts.info</a> (Fraunhofer ISE),
    aus MariaDB · <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a> · Zeitzone Europe/Berlin
</footer>
