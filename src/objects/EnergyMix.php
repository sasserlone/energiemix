<?php

declare(strict_types=1);

final class EnergyMix
{
    private static function sources(): array
    {
        static $sources;

        return $sources ??= json_decode(
            file_get_contents(dirname(__DIR__, 2) . '/config/energy-sources.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public static function parseDay(mixed $value, DateTimeZone $timezone): ?DateTimeImmutable
    {
        if (!is_string($value) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/', $value)
            || str_starts_with($value, '0000-')) {
            return null;
        }

        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
        return $day && $day->format('Y-m-d') === $value ? $day : null;
    }

    public static function fetchPublicPower(string $date): array
    {
        $query = http_build_query(['country' => 'de', 'start' => $date, 'end' => $date]);
        $request = curl_init('https://api.energy-charts.info/v2/public_power?' . $query);
        curl_setopt_array($request, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FAILONERROR => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
        ]);

        $response = curl_exec($request);
        if ($response === false) {
            throw new RuntimeException('Energy-Charts: ' . curl_error($request));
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
        $totals = array_fill_keys(array_keys(self::sources()), 0.0);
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

    public static function summarize(array $totals): array
    {
        $sources = self::sources();
        $totals = array_filter(array_intersect_key($totals, $sources), static fn (float $gwh): bool => $gwh > 0);
        arsort($totals, SORT_NUMERIC);
        $total = array_sum($totals);
        $shares = [];
        foreach ($totals as $source => $gwh) {
            [$label, $color] = $sources[$source];
            $shares[] = ['label' => $label, 'color' => $color, 'gwh' => $gwh, 'percent' => $gwh / $total * 100];
        }

        return ['shares' => $shares, 'total' => $total];
    }
}
