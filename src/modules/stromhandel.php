<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/EnergyMix.php';
require_once __DIR__ . '/../objects/EnergyTradeData.php';

$variants = [
    'tageshandel' => ['Tageshandel', 'date', 'Y-m-d', 'Stunde'],
    'monatshandel' => ['Monatshandel', 'month', 'Y-m', 'Tag'],
    'jahreshandel' => ['Jahreshandel', 'year', 'Y', 'Monat'],
    'gesamthandel' => ['Gesamthandel', null, null, 'Jahr'],
];
$requestedVariant = $_GET['trade'] ?? null;
$variant = is_string($requestedVariant) && isset($variants[$requestedVariant]) ? $requestedVariant : 'tageshandel';
[$variantLabel, $field, $dateFormat, $unit] = $variants[$variant];
$berlin = new DateTimeZone('Europe/Berlin');
$today = new DateTimeImmutable('today', $berlin);
$months = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
$error = null;
$series = [];
$reference = $today;
$bounds = null;

try {
    $history = new EnergyTradeData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
    $bounds = $history->bounds();
    if ($field !== null) {
        $default = $field === 'date' ? ($bounds['last_day'] ?? $today->format('Y-m-d')) : $today->format($dateFormat);
        $requested = $_GET[$field] ?? $default;
        $suffix = match ($field) { 'year' => '-01-01', 'month' => '-01', default => '' };
        $selected = is_string($requested) ? EnergyMix::parseDay($requested . $suffix, $berlin) : null;
        if ($selected === null || $selected > $today) {
            http_response_code(400);
            $error = 'Bitte wähle einen gültigen Zeitraum bis einschließlich heute.';
        } else {
            $reference = $selected;
            $end = $selected->modify(match ($field) { 'year' => '+1 year', 'month' => '+1 month', default => '+1 day' });
            $series = $field === 'date' ? $history->hourly($selected) : $history->period($selected, $end, $field === 'year' ? 7 : 10);
        }
    } elseif ($bounds !== null) {
        $reference = new DateTimeImmutable($bounds['last_day'], $berlin);
        $selected = new DateTimeImmutable(substr($bounds['first_day'], 0, 4) . '-01-01', $berlin);
        $end = (new DateTimeImmutable(substr($bounds['last_day'], 0, 4) . '-01-01', $berlin))->modify('+1 year');
        $series = $history->period($selected, $end, 4);
    }
} catch (RuntimeException $exception) {
    http_response_code(503);
    error_log('Energiemix: Stromhandel konnte nicht geladen werden (' . get_class($exception) . ').');
    $error = 'Die Stromhandelsdaten sind vorübergehend nicht verfügbar.';
}

$columns = [];
if ($series !== []) {
    $step = match ($field) { 'date' => '+1 hour', 'month' => '+1 day', 'year' => '+1 month', default => '+1 year' };
    for ($column = $selected, $index = 0; $column < $end; $column = $next, $index++) {
        $next = $field === 'date' ? $column->setTimestamp($column->getTimestamp() + 3600) : $column->modify($step);
        $key = match ($field) { 'date' => $index, 'month' => $column->format('Y-m-d'), 'year' => $column->format('Y-m'), default => $column->format('Y') };
        $month = $months[(int) $column->format('n') - 1];
        $label = match ($field) { 'date' => $column->format('H'), 'month' => $column->format('j'), 'year' => mb_substr($month, 0, 3), default => $key };
        if ($field === 'date' && $next->format('H') === $label) {
            $label .= 'a';
        } elseif ($field === 'date' && $column->setTimestamp($column->getTimestamp() - 3600)->format('H') === $label) {
            $label .= 'b';
        }
        $name = match ($field) {
            'date' => $column->format('H:i') . ($column->format('I') === '1' ? ' Uhr MESZ' : ' Uhr MEZ'),
            'year' => $month . ' ' . $column->format('Y'),
            'month' => $column->format('d.m.Y'),
            default => $key,
        };
        $data = $series[$key] ?? null;
        $minutes = intdiv($next->getTimestamp() - $column->getTimestamp(), 60);
        $partial = $data !== null && $data['minutes'] < $minutes;
        $href = $data === null ? null : match ($field) {
            null => '/?' . http_build_query(['modul' => 'stromhandel', 'trade' => 'jahreshandel', 'year' => $key]),
            'year' => '/?' . http_build_query(['modul' => 'stromhandel', 'trade' => 'monatshandel', 'month' => $key]),
            'month' => '/?' . http_build_query(['modul' => 'stromhandel', 'trade' => 'tageshandel', 'date' => $key]),
            default => null,
        };
        $columns[] = ['label' => $label . ($partial ? '*' : ''), 'name' => $name, 'data' => $data, 'partial' => $partial, 'href' => $href];
    }
}
?>
<header class="intro intro-compact">
    <div><h1>Stromhandel Deutschland</h1><p>Geplante Stromimporte und Stromexporte über die deutschen Grenzen</p></div>
</header>

<section class="panel" aria-label="<?= View::e($variantLabel) ?>">
    <nav class="period-views mix-variants" aria-label="Zeitraum des Stromhandels">
        <?php foreach ($variants as $key => [$label, $parameter, $format]): ?>
            <?php $query = ['modul' => 'stromhandel', 'trade' => $key] + ($parameter === null ? [] : [$parameter => $reference->format($format)]); ?>
            <a href="?<?= View::e(http_build_query($query)) ?>"<?= $key === $variant ? ' aria-current="page"' : '' ?>><?= View::e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <?php if ($field !== null): ?>
        <header class="panel-header">
            <form method="get" class="date-form mix-header-controls">
                <input type="hidden" name="modul" value="stromhandel">
                <input type="hidden" name="trade" value="<?= View::e($variant) ?>">
                <div>
                    <label for="trade-date"><?= match ($field) { 'date' => 'Kalendertag', 'month' => 'Kalendermonat', default => 'Kalenderjahr' } ?></label>
                    <div class="date-controls">
                        <?php if ($field === 'year'): ?>
                            <input id="trade-date" name="year" type="text" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" size="6"
                                value="<?= $reference->format('Y') ?>" required>
                        <?php else: ?>
                            <input id="trade-date" name="<?= $field ?>" type="<?= $field ?>" value="<?= $reference->format($dateFormat) ?>"
                                max="<?= $today->format($dateFormat) ?>" required>
                        <?php endif; ?>
                        <button type="submit">Anzeigen</button>
                    </div>
                </div>
            </form>
        </header>
    <?php endif; ?>

    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php elseif ($columns === []): ?>
        <p class="notice">Für diesen Zeitraum sind keine Stromhandelsdaten gespeichert.</p>
    <?php else: ?>
        <?php
        $periodLabel = match ($field) {
            'date' => $selected->format('d.m.Y'), 'month' => $months[(int) $selected->format('n') - 1] . ' ' . $selected->format('Y'),
            'year' => $selected->format('Y'), default => $selected->format('Y') . '–' . $end->modify('-1 year')->format('Y'),
        };
        require __DIR__ . '/trade-chart.php';
        ?>
    <?php endif; ?>
</section>

<footer class="source">
    Datenquelle <a href="https://api.energy-charts.info/#/import_export%20v2/handler_v2_cbet_get">Energy-Charts.info</a> (Fraunhofer ISE) ·
    <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a> · Zeitzone Europe/Berlin
</footer>
