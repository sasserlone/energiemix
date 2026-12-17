<?php

declare(strict_types=1);
?>
<nav class="period-views icon-views" aria-label="Aufschlüsselung der Energieträger">
    <?php foreach ($mixResolutions as $resolution => [$label, $icon]): ?>
        <?php $query = http_build_query($mixChartQuery + ['unit' => $barMetric, 'resolution' => $resolution] + $priceQuery); ?>
        <a href="?<?= View::e($query) ?>" title="<?= View::e($label) ?>" aria-label="<?= View::e($label) ?>"<?= $resolution === $mixResolution ? ' aria-current="true"' : '' ?>>
            <svg class="control-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <use href="<?= View::asset('assets/lucide.svg') ?>#<?= $icon ?>"></use>
            </svg>
        </a>
    <?php endforeach; ?>
</nav>
