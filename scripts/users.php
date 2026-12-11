<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$root = dirname(__DIR__);
require_once $root . '/src/objects/Database.php';
require_once $root . '/src/objects/UserRepository.php';
require_once $root . '/src/objects/UserAction.php';

function readPassword(string $prompt): string
{
    $process = proc_open(
        ['bash', '-c', 'IFS= read -r -s -p "$1" password && printf %s "$password"', 'read-password', $prompt],
        [STDIN, ['pipe', 'w'], STDERR],
        $pipes
    );
    if (!is_resource($process)) {
        throw new RuntimeException('Das Passwort konnte nicht eingelesen werden.');
    }

    $password = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fwrite(STDERR, PHP_EOL);
    if (proc_close($process) !== 0 || $password === false) {
        throw new RuntimeException('Das Passwort konnte nicht eingelesen werden.');
    }

    return $password;
}

$action = $argv[1] ?? '';
if (!(($action === 'migrate' && $argc === 2) || ($action === 'create-admin' && $argc === 4))) {
    fwrite(STDERR, "Verwendung:\n  php scripts/users.php migrate\n  php scripts/users.php create-admin BENUTZERNAME E-MAIL\n");
    exit(1);
}

try {
    $pdo = Database::connect(require $root . '/config/database.php');

    if ($action === 'migrate') {
        $schema = file_get_contents($root . '/database/users.sql');
        if ($schema === false) {
            throw new RuntimeException('Das SQL-Schema konnte nicht gelesen werden.');
        }

        foreach (array_filter(array_map('trim', explode(';', $schema))) as $statement) {
            $pdo->exec($statement);
        }

        echo "Die Tabellen der Nutzerverwaltung sind bereit.\n";
        exit;
    }

    $users = new UserRepository($pdo);
    if ($users->hasUsers()) {
        throw new DomainException('Die Ersteinrichtung ist bereits abgeschlossen.');
    }
    if (!stream_isatty(STDIN)) {
        throw new DomainException('Die Passwortabfrage benötigt ein Terminal.');
    }

    $password = readPassword('Passwort: ');
    if ($password !== readPassword('Passwort wiederholen: ')) {
        throw new InvalidArgumentException('Die Passwörter stimmen nicht überein.');
    }

    UserAction::createFirstAdmin($users, $argv[2], $argv[3], $password);
    echo "Das erste Administratorkonto wurde angelegt.\n";
} catch (PDOException $exception) {
    fwrite(STDERR, 'Datenbankfehler (SQLSTATE ' . $exception->getCode() . ").\n");
    exit(1);
} catch (RuntimeException | LogicException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
