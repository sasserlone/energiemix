<?php

declare(strict_types=1);

final class View
{
    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function decimal(float $value): string
    {
        return number_format($value, 1, ',', '.');
    }

    public static function asset(string $relativePath): string
    {
        $path = '/' . ltrim($relativePath, '/');
        $absolutePath = dirname(__DIR__, 2) . '/public' . $path;

        return self::e(is_file($absolutePath) ? $path . '?v=' . filemtime($absolutePath) : $path);
    }
}
