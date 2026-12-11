<?php

declare(strict_types=1);

final class UserAction
{
    public const ROLES = ['user' => 'Benutzer', 'admin' => 'Administrator'];
    private const DUMMY_HASH = '$2y$12$jylQhQ5WHaZKrg.lq0j0ku0ZyiFKK23Ql2Pp.7mNc73DAXCh5j4e2';

    public static function login(UserRepository $users, array $input): bool
    {
        $username = self::text($input['username'] ?? null);
        $password = $input['password'] ?? null;
        if ($username === '' || !mb_check_encoding($username, 'UTF-8') || mb_strlen($username) > 50
            || !is_string($password) || $password === '' || strlen($password) > 72 || str_contains($password, "\0")) {
            return false;
        }

        $user = $users->findByUsername($username);
        if (!password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH) || $user === null) {
            return false;
        }

        $users->recordLogin((int) $user['id']);
        Auth::signIn($user);
        return true;
    }

    public static function createFirstAdmin(UserRepository $users, string $username, string $email, string $password): void
    {
        [$name, $address, $hash] = self::newAccount($username, $email, $password);
        $users->withWriteLock(static function () use ($users, $name, $address, $hash): void {
            if ($users->hasUsers()) {
                throw new DomainException('Die Ersteinrichtung ist bereits abgeschlossen.');
            }

            $users->insert($name, $address, $hash, 'admin');
        });
    }

    public static function save(UserRepository $users, array $input, array $currentUser): bool
    {
        $action = $input['action'] ?? null;
        if ($action === 'create') {
            [$username, $email, $hash] = self::newAccount($input['username'] ?? null, $input['email'] ?? null, $input['password'] ?? null);
            $role = self::role($input['role'] ?? null);
            $users->withWriteLock(static function () use ($users, $currentUser, $username, $email, $hash, $role): void {
                self::requireAdmin($users, $currentUser);
                $users->insert($username, $email, $hash, $role);
            });
            return false;
        }

        if ($action !== 'update') {
            throw new InvalidArgumentException('Unbekannte Aktion.');
        }

        $id = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new InvalidArgumentException('Ungültiges Benutzerkonto.');
        }

        $email = self::email($input['email'] ?? null);
        $password = $input['password'] ?? '';
        $hash = $password === '' ? null : self::passwordHash($password);
        $actorId = (int) $currentUser['id'];
        $role = $id === $actorId ? 'admin' : self::role($input['role'] ?? null);

        $users->withWriteLock(static function () use ($users, $currentUser, $id, $email, $role, $hash): void {
            self::requireAdmin($users, $currentUser);
            if ($users->findById($id) === null) {
                throw new OutOfBoundsException('Das Benutzerkonto existiert nicht.');
            }

            $users->update($id, $email, $role, $hash);
        });

        return $id === $actorId && $hash !== null;
    }

    private static function requireAdmin(UserRepository $users, array $currentUser): void
    {
        $actor = $users->findById((int) $currentUser['id']);
        if (!Auth::matches($actor) || $actor['role'] !== 'admin') {
            throw new DomainException('Du hast keine Berechtigung, Konten zu verwalten.');
        }
    }

    private static function newAccount(mixed $username, mixed $email, mixed $password): array
    {
        $name = self::text($username);
        if ($name === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name) > 50
            || preg_match('/[[:cntrl:]]/u', $name)) {
            throw new InvalidArgumentException('Bitte gib einen Benutzernamen mit höchstens 50 Zeichen an.');
        }

        return [$name, self::email($email), self::passwordHash($password)];
    }

    private static function email(mixed $value): string
    {
        $email = self::text($value);
        if (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Bitte gib eine gültige E-Mail-Adresse an.');
        }

        return $email;
    }

    private static function passwordHash(mixed $password): string
    {
        if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0")
            || !mb_check_encoding($password, 'UTF-8') || mb_strlen($password) < 12) {
            throw new InvalidArgumentException('Das Passwort braucht mindestens 12 Zeichen und darf höchstens 72 UTF-8-Bytes umfassen.');
        }

        return password_hash($password, PASSWORD_DEFAULT);
    }

    private static function role(mixed $value): string
    {
        if (!is_string($value) || !isset(self::ROLES[$value])) {
            throw new InvalidArgumentException('Unbekannte Rolle.');
        }

        return $value;
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
