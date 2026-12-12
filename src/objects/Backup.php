<?php

declare(strict_types=1);

/**
 * Erstellt vollständige SQL-Dumps aller Tabellen einer Datenbank und legt sie
 * als ZIP-Archiv in einem Verzeichnis außerhalb des Webroots ab.
 */
final class Backup
{
    private const ZIP_PATTERN = '/^energiemix-\d{4}-\d{2}-\d{2}_\d{6}(-\d+)?\.zip$/';

    private string $directory;

    /** @param array<string, string|null> $config */
    public function __construct(private readonly array $config, ?string $directory = null)
    {
        $directory ??= $config['backup_dir'] ?? '/var/lib/energiemix/backups';
        $this->directory = rtrim($directory, '/');
    }

    public function directory(): string
    {
        return $this->directory;
    }

    /**
     * Schreibt einen vollständigen Dump der konfigurierten Datenbank als ZIP.
     *
     * @return array{name: string, size: int, time: int}
     */
    public function create(): array
    {
        $this->ensureDirectory();
        $binary = $this->dumpBinary();

        $name = (string) ($this->config['name'] ?? '');
        if ($name === '') {
            throw new RuntimeException('Der Datenbankname fehlt in der Konfiguration.');
        }

        $lock = fopen($this->directory . '/.backup.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException('Die Sperrdatei konnte nicht angelegt werden.');
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new RuntimeException('Es läuft bereits ein Backup. Bitte warte, bis der Vorgang beendet ist.');
        }

        $stamp = (new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin')))->format('Y-m-d_His');
        $suffix = '';
        for ($i = 1; file_exists($this->directory . '/energiemix-' . $stamp . $suffix . '.zip'); $i++) {
            $suffix = '-' . $i;
        }

        $base = 'energiemix-' . $stamp . $suffix;
        $defaultsFile = null;
        $sqlPath = null;
        $errorPath = null;
        $zipPath = $this->directory . '/.' . $base . '.zip';

        try {
            $defaultsFile = $this->writeClientConfig();
            $sqlPath = tempnam($this->directory, '.dump-');
            if ($sqlPath === false) {
                throw new RuntimeException('Die temporäre Dumpdatei konnte nicht angelegt werden.');
            }
            $errorPath = $sqlPath . '.err';

            $this->runDump($binary, $defaultsFile, $sqlPath, $errorPath);

            $size = filesize($sqlPath);
            if ($size === false || $size === 0) {
                throw new RuntimeException('Der Dump ist leer.');
            }

            $zip = new ZipArchive();
            if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Das ZIP-Archiv konnte nicht angelegt werden.');
            }

            $entry = $base . '.sql';
            if (!$zip->addFile($sqlPath, $entry)) {
                throw new RuntimeException('Der Dump konnte nicht in das Archiv übernommen werden.');
            }
            // Stufe 1 komprimiert deutlich schneller als die Voreinstellung; das
            // Archiv wächst dadurch nur unwesentlich.
            if (!$zip->setCompressionName($entry, ZipArchive::CM_DEFLATE, 1)) {
                throw new RuntimeException('Die Kompression des Archivs konnte nicht gesetzt werden.');
            }
            if (!$zip->close()) {
                throw new RuntimeException('Das ZIP-Archiv konnte nicht abgeschlossen werden.');
            }

            if (!rename($zipPath, $this->directory . '/' . $base . '.zip')) {
                throw new RuntimeException('Das ZIP-Archiv konnte nicht gespeichert werden.');
            }

            clearstatcache(true, $this->directory . '/' . $base . '.zip');

            return [
                'name' => $base . '.zip',
                'size' => (int) filesize($this->directory . '/' . $base . '.zip'),
                'time' => time(),
            ];
        } finally {
            foreach ([$sqlPath, $errorPath, $zipPath, $defaultsFile] as $temporaryFile) {
                if (is_string($temporaryFile) && is_file($temporaryFile)) {
                    unlink($temporaryFile);
                }
            }
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @return list<array{name: string, size: int, time: int}>
     */
    public function list(): array
    {
        $entries = @scandir($this->directory);
        if ($entries === false) {
            return [];
        }

        $items = [];
        foreach ($entries as $entry) {
            if (preg_match(self::ZIP_PATTERN, $entry) !== 1) {
                continue;
            }

            $path = $this->directory . '/' . $entry;
            if (!is_file($path)) {
                continue;
            }

            $items[] = [
                'name' => $entry,
                'size' => (int) filesize($path),
                'time' => (int) filemtime($path),
            ];
        }

        usort($items, static fn (array $a, array $b): int => strcmp($b['name'], $a['name']));

        return $items;
    }

    /**
     * @throws OutOfBoundsException wenn der Name unbekannt ist oder die Datei fehlt
     */
    public function path(string $name): string
    {
        if (preg_match(self::ZIP_PATTERN, $name) !== 1) {
            throw new OutOfBoundsException('Unbekanntes Backup.');
        }

        $path = $this->directory . '/' . $name;
        if (!is_file($path)) {
            throw new OutOfBoundsException('Das Backup wurde nicht gefunden.');
        }

        return $path;
    }

    /**
     * @throws OutOfBoundsException wenn der Name unbekannt ist oder die Datei fehlt
     */
    public function delete(string $name): void
    {
        $path = $this->path($name);
        if (!unlink($path)) {
            throw new RuntimeException('Das Backup konnte nicht gelöscht werden.');
        }
    }

    public static function formatSize(int $bytes): string
    {
        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 0, ',', '.') . ' KB';
        }

        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0750, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Das Backup-Verzeichnis konnte nicht angelegt werden.');
        }

        if (!is_writable($this->directory)) {
            throw new RuntimeException('Das Backup-Verzeichnis ist nicht beschreibbar.');
        }
    }

    private function dumpBinary(): string
    {
        foreach (['/usr/bin/mariadb-dump', '/usr/bin/mysqldump'] as $candidate) {
            if (is_executable($candidate)) {
                return $candidate;
            }
        }

        throw new RuntimeException('mariadb-dump wurde nicht gefunden.');
    }

    /**
     * Schreibt die Zugangsdaten in eine nur für den Dienstprozess lesbare Datei,
     * damit das Passwort nicht in der Prozessliste erscheint.
     */
    private function writeClientConfig(): string
    {
        $path = tempnam($this->directory, '.cnf-');
        if ($path === false) {
            throw new RuntimeException('Die temporäre Konfigurationsdatei konnte nicht angelegt werden.');
        }

        $host = (string) ($this->config['host'] ?? 'localhost');
        $lines = [
            '[client]',
            'user=' . self::clientValue((string) ($this->config['user'] ?? '')),
            'password=' . self::clientValue((string) ($this->config['password'] ?? '')),
            'host=' . self::clientValue($host),
            'port=' . self::clientValue((string) ($this->config['port'] ?? '3306')),
        ];

        // Unix-Socket-Verbindungen erwarten "localhost" ohne eigenen Socketpfad.
        if (chmod($path, 0600) === false || file_put_contents($path, implode("\n", $lines) . "\n") === false) {
            unlink($path);
            throw new RuntimeException('Die Zugangsdaten konnten nicht bereitgestellt werden.');
        }

        return $path;
    }

    private static function clientValue(string $value): string
    {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    private function runDump(string $binary, string $defaultsFile, string $sqlPath, string $errorPath): void
    {
        $command = [
            $binary,
            '--defaults-file=' . $defaultsFile,
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--default-character-set=utf8mb4',
            '--databases',
            (string) $this->config['name'],
        ];

        $descriptors = [
            0 => ['file', '/dev/null', 'r'],
            1 => ['file', $sqlPath, 'wb'],
            2 => ['file', $errorPath, 'wb'],
        ];

        $process = proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Der Datenbankexport konnte nicht gestartet werden.');
        }

        $status = proc_close($process);
        if ($status !== 0) {
            $stderr = is_file($errorPath) ? trim((string) file_get_contents($errorPath)) : '';
            throw new RuntimeException('Der Datenbankexport ist mit Status ' . $status
                . ' abgebrochen' . ($stderr === '' ? '.' : ': ' . substr($stderr, 0, 500)));
        }
    }
}
