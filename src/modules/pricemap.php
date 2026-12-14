<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/EnergyMix.php';
require_once __DIR__ . '/../objects/EnergyPriceData.php';

$berlin = new DateTimeZone('Europe/Berlin');
$today = new DateTimeImmutable('today', $berlin);
$tomorrow = $today->modify('+1 day');
$earliest = new DateTimeImmutable('2015-01-01', $berlin);
$day = EnergyMix::parseDay($_GET['date'] ?? $today->format('Y-m-d'), $berlin);
$internal = in_array($currentUser['role'] ?? null, ['user', 'admin'], true);
header('Vary: Cookie', false);
if ($internal) {
    header('Cache-Control: private, no-store');
}
$prices = [];
$supplemental = [];
$priceSeries = [];
$error = null;
if ($day === null || $day < $earliest || $day > $tomorrow) {
    http_response_code(400);
    $day = $today;
    $error = 'Bitte wähle einen Liefertag vom 01.01.2015 bis einschließlich morgen.';
}

$date = $day->format('Y-m-d');
$historical = $date < EnergyPriceData::ZONE_CHANGE;
$additionalZones = json_decode(file_get_contents($projectRoot . '/config/price-map-zones.json'), true, flags: JSON_THROW_ON_ERROR);
$markets = EnergyPriceData::PUBLIC_ZONES + array_map(static fn (array $zone): string => $zone['name'], $additionalZones);
if ($historical) {
    unset($markets['AT'], $markets['DE-LU']);
} else {
    unset($markets['DE-AT-LU']);
}
$oldItaly = $date < '2021-01-01';
if ($oldItaly) {
    unset($markets['IT-Calabria']);
}
if ($error === null) {
    try {
        $history = new EnergyPriceData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
        $prices = $history->mapDailyPrices($date, $internal);
        $priceSeries = $history->mapIntervalPrices($day, array_keys($markets), $internal);
        try {
            $supplemental = $history->supplementalMapPrices($date);
            $priceSeries += array_intersect_key($history->supplementalMapIntervals($day), $markets);
        } catch (RuntimeException $exception) {
            error_log('Energiemix: Ergänzende Preiskartendaten konnten nicht geladen werden (' . get_class($exception) . ').');
        }
    } catch (RuntimeException $exception) {
        http_response_code(503);
        error_log('Energiemix: Preiskarte konnte nicht geladen werden (' . get_class($exception) . ').');
        $error = 'Die gespeicherten Börsenstrompreise sind vorübergehend nicht verfügbar.';
    }
}
$sourceNames = [
    'smard' => 'SMARD.de / Energy-Charts', 'internal' => 'Energy-Charts (intern)',
    'norway' => 'Hva koster strømmen?', 'sweden' => 'Elpriset just nu', 'ember' => 'Ember (nationales Tagesmittel)',
];
$values = [];
foreach ($markets as $code => $name) {
    $price = $prices[$code] ?? $supplemental[$code]['price'] ?? null;
    $source = isset($prices[$code]) ? (isset(EnergyPriceData::PUBLIC_ZONES[$code]) ? 'smard' : 'internal') : ($supplemental[$code]['source'] ?? null);
    $values[$code] = ['name' => $name, 'price' => $price, 'source' => $sourceNames[$source] ?? null];
}
$mapValues = $values;
if ($historical) {
    $mapValues['AT'] = $mapValues['DE-LU'] = $values['DE-AT-LU'];
    if (isset($priceSeries['DE-AT-LU'])) {
        $priceSeries['AT'] = $priceSeries['DE-LU'] = $priceSeries['DE-AT-LU'];
    }
}
$timeLabels = [];
if ($priceSeries !== []) {
    $end = $day->modify('+1 day')->getTimestamp();
    for ($stamp = $day->getTimestamp(); $stamp < $end; $stamp += EnergyPriceData::MAP_SLOT_SECONDS) {
        $time = $day->setTimestamp($stamp);
        $timeLabels[] = $time->format('H:i') . ($time->format('I') === '1' ? ' MESZ' : ' MEZ');
    }
}
uasort($values, static fn (array $a, array $b): int => ($a['price'] ?? INF) <=> ($b['price'] ?? INF));
$available = array_filter(array_column($values, 'price'), 'is_float');
$formatPrice = static fn (float $price): string => number_format($price, 2, ',', '.');
?>
<header class="intro intro-compact">
    <div>
        <h1>Strompreiskarte</h1>
        <p>Europäische Day-Ahead-Preise je Gebotszone</p>
    </div>
    <form method="get" class="date-form">
        <input type="hidden" name="modul" value="pricemap">
        <label for="price-date">Liefertag</label>
        <div class="date-controls">
            <input id="price-date" type="date" name="date" value="<?= $date ?>" min="<?= $earliest->format('Y-m-d') ?>"
                max="<?= $tomorrow->format('Y-m-d') ?>" required>
            <button type="submit">Anzeigen</button>
        </div>
    </form>
</header>

<section class="panel" aria-labelledby="price-map-heading">
    <header class="panel-header">
        <div>
            <h2 id="price-map-heading">Tagespreise am <time datetime="<?= $date ?>"><?= $day->format('d.m.Y') ?></time></h2>
            <p class="status"><span id="pricemap-mode">Tagesmittel</span> in €/MWh · <span id="pricemap-count"><?= count($available) ?></span> von <?= count($values) ?> Gebotszonen<?= $internal ? ' · Interne Ansicht' : '' ?></p>
        </div>
        <div class="pricemap-scale" id="pricemap-scale" aria-label="Preisskala in Euro je Megawattstunde"<?= $available === [] ? ' hidden' : '' ?>>
            <span id="pricemap-min"><?= $available === [] ? '' : $formatPrice(min($available)) ?></span>
            <span id="pricemap-gradient" class="pricemap-gradient<?= $available !== [] && min($available) === max($available) ? ' pricemap-gradient-uniform' : '' ?>" aria-hidden="true"></span>
            <span id="pricemap-max"><?= $available === [] ? '' : $formatPrice(max($available)) ?></span>
        </div>
    </header>
    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php else: ?>
        <?php if ($timeLabels !== []): ?>
            <div class="pricemap-time" id="pricemap-time" hidden>
                <div class="pricemap-time-header">
                    <label for="pricemap-slider">Uhrzeit</label>
                    <output id="pricemap-time-value" for="pricemap-slider">Tagesmittel</output>
                    <button id="pricemap-reset" type="button">Tagesmittel</button>
                </div>
                <input id="pricemap-slider" type="range" min="-1" max="<?= count($timeLabels) - 1 ?>" value="-1" step="1" aria-valuetext="Tagesmittel">
                <div class="pricemap-time-range" aria-hidden="true"><span>Tagesmittel</span><span><?= View::e(end($timeLabels)) ?></span></div>
            </div>
        <?php elseif ($available !== []): ?>
            <p class="notice">Für diesen Liefertag sind nur Tagesmittel verfügbar.</p>
        <?php endif; ?>
        <p id="pricemap-no-prices" class="notice"<?= $available !== [] ? ' hidden' : '' ?>>Für diese Auswahl liegen keine Preise vor.</p>
        <div class="pricemap-stage">
            <p class="pricemap-status" id="pricemap-status" role="status">Die Karte benötigt JavaScript. Alle verfügbaren Werte stehen in der Preistabelle.</p>
            <div id="pricemap" class="pricemap-canvas" role="region" aria-label="Karte der europäischen Gebotszonen"
                data-boundaries="<?= View::asset('data/european-price-zones.geojson') ?>" data-italy-era="<?= $oldItaly ? 'historical' : 'current' ?>" hidden></div>
        </div>
        <script id="pricemap-prices" type="application/json"><?= json_encode($mapValues, JSON_THROW_ON_ERROR | JSON_HEX_TAG) ?></script>
        <?php if ($timeLabels !== []): ?>
            <script id="pricemap-intervals" type="application/json"><?= json_encode(['times' => $timeLabels, 'prices' => $priceSeries, 'sources' => $sourceNames], JSON_THROW_ON_ERROR | JSON_HEX_TAG) ?></script>
        <?php endif; ?>
        <details class="pricemap-values">
            <summary>Preistabelle</summary>
            <table>
                <thead><tr><th scope="col">Gebotszone</th><th scope="col" id="pricemap-table-metric">Tagespreis (€/MWh)</th></tr></thead>
                <tbody>
                    <?php foreach ($values as $code => $value): ?>
                        <tr data-price-zone="<?= View::e($code) ?>">
                            <th scope="row"><?= View::e($value['name']) ?> <small><?= View::e($code) ?></small></th>
                            <td>
                                <span class="pricemap-table-price"><?= $value['price'] === null ? 'Keine Daten' : $formatPrice($value['price']) ?></span>
                                <small class="pricemap-table-source"<?= $value['source'] === null ? ' hidden' : '' ?>><?= View::e($value['source'] ?? '') ?></small>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </details>
    <?php endif; ?>
</section>

<footer class="source">
    Öffentliche Preisdaten von <a href="https://www.smard.de/">Bundesnetzagentur | SMARD.de</a> über
    <a href="https://api.energy-charts.info/#/prices/day_ahead_price_price_get">Energy-Charts.info</a> ·
    <a href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a><br>
    Weitere Preisquellen <a href="https://ember-energy.org/data/european-wholesale-electricity-price-data/">Ember</a>,
    <a href="https://www.hvakosterstrommen.no/strompris-api">Hva koster strømmen?</a> und
    <a href="https://www.elprisetjustnu.se/elpris-api">Elpriset just nu</a><br>
    <a href="/data/european-price-zones-LICENSE.txt">Quellen und Lizenzen der Gebotszonengrenzen</a> ·
    <a href="https://www.openstreetmap.org/fixthemap">Kartenfehler melden</a>
</footer>
