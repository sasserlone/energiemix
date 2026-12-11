<?php

declare(strict_types=1);

final class Auth
{
    public const COOKIE = 'energiemix_session';

    public static function start(): void
    {
        session_name(self::COOKIE);
        if (!session_start([
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'cookie_secure' => ($_SERVER['HTTPS'] ?? 'off') !== 'off',
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_path' => '/',
        ])) {
            throw new RuntimeException('Die Anmeldung konnte nicht gestartet werden.');
        }
        header('Cache-Control: private, no-store');
    }

    public static function csrfToken(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function validateCsrf(mixed $token): bool
    {
        return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }

    public static function userId(): ?int
    {
        return $_SESSION['user_id'] ?? null;
    }

    public static function matches(?array $user): bool
    {
        return $user !== null && (int) $user['id'] === self::userId()
            && (int) $user['auth_version'] === ($_SESSION['auth_version'] ?? null);
    }

    public static function signIn(array $user): void
    {
        self::signOut();
        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['auth_version'] = (int) $user['auth_version'];
    }

    public static function signOut(): void
    {
        $_SESSION = [];
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Die Anmeldung konnte nicht erneuert werden.');
        }
    }

    public static function notify(string $message): void
    {
        $_SESSION['notice'] = $message;
    }

    public static function takeNotice(): ?string
    {
        $message = $_SESSION['notice'] ?? null;
        unset($_SESSION['notice']);
        return $message;
    }
}
