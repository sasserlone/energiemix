<?php

declare(strict_types=1);

final class GasStorageData
{
    private const COUNTRY = 'DE';

    public function __construct(private PDO $pdo)
    {
    }

    /** @return list<int> */
    public function previousYears(int $currentYear): array
    {
        $query = $this->pdo->prepare(
            'SELECT DISTINCT YEAR(gas_day) AS reading_year FROM gas_storage_day
             WHERE country = ? AND gas_day < ? ORDER BY reading_year DESC'
        );
        $query->execute([self::COUNTRY, sprintf('%04d-01-01', $currentYear)]);
        return array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return array<string, float> */
    public function forPeriod(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $query = $this->pdo->prepare(
            'SELECT gas_day, fill_percent FROM gas_storage_day
             WHERE country = ? AND gas_day BETWEEN ? AND ? ORDER BY gas_day'
        );
        $query->execute([self::COUNTRY, $start->format('Y-m-d'), $end->format('Y-m-d')]);
        return array_map('floatval', $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** @return array<string, float> */
    public function dailyChangesForPeriod(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $readings = $this->forPeriod($start->modify('-1 day'), $end);
        $changes = [];
        for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            $previous = $day->modify('-1 day')->format('Y-m-d');
            if (isset($readings[$date], $readings[$previous])) {
                $changes[$date] = round($readings[$date] - $readings[$previous], 4);
            }
        }

        return $changes;
    }

    /** @return array<string, float> */
    public function euLngPrices(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $query = $this->pdo->prepare(
            'SELECT data_date, eur_per_mwh FROM gas_price_day WHERE data_date BETWEEN ? AND ? ORDER BY data_date'
        );
        $query->execute([$start->format('Y-m-d'), $end->format('Y-m-d')]);
        return array_map('floatval', $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
