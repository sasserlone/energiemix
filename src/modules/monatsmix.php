<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/HistoricalData.php';

$berlin = new DateTimeZone('Europe/Berlin');
$now = new DateTimeImmutable('now', $berlin);
$currentMonth = $now->modify('first day of this month')->setTime(0, 0);
$requested = $_GET['month'] ?? $currentMonth->format('Y-m');
$month = is_string($requested) ? EnergyMix::parseDay($requested . '-01', $berlin) : null;
$dailyMixes = [];
$sources = [];
$error = null;

if ($month === null || $month > $currentMonth) {
    http_response_code(400);
    $error = 'Bitte wähle einen gültigen Monat bis einschließlich des laufenden Monats.';
    $month = $currentMonth;
} else {
    try {
        $history = new HistoricalData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
        $nextMonth = $month->modify('+1 month');
        foreach ($history->findRange($month->format('Y-m-d'), $nextMonth->format('Y-m-d')) as $date => $power) {
            $day = new DateTimeImmutable($date, $berlin);
            $mix = EnergyMix::calculateDailyMix($power, $day, $now);
            if (!EnergyMix::isComplete($mix)) {
                continue;
            }

            $dailyMixes[$date] = ['total' => $mix['total'], 'shares' => array_column($mix['shares'], 'gwh', 'label')];
            foreach ($mix['shares'] as $share) {
                $label = $share['label'];
                $sources[$label] ??= ['color' => $share['color'], 'gwh' => 0.0];
                $sources[$label]['gwh'] += $share['gwh'];
            }
        }
    } catch (Exception $exception) {
        error_log('Energiemix: Monatsmix konnte nicht aus MariaDB geladen werden (' . get_class($exception) . ').');
        http_response_code(503);
        $error = 'Die gespeicherten Stromdaten sind vorübergehend nicht verfügbar.';
    }
}

$monthNames = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
$monthLabel = $monthNames[(int) $month->format('n') - 1] . ' ' . $month->format('Y');
$daysInMonth = (int) $month->format('t');
$maximum = max([0, ...array_column($dailyMixes, 'total')]);
$axisStep = max(100, (int) ceil($maximum / 4 / 100) * 100);
$axisMax = $axisStep * 4;
uasort($sources, static fn (array $a, array $b): int => $b['gwh'] <=> $a['gwh']);
?>
<header class="intro">
    <div>
        <h1>Monatsmix Deutschland</h1>
        <p>Öffentliche Nettostromerzeugung pro Tag nach Energieträger</p>
    </div>
    <form method="get" class="date-form">
        <input type="hidden" name="modul" value="monatsmix">
        <label for="month">Kalendermonat</label>
        <div class="date-controls">
            <input type="month" id="month" name="month" value="<?= $month->format('Y-m') ?>"
                max="<?= $currentMonth->format('Y-m') ?>" placeholder="JJJJ-MM" pattern="[0-9]{4}-[0-9]{2}" required>
            <button type="submit">Anzeigen</button>
        </div>
    </form>
</header>

<section class="panel" aria-labelledby="month-heading">
    <header class="panel-header">
        <h2 id="month-heading"><?= View::e($monthLabel) ?></h2>
        <?php if ($error === null): ?>
            <p class="status"><?= count($dailyMixes) ?> von <?= $daysInMonth ?> Tagen mit Daten</p>
        <?php endif; ?>
    </header>

    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php elseif ($dailyMixes === []): ?>
        <p class="notice">Für diesen Monat sind keine Erzeugungsdaten gespeichert.</p>
    <?php else: ?>
        <figure class="month-figure">
            <div class="month-unit">GWh pro Tag</div>
            <div class="month-scroll" role="region" aria-label="Tagesbalken für <?= View::e($monthLabel) ?>" tabindex="0">
                <div class="month-plot" style="--days: <?= $daysInMonth ?>">
                    <div class="month-axis" aria-hidden="true">
                        <?php for ($tick = 0; $tick <= 4; $tick++): ?>
                            <span style="--offset: <?= $tick * 25 ?>%"><?= number_format($axisStep * $tick, 0, ',', '.') ?></span>
                        <?php endfor; ?>
                    </div>
                    <ol class="month-bars" role="list">
                        <?php for ($day = $month; $day < $nextMonth; $day = $day->modify('+1 day')): ?>
                            <?php $dayMix = $dailyMixes[$day->format('Y-m-d')] ?? null; ?>
                            <li>
                                <?php if ($dayMix === null): ?>
                                    <div class="month-day month-missing">
                                        <span class="month-bar" aria-hidden="true"><span class="month-marker"></span></span>
                                        <time datetime="<?= $day->format('Y-m-d') ?>"><?= $day->format('j') ?></time>
                                        <span class="month-hidden">. Keine gespeicherten Daten.</span>
                                    </div>
                                <?php else: ?>
                                    <?php $dayLabel = $day->format('d.m.Y') . ': ' . View::decimal($dayMix['total']) . ' GWh. Tagesmix öffnen'; ?>
                                    <a class="month-day" href="/?date=<?= $day->format('Y-m-d') ?>"
                                        aria-label="<?= View::e($dayLabel) ?>" title="<?= View::e($dayLabel) ?>">
                                        <span class="month-bar" aria-hidden="true">
                                            <?php foreach ($sources as $label => $source): ?>
                                                <?php if (isset($dayMix['shares'][$label])): ?>
                                                    <?php $gwh = $dayMix['shares'][$label]; ?>
                                                    <span class="month-segment" style="--tone: <?= $source['color'] ?>; --size: <?= sprintf('%.8F', $gwh / $axisMax * 100) ?>%"
                                                        title="<?= View::e($label . ': ' . View::decimal($gwh) . ' GWh') ?>"></span>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </span>
                                        <time datetime="<?= $day->format('Y-m-d') ?>"><?= $day->format('j') ?></time>
                                    </a>
                                <?php endif; ?>
                            </li>
                        <?php endfor; ?>
                    </ol>
                </div>
            </div>
            <figcaption class="month-caption">
                <ul class="month-legend" aria-label="Energieträger">
                    <?php foreach ($sources as $label => $source): ?>
                        <li><span class="swatch" aria-hidden="true" style="--tone: <?= $source['color'] ?>"></span><?= View::e($label) ?></li>
                    <?php endforeach; ?>
                </ul>
                <?php if (count($dailyMixes) < $daysInMonth): ?>
                    <p class="status">Die grauen Striche markieren Tage ohne gespeicherte Daten.</p>
                <?php endif; ?>
            </figcaption>
        </figure>
    <?php endif; ?>
</section>

<footer class="source">
    Datenquelle <a href="https://api.energy-charts.info/#/">Energy-Charts.info</a> (Fraunhofer ISE),
    aus MariaDB · <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a> · Zeitzone Europe/Berlin
</footer>
