<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/EnergyMix.php';
require_once __DIR__ . '/../objects/EnergyTradeData.php';

$variants = [
    'tageshandel' => ['Tag', 'Tageshandel', 'date', 'Y-m-d', 'Stunde'],
    'monatshandel' => ['Monat', 'Monatshandel', 'month', 'Y-m', 'Tag'],
    'jahreshandel' => ['Jahr', 'Jahreshandel', 'year', 'Y', 'Monat'],
    'gesamthandel' => ['Gesamt', 'Gesamthandel', null, null, 'Jahr'],
];
$requestedVariant = $_GET['trade'] ?? null;
$variant = is_string($requestedVariant) && isset($variants[$requestedVariant]) ? $requestedVariant : 'tageshandel';
[, $variantLabel, $field, $dateFormat, $unit] = $variants[$variant];
$chartControlLabel = 'Charts';
$chartViews = ['bars' => ['Balkendiagramm', 'chart-column'], 'line' => ['Liniendiagramm', 'chart-line'], 'pie' => ['Tortendiagramm', 'chart-pie']];
$requestedView = $_GET['view'] ?? null;
$chartView = is_string($requestedView) && isset($chartViews[$requestedView]) ? $requestedView : 'bars';
$tradeRoute = ['modul' => 'stromhandel'];
$viewQuery = ['view' => $chartView];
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
            null => '/?' . http_build_query($tradeRoute + ['trade' => 'jahreshandel', 'year' => $key] + $viewQuery),
            'year' => '/?' . http_build_query($tradeRoute + ['trade' => 'monatshandel', 'month' => $key] + $viewQuery),
            'month' => '/?' . http_build_query($tradeRoute + ['trade' => 'tageshandel', 'date' => $key] + $viewQuery),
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
    <header class="panel-header mix-toolbar">
        <div>
            <span class="mix-toolbar-label" id="trade-interval-label">Intervall</span>
            <nav class="period-views" aria-labelledby="trade-interval-label">
                <?php foreach ($variants as $key => [$label, , $parameter, $format]): ?>
                    <?php $query = $tradeRoute + ['trade' => $key] + $viewQuery + ($parameter === null ? [] : [$parameter => $reference->format($format)]); ?>
                    <a href="?<?= View::e(http_build_query($query)) ?>"<?= $key === $variant ? ' aria-current="page"' : '' ?>><?= View::e($label) ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <?php
        $chartQuery = $tradeRoute + ['trade' => $variant] + ($field === null ? [] : [$field => $reference->format($dateFormat)]);
        require __DIR__ . '/chart-views.php';
        if ($field !== null) {
            $dateField = $field;
            $dateReference = match ($field) {
                'year' => $reference->setDate((int) $reference->format('Y'), 1, 1),
                'month' => $reference->modify('first day of this month'),
                default => $reference,
            };
            $dateLimit = $today;
            $formQuery = $tradeRoute + ['trade' => $variant] + $viewQuery;
            require __DIR__ . '/period-date-form.php';
        }
        ?>
    </header>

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
