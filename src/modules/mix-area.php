<?php

declare(strict_types=1);

$runs = [];
$run = [];
foreach ($bars as $index => $bar) {
    if ($bar['total'] !== null) {
        $run[$index] = $bar['segments'];
    } elseif ($run !== []) {
        $runs[] = $run;
        $run = [];
    }
}
if ($run !== []) {
    $runs[] = $run;
}

$areaColumnCount = count($bars);
$point = static fn (float $x, float $height): string => sprintf('%.6F%% %.6F%%',
    $x / $areaColumnCount * 100, 100 - min(100, $height));
$edge = static function (array $heights) use ($point): array {
    $first = array_key_first($heights);
    $last = array_key_last($heights);
    $points = [$point($first, $heights[$first])];
    foreach ($heights as $index => $height) {
        $points[] = $point($index + 0.5, $height);
    }
    $points[] = $point($last + 1, $heights[$last]);
    return $points;
};
?>
<div class="period-area" aria-hidden="true">
    <?php foreach ($runs as $run): ?>
        <?php $lower = array_fill_keys(array_keys($run), 0.0); ?>
        <?php foreach ($sources as $label => $source): ?>
            <?php
            $upper = $lower;
            foreach ($run as $index => $segments) {
                $upper[$index] += $segments[$label]['size'] ?? 0;
            }
            if ($upper === $lower) {
                continue;
            }
            $polygon = implode(', ', [...$edge($upper), ...array_reverse($edge($lower))]);
            $lower = $upper;
            ?>
            <span class="period-area-band" style="--tone: <?= View::e($source['color']) ?>; clip-path: polygon(<?= $polygon ?>)"></span>
        <?php endforeach; ?>
    <?php endforeach; ?>
</div>
