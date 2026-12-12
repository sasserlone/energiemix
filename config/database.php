<?php

declare(strict_types=1);

$path = dirname(__DIR__) . '/.env';
$settings = [];
if (is_readable($path)) {
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        if (preg_match('/^\s*([A-Z_]+)\s*=\s*(.*)$/', $line, $match) !== 1) {
            continue;
        }

        $value = trim($match[2]);
        if (strlen($value) >= 2 && in_array($value[0], ['"', "'"], true) && $value[0] === substr($value, -1)) {
            $value = substr($value, 1, -1);
        }
        $settings[$match[1]] = $value;
    }
}

$get = static function (string $key, ?string $default = null) use ($settings): ?string {
    $value = getenv($key);
    return $value === false ? ($settings[$key] ?? $default) : $value;
};

return [
    'host' => $get('DB_HOST', 'localhost'),
    'port' => $get('DB_PORT', '3306'),
    'name' => $get('DB_NAME'),
    'user' => $get('DB_USER'),
    'password' => $get('DB_PASSWORD'),
    'backup_dir' => $get('BACKUP_DIR', '/var/lib/energiemix/backups'),
];
