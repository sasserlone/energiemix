<?php

declare(strict_types=1);
?>
<div>
    <span class="mix-toolbar-label" id="mix-interval-label">Intervall</span>
    <nav class="period-views" aria-labelledby="mix-interval-label">
        <?php foreach ($mixVariants as $variant => $settings): ?>
            <?php
            $query = ['modul' => 'strommix', 'mix' => $variant, 'view' => $chartView, 'unit' => $barMetric] + $priceQuery + $resolutionQuery;
            if ($settings['format'] !== null) {
                $query[$settings['period']] = $mixReference->format($settings['format']);
            }
            ?>
            <a href="?<?= View::e(http_build_query($query)) ?>"<?= $variant === $mixVariant ? ' aria-current="page"' : '' ?>><?= View::e($settings['label']) ?></a>
        <?php endforeach; ?>
    </nav>
</div>
