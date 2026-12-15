<?php

declare(strict_types=1);

[$fieldId, $fieldLabel, $step, $previousLabel, $nextLabel] = match ($dateField) {
    'date' => ['day', 'Kalendertag', 'day', 'Vorheriger Tag', 'Nächster Tag'],
    'month' => ['month', 'Kalendermonat', 'month', 'Vorheriger Monat', 'Nächster Monat'],
    'year' => ['year', 'Kalenderjahr', 'year', 'Vorheriges Jahr', 'Nächstes Jahr'],
};
$previous = $dateReference->modify('-1 ' . $step);
$nextPeriod = $dateReference->modify('+1 ' . $step);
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
<form method="get" class="date-form" data-period-date-form>
    <?php foreach ($formQuery as $name => $value): ?>
        <input type="hidden" name="<?= View::e($name) ?>" value="<?= View::e($value) ?>">
    <?php endforeach; ?>
    <label for="<?= $fieldId ?>"><?= $fieldLabel ?></label>
    <div class="mix-date-step">
        <?php $dateArrow('chevron-left', $previousLabel, $previous, (int) $previous->format('Y') > 0 && (!isset($dateMinimum) || $previous >= $dateMinimum)); ?>
        <?php if ($dateField === 'year'): ?>
            <input type="text" inputmode="numeric" id="year" name="year" value="<?= $dateReference->format('Y') ?>"
                placeholder="JJJJ" pattern="[0-9]{4}" maxlength="4" size="6" required>
        <?php else: ?>
            <input type="<?= $dateField ?>" id="<?= $fieldId ?>" name="<?= $dateField ?>" value="<?= $dateReference->format($dateFormat) ?>"
                <?php if (isset($dateMinimum)): ?>min="<?= $dateMinimum->format($dateFormat) ?>" <?php endif; ?>max="<?= $dateLimit->format($dateFormat) ?>"
                <?php if ($dateField === 'month'): ?>placeholder="JJJJ-MM" pattern="[0-9]{4}-[0-9]{2}" <?php endif; ?>required>
        <?php endif; ?>
        <?php $dateArrow('chevron-right', $nextLabel, $nextPeriod, $nextPeriod <= $dateLimit); ?>
    </div>
</form>
<script src="<?= View::asset('js/period-date.js') ?>" defer></script>
