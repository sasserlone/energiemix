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
}
