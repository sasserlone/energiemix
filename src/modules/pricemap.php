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
$error = null;
if ($day === null || $day < $earliest || $day > $tomorrow) {
    http_response_code(400);
    $day = $today;
    $error = 'Bitte wähle einen Liefertag vom 01.01.2015 bis einschließlich morgen.';
} else {
    try {
        $history = new EnergyPriceData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
        $prices = $history->mapDailyPrices($day->format('Y-m-d'), $internal);
        try {
            $supplemental = $history->supplementalMapPrices($day->format('Y-m-d'));
        } catch (RuntimeException $exception) {
            error_log('Energiemix: Ergänzende Preiskartendaten konnten nicht geladen werden (' . get_class($exception) . ').');
        }
    } catch (RuntimeException $exception) {
        http_response_code(503);
        error_log('Energiemix: Preiskarte konnte nicht geladen werden (' . get_class($exception) . ').');
        $error = 'Die gespeicherten Börsenstrompreise sind vorübergehend nicht verfügbar.';
    }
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
}
uasort($values, static fn (array $a, array $b): int => ($a['price'] ?? INF) <=> ($b['price'] ?? INF));
$available = array_filter(array_column($values, 'price'), 'is_float');
$formatPrice = static fn (float $price): string => number_format($price, 2, ',', '.');
?>
<header class="intro">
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
            <p class="status">Tagesmittel in €/MWh · <?= count($available) ?> von <?= count($values) ?> Gebotszonen<?= $internal ? ' · Interne Ansicht' : '' ?></p>
        </div>
        <?php if ($available !== []): ?>
            <div class="pricemap-scale" aria-label="Preisskala in Euro je Megawattstunde">
                <span><?= $formatPrice(min($available)) ?></span>
                <span class="pricemap-gradient<?= min($available) === max($available) ? ' pricemap-gradient-uniform' : '' ?>" aria-hidden="true"></span>
                <span><?= $formatPrice(max($available)) ?></span>
            </div>
        <?php endif; ?>
    </header>
    <?php if ($error !== null): ?>
        <p class="notice" role="alert"><?= View::e($error) ?></p>
    <?php else: ?>
        <?php if ($available === []): ?>
            <p class="notice">Für diesen Liefertag liegen keine Preise vor.</p>
        <?php endif; ?>
        <div class="pricemap-stage">
            <p class="pricemap-status" id="pricemap-status" role="status">Die Karte benötigt JavaScript. Alle verfügbaren Werte stehen in der Preistabelle.</p>
            <div id="pricemap" class="pricemap-canvas" role="region" aria-label="Karte der europäischen Gebotszonen"
                data-boundaries="<?= View::asset('data/european-price-zones.geojson') ?>" data-italy-era="<?= $oldItaly ? 'historical' : 'current' ?>" hidden></div>
        </div>
        <script id="pricemap-prices" type="application/json"><?= json_encode($mapValues, JSON_THROW_ON_ERROR | JSON_HEX_TAG) ?></script>
        <details class="pricemap-values">
            <summary>Preistabelle</summary>
            <table>
                <thead><tr><th scope="col">Gebotszone</th><th scope="col">Tagespreis (€/MWh)</th></tr></thead>
                <tbody>
                    <?php foreach ($values as $code => $value): ?>
                        <tr>
                            <th scope="row"><?= View::e($value['name']) ?> <small><?= View::e($code) ?></small></th>
                            <td>
                                <?= $value['price'] === null ? 'Keine Daten' : $formatPrice($value['price']) ?>
                                <?php if ($value['source'] !== null): ?><small class="pricemap-table-source"><?= View::e($value['source']) ?></small><?php endif; ?>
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
