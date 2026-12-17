<?php

declare(strict_types=1);

final class Modules
{
    private const STANDARD = 'strommix';
    private const DEFINITION = [
        'strommix' => ['titel' => 'Strommix Deutschland'],
        'stromhandel' => ['titel' => 'Stromhandel Deutschland'],
        'pricemap' => ['titel' => 'Europäische Strompreiskarte'],
        'gasspeicher' => ['titel' => 'Gasspeicher Deutschland'],
        'anmeldung' => ['titel' => 'Anmelden'],
        'import' => ['titel' => 'Import', 'admin' => true],
        'backup' => ['titel' => 'Backup', 'admin' => true],
        'userverwaltung' => ['titel' => 'Nutzerverwaltung', 'admin' => true],
    ];

    public static function auswahl(mixed $angefordert): string
    {
        return is_string($angefordert) && isset(self::DEFINITION[$angefordert])
            ? $angefordert
            : self::STANDARD;
    }

    public static function titel(string $key): string
    {
        return self::DEFINITION[$key]['titel'];
    }

    public static function requiresAdmin(string $key): bool
    {
        return self::DEFINITION[$key]['admin'] ?? false;
    }
}
