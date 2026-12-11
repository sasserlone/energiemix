<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/HistoricalData.php';

$displayAmount = static fn (float $value): string => $value < 0.05 ? '< 0,1' : View::decimal($value);

$berlin = new DateTimeZone('Europe/Berlin');
$now = new DateTimeImmutable('now', $berlin);
$today = $now->setTime(0, 0);
$requested = $_GET['date'] ?? $today->format('Y-m-d');
$day = EnergyMix::parseDay($requested, $berlin);
$mix = null;
$error = null;

if ($day === null || $day > $today) {
    http_response_code(400);
    $error = 'Bitte wähle ein gültiges Datum bis einschließlich heute.';
    $day = $today;
} else {
    $history = null;
    if ($day < $today) {
        try {
            $history = new HistoricalData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
            $stored = $history->find($requested);
            if ($stored !== null) {
                $mix = EnergyMix::calculateDailyMix($stored, $day, $now);
            }
        } catch (Exception $exception) {
            $history = null;
            error_log('Energiemix: Historische Stromdaten konnten nicht gelesen werden (' . get_class($exception) . ').');
        }
    }

    if ($mix === null) {
        try {
            $power = EnergyMix::fetchPublicPower($requested);
            $mix = EnergyMix::calculateDailyMix($power, $day, $now);
        } catch (Exception $exception) {
            error_log($exception->getMessage());
            http_response_code(502);
            $error = 'Die Daten von Energy-Charts sind gerade nicht verfügbar. Bitte versuche es später erneut.';
        }
        if ($history !== null && $mix !== null && EnergyMix::isComplete($mix)) {
            try {
                $history->insert($requested, $power);
            } catch (Exception $exception) {
                error_log('Energiemix: Historische Stromdaten konnten nicht gespeichert werden (' . get_class($exception) . ').');
            }
        }
    }
}

$stops = [];
$start = 0.0;
foreach ($mix['shares'] ?? [] as $share) {
    $end = $start + $share['percent'];
    $stops[] = sprintf('%s %.8F%%, %s %.8F%%', $share['color'], $start, $share['color'], $end);
    $start = $end;
}

$date = $day->format('Y-m-d');
?>
<header class="intro">
    <div>
        <h1>Strommix Deutschland</h1>
        <p>Öffentliche Nettostromerzeugung nach Energieträger</p>
    </div>

    <form method="get" class="date-form">
        <input type="hidden" name="modul" value="tagesmix">
        <label for="day">Kalendertag</label>
        <div class="date-controls">
            <input type="date" name="date" id="day" value="<?= View::e($date) ?>"
                max="<?= $today->format('Y-m-d') ?>" required>
            <button type="submit">Anzeigen</button>
        </div>
    </form>
</header>

<section class="panel" aria-labelledby="day-heading">
    <header class="panel-header">
        <h2 id="day-heading"><time datetime="<?= View::e($date) ?>"><?= $day->format('d.m.Y') ?></time></h2>
        <?php if ($mix !== null && $mix['intervals'] > 0): ?>
            <p class="status">
                <?php if ($mix['intervals'] < $mix['dayIntervals']): ?>
                    <?= $mix['intervals'] ?> von <?= $mix['dayIntervals'] ?> Intervallen mit Erzeugungsdaten
                    <?php if ($day == $today): ?>
                        · Stand <?= $mix['until']->format('H:i') ?> Uhr
                    <?php endif; ?>
                <?php else: ?>
                    Daten für den ganzen Tag
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </header>

    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php elseif ($stops === []): ?>
        <p class="notice">Für diesen Tag liegen keine darstellbaren Erzeugungsdaten vor.</p>
    <?php else: ?>
        <div class="mix">
            <figure class="figure">
                <div class="pie" aria-hidden="true"
                    style="--slices: <?= View::e(implode(', ', $stops)) ?>"></div>
                <figcaption class="total">
                    <strong><?= View::decimal($mix['total']) ?> <span>GWh</span></strong>
                    <span>Stromerzeugung gesamt</span>
                </figcaption>
            </figure>

            <table>
                <thead>
                    <tr>
                        <th scope="col">Energieträger</th>
                        <th scope="col">GWh</th>
                        <th scope="col">Anteil</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mix['shares'] as $share): ?>
                        <tr>
                            <th scope="row">
                                <span class="swatch" aria-hidden="true" style="--tone: <?= $share['color'] ?>"></span>
                                <?= View::e($share['label']) ?>
                            </th>
                            <td><?= View::e($displayAmount($share['gwh'])) ?></td>
                            <td><?= View::e($displayAmount($share['percent'])) ?>&nbsp;%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<footer class="source">
    Datenquelle <a href="https://api.energy-charts.info/#/">Energy-Charts.info</a> (Fraunhofer ISE) ·
    <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a> · Zeitzone Europe/Berlin
</footer>
