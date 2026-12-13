<?php

declare(strict_types=1);

final class EnergyPriceData
{
    public const ZONE_CHANGE = '2018-10-01';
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
