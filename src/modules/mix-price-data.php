<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/EnergyPriceData.php';

try {
    $priceHistory = new EnergyPriceData($pdo ?? Database::connect(require $projectRoot . '/config/database.php'));
    $formatPrice = static fn (float $price): string => number_format($price, 2, ',', '.') . ' €/MWh';
    if ($barUnit === 'Stunde') {
        $dayPrices = $priceHistory->forDay($priceStart);
        $step = $dayPrices['interval'];
        $startTime = $priceStart->getTimestamp();
        $duration = $priceEnd->getTimestamp() - $startTime;
        $previousTime = null;
        foreach ($dayPrices['prices'] as $stamp => $price) {
            if ($previousTime !== null && $stamp - $previousTime > $step) {
                $pricePoints[] = null;
            }
            $offset = $stamp - $startTime;
            $pricePoints[] = [($offset + min($step, $duration - $offset) / 2) / $duration, $price];
            $time = $priceStart->setTimestamp($stamp);
            $zone = $time->format('I') === '1' ? 'MESZ' : 'MEZ';
            $priceDetails[intdiv($offset, 3600)][] = $time->format('H:i') . ' ' . $zone . ' ' . $formatPrice($price);
            $previousTime = $stamp;
        }
    } else {
        $prices = $priceHistory->forPeriod($priceStart, $priceEnd, strlen($bars[0]['datetime']));
        foreach ($bars as $index => $bar) {
            $price = $prices[$bar['datetime']] ?? null;
            $pricePoints[] = $price === null ? null : [($index + 0.5) / count($bars), $price];
            if ($price !== null) {
                $priceDetails[$index][] = $formatPrice($price);
            }
        }
    }
} catch (RuntimeException $exception) {
    error_log('Energiemix: Day-Ahead-Preise konnten nicht gelesen werden (' . get_class($exception) . ').');
    $barNotes[] = 'Börsenstrompreise sind vorübergehend nicht verfügbar.';
    return;
}

if ($priceDetails === []) {
    $barNotes[] = 'Für diesen Zeitraum liegen keine Börsenstrompreise vor.';
}
