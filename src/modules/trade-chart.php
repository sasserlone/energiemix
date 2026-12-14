<?php

declare(strict_types=1);

$maxValue = max(max(array_column($series, 'import')), max(array_column($series, 'export')));
$magnitude = 10 ** floor(log10(max(1, $maxValue / 2)));
$tickSize = ceil($maxValue / (2 * $magnitude)) * $magnitude ?: 1;
$scale = $tickSize * 2;
$hasMissing = in_array(null, array_column($columns, 'data'), true);
$hasPartial = in_array(true, array_column($columns, 'partial'), true);
$totalImport = array_sum(array_column($series, 'import'));
$totalExport = array_sum(array_column($series, 'export'));
?>
<figure class="period-figure trade-figure">
    <p class="period-unit">GWh pro <?= View::e($unit) ?></p>
    <div class="period-scroll" role="region" aria-label="<?= View::e($variantLabel . ' für ' . $periodLabel) ?>" tabindex="0">
        <div class="period-plot<?= in_array($unit, ['Monat', 'Jahr'], true) ? ' period-plot-year' : '' ?>" style="--columns: <?= count($columns) ?>">
            <div class="period-axis" aria-hidden="true">
                <?php for ($tick = -2; $tick <= 2; $tick++): ?>
                    <span style="--offset: <?= ($tick + 2) * 25 ?>%"><?= number_format($tick * $tickSize, 0, ',', '.') ?></span>
                <?php endfor; ?>
            </div>
            <ol class="period-bars trade-columns" role="list">
                <?php foreach ($columns as $column): ?>
                    <?php $data = $column['data']; ?>
                    <li>
                        <?php if ($data === null): ?>
                            <div class="period-column period-missing">
                                <span class="trade-bar" aria-hidden="true"><span class="trade-missing-marker"></span></span>
                                <span><?= View::e($column['label']) ?></span><span class="period-hidden">. Keine Daten</span>
                            </div>
                        <?php else: ?>
                            <?php
                            $tag = $column['href'] === null ? 'div' : 'a';
                            $description = $column['name'] . ': Import ' . View::decimal($data['import']) . ' GWh, Export '
                                . View::decimal($data['export']) . ' GWh.' . ($column['partial'] ? ' Unvollständige Daten.' : '');
                            ?>
                            <<?= $tag ?> class="period-column" <?= $column['href'] === null ? 'role="img" tabindex="0"' : 'href="' . View::e($column['href']) . '"' ?>
                                title="<?= View::e($description) ?>" aria-label="<?= View::e($description) ?>">
                                <span class="trade-bar" aria-hidden="true">
                                    <span class="trade-import" style="--size: <?= sprintf('%.6F', $data['import'] / $scale * 50) ?>%"></span>
                                    <span class="trade-export" style="--size: <?= sprintf('%.6F', $data['export'] / $scale * 50) ?>%"></span>
                                </span>
                                <span><?= View::e($column['label']) ?></span>
                            </<?= $tag ?>>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>
    </div>
    <figcaption class="period-caption">
        <ul class="period-legend" aria-label="Stromhandel im gewählten Zeitraum">
            <li><span class="swatch trade-import" aria-hidden="true"></span>Import <?= View::decimal($totalImport) ?> GWh</li>
            <li><span class="swatch trade-export" aria-hidden="true"></span>Export <?= View::decimal($totalExport) ?> GWh</li>
        </ul>
        <p class="status"><?= View::e($periodLabel) ?><?= $hasPartial || $hasMissing ? ' · Summen der verfügbaren Intervalle' : '' ?></p>
        <?php if ($hasMissing): ?><p class="status">Graue Striche markieren Zeiträume ohne Daten.</p><?php endif; ?>
        <?php if ($hasPartial): ?><p class="status">* Für diese Zeiträume fehlen einzelne Intervalle.</p><?php endif; ?>
    </figcaption>
</figure>
