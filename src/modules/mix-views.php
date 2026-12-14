<?php

declare(strict_types=1);
?>
<div>
    <span class="mix-toolbar-label" id="mix-chart-label">Chart</span>
    <nav class="period-views icon-views" aria-labelledby="mix-chart-label">
        <?php foreach (['bars' => ['Balkendiagramm', 'chart-column'], 'area' => ['Flächendiagramm', 'chart-area'], 'pie' => ['Tortendiagramm', 'chart-pie']] as $view => [$label, $icon]): ?>
            <?php $query = http_build_query($chartQuery + ['view' => $view]); ?>
            <a href="?<?= View::e($query) ?>" title="<?= View::e($label) ?>" aria-label="<?= View::e($label) ?>"<?= $view === $chartView ? ' aria-current="true"' : '' ?>>
                <svg class="control-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <use href="<?= View::asset('assets/lucide.svg') ?>#<?= $icon ?>"></use>
                </svg>
            </a>
        <?php endforeach; ?>
    </nav>
</div>
