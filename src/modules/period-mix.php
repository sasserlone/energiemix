<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/HistoricalData.php';

$isYear = $period === 'year';
$berlin = new DateTimeZone('Europe/Berlin');
$now = new DateTimeImmutable('now', $berlin);
$current = $now->setDate((int) $now->format('Y'), $isYear ? 1 : (int) $now->format('n'), 1)->setTime(0, 0);
$periodFormat = $isYear ? 'Y' : 'Y-m';
$columnFormat = $isYear ? 'Y-m' : 'Y-m-d';
$columnInterval = $isYear ? '+1 month' : '+1 day';
$requested = $_GET[$period] ?? $current->format($periodFormat);
$selected = is_string($requested) ? EnergyMix::parseDay($requested . ($isYear ? '-01-01' : '-01'), $berlin) : null;
$chartView = ($_GET['view'] ?? null) === 'pie' ? 'pie' : 'bars';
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

$next = $selected->modify($isYear ? '+1 year' : '+1 month');
if ($error === null) {
    try {
        $history = new HistoricalData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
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
$daysInPeriod = (int) $selected->diff($next)->format('%a');
$columns = $isYear ? 12 : $daysInPeriod;
uasort($sources, static fn (array $a, array $b): int => $b['gwh'] <=> $a['gwh']);
?>
<header class="intro">
    <div>
        <h1><?= View::e(Modules::titel($modulKey)) ?></h1>
        <p>Öffentliche Nettostromerzeugung nach Energieträger</p>
    </div>
    <form method="get" class="date-form">
        <input type="hidden" name="modul" value="<?= View::e($modulKey) ?>">
        <input type="hidden" name="view" value="<?= $chartView ?>">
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
</header>

<section class="panel" aria-labelledby="period-heading">
    <header class="panel-header">
        <div>
            <h2 id="period-heading"><?= View::e($periodLabel) ?></h2>
            <?php if ($error === null): ?>
                <p class="status"><?= $storedDays ?> von <?= $daysInPeriod ?> Tagen mit Daten</p>
            <?php endif; ?>
        </div>
        <?php if ($error === null && $columnMixes !== []): ?>
            <nav class="period-views" aria-label="Diagrammansicht">
                <?php foreach (['bars' => 'Balkendiagramm', 'pie' => 'Tortendiagramm'] as $view => $label): ?>
                    <?php $query = http_build_query(['modul' => $modulKey, $period => $periodValue, 'view' => $view]); ?>
                    <a href="?<?= View::e($query) ?>"<?= $view === $chartView ? ' aria-current="true"' : '' ?>><?= $label ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </header>

    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php elseif ($columnMixes === []): ?>
        <p class="notice">Für <?= $isYear ? 'dieses Jahr' : 'diesen Monat' ?> sind keine Erzeugungsdaten gespeichert.</p>
    <?php elseif ($chartView === 'pie'): ?>
        <?php
        $periodTotal = array_sum(array_column($sources, 'gwh'));
        $shares = [];
        foreach ($sources as $label => $source) {
            $shares[] = $source + ['label' => $label, 'percent' => $source['gwh'] / $periodTotal * 100];
        }
        $mix = ['total' => $periodTotal, 'shares' => $shares];
        $mixTotalLabel = $storedDays === $daysInPeriod
            ? ($isYear ? 'Stromerzeugung im Jahr' : 'Stromerzeugung im Monat')
            : 'Stromerzeugung an den erfassten Tagen';
        require __DIR__ . '/mix-pie.php';
        ?>
    <?php else: ?>
        <?php
        $maximum = max(array_column($columnMixes, 'total'));
        $axisStep = max(100, (int) ceil($maximum / 4 / 100) * 100);
        $axisMax = $axisStep * 4;
        $hasPartialMonths = false;
        ?>
        <figure class="period-figure">
            <div class="period-unit">GWh pro <?= $isYear ? 'Monat' : 'Tag' ?></div>
            <div class="period-scroll" role="region"
                aria-label="<?= $isYear ? 'Monatsbalken' : 'Tagesbalken' ?> für <?= View::e($periodLabel) ?>" tabindex="0">
                <div class="period-plot<?= $isYear ? ' period-plot-year' : '' ?>" style="--columns: <?= $columns ?>">
                    <div class="period-axis" aria-hidden="true">
                        <?php for ($tick = 0; $tick <= 4; $tick++): ?>
                            <span style="--offset: <?= $tick * 25 ?>%"><?= number_format($axisStep * $tick, 0, ',', '.') ?></span>
                        <?php endfor; ?>
                    </div>
                    <ol class="period-bars" role="list">
                        <?php for ($column = $selected; $column < $next; $column = $column->modify($columnInterval)): ?>
                            <?php
                            $key = $column->format($columnFormat);
                            $columnMix = $columnMixes[$key] ?? null;
                            $monthName = $monthNames[(int) $column->format('n') - 1];
                            $columnLabel = $isYear ? mb_substr($monthName, 0, 3, 'UTF-8') : $column->format('j');
                            ?>
                            <li>
                                <?php if ($columnMix === null): ?>
                                    <div class="period-column period-missing">
                                        <span class="period-bar" aria-hidden="true"><span class="period-marker"></span></span>
                                        <time datetime="<?= $key ?>"><?= View::e($columnLabel) ?></time>
                                        <span class="period-hidden">. Keine gespeicherten Daten.</span>
                                    </div>
                                <?php else: ?>
                                    <?php
                                    $name = $isYear ? $monthName . ' ' . $periodValue : $column->format('d.m.Y');
                                    $description = $name . ': ' . View::decimal($columnMix['total']) . ' GWh.';
                                    $partial = $isYear && $columnMix['days'] < (int) $column->format('t');
                                    if ($partial) {
                                        $hasPartialMonths = true;
                                        $description .= ' ' . $columnMix['days'] . ' von ' . $column->format('t') . ' Tagen mit Daten.';
                                    }
                                    $description .= $isYear ? ' Monatsmix öffnen' : ' Tagesmix öffnen';
                                    $url = '/?' . ($isYear ? 'modul=monatsmix&month=' : 'date=') . $key;
                                    ?>
                                    <a class="period-column" href="<?= View::e($url) ?>"
                                        aria-label="<?= View::e($description) ?>" title="<?= View::e($description) ?>">
                                        <span class="period-bar" aria-hidden="true">
                                            <?php foreach ($sources as $label => $source): ?>
                                                <?php if (isset($columnMix['shares'][$label])): ?>
                                                    <?php $gwh = $columnMix['shares'][$label]; ?>
                                                    <span class="period-segment" style="--tone: <?= $source['color'] ?>; --size: <?= sprintf('%.8F', $gwh / $axisMax * 100) ?>%"
                                                        title="<?= View::e($label . ': ' . View::decimal($gwh) . ' GWh') ?>"></span>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </span>
                                        <time datetime="<?= $key ?>"><?= View::e($columnLabel) ?><?= $partial ? '*' : '' ?></time>
                                    </a>
                                <?php endif; ?>
                            </li>
                        <?php endfor; ?>
                    </ol>
                </div>
            </div>
            <figcaption class="period-caption">
                <ul class="period-legend" aria-label="Energieträger">
                    <?php foreach ($sources as $label => $source): ?>
                        <li><span class="swatch" aria-hidden="true" style="--tone: <?= $source['color'] ?>"></span><?= View::e($label) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($columnMixes) < $columns): ?>
                    <p class="status">Die grauen Striche markieren <?= $isYear ? 'Monate' : 'Tage' ?> ohne gespeicherte Daten.</p>
                <?php endif; ?>
                <?php if ($hasPartialMonths): ?>
                    <p class="status">* Für diese Monate liegen nur für einen Teil der Tage Daten vor.</p>
                <?php endif; ?>
            </figcaption>
        </figure>
    <?php endif; ?>
</section>

<footer class="source">
    Datenquelle <a href="https://api.energy-charts.info/#/">Energy-Charts.info</a> (Fraunhofer ISE),
    aus MariaDB · <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a> · Zeitzone Europe/Berlin
</footer>
