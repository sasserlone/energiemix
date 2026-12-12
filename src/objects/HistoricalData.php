<?php

declare(strict_types=1);

require_once __DIR__ . '/EnergyMix.php';

final class HistoricalData
{
    public const MAX_IMPORT_DAYS = 31;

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

    /** @return Generator<string, array> */
    public function findRange(string $start, string $endExclusive): Generator
    {
        $query = $this->pdo->prepare(
            'SELECT data_date, payload FROM historical_data WHERE data_date >= ? AND data_date < ? ORDER BY data_date'
        );
        $query->execute([$start, $endExclusive]);

        while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
            yield $row['data_date'] => self::decodePayload($row['payload']);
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

    public function import(DateTimeImmutable $start, DateTimeImmutable $end, DateTimeImmutable $now): array
    {
        if ($start > $end || $end >= $now->setTime(0, 0)
            || $end >= $start->modify('+' . self::MAX_IMPORT_DAYS . ' days')) {
            throw new InvalidArgumentException('Wähle bis zu ' . self::MAX_IMPORT_DAYS . ' aufeinanderfolgende Tage vor heute.');
        }

        $query = $this->pdo->prepare('SELECT data_date FROM historical_data WHERE data_date BETWEEN ? AND ?');
        $query->execute([$start->format('Y-m-d'), $end->format('Y-m-d')]);
        $existing = array_fill_keys($query->fetchAll(PDO::FETCH_COLUMN), true);

        $missing = [];
        for ($day = $start; $day <= $end; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            if (!isset($existing[$date])) {
                $missing[$date] = $day;
            }
        }

        $result = ['imported' => 0, 'existing' => count($existing), 'unavailable' => []];
        if ($missing === []) {
            return $result;
        }

        $power = EnergyMix::fetchPublicPower(array_key_first($missing), array_key_last($missing));
        EnergyMix::intervalMinutes($power);
        $records = [];
        foreach ($power['data'] as $record) {
            $date = EnergyMix::intervalStart($record)->setTimezone($start->getTimezone())->format('Y-m-d');
            if (isset($missing[$date])) {
                $records[$date][] = $record;
            }
        }

        foreach ($missing as $date => $day) {
            $power['data'] = $records[$date] ?? [];
            $mix = EnergyMix::calculateDailyMix($power, $day, $now);
            if (!EnergyMix::isComplete($mix)) {
                $result['unavailable'][] = $day->format('d.m.Y');
            } elseif ($this->insert($date, $power)) {
                $result['imported']++;
            } else {
                $result['existing']++;
            }
        }

        return $result;
    }
}
