<?php

declare(strict_types=1);

final class EnergyPriceData
{
    public const ZONE_CHANGE = '2018-10-01';
    public const ITALY_ZONE_CHANGE = '2021-01-01';
    public const MAP_SLOT_SECONDS = 900;
    public const PUBLIC_ZONES = [
        'AT' => 'Österreich', 'BE' => 'Belgien', 'CH' => 'Schweiz', 'CZ' => 'Tschechien',
        'DE-LU' => 'Deutschland und Luxemburg', 'DE-AT-LU' => 'Deutschland, Österreich und Luxemburg',
        'DK1' => 'Dänemark West', 'DK2' => 'Dänemark Ost', 'FR' => 'Frankreich', 'HU' => 'Ungarn',
        'IT-North' => 'Norditalien', 'NL' => 'Niederlande', 'NO2' => 'Südnorwegen',
        'PL' => 'Polen', 'SE4' => 'Südschweden', 'SI' => 'Slowenien',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string, float> */
    public function mapDailyPrices(string $date, bool $internal): array
    {
        $zones = array_keys(self::PUBLIC_ZONES);
        $historical = $date < self::ZONE_CHANGE;
        $zones = array_diff($zones, $historical ? ['AT', 'DE-LU'] : ['DE-AT-LU']);
        $placeholders = implode(', ', array_fill(0, count($zones), '?'));
        $zoneFilter = $internal ? '' : " AND d.kurzel IN ($placeholders)";
        $query = $this->pdo->prepare(
            "SELECT d.kurzel, d.price FROM energy_price_day d
             JOIN energy_price_import i ON i.kurzel = d.kurzel AND i.currency = 'EUR'
             WHERE d.data_date = ?$zoneFilter"
        );
        $query->execute($internal ? [$date] : [$date, ...array_values($zones)]);
        return array_map('floatval', $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** @return array<string, array{price: float, source: string}> */
    public function supplementalMapPrices(string $date): array
    {
        $query = $this->pdo->prepare('SELECT kurzel, price, source FROM energy_price_map_day WHERE data_date = ?');
        $query->execute([$date]);
        $prices = [];
        foreach ($query as $row) {
            $prices[$row['kurzel']] = ['price' => (float) $row['price'], 'source' => $row['source']];
        }
        return $prices;
    }

    /** @return array<string, array<string, array{amount: float, minutes: int, sources: list<string>}>> */
    public function mapPeriodPrices(DateTimeImmutable $start, DateTimeImmutable $end, int $keyLength, array $zones, bool $internal, bool $supplemental = true): array
    {
        $allowed = $internal ? $zones : array_values(array_intersect($zones, array_keys(self::PUBLIC_ZONES)));
        $placeholders = implode(', ', array_fill(0, count($allowed), '?'));
        $bounds = [$start->format('Y-m-d'), $end->format('Y-m-d')];
        $primary = "SELECT d.data_date, d.kurzel, d.price, d.priced_minutes AS minutes, 'primary' AS source
                    FROM energy_price_day d
                    JOIN energy_price_import i ON i.kurzel = d.kurzel AND i.currency = 'EUR'
                    WHERE d.data_date >= ? AND d.data_date < ? AND d.priced_minutes > 0
                      AND d.kurzel IN ($placeholders)
                      AND (d.kurzel <> 'DE-AT-LU' OR d.data_date < ?)
                      AND (d.kurzel NOT IN ('AT', 'DE-LU') OR d.data_date >= ?)
                      AND (d.kurzel <> 'IT-Calabria' OR d.data_date >= ?)";
        $params = [...$bounds, ...$allowed, self::ZONE_CHANGE, self::ZONE_CHANGE, self::ITALY_ZONE_CHANGE];
        if ($supplemental) {
            $zonePlaceholders = implode(', ', array_fill(0, count($zones), '?'));
            // Use the supplemental daily value only where an eligible primary value is missing.
            $primary = "WITH primary_prices AS ($primary)
                        SELECT * FROM primary_prices
                        UNION ALL
                        SELECT m.data_date, m.kurzel, m.price, 1440, m.source
                        FROM energy_price_map_day m
                        LEFT JOIN primary_prices p ON p.data_date = m.data_date AND p.kurzel = m.kurzel
                        WHERE m.data_date >= ? AND m.data_date < ? AND m.kurzel IN ($zonePlaceholders)
                          AND p.kurzel IS NULL";
            $params = [...$params, ...$bounds, ...$zones];
        }
        $query = $this->pdo->prepare(
            "SELECT LEFT(data_date, ?) AS period, kurzel, source, SUM(price * minutes) AS amount, SUM(minutes) AS minutes
             FROM ($primary) prices GROUP BY period, kurzel, source"
        );
        $query->execute([$keyLength, ...$params]);
        $periods = [];
        foreach ($query as $row) {
            $zone = $row['kurzel'];
            $source = $row['source'] === 'primary' ? (isset(self::PUBLIC_ZONES[$zone]) ? 'smard' : 'internal') : $row['source'];
            $bucket = &$periods[$row['period']][$zone];
            $bucket ??= ['amount' => 0.0, 'minutes' => 0, 'sources' => []];
            $bucket['amount'] += (float) $row['amount'];
            $bucket['minutes'] += (int) $row['minutes'];
            $bucket['sources'][] = $source;
            unset($bucket);
        }
        return $periods;
    }

    /** @return array<string, array{source: string, prices: array<int, float>}> */
    public function mapIntervalPrices(DateTimeImmutable $day, array $zones, bool $internal): array
    {
        if (!$internal) {
            $zones = array_values(array_intersect($zones, array_keys(self::PUBLIC_ZONES)));
        }
        if ($zones === []) {
            return [];
        }
        $placeholders = implode(', ', array_fill(0, count($zones), '?'));
        $utc = new DateTimeZone('UTC');
        $end = $day->modify('+1 day');
        $query = $this->pdo->prepare(
            "SELECT t.kurzel, t.date_time, t.price, d.priced_minutes, d.interval_count
             FROM energy_price_time t
             JOIN energy_price_import i ON i.kurzel = t.kurzel AND i.currency = 'EUR'
             LEFT JOIN energy_price_day d ON d.kurzel = t.kurzel AND d.data_date = ?
             WHERE t.date_time >= ? AND t.date_time < ? AND t.kurzel IN ($placeholders)
             ORDER BY t.kurzel, t.date_time"
        );
        $query->execute([
            $day->format('Y-m-d'), $day->setTimezone($utc)->modify('-1 hour')->format('Y-m-d H:i:s'),
            $end->setTimezone($utc)->format('Y-m-d H:i:s'), ...$zones,
        ]);
        $intervals = [];
        $lengths = [];
        foreach ($query as $row) {
            $zone = $row['kurzel'];
            $stamp = new DateTimeImmutable($row['date_time'], $utc);
            $intervals[$zone][$stamp->getTimestamp()] = (float) $row['price'];
            $lengths[$zone] = $row['interval_count'] ? (int) round($row['priced_minutes'] * 60 / $row['interval_count']) : 0;
        }

        $series = [];
        $intervalLengths = [900, 1800, 3600];
        foreach ($intervals as $zone => $prices) {
            $stamps = array_keys($prices);
            $length = $lengths[$zone];
            if (!in_array($length, $intervalLengths, true)) {
                $gaps = array_map(static fn (int $a, int $b): int => $b - $a, array_slice($stamps, 0, -1), array_slice($stamps, 1));
                $counts = array_count_values(array_intersect($gaps, $intervalLengths));
                arsort($counts);
                $length = array_key_first($counts) ?? self::MAP_SLOT_SECONDS;
            }
            $slots = [];
            foreach ($stamps as $index => $stamp) {
                $until = min($stamp + $length, $stamps[$index + 1] ?? PHP_INT_MAX);
                self::fillMapSlots($slots, $day->getTimestamp(), $end->getTimestamp(), $stamp, $until, $prices[$stamp]);
            }
            if ($slots !== []) {
                $series[$zone] = ['source' => isset(self::PUBLIC_ZONES[$zone]) ? 'smard' : 'internal', 'prices' => $slots];
            }
        }
        return $series;
    }

    /** @return array<string, array{source: string, prices: array<int, float>}> */
    public function supplementalMapIntervals(DateTimeImmutable $day): array
    {
        $utc = new DateTimeZone('UTC');
        $end = $day->modify('+1 day');
        $query = $this->pdo->prepare(
            'SELECT kurzel, date_time, end_time, price, source FROM energy_price_map_time
             WHERE date_time >= ? AND date_time < ? ORDER BY kurzel, date_time'
        );
        $query->execute([
            $day->setTimezone($utc)->modify('-1 hour')->format('Y-m-d H:i:s'), $end->setTimezone($utc)->format('Y-m-d H:i:s'),
        ]);
        $series = [];
        foreach ($query as $row) {
            $from = new DateTimeImmutable($row['date_time'], $utc);
            $until = new DateTimeImmutable($row['end_time'], $utc);
            $zone = $row['kurzel'];
            $series[$zone] ??= ['source' => $row['source'], 'prices' => []];
            self::fillMapSlots($series[$zone]['prices'], $day->getTimestamp(), $end->getTimestamp(),
                $from->getTimestamp(), $until->getTimestamp(), (float) $row['price']);
        }
        return array_filter($series, static fn (array $zone): bool => $zone['prices'] !== []);
    }

    private static function fillMapSlots(array &$slots, int $dayStart, int $dayEnd, int $from, int $until, float $price): void
    {
        $slot = max(0, (int) ceil(($from - $dayStart) / self::MAP_SLOT_SECONDS));
        for ($time = $dayStart + $slot * self::MAP_SLOT_SECONDS; $time < min($until, $dayEnd); $time += self::MAP_SLOT_SECONDS) {
            $slots[$slot++] = $price;
        }
    }

    /** @return array{interval: int, prices: array<int, float>} */
    public function forDay(DateTimeImmutable $day): array
    {
        $date = $day->format('Y-m-d');
        $utc = new DateTimeZone('UTC');
        $zone = $date < self::ZONE_CHANGE ? 'DE-AT-LU' : 'DE-LU';
        $query = $this->pdo->prepare(
            'SELECT t.date_time, t.price, d.priced_minutes, d.interval_count FROM energy_price_time t
             JOIN energy_price_day d ON d.kurzel = t.kurzel AND d.data_date = ?
             WHERE t.kurzel = ? AND t.date_time >= ? AND t.date_time < ? ORDER BY t.date_time'
        );
        $query->execute([
            $date, $zone, $day->setTimezone($utc)->format('Y-m-d H:i:s'),
            $day->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
        ]);

        $interval = 3600;
        $prices = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $interval = (int) round($row['priced_minutes'] * 60 / $row['interval_count']);
            $time = new DateTimeImmutable($row['date_time'], $utc);
            $prices[$time->getTimestamp()] = (float) $row['price'];
        }
        return ['interval' => $interval, 'prices' => $prices];
    }

    /** @return array<string, float> */
    public function forPeriod(DateTimeImmutable $start, DateTimeImmutable $end, int $keyLength): array
    {
        $query = $this->pdo->prepare(
            "SELECT data_date, price, priced_minutes FROM energy_price_day
             WHERE data_date >= ? AND data_date < ?
               AND ((kurzel = 'DE-AT-LU' AND data_date < ?) OR (kurzel = 'DE-LU' AND data_date >= ?))"
        );
        $query->execute([$start->format('Y-m-d'), $end->format('Y-m-d'), self::ZONE_CHANGE, self::ZONE_CHANGE]);

        $minutes = [];
        $totals = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $key = substr($row['data_date'], 0, $keyLength);
            $minutes[$key] = ($minutes[$key] ?? 0) + $row['priced_minutes'];
            $totals[$key] = ($totals[$key] ?? 0.0) + $row['price'] * $row['priced_minutes'];
        }
        foreach ($totals as $key => $total) {
            $totals[$key] = $total / $minutes[$key];
        }
        return $totals;
    }
}
