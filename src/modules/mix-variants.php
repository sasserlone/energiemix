<?php

declare(strict_types=1);
?>
<nav class="period-views mix-variants" aria-label="Zeitraum des Strommixes">
    <?php foreach ($mixVariants as $variant => $settings): ?>
        <?php
        $query = ['modul' => 'strommix', 'mix' => $variant, 'view' => $chartView, 'unit' => $barMetric] + $priceQuery;
        if ($settings['format'] !== null) {
            $query[$settings['period']] = $mixReference->format($settings['format']);
        }
        ?>
        <a href="?<?= View::e(http_build_query($query)) ?>"<?= $variant === $mixVariant ? ' aria-current="page"' : '' ?>><?= View::e($settings['label']) ?></a>
    <?php endforeach; ?>
</nav>
