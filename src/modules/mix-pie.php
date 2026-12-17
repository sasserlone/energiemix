<?php

declare(strict_types=1);

$displayAmount = static fn (float $value): string => $value < 0.05 ? '< 0,1' : View::decimal($value);
$shares = $mix['shares'];
$categoryOrder = array_flip(EnergyMix::CATEGORY_ORDER);
$unlistedRank = $categoryOrder['Sonstige'];
$categoryOrder['Sonstige']++;
usort($shares, static fn (array $a, array $b): int => ($categoryOrder[$a['label']] ?? $unlistedRank)
    <=> ($categoryOrder[$b['label']] ?? $unlistedRank));
$hasGroups = isset($shares[0]['members']);

$stops = [];
$start = 0.0;
foreach ($shares as $share) {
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

    <div>
        <table<?= $hasGroups ? ' data-expand-groups' : '' ?>>
            <thead>
                <tr>
                    <th scope="col">Energieträger</th>
                    <th scope="col">GWh</th>
                    <th scope="col">Anteil</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($shares as $index => $share): ?>
                    <?php
                    $members = $share['members'] ?? [];
                    $memberIds = array_map(static fn (int $member): string => "mix-group-$index-$member", array_keys($members));
                    ?>
                    <tr<?= $members === [] ? '' : ' class="mix-group-row"' ?>>
                        <th scope="row">
                            <?php if ($members !== []): ?>
                                <button type="button" class="mix-group-toggle" aria-expanded="false"
                                    aria-controls="<?= implode(' ', $memberIds) ?>">
                                    <span class="swatch" aria-hidden="true" style="--tone: <?= $share['color'] ?>"></span>
                                    <?= View::e($share['label']) ?>
                                </button>
                            <?php else: ?>
                                <span class="swatch" aria-hidden="true" style="--tone: <?= $share['color'] ?>"></span>
                                <?= View::e($share['label']) ?>
                            <?php endif; ?>
                        </th>
                        <td><?= View::e($displayAmount($share['gwh'])) ?></td>
                        <td><?= View::e($displayAmount($share['percent'])) ?>&nbsp;%</td>
                    </tr>
                    <?php foreach ($members as $memberIndex => $member): ?>
                        <tr class="mix-group-member" id="<?= $memberIds[$memberIndex] ?>" hidden>
                            <th scope="row">
                                <span class="swatch" aria-hidden="true" style="--tone: <?= $member['color'] ?>"></span>
                                <?= View::e($member['label']) ?>
                            </th>
                            <td><?= View::e($displayAmount($member['gwh'])) ?></td>
                            <td><?= View::e($displayAmount($member['percent'])) ?>&nbsp;%</td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php if (isset($mix['indicators'])): ?>
            <?php require __DIR__ . '/mix-indicators.php'; ?>
        <?php endif; ?>
    </div>
</div>
<?php if ($hasGroups): ?>
    <script src="<?= View::asset('js/mix-groups.js') ?>" defer></script>
<?php endif; ?>
