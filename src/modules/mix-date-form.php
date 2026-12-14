<?php

declare(strict_types=1);

$dateField = $mixVariants[$mixVariant]['period'];
$dateFormat = $mixVariants[$mixVariant]['format'];
[$fieldId, $fieldLabel, $step, $previousLabel, $nextLabel] = match ($dateField) {
    'date' => ['day', 'Kalendertag', 'day', 'Vorheriger Tag', 'Nächster Tag'],
    'month' => ['month', 'Kalendermonat', 'month', 'Vorheriger Monat', 'Nächster Monat'],
    'year' => ['year', 'Kalenderjahr', 'year', 'Vorheriges Jahr', 'Nächstes Jahr'],
};
$formQuery = $mixRoute + ['view' => $chartView, 'unit' => $barMetric] + $priceQuery;
$previous = $mixReference->modify('-1 ' . $step);
$nextPeriod = $mixReference->modify('+1 ' . $step);
$dateArrow = static function (string $icon, string $label, DateTimeImmutable $target, bool $enabled) use ($formQuery, $dateField, $dateFormat): void {
    ?>
    <a class="mix-date-arrow" title="<?= View::e($label) ?>" aria-label="<?= View::e($label) ?>"
        <?php if ($enabled): ?>href="?<?= View::e(http_build_query($formQuery + [$dateField => $target->format($dateFormat)])) ?>"
        <?php else: ?>role="link" aria-disabled="true"<?php endif; ?>>
        <svg class="control-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <use href="<?= View::asset('assets/lucide.svg') ?>#<?= $icon ?>"></use>
        </svg>
    </a>
    <?php
};
?>
<form method="get" class="date-form">
    <?php foreach ($formQuery as $name => $value): ?>
        <input type="hidden" name="<?= View::e($name) ?>" value="<?= View::e($value) ?>">
    <?php endforeach; ?>
    <label for="<?= $fieldId ?>"><?= $fieldLabel ?></label>
    <div class="date-controls">
        <div class="mix-date-step">
            <?php $dateArrow('chevron-left', $previousLabel, $previous, (int) $previous->format('Y') > 0); ?>
            <?php if ($dateField === 'year'): ?>
                <input type="text" inputmode="numeric" id="year" name="year" value="<?= $mixReference->format('Y') ?>"
                    placeholder="JJJJ" pattern="[0-9]{4}" maxlength="4" size="6" required>
            <?php else: ?>
                <input type="<?= $dateField ?>" id="<?= $fieldId ?>" name="<?= $dateField ?>" value="<?= $mixReference->format($dateFormat) ?>"
                    max="<?= $mixDateLimit->format($dateFormat) ?>"<?php if ($dateField === 'month'): ?> placeholder="JJJJ-MM" pattern="[0-9]{4}-[0-9]{2}"<?php endif; ?> required>
            <?php endif; ?>
            <?php $dateArrow('chevron-right', $nextLabel, $nextPeriod, $nextPeriod <= $mixDateLimit); ?>
        </div>
        <button type="submit">Anzeigen</button>
    </div>
</form>
