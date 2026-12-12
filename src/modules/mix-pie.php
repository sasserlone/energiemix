<?php

declare(strict_types=1);

$displayAmount = static fn (float $value): string => $value < 0.05 ? '< 0,1' : View::decimal($value);

$stops = [];
$start = 0.0;
foreach ($mix['shares'] ?? [] as $share) {
    $end = $start + $share['percent'];
    $stops[] = sprintf('%s %.8F%%, %s %.8F%%', $share['color'], $start, $share['color'], $end);
    $start = $end;
}
?>
<div class="mix">
    <figure class="figure">
        <div class="pie" aria-hidden="true"
            style="--slices: <?= View::e(implode(', ', $stops)) ?>"></div>
        <figcaption class="total">
            <strong><?= View::decimal($mix['total']) ?> <span>GWh</span></strong>
            <span><?= View::e($mixTotalLabel ?? 'Stromerzeugung gesamt') ?></span>
        </figcaption>
    </figure>

    <table>
        <thead>
            <tr>
                <th scope="col">Energieträger</th>
                <th scope="col">GWh</th>
                <th scope="col">Anteil</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($mix['shares'] as $share): ?>
                <tr>
                    <th scope="row">
                        <span class="swatch" aria-hidden="true" style="--tone: <?= $share['color'] ?>"></span>
                        <?= View::e($share['label']) ?>
                    </th>
                    <td><?= View::e($displayAmount($share['gwh'])) ?></td>
                    <td><?= View::e($displayAmount($share['percent'])) ?>&nbsp;%</td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
