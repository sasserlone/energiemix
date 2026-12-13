<?php

declare(strict_types=1);

$values = array_column(array_filter($pricePoints), 1);
$minPrice = min(0, ...$values);
$maxPrice = max(0, ...$values);
$priceStep = max(10, (int) ceil(($maxPrice - $minPrice) / 40) * 10);
$priceFloor = (int) floor($minPrice / $priceStep) * $priceStep;
$priceTop = max($priceFloor + $priceStep, (int) ceil($maxPrice / $priceStep) * $priceStep);
$priceRange = $priceTop - $priceFloor;

$path = '';
$runLength = 0;
foreach ([...$pricePoints, null] as $entry) {
    if ($entry === null) {
        if ($runLength === 1) {
            $path .= ' h0.001';
        }
        $runLength = 0;
        continue;
    }
    [$x, $value] = $entry;
    $y = ($priceTop - $value) / $priceRange;
    $path .= sprintf(' %s%.5F %.5F', $runLength === 0 ? 'M' : 'L', $x * 1000, $y * 1000);
    $runLength++;
}
?>
<svg class="period-price-line" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true" focusable="false">
    <path class="period-price-halo" d="<?= $path ?>" />
    <path d="<?= $path ?>" />
</svg>
<div class="period-axis period-price-axis" aria-hidden="true">
    <?php for ($tick = $priceFloor; $tick <= $priceTop; $tick += $priceStep): ?>
        <span style="--offset: <?= sprintf('%.6F', ($tick - $priceFloor) / $priceRange * 100) ?>%"><?= number_format($tick, 0, ',', '.') ?></span>
    <?php endfor; ?>
</div>
