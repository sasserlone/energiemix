<?php

declare(strict_types=1);

final class EnergyChartsRateLimit extends RuntimeException
{
    public function __construct(public readonly int $retryAfter)
    {
        parent::__construct('Energy-Charts: HTTP 429', 429);
    }
}

final class EnergyMix
{
    private const GENERATION_SOURCES = [
        'wind_onshore' => ['Wind an Land', '#176e60'],
        'wind_offshore' => ['Wind auf See', '#338cab'],
        'solar' => ['Solarenergie', '#ecc04f'],
        'biomass' => ['Biomasse', '#859549'],
        'hydro_run_of_river' => ['Laufwasser', '#4ab3a4'],
        'hydro_water_reservoir' => ['Speicherwasser', '#358da3'],
        'hydro_pumped_storage' => ['Pumpspeicher', '#647fbb'],
        'geothermal' => ['Geothermie', '#b57a71'],
        'fossil_brown_coal_lignite' => ['Braunkohle', '#905b46'],
        'fossil_hard_coal' => ['Steinkohle', '#494c5b'],
        'fossil_gas' => ['Erdgas', '#e88a54'],
        'fossil_oil' => ['Mineralöl', '#ae809e'],
        'fossil_coal_derived_gas' => ['Kohlegas', '#775979'],
        'nuclear' => ['Kernenergie', '#b3ad63'],
        'waste' => ['Abfall', '#8e8f85'],
        'others' => ['Sonstige', '#b4a694'],
    ];

    public static function parseDay(mixed $value, DateTimeZone $timezone): ?DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value)
            || str_starts_with($value, '0000-')) {
            return null;
        }

        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        return $day && $day->format('Y-m-d') === $value ? $day : null;
    }

    public static function fetchPublicPower(string $start, ?string $end = null): array
    {
        $query = http_build_query(['country' => 'de', 'start' => $start, 'end' => $end ?? $start]);
        $request = curl_init('https://api.energy-charts.info/v2/public_power?' . $query);
        curl_setopt_array($request, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FAILONERROR => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => $end === null ? 8 : 45,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);

        $response = curl_exec($request);
        if ($response === false) {
            $status = (int) curl_getinfo($request, CURLINFO_RESPONSE_CODE);
            if ($status === 429) {
                throw new EnergyChartsRateLimit(max(60, (int) curl_getinfo($request, CURLINFO_RETRY_AFTER)));
            }

            throw new RuntimeException('Energy-Charts: ' . curl_error($request), $status);
        }

        $power = json_decode($response, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($power)) {
            throw new UnexpectedValueException('Energy-Charts: Unerwartete API-Antwort.');
        }

        return $power;
    }

    public static function intervalMinutes(array $power): int
    {
        $minutes = $power['interval_minutes'] ?? null;
        if (($power['unit'] ?? null) !== 'MW' || !is_int($minutes) || $minutes <= 0
            || !is_array($power['data'] ?? null)) {
            throw new UnexpectedValueException('Energy-Charts: Unerwartetes Datenformat.');
        }

        return $minutes;
    }

    public static function intervalStart(mixed $record): DateTimeImmutable
    {
        if (!is_array($record) || !is_string($record['timestamp'] ?? null) || !is_array($record['values'] ?? null)) {
            throw new UnexpectedValueException('Energy-Charts: Ungültiges Messintervall.');
        }

        return new DateTimeImmutable($record['timestamp']);
    }

    public static function isComplete(array $mix): bool
    {
        return $mix['shares'] !== [] && $mix['intervals'] === $mix['dayIntervals'];
    }

    public static function calculateDailyMix(
        array $power,
        DateTimeImmutable $day,
        DateTimeImmutable $now,
        bool $includeHours = false,
    ): array
    {
        $minutes = self::intervalMinutes($power);
        $interval = $minutes * 60;
        $start = $day->getTimestamp();
        $end = $day->modify('+1 day')->getTimestamp();
        $cutoff = min($end, $now->getTimestamp());
        $totals = array_fill_keys(array_keys(self::GENERATION_SOURCES), 0.0);
        $observed = [];
        $hourTotals = [];
        $hourIntervals = [];

        foreach ($power['data'] as $record) {
            $timestamp = self::intervalStart($record)->getTimestamp();
            $intervalEnd = $timestamp + $interval;
            if ($timestamp < $start || $intervalEnd > $cutoff || ($timestamp - $start) % $interval !== 0
                || isset($observed[$timestamp])) {
                continue;
            }

            $hour = $includeHours ? $start + intdiv($timestamp - $start, 3600) * 3600 : null;
            foreach (array_intersect_key($record['values'], $totals) as $source => $mw) {
                if (!is_int($mw) && !is_float($mw)) {
                    continue;
                }

                $gwh = $mw * $minutes / 60 / 1000;
                $totals[$source] += $gwh;
                $observed[$timestamp] = $intervalEnd;
                if ($hour !== null) {
                    $hourTotals[$hour][$source] = ($hourTotals[$hour][$source] ?? 0.0) + $gwh;
                }
            }
            if ($hour !== null && isset($observed[$timestamp])) {
                $hourIntervals[$hour] = ($hourIntervals[$hour] ?? 0) + 1;
            }
        }

        $result = self::summarize($totals) + [
            'intervals' => count($observed),
            'dayIntervals' => intdiv($end - $start, $interval),
            'until' => $observed === [] ? null : $day->setTimestamp(max($observed)),
        ];
        if ($includeHours) {
            $result['intervalMinutes'] = $minutes;
            $result['hours'] = [];
            foreach ($hourTotals as $hour => $totalsForHour) {
                $result['hours'][$hour] = self::summarize($totalsForHour) + ['intervals' => $hourIntervals[$hour]];
            }
        }

        return $result;
    }

    private static function summarize(array $totals): array
    {
        $totals = array_filter($totals, static fn (float $gwh): bool => $gwh > 0);
        arsort($totals, SORT_NUMERIC);
        $total = array_sum($totals);
        $shares = [];
        foreach ($totals as $source => $gwh) {
            [$label, $color] = self::GENERATION_SOURCES[$source];
            $shares[] = ['label' => $label, 'color' => $color, 'gwh' => $gwh, 'percent' => $gwh / $total * 100];
        }

        return ['shares' => $shares, 'total' => $total];
    }
}
