<?php

declare(strict_types=1);

final class UserRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function hasUsers(): bool
    {
        return (bool) $this->pdo->query('SELECT EXISTS(SELECT 1 FROM users)')->fetchColumn();
    }

    public function findById(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT id, username, role, auth_version FROM users WHERE id = ?');
        $statement->execute([$id]);
        return $statement->fetch() ?: null;
    }

    public function findByUsername(string $username): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, username, role, auth_version, password_hash FROM users WHERE username = ?'
        );
        $statement->execute([$username]);
        return $statement->fetch() ?: null;
    }

    public function findAll(): array
    {
        return $this->pdo->query(
            'SELECT id, username, email, role, created_at, last_login FROM users ORDER BY username'
        )->fetchAll();
    }

    public function insert(string $username, string $email, string $hash, string $role): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO users (username, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        $statement->execute([$username, $email, $hash, $role]);
    }

    public function update(int $id, string $email, string $role, ?string $hash): void
    {
        $values = [$email, $role];
        $sql = 'UPDATE users SET email = ?, role = ?';
        if ($hash !== null) {
            $sql .= ', password_hash = ?, auth_version = auth_version + 1';
            $values[] = $hash;
        }
        $values[] = $id;
        $this->pdo->prepare($sql . ' WHERE id = ?')->execute($values);
    }

    public function recordLogin(int $id): void
    {
        $this->pdo->prepare('UPDATE users SET last_login = CURRENT_TIMESTAMP WHERE id = ?')->execute([$id]);
    }

    public function withWriteLock(callable $operation): mixed
    {
        // Ersteinrichtung und Rollenänderungen werden pro Datenbank serialisiert.
        $lockName = "CONCAT(DATABASE(), ':user-management')";
        if ((int) $this->pdo->query("SELECT GET_LOCK($lockName, 5)")->fetchColumn() !== 1) {
            throw new RuntimeException('Nutzerverwaltung ist gerade belegt.');
        }

        try {
            return $operation();
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK($lockName)")->closeCursor();
        }
    }

    public function allowLoginAttempt(string $address): bool
    {
        $client = hash('sha256', $address);
        $this->pdo->exec('DELETE FROM login_attempts WHERE expires_at <= CURRENT_TIMESTAMP LIMIT 100');
        $this->pdo->beginTransaction();

        try {
            $attempt = $this->pdo->prepare(
                'INSERT INTO login_attempts (client_hash, attempts, expires_at)
                 VALUES (?, 1, CURRENT_TIMESTAMP + INTERVAL 5 MINUTE)
                 ON DUPLICATE KEY UPDATE
                     attempts = IF(expires_at <= CURRENT_TIMESTAMP, 1, LEAST(attempts + 1, 9)),
                     expires_at = IF(expires_at <= CURRENT_TIMESTAMP, VALUES(expires_at), expires_at)'
            );
            $attempt->execute([$client]);
            $count = $this->pdo->prepare('SELECT attempts FROM login_attempts WHERE client_hash = ?');
            $count->execute([$client]);
            $allowed = (int) $count->fetchColumn() <= 8;

            $this->pdo->commit();
            return $allowed;
        } catch (Throwable $exception) {
            $this->pdo->rollBack();
            throw $exception;
        }
    }
}
