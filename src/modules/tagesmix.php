<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/EnergySourceData.php';

$berlin = new DateTimeZone('Europe/Berlin');
$now = new DateTimeImmutable('now', $berlin);
$today = $now->setTime(0, 0);
$requested = $_GET['date'] ?? $today->format('Y-m-d');
$day = EnergyMix::parseDay($requested, $berlin);
$requestedView = $_GET['view'] ?? null;
$chartView = in_array($requestedView, ['bars', 'area'], true) ? $requestedView : 'pie';
$barMetric = ($_GET['unit'] ?? null) === 'percent' ? 'percent' : 'gwh';
$showPrice = ($_GET['price'] ?? null) === '1';
$priceQuery = $showPrice ? ['price' => '1'] : [];
$includeHours = $chartView !== 'pie';
$mix = null;
$error = null;
$powerNotice = null;

if ($day === null || $day > $today) {
    http_response_code(400);
    $error = 'Bitte wähle ein gültiges Datum bis einschließlich heute.';
    $day = $today;
} else {
    $history = null;
    $sourceGroups = null;
    $pieSourceGroups = null;
    try {
        $history = new EnergySourceData($pdo ??= Database::connect(require $projectRoot . '/config/database.php'));
        if (!$includeHours || $mixResolution !== 'detail') {
            $sourceGroups = $history->sourceGroups($includeHours && $mixResolution === 'group');
        }
        if (!$includeHours && $mixResolution === 'group') {
            $pieSourceGroups = $history->sourceGroups(true);
        }
    } catch (Exception $exception) {
        error_log('Energiemix: Energieträgergruppen konnten nicht gelesen werden (' . get_class($exception) . ').');
    }

    if ($day < $today && $history !== null) {
        try {
            $stored = $history->find($day);
            if ($stored !== null) {
                $mix = EnergyMix::calculateDailyMix($stored, $day, $now, $includeHours, $sourceGroups);
            }
        } catch (Exception $exception) {
            error_log('Energiemix: Historische Stromdaten konnten nicht gelesen werden (' . get_class($exception) . ').');
        }
    }

    if ($mix === null) {
        try {
            $power = $day == $today ? EnergyMix::fetchCurrentPublicPower($day) : EnergyMix::fetchPublicPower($requested);
            $mix = EnergyMix::calculateDailyMix($power, $day, $now, $includeHours, $sourceGroups);
            $powerNotice = match (true) {
                ($power['source'] ?? null) === 'web_chart' => 'Ersatzquelle: Energy-Charts-Webdiagramm',
                $power['stale'] ?? false => 'Zuletzt gespeicherter Messstand',
                default => null,
            };
        } catch (Exception $exception) {
            error_log($exception->getMessage());
            http_response_code(502);
            $error = 'Die Daten von Energy-Charts sind gerade nicht verfügbar. Bitte versuche es später erneut.';
        }
    }
}

$date = $day->format('Y-m-d');
$mixChartQuery = $mixRoute + ['date' => $date, 'view' => $chartView];
$mixReference = $day;
$hasChartData = ($mix['shares'] ?? []) !== [] || ($mix['hours'] ?? []) !== [];
?>
<header class="intro intro-compact">
    <div>
        <h1><?= View::e(Modules::titel($modulKey)) ?></h1>
        <p>Öffentliche Nettostromerzeugung nach Energieträger</p>
    </div>
</header>

<section class="panel" aria-labelledby="mix-day-date">
    <header class="panel-header mix-toolbar">
        <?php require __DIR__ . '/mix-variants.php'; ?>
        <?php if ($error === null && $hasChartData): ?>
            <?php
            $chartQuery = $mixRoute + ['date' => $date, 'unit' => $barMetric] + $priceQuery + $resolutionQuery;
            require __DIR__ . '/chart-views.php';
            ?>
        <?php endif; ?>
        <?php
        $dateField = 'date';
        $dateFormat = 'Y-m-d';
        $dateLimit = $today;
        $dateReference = $day;
        $formQuery = $mixRoute + ['view' => $chartView, 'unit' => $barMetric] + $priceQuery + $resolutionQuery;
        require __DIR__ . '/period-date-form.php';
        ?>
    </header>

    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php elseif (!$hasChartData): ?>
        <p class="notice">Für diesen Tag liegen keine darstellbaren Erzeugungsdaten vor.</p>
    <?php elseif ($includeHours): ?>
        <?php require __DIR__ . '/day-bars.php'; ?>
    <?php else: ?>
        <?php require __DIR__ . '/mix-pie.php'; ?>
    <?php endif; ?>
    <p class="status mix-status">
        <time id="mix-day-date" datetime="<?= View::e($date) ?>"><?= $day->format('d.m.Y') ?></time>
        <?php if ($mix !== null && $mix['intervals'] > 0): ?>
            <?php if ($mix['intervals'] < $mix['dayIntervals']): ?>
                · <?= $mix['intervals'] ?> von <?= $mix['dayIntervals'] ?> Intervallen mit Erzeugungsdaten
                <?php if ($day == $today): ?>
                    · Stand <?= $mix['until']->format('H:i') ?> Uhr
                <?php endif; ?>
            <?php else: ?>
                · Daten für den ganzen Tag
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($powerNotice !== null): ?>
            · <?= View::e($powerNotice) ?>
        <?php endif; ?>
    </p>
</section>

<footer class="source">
    Datenquelle <a href="https://api.energy-charts.info/#/">Energy-Charts.info</a> (Fraunhofer ISE) ·
    <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a> · Zeitzone Europe/Berlin
</footer>
