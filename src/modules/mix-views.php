<?php

declare(strict_types=1);
?>
<nav class="period-views" aria-label="Diagrammansicht">
    <?php foreach (['bars' => 'Balkendiagramm', 'area' => 'Flächendiagramm', 'pie' => 'Tortendiagramm'] as $view => $label): ?>
        <?php $query = http_build_query($chartQuery + ['view' => $view]); ?>
        <a href="?<?= View::e($query) ?>"<?= $view === $chartView ? ' aria-current="true"' : '' ?>><?= $label ?></a>
    <?php endforeach; ?>
</nav>
