<?php

declare(strict_types=1);
?>
<section class="mix-indicators" aria-labelledby="mix-indicators-heading">
    <h2 id="mix-indicators-heading"><?= View::e($indicatorHeading ?? 'Weitere Tageswerte') ?></h2>
    <dl>
        <?php foreach ($mix['indicators'] as $series => $indicator): ?>
            <?php $value = $indicator['value']; ?>
            <div>
                <dt><?= View::e($indicator['label']) ?></dt>
                <?php if ($value === null): ?>
                    <dd class="status">Keine Daten</dd>
                <?php else: ?>
                    <dd>
                        <?php if ($series === 'cross_border_electricity_trading' && $value > 0): ?>+<?php endif; ?><?= View::decimal($value) ?>&nbsp;<?= $indicator['unit'] ?>
                        <?php if ($series === 'cross_border_electricity_trading' && $value != 0.0): ?>
                            <small><?= $value > 0 ? 'Nettoimport' : 'Nettoexport' ?></small>
                        <?php endif; ?>
                        <?php if ($indicator['intervals'] !== $mix['intervals'] && $indicator['intervals'] < $mix['dayIntervals']): ?>
                            <small><?= $indicator['intervals'] ?> von <?= $mix['dayIntervals'] ?> Intervallen</small>
                        <?php endif; ?>
                    </dd>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </dl>
    <p class="status">Ø steht für den Mittelwert der verfügbaren Messintervalle.</p>
</section>
