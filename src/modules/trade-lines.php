<?php

declare(strict_types=1);

$points = [];
$columnWidth = 1000 / count($columns);
foreach ($columns as $index => $column) {
    $data = $column['data'];
    $points[] = $data === null ? null : [
        'x' => ($index + 0.5) * $columnWidth,
        'import' => (1 - $data['import'] / $scale) * 1000,
        'export' => (1 - $data['export'] / $scale) * 1000,
    ];
}

$coordinates = static fn (array $point, string $direction): string => sprintf('%.5F %.5F', $point['x'], $point[$direction]);
$band = static fn (array $left, array $right): string => ' M' . $coordinates($left, 'import')
    . ' L' . $coordinates($right, 'import') . ' L' . $coordinates($right, 'export') . ' L' . $coordinates($left, 'export') . ' Z';
$areas = ['import' => '', 'export' => ''];
foreach ($points as $index => $right) {
    $left = $points[$index - 1] ?? null;
    if ($left === null || $right === null) {
        continue;
    }
    $leftDifference = $left['export'] - $left['import'];
    $rightDifference = $right['export'] - $right['import'];
    if ($leftDifference == 0 && $rightDifference == 0) {
        continue;
    }

    $upper = ($leftDifference ?: $rightDifference) > 0 ? 'import' : 'export';
    if ($leftDifference * $rightDifference < 0) {
        $fraction = $leftDifference / ($leftDifference - $rightDifference);
        $y = $left['import'] + $fraction * ($right['import'] - $left['import']);
        $crossing = ['x' => $left['x'] + $fraction * ($right['x'] - $left['x']), 'import' => $y, 'export' => $y];
        $areas[$upper] .= $band($left, $crossing);
        $upper = $upper === 'import' ? 'export' : 'import';
        $left = $crossing;
    }
    $areas[$upper] .= $band($left, $right);
}
?>
<svg class="trade-lines" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-hidden="true" focusable="false">
    <?php foreach ($areas as $direction => $path): ?>
        <?php if ($path !== ''): ?><path class="trade-fill-<?= $direction ?>" d="<?= $path ?>" /><?php endif; ?>
    <?php endforeach; ?>
    <?php foreach (['import', 'export'] as $direction): ?>
        <?php
        $path = '';
        $run = 0;
        foreach ([...$points, null] as $point) {
            if ($point === null) {
                if ($run === 1) {
                    $path .= ' h0.001';
                }
                $run = 0;
                continue;
            }
            $path .= ($run === 0 ? ' M' : ' L') . $coordinates($point, $direction);
            $run++;
        }
        ?>
        <path class="trade-line-<?= $direction ?>" d="<?= $path ?>" />
    <?php endforeach; ?>
</svg>
