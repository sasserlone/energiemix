<?php

declare(strict_types=1);

require_once __DIR__ . '/EnergyMix.php';

final class EnergySourceData
{
    public function __construct(private PDO $pdo)
    {
    }

    public function find(DateTimeImmutable $day): ?array
    {
        $query = $this->pdo->prepare('SELECT interval_minutes FROM energy_source_day WHERE data_date = ?');
        $query->execute([$day->format('Y-m-d')]);
        $minutes = $query->fetchColumn();
        if ($minutes === false) {
            return null;
        }

        $utc = new DateTimeZone('UTC');
        $query = $this->pdo->prepare(
            'SELECT date_time, energy_typ, power FROM energy_source_date
             WHERE date_time >= ? AND date_time < ? ORDER BY date_time, energy_typ'
        );
        $query->execute([
            $day->setTimezone($utc)->format('Y-m-d H:i:s'),
            $day->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s'),
        ]);

        $intervals = [];
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $timestamp = $row['date_time'];
            $intervals[$timestamp] ??= ['timestamp' => str_replace(' ', 'T', $timestamp) . '+00:00', 'values' => []];
            $intervals[$timestamp]['values'][$row['energy_typ']] = $row['power'] === null ? null : (float) $row['power'];
        }

        return ['unit' => 'MW', 'interval_minutes' => (int) $minutes, 'data' => array_values($intervals)];
    }

    public function dateBounds(): ?array
    {
        $bounds = $this->pdo->query('SELECT MIN(data_date) AS start_date, MAX(data_date) AS end_date FROM energy_source_day')
            ->fetch(PDO::FETCH_ASSOC);

        return $bounds['start_date'] === null ? null : $bounds;
    }

    /** @return Generator<string, array> */
    public function findDailyTotals(string $start, string $endExclusive): Generator
    {
        $query = $this->pdo->prepare(
            'SELECT data_date, totals FROM energy_source_day WHERE data_date >= ? AND data_date < ? ORDER BY data_date'
        );
        $query->execute([$start, $endExclusive]);
        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            $totals = json_decode($row['totals'], true, flags: JSON_THROW_ON_ERROR);
            if (!is_array($totals)) {
                throw new UnexpectedValueException('Ungültige Tagessummen in energy_source_day.');
            }

            yield $row['data_date'] => $totals;
        }
    }
}
