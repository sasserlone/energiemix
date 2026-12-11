<?php

declare(strict_types=1);

final class Modules
{
    private const STANDARD = 'tagesmix';
    private const TITEL = [
        'tagesmix' => 'Strommix Deutschland',
    ];

    public static function auswahl(mixed $angefordert): string
    {
        return is_string($angefordert) && isset(self::TITEL[$angefordert])
            ? $angefordert
            : self::STANDARD;
    }

    public static function titel(string $key): string
    {
        return self::TITEL[$key];
    }
}
