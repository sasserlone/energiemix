<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/Backup.php';

$backupConfig = require dirname(__DIR__, 2) . '/config/database.php';
$backup = new Backup($backupConfig);
$backupError = null;

if (($currentUser['role'] ?? null) !== 'admin') {
    http_response_code(403);
    echo '<p class="notice" role="alert">Dieses Modul ist Administratoren vorbehalten. '
        . '<a href="/?modul=anmeldung">Anmelden</a></p>';
    return;
}

if ($requestMethod === 'GET' && ($_GET['aktion'] ?? null) === 'download') {
    try {
        $path = $backup->path((string) ($_GET['datei'] ?? ''));
    } catch (OutOfBoundsException $exception) {
        http_response_code(404);
        echo '<p class="notice" role="alert">Das Backup wurde nicht gefunden.</p>';
        return;
    }

    session_write_close();
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . (string) filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}

if ($requestMethod === 'POST') {
    if (!Auth::validateCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $backupError = 'Das Formular ist abgelaufen. Bitte lade die Seite neu.';
    } else {
        $action = $_POST['action'] ?? null;
        try {
            if ($action === 'create') {
                set_time_limit(0);
                ignore_user_abort(true);
                $created = $backup->create();
                Auth::notify(sprintf(
                    'Das Backup %s wurde erstellt (%s).',
                    $created['name'],
                    Backup::formatSize($created['size']),
                ));
            } elseif ($action === 'delete') {
                $deleted = (string) ($_POST['datei'] ?? '');
                $backup->delete($deleted);
                Auth::notify('Das Backup ' . $deleted . ' wurde gelöscht.');
            } else {
                throw new InvalidArgumentException('Unbekannte Aktion. Bitte lade die Seite neu.');
            }

            header('Location: /?modul=backup', true, 303);
            exit;
        } catch (OutOfBoundsException $exception) {
            http_response_code(404);
            $backupError = $exception->getMessage();
        } catch (InvalidArgumentException $exception) {
            http_response_code(400);
            $backupError = $exception->getMessage();
        } catch (RuntimeException $exception) {
            error_log('Energiemix: Backup fehlgeschlagen (' . get_class($exception) . '): ' . $exception->getMessage());
            http_response_code(503);
            $backupError = $exception->getMessage();
        }
    }
}

$backups = $backup->list();
$notice = Auth::takeNotice();
?>
<header class="intro">
    <h1>Datenbank-Backup</h1>
    <?php $backupDbName = (string) ($backupConfig['name'] ?? 'energiemix'); ?>
    <p>Das Backup sichert alle Tabellen der Datenbank <?= View::e($backupDbName) ?> mit Struktur und Daten
        als ZIP-Archiv.</p>
</header>

<?php if ($notice !== null): ?>
    <p class="account-message" role="status"><?= View::e($notice) ?></p>
<?php endif; ?>
<?php if ($backupError !== null): ?>
    <p class="account-message account-error" role="alert"><?= View::e($backupError) ?></p>
<?php endif; ?>

<section class="panel account-panel" aria-labelledby="backup-create-heading">
    <h2 id="backup-create-heading">Neues Backup</h2>
    <form method="post" action="/?modul=backup" class="account-form">
        <input type="hidden" name="csrf_token" value="<?= View::e(Auth::csrfToken()) ?>">
        <button type="submit" name="action" value="create">Backup erstellen</button>
    </form>
    <p class="backup-meta">
        Der Vorgang kann bei größeren Datenbeständen einige Minuten dauern.
        Ablage: <code><?= View::e($backup->directory()) ?></code>
    </p>
</section>

<section class="panel account-panel" aria-labelledby="backup-list-heading">
    <h2 id="backup-list-heading">Vorhandene Backups</h2>
    <?php if ($backups === []): ?>
        <p>Es sind noch keine Backups vorhanden.</p>
    <?php else: ?>
        <ul class="backup-list">
            <?php foreach ($backups as $item): ?>
                <?php
                $link = '/?modul=backup&' . http_build_query([
                    'aktion' => 'download',
                    'datei' => $item['name'],
                ]);
                $createdAt = (new DateTimeImmutable('@' . $item['time']))
                    ->setTimezone(new DateTimeZone('Europe/Berlin'));
                ?>
                <li class="backup-item">
                    <div class="backup-info">
                        <a href="<?= View::e($link) ?>"><?= View::e($item['name']) ?></a>
                        <span class="backup-meta">
                            <?= View::e(Backup::formatSize($item['size'])) ?> ·
                            <?= View::e($createdAt->format('d.m.Y H:i:s')) ?> Uhr
                        </span>
                    </div>
                    <form method="post" action="/?modul=backup" class="backup-delete">
                        <input type="hidden" name="csrf_token" value="<?= View::e(Auth::csrfToken()) ?>">
                        <input type="hidden" name="datei" value="<?= View::e($item['name']) ?>">
                        <button type="submit" name="action" value="delete">Löschen</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
