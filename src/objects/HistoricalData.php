<?php

declare(strict_types=1);

require_once __DIR__ . '/EnergyMix.php';

final class HistoricalData
{
    private const FIRST_IMPORT_DAY = '2015-01-01';

    public function __construct(private PDO $pdo)
    {
    }

    public function find(string $date): ?array
    {
        $query = $this->pdo->prepare('SELECT payload FROM historical_data WHERE data_date = ?');
        $query->execute([$date]);
        $payload = $query->fetchColumn();

        return $payload === false ? null : self::decodePayload($payload);
    }

    public function dateBounds(): ?array
    {
        $bounds = $this->pdo->query('SELECT MIN(data_date) AS start_date, MAX(data_date) AS end_date FROM historical_data')
            ->fetch(PDO::FETCH_ASSOC);

        return $bounds['start_date'] === null ? null : $bounds;
    }

    /** @return Generator<string, array> */
    public function findRange(string $start, string $endExclusive): Generator
    {
        // Die vollständige Historie passt nicht in den PHP-Speicherpuffer.
        $buffered = $this->pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
        $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $query = null;
        try {
            $query = $this->pdo->prepare(
                'SELECT data_date, payload FROM historical_data WHERE data_date >= ? AND data_date < ? ORDER BY data_date'
            );
            $query->execute([$start, $endExclusive]);
            while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
                yield $row['data_date'] => self::decodePayload($row['payload']);
            }
        } finally {
            $query?->closeCursor();
            $this->pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, $buffered);
        }
    }

    private static function decodePayload(string $payload): array
    {
        $power = json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($power)) {
            throw new UnexpectedValueException('Ungültige historische Stromdaten.');
        }

        return $power;
    }

    public function insert(string $date, array $power): bool
    {
        $payload = json_encode([
            'unit' => $power['unit'],
            'interval_minutes' => $power['interval_minutes'],
            'data' => $power['data'],
        ], JSON_THROW_ON_ERROR);
        $query = $this->pdo->prepare('INSERT INTO historical_data (data_date, payload) VALUES (?, ?)');

        try {
            $query->execute([$date, $payload]);
            return true;
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) !== 1062) {
                throw $exception;
            }

            return false;
        }
    }

    public function latestMissingDay(DateTimeImmutable $candidate): ?DateTimeImmutable
    {
        $date = $candidate->format('Y-m-d');
        if ($date < self::FIRST_IMPORT_DAY) {
            return null;
        }

        $query = $this->pdo->prepare(
            'SELECT data_date FROM historical_data WHERE data_date BETWEEN ? AND ? ORDER BY data_date DESC'
        );
        $query->execute([self::FIRST_IMPORT_DAY, $date]);
        while (($stored = $query->fetchColumn()) !== false) {
            if ($stored !== $date) {
                break;
            }

            $candidate = $candidate->modify('-1 day');
            $date = $candidate->format('Y-m-d');
        }

        return $date >= self::FIRST_IMPORT_DAY ? $candidate : null;
    }

    public function importBlock(DateTimeImmutable $end, DateTimeImmutable $now): array
    {
        $first = new DateTimeImmutable(self::FIRST_IMPORT_DAY, $end->getTimezone());
        $start = max($first, $end->modify('+1 day')->modify('-2 years'));
        $startDate = $start->format('Y-m-d');
        $endDate = $end->format('Y-m-d');

        $query = $this->pdo->prepare('SELECT data_date FROM historical_data WHERE data_date BETWEEN ? AND ?');
        $query->execute([$startDate, $endDate]);
        $existing = array_fill_keys($query->fetchAll(PDO::FETCH_COLUMN), true);

        // Zweijahresantworten enthalten rund 70.000 Intervalle.
        $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($memoryLimit >= 0 && $memoryLimit < 384 * 1024 * 1024 && ini_set('memory_limit', '384M') === false) {
            throw new RuntimeException('Energiemix: Speicherlimit für den Zweijahresimport kann nicht erhöht werden.');
        }

        $power = EnergyMix::fetchPublicPower($startDate, $endDate);
        $interval = EnergyMix::intervalMinutes($power);
        $records = [];
        foreach ($power['data'] as $record) {
            $date = EnergyMix::intervalStart($record)->setTimezone($end->getTimezone())->format('Y-m-d');
            if ($date >= $startDate && $date <= $endDate && !isset($existing[$date])) {
                $records[$date][] = $record;
            }
        }
        unset($power);

        $result = [
            'start' => $start->format('d.m.Y'),
            'end' => $end->format('d.m.Y'),
            'imported' => 0,
            'existing' => count($existing),
            'unavailable' => [],
            'next' => $startDate === self::FIRST_IMPORT_DAY ? null : $start->modify('-1 day')->format('Y-m-d'),
        ];
        for ($day = $end; $day >= $start; $day = $day->modify('-1 day')) {
            $date = $day->format('Y-m-d');
            if (isset($existing[$date])) {
                continue;
            }

            $dailyPower = ['unit' => 'MW', 'interval_minutes' => $interval, 'data' => $records[$date] ?? []];
            unset($records[$date]);
            $mix = EnergyMix::calculateDailyMix($dailyPower, $day, $now);
            if (!EnergyMix::isComplete($mix)) {
                $result['unavailable'][] = $day->format('d.m.Y');
            } elseif ($this->insert($date, $dailyPower)) {
                $result['imported']++;
            } else {
                $result['existing']++;
            }
        }

        return $result;
    }
}
