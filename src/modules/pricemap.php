<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/EnergyMix.php';
require_once __DIR__ . '/../objects/EnergyPriceData.php';

$berlin = new DateTimeZone('Europe/Berlin');
$today = new DateTimeImmutable('today', $berlin);
$tomorrow = $today->modify('+1 day');
$earliest = new DateTimeImmutable('2015-01-01', $berlin);
$intervals = ['day' => 'Tag', 'month' => 'Monat', 'year' => 'Jahr', 'all' => 'Gesamt'];
$requestedInterval = $_GET['interval'] ?? null;
$interval = is_string($requestedInterval) && isset($intervals[$requestedInterval]) ? $requestedInterval : 'day';
[$dateField, $dateFormat, $suffix] = match ($interval) {
    'month' => ['month', 'Y-m', '-01'],
    'year' => ['year', 'Y', '-01-01'],
    default => ['date', 'Y-m-d', ''],
};
$requested = $_GET[$dateField] ?? $today->format($dateFormat);
$dateReference = is_string($requested) ? EnergyMix::parseDay($requested . $suffix, $berlin) : null;
$error = null;
if ($dateReference === null || $dateReference < $earliest || $dateReference > $tomorrow) {
    http_response_code(400);
    $dateReference = new DateTimeImmutable($today->format($dateFormat) . $suffix, $berlin);
    $error = 'Bitte wähle einen Zeitraum vom 01.01.2015 bis einschließlich morgen.';
}
$start = $interval === 'all' ? $earliest : $dateReference;
$end = match ($interval) {
    'day' => $start->modify('+1 day'),
    'month' => $start->modify('+1 month'),
    'year' => $start->modify('+1 year'),
    'all' => $tomorrow->modify('+1 day'),
};
$months = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
[$heading, $meanLabel, $sliderLabel, $stepMetric, $meanMetric] = match ($interval) {
    'day' => ['Tagespreise am ' . $start->format('d.m.Y'), 'Tagesmittel', 'Uhrzeit', 'Intervallpreis', 'Tagespreis'],
    'month' => ['Monatspreise im ' . $months[(int) $start->format('n') - 1] . ' ' . $start->format('Y'), 'Monatsmittel', 'Liefertag', 'Tagespreis', 'Monatsmittel'],
    'year' => ['Jahrespreise ' . $start->format('Y'), 'Jahresmittel', 'Monat', 'Monatsmittel', 'Jahresmittel'],
    'all' => ['Strompreise im Gesamtzeitraum', 'Gesamtmittel', 'Jahr', 'Jahresmittel', 'Gesamtmittel'],
};
$internal = in_array($currentUser['role'] ?? null, ['user', 'admin'], true);
header('Vary: Cookie', false);
if ($internal) {
    header('Cache-Control: private, no-store');
}
$additionalZones = json_decode(file_get_contents($projectRoot . '/config/price-map-zones.json'), true, flags: JSON_THROW_ON_ERROR);
$markets = EnergyPriceData::PUBLIC_ZONES + array_map(static fn (array $zone): string => $zone['name'], $additionalZones);
$sourceNames = [
    'smard' => 'SMARD.de / Energy-Charts', 'internal' => 'Energy-Charts (intern)',
    'norway' => 'Hva koster strømmen?', 'sweden' => 'Elpriset just nu', 'ember' => 'Ember (nationales Tagesmittel)',
];
$selection = static function (DateTimeImmutable $from, DateTimeImmutable $until, string $label, array $prices) use ($sourceNames): array {
    $oldGermany = $until->format('Y-m-d') <= EnergyPriceData::ZONE_CHANGE;
    $oldItaly = $until->format('Y-m-d') <= EnergyPriceData::ITALY_ZONE_CHANGE;
    $hiddenZones = $oldGermany ? ['AT', 'DE-LU'] : ($from->format('Y-m-d') >= EnergyPriceData::ZONE_CHANGE ? ['DE-AT-LU'] : []);
    if ($oldItaly) {
        $hiddenZones[] = 'IT-Calabria';
    }
    $values = [];
    foreach (array_diff_key($prices, array_flip($hiddenZones)) as $zone => $price) {
        $values[$zone] = ['price' => $price['price'], 'source' => implode(' · ', array_intersect_key($sourceNames, array_flip($price['sources'])))];
    }
    return ['label' => $label, 'oldGermany' => $oldGermany, 'italyEra' => $oldItaly ? 'historical' : 'current', 'hiddenZones' => $hiddenZones, 'prices' => $values];
};
$summary = [];
$steps = [];
if ($error === null) {
    try {
        $history = new EnergyPriceData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
        if ($interval === 'day') {
            $day = $start;
            $date = $day->format('Y-m-d');
            $daily = $history->mapDailyPrices($date, $internal);
            $dayZones = array_diff(array_keys($markets), $selection($start, $end, '', [])['hiddenZones']);
            $series = $history->mapIntervalPrices($day, array_values($dayZones), $internal);
            foreach ($daily as $code => $price) {
                if (isset($markets[$code])) {
                    $summary[$code] = ['price' => $price, 'sources' => [isset(EnergyPriceData::PUBLIC_ZONES[$code]) ? 'smard' : 'internal']];
                }
            }
            try {
                foreach ($history->supplementalMapPrices($date) as $code => $price) {
                    if (isset($markets[$code])) {
                        $summary[$code] ??= ['price' => $price['price'], 'sources' => [$price['source']]];
                    }
                }
                $series += array_intersect_key($history->supplementalMapIntervals($day), $markets);
            } catch (RuntimeException $exception) {
                error_log('Energiemix: Ergänzende Preiskartendaten konnten nicht geladen werden (' . get_class($exception) . ').');
            }
            if ($series !== []) {
                for ($stamp = $day->getTimestamp(), $index = 0; $stamp < $end->getTimestamp(); $stamp += EnergyPriceData::MAP_SLOT_SECONDS, $index++) {
                    $time = $day->setTimestamp($stamp);
                    $prices = [];
                    foreach ($series as $code => $zone) {
                        if (isset($zone['prices'][$index])) {
                            $prices[$code] = ['price' => $zone['prices'][$index], 'sources' => [$zone['source']]];
                        }
                    }
                    $steps[] = $selection($start, $end, $time->format('H:i') . ($time->format('I') === '1' ? ' MESZ' : ' MEZ'), $prices);
                }
            }
        } else {
            [$keyFormat, $increment] = match ($interval) {
                'month' => ['Y-m-d', '+1 day'], 'year' => ['Y-m', '+1 month'], 'all' => ['Y', '+1 year'],
            };
            $keyLength = strlen($start->format($keyFormat));
            $dataEnd = min($end, $tomorrow->modify('+1 day'));
            try {
                $periods = $history->mapPeriodPrices($start, $dataEnd, $keyLength, array_keys($markets), $internal);
            } catch (RuntimeException $exception) {
                $periods = $history->mapPeriodPrices($start, $dataEnd, $keyLength, array_keys($markets), $internal, false);
                error_log('Energiemix: Ergänzende Preiskartendaten konnten nicht geladen werden (' . get_class($exception) . ').');
            }
            $totals = [];
            for ($from = $start; $from < $end; $from = $until) {
                $until = min($from->modify($increment), $end);
                $label = match ($interval) {
                    'month' => $from->format('d.m.Y'),
                    'year' => $months[(int) $from->format('n') - 1] . ' ' . $from->format('Y'),
                    'all' => $from->format('Y'),
                };
                $prices = [];
                foreach ($periods[$from->format($keyFormat)] ?? [] as $code => $bucket) {
                    $prices[$code] = ['price' => $bucket['amount'] / $bucket['minutes'], 'sources' => $bucket['sources']];
                    $totals[$code] ??= ['amount' => 0.0, 'minutes' => 0, 'sources' => []];
                    $totals[$code]['amount'] += $bucket['amount'];
                    $totals[$code]['minutes'] += $bucket['minutes'];
                    $totals[$code]['sources'] = array_unique([...$totals[$code]['sources'], ...$bucket['sources']]);
                }
                $steps[] = $selection($from, $until, $label, $prices);
            }
            foreach ($totals as $code => $bucket) {
                $summary[$code] = ['price' => $bucket['amount'] / $bucket['minutes'], 'sources' => $bucket['sources']];
            }
        }
    } catch (RuntimeException $exception) {
        http_response_code(503);
        error_log('Energiemix: Preiskarte konnte nicht geladen werden (' . get_class($exception) . ').');
        $error = 'Die gespeicherten Börsenstrompreise sind vorübergehend nicht verfügbar.';
    }
}

$overview = $selection($start, $end, $meanLabel, $summary);
$available = array_column($overview['prices'], 'price');
$values = [];
foreach ($markets as $code => $name) {
    $values[$code] = ['name' => $name] + ($overview['prices'][$code] ?? ['price' => null, 'source' => null]);
}
uasort($values, static fn (array $a, array $b): int => ($a['price'] ?? INF) <=> ($b['price'] ?? INF));
$formatPrice = static fn (float $price): string => number_format($price, 2, ',', '.');
?>
<header class="intro intro-compact">
    <div>
        <h1>Strompreiskarte</h1>
        <p>Europäische Day-Ahead-Preise je Gebotszone</p>
    </div>
</header>

<section class="panel" aria-labelledby="price-map-heading">
    <div class="panel-header mix-toolbar">
        <div>
            <span class="mix-toolbar-label" id="price-interval-label">Intervall</span>
            <nav class="period-views" aria-labelledby="price-interval-label">
                <?php foreach ($intervals as $key => $label): ?>
                    <?php $period = match ($key) {
                        'month' => ['month' => $dateReference->format('Y-m')],
                        'year' => ['year' => $dateReference->format('Y')],
                        default => ['date' => $dateReference->format('Y-m-d')],
                    }; ?>
                    <a href="?<?= View::e(http_build_query(['modul' => 'pricemap', 'interval' => $key] + $period)) ?>"<?= $key === $interval ? ' aria-current="page"' : '' ?>><?= $label ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <?php if ($interval !== 'all'):
            $formQuery = ['modul' => 'pricemap', 'interval' => $interval];
            $dateMinimum = $earliest;
            $dateLimit = $tomorrow;
            require __DIR__ . '/period-date-form.php';
        endif; ?>
    </div>
    <header class="panel-header">
        <div>
            <h2 id="price-map-heading"><?= View::e($heading) ?></h2>
            <p class="status"><span id="pricemap-mode"><?= $meanLabel ?></span> in €/MWh · <span id="pricemap-count"><?= count($available) ?></span> von <span id="pricemap-zone-count"><?= count($values) - count($overview['hiddenZones']) ?></span> Gebotszonen<?= $internal ? ' · Interne Ansicht' : '' ?></p>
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
        <?php if ($steps !== []): ?>
            <div class="pricemap-time" id="pricemap-time" hidden>
                <div class="pricemap-time-header">
                    <label for="pricemap-slider"><?= $sliderLabel ?></label>
                    <output id="pricemap-time-value" for="pricemap-slider"><?= $meanLabel ?></output>
                    <button id="pricemap-reset" type="button"><?= $meanLabel ?></button>
                </div>
                <input id="pricemap-slider" type="range" min="-1" max="<?= count($steps) - 1 ?>" value="-1" step="1" aria-valuetext="<?= $meanLabel ?>">
                <div class="pricemap-time-range" aria-hidden="true"><span><?= $meanLabel ?></span><span><?= View::e($steps[array_key_last($steps)]['label']) ?></span></div>
            </div>
        <?php elseif ($interval === 'day' && $available !== []): ?>
            <p class="notice">Für diesen Liefertag sind nur Tagesmittel verfügbar.</p>
        <?php endif; ?>
        <p id="pricemap-no-prices" class="notice"<?= $available !== [] ? ' hidden' : '' ?>>Für diese Auswahl liegen keine Preise vor.</p>
        <div class="pricemap-stage">
            <p class="pricemap-status" id="pricemap-status" role="status">Die Karte benötigt JavaScript. Alle verfügbaren Werte stehen in der Preistabelle.</p>
            <div id="pricemap" class="pricemap-canvas" role="region" aria-label="Karte der europäischen Gebotszonen"
                data-boundaries="<?= View::asset('data/european-price-zones.geojson') ?>" hidden></div>
        </div>
        <script id="pricemap-prices" type="application/json"><?= json_encode(['overview' => $overview, 'steps' => $steps,
            'meanMetric' => $meanMetric, 'stepMetric' => $stepMetric], JSON_THROW_ON_ERROR | JSON_HEX_TAG) ?></script>
        <details class="pricemap-values">
            <summary>Preistabelle</summary>
            <table>
                <thead><tr><th scope="col">Gebotszone</th><th scope="col" id="pricemap-table-metric"><?= $meanMetric ?> (€/MWh)</th></tr></thead>
                <tbody>
                    <?php foreach ($values as $code => $value): ?>
                        <tr data-price-zone="<?= View::e($code) ?>"<?= in_array($code, $overview['hiddenZones'], true) ? ' hidden' : '' ?>>
                            <th scope="row"><span class="pricemap-zone-name"><?= View::e($value['name']) ?></span> <small><?= View::e($code) ?></small></th>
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
