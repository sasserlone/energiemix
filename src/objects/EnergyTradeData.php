<?php

declare(strict_types=1);

final class EnergyTradeData
{
    public function __construct(private PDO $pdo)
    {
    }

    public function bounds(): ?array
    {
        $row = $this->pdo->query('SELECT MIN(data_date) AS first_day, MAX(data_date) AS last_day FROM energy_trade_day')->fetch();
        return $row['first_day'] === null ? null : $row;
    }

    public function hourly(DateTimeImmutable $day): array
    {
        $utc = new DateTimeZone('UTC');
        $query = $this->pdo->prepare(
            'SELECT date_time, interval_minutes, import_gwh, export_gwh FROM energy_trade_time
             WHERE date_time >= ? AND date_time < ? ORDER BY date_time'
        );
        $query->execute([
            $day->setTimezone($utc)->format('Y-m-d H:i:s'),
            $day->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
        ]);
        $hours = [];
        foreach ($query as $row) {
            $time = new DateTimeImmutable($row['date_time'], $utc);
            $hour = intdiv($time->getTimestamp() - $day->getTimestamp(), 3600);
            $this->accumulate($hours, $hour, $row, (int) $row['interval_minutes']);
        }
        return $hours;
    }

    public function period(DateTimeImmutable $start, DateTimeImmutable $end, int $keyLength): array
    {
        $query = $this->pdo->prepare(
            'SELECT data_date, import_gwh, export_gwh, covered_minutes FROM energy_trade_day
             WHERE data_date >= ? AND data_date < ? ORDER BY data_date'
        );
        $query->execute([$start->format('Y-m-d'), $end->format('Y-m-d')]);
        $totals = [];
        foreach ($query as $row) {
            $key = substr($row['data_date'], 0, $keyLength);
            $this->accumulate($totals, $key, $row, (int) $row['covered_minutes']);
        }
        return $totals;
    }

    private function accumulate(array &$totals, int|string $key, array $row, int $minutes): void
    {
        $totals[$key] ??= ['import' => 0.0, 'export' => 0.0, 'minutes' => 0];
        $totals[$key]['import'] += (float) $row['import_gwh'];
        $totals[$key]['export'] += (float) $row['export_gwh'];
        $totals[$key]['minutes'] += $minutes;
    }
}
