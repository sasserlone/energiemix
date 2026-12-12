<?php

declare(strict_types=1);

$maximum = max([0, ...array_column($bars, 'total')]);
$axisStep = max($axisIncrement, (int) ceil($maximum / 4 / $axisIncrement) * $axisIncrement);
$axisMax = $axisStep * 4;
?>
<figure class="period-figure">
    <div class="period-unit">GWh pro <?= View::e($barUnit) ?></div>
    <div class="period-scroll" role="region" aria-label="<?= View::e($chartLabel) ?>" tabindex="0">
        <div class="period-plot<?= $barUnit === 'Monat' ? ' period-plot-year' : '' ?>" style="--columns: <?= count($bars) ?>">
            <div class="period-axis" aria-hidden="true">
                <?php for ($tick = 0; $tick <= 4; $tick++): ?>
                    <span style="--offset: <?= $tick * 25 ?>%"><?= number_format($axisStep * $tick, 0, ',', '.') ?></span>
                <?php endfor; ?>
            </div>
            <ol class="period-bars" role="list">
                <?php foreach ($bars as $bar): ?>
                    <li>
                        <?php if ($bar['total'] === null): ?>
                            <div class="period-column period-missing">
                                <span class="period-bar" aria-hidden="true"><span class="period-marker"></span></span>
                                <time datetime="<?= $bar['datetime'] ?>"><?= View::e($bar['label']) ?></time>
                                <span class="period-hidden">. <?= View::e($missingBarLabel) ?></span>
                            </div>
                        <?php else: ?>
                            <?php $tag = $bar['href'] === null ? 'div' : 'a'; ?>
                            <<?= $tag ?> class="period-column"
                                <?php if ($bar['href'] !== null): ?>href="<?= View::e($bar['href']) ?>"<?php else: ?>role="img" tabindex="0"<?php endif; ?>
                                aria-label="<?= View::e($bar['description'] . ($bar['details'] ?? '')) ?>"
                                title="<?= View::e($bar['description']) ?>">
                                <span class="period-bar" aria-hidden="true">
                                    <?php foreach ($sources as $label => $source): ?>
                                        <?php if (isset($bar['shares'][$label])): ?>
                                            <?php $gwh = $bar['shares'][$label]; ?>
                                            <span class="period-segment" style="--tone: <?= $source['color'] ?>; --size: <?= sprintf('%.8F', $gwh / $axisMax * 100) ?>%"
                                                title="<?= View::e($label . ': ' . View::decimal($gwh) . ' GWh') ?>"></span>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </span>
                                <time datetime="<?= $bar['datetime'] ?>"><?= View::e($bar['label']) ?></time>
                            </<?= $tag ?>>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
    <figcaption class="period-caption">
        <ul class="period-legend" aria-label="Energieträger">
            <?php foreach ($sources as $label => $source): ?>
                <li><span class="swatch" aria-hidden="true" style="--tone: <?= $source['color'] ?>"></span><?= View::e($label) ?></li>
            <?php endforeach; ?>
        </ul>
        <?php foreach ($barNotes as $note): ?>
            <p class="status"><?= View::e($note) ?></p>
        <?php endforeach; ?>
    </figcaption>
</figure>
