<?php

declare(strict_types=1);

$maximum = max([0, ...array_column($bars, 'total')]);
$showArea = $chartView === 'area';
$showPercent = $barMetric === 'percent';
$axisStep = $showPercent ? 25 : max($axisIncrement, (int) ceil($maximum / 4 / $axisIncrement) * $axisIncrement);
$axisMax = $axisStep * 4;
$axisLabel = $showPercent ? 'Anteil an der Erzeugung je ' . $barUnit : 'GWh pro ' . $barUnit;
$pricePoints = [];
$priceDetails = [];
if ($showPrice) {
    require __DIR__ . '/mix-price-data.php';
}
$hasPrices = $priceDetails !== [];
$priceToggleQuery = http_build_query($barUnitQuery + ['unit' => $barMetric] + ($showPrice ? [] : ['price' => '1']));
foreach ($bars as $index => $bar) {
    $segments = [];
    $scale = $showPercent ? $bar['total'] : $axisMax;
    foreach ($sources as $label => $source) {
        if ($scale <= 0 || !isset($bar['shares'][$label])) {
            continue;
        }
        $gwh = $bar['shares'][$label];
        $size = $gwh / $scale * 100;
        $valueLabel = $showPercent ? View::decimal($size) . ' %' : View::decimal($gwh) . ' GWh';
        $segments[$label] = ['color' => $source['color'], 'size' => $size, 'label' => $label . ': ' . $valueLabel];
    }
    $bars[$index]['segments'] = $segments;
}
?>
<figure class="period-figure">
    <div class="period-chart-header">
        <div class="period-unit"><?= View::e($axisLabel) ?></div>
        <div class="period-chart-controls">
            <a class="period-price-toggle" href="?<?= View::e($priceToggleQuery) ?>">Börsenstrompreis <?= $showPrice ? 'ausblenden' : 'einblenden' ?></a>
            <nav class="period-views" aria-label="Diagrammeinheit">
                <?php foreach (['gwh' => 'GWh', 'percent' => 'Prozent'] as $unit => $unitLabel): ?>
                    <?php $query = http_build_query($barUnitQuery + ['unit' => $unit] + $priceQuery); ?>
                    <a href="?<?= View::e($query) ?>"<?= $unit === $barMetric ? ' aria-current="true"' : '' ?>><?= $unitLabel ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
    </div>
    <div class="period-scroll" role="region" aria-label="<?= View::e(($showArea ? 'Flächendiagramm' : 'Balkendiagramm') . ' mit ' . $chartLabel) ?>" tabindex="0">
        <div class="period-plot<?= in_array($barUnit, ['Monat', 'Jahr'], true) ? ' period-plot-year' : '' ?><?= $hasPrices ? ' period-plot-priced' : '' ?>" style="--columns: <?= count($bars) ?>">
            <div class="period-axis" aria-hidden="true">
                <?php for ($tick = 0; $tick <= 4; $tick++): ?>
                    <span style="--offset: <?= $tick * 25 ?>%"><?= number_format($axisStep * $tick, 0, ',', '.') ?><?= $showPercent ? '&nbsp;%' : '' ?></span>
                <?php endfor; ?>
            </div>
            <?php if ($showArea): ?>
                <?php require __DIR__ . '/mix-area.php'; ?>
            <?php endif; ?>
            <ol class="period-bars" role="list">
                <?php foreach ($bars as $index => $bar): ?>
                    <?php $priceDescription = isset($priceDetails[$index]) ? ' Day-Ahead: ' . implode(', ', $priceDetails[$index]) . '.' : ''; ?>
                    <li>
                        <?php if ($bar['total'] === null): ?>
                            <div class="period-column period-missing"<?php if ($priceDescription !== ''): ?> tabindex="0" title="<?= View::e($priceDescription) ?>"<?php endif; ?>>
                                <span class="period-bar" aria-hidden="true"><span class="period-marker"></span></span>
                                <time datetime="<?= $bar['datetime'] ?>"><?= View::e($bar['label']) ?></time>
                                <span class="period-hidden">. <?= View::e($missingBarLabel . $priceDescription) ?></span>
                            </div>
                        <?php else: ?>
                            <?php
                            $tag = $bar['href'] === null ? 'div' : 'a';
                            $segments = $bar['segments'];
                            $description = $bar['description'];
                            if (($showArea || $showPercent || $tag === 'div') && $segments !== []) {
                                $description .= ' ' . implode(', ', array_column($segments, 'label')) . '.';
                            }
                            ?>
                            <<?= $tag ?> class="period-column"
                                <?php if ($bar['href'] !== null): ?>href="<?= View::e($bar['href']) ?>"<?php else: ?>role="img" tabindex="0"<?php endif; ?>
                                aria-label="<?= View::e($description . $priceDescription) ?>"
                                title="<?= View::e(($showArea ? $description : $bar['description']) . $priceDescription) ?>">
                                <span class="period-bar" aria-hidden="true">
                                    <?php if (!$showArea): ?>
                                        <?php foreach ($segments as $segment): ?>
                                            <span class="period-segment" style="--tone: <?= $segment['color'] ?>; --size: <?= sprintf('%.8F', $segment['size']) ?>%"
                                                title="<?= View::e($segment['label'] . $priceDescription) ?>"></span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </span>
                                <time datetime="<?= $bar['datetime'] ?>"><?= View::e($bar['label']) ?></time>
                            </<?= $tag ?>>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php if ($hasPrices): ?>
                <?php require __DIR__ . '/mix-price.php'; ?>
            <?php endif; ?>
        </div>
    </div>
    <figcaption class="period-caption">
        <ul class="period-legend" aria-label="Legende">
            <?php foreach ($sources as $label => $source): ?>
                <li><span class="swatch" aria-hidden="true" style="--tone: <?= $source['color'] ?>"></span><?= View::e($label) ?></li>
            <?php endforeach; ?>
            <?php if ($hasPrices): ?>
                <li><span class="period-price-swatch" aria-hidden="true"></span>Day-Ahead (€/MWh, rechte Achse)</li>
            <?php endif; ?>
        </ul>
        <?php if ($hasPrices): ?>
            <p class="status">Börsenstrompreise von Bundesnetzagentur | SMARD.de über Energy-Charts.info</p>
        <?php endif; ?>
        <?php foreach ($barNotes as $note): ?>
            <p class="status"><?= View::e($note) ?></p>
        <?php endforeach; ?>
    </figcaption>
</figure>
