<?php

declare(strict_types=1);

$stackPalette = match ($seriesResolution) {
    'category' => array_fill_keys(EnergyMix::CATEGORY_ORDER, null),
    'group' => [
        'Wind' => '#176e60', 'Solar' => '#83ba59', 'Biomasse' => '#45863c',
        'Wasserkraft' => '#248e85', 'Speicher' => '#5bb3a0', 'Geothermie' => '#2e7050',
        'Kohle' => '#8e5840', 'Erdgas' => '#bd7955', 'Mineralöl' => '#de9e7a',
        'Kohlengas' => '#754b48', 'Kohlegas' => '#754b48',
        'Kernenergie' => '#b3ad63', 'Müll' => '#6d7575', 'Sonstige' => '#a5aba8',
    ],
    'detail' => [
        'Wind an Land' => '#176e60', 'Wind auf See' => '#34a695', 'Solarenergie' => '#83ba59',
        'Biomasse' => '#45863c', 'Laufwasser' => '#248e85', 'Speicherwasser' => '#5bb3a0',
        'Pumpspeicher' => '#2d7d79', 'Geothermie' => '#2e7050',
        'Steinkohle' => '#784833', 'Braunkohle' => '#a56447', 'Erdgas' => '#bd7955',
        'Mineralöl' => '#de9e7a', 'Kohlegas' => '#754b48',
        'Kernenergie' => '#b3ad63', 'Abfall' => '#6d7575', 'Sonstige' => '#a5aba8',
    ],
};
$stackOrder = array_flip(array_keys($stackPalette));
$unlistedRank = $stackOrder['Sonstige'];
$stackOrder['Sonstige']++;
uksort($sources, static fn (string $a, string $b): int => (($stackOrder[$a] ?? $unlistedRank) <=> ($stackOrder[$b] ?? $unlistedRank)) ?: strcmp($a, $b));
foreach ($sources as $label => &$source) {
    $source['color'] = $stackPalette[$label] ?? $source['color'];
}
unset($source);
