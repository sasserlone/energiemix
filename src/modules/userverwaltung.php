<?php

declare(strict_types=1);

$error = null;
if ($requestMethod === 'POST') {
    if (!Auth::validateCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Das Formular ist abgelaufen. Bitte versuche es erneut.';
    } else {
        try {
            $ownPasswordChanged = UserAction::save($users, $_POST, $currentUser);
            if ($ownPasswordChanged) {
                Auth::signOut();
                Auth::notify('Dein Passwort wurde geändert. Bitte melde dich erneut an.');
                header('Location: /?modul=anmeldung', true, 303);
                exit;
            }

            Auth::notify(($_POST['action'] ?? null) === 'create' ? 'Das Konto wurde angelegt.' : 'Das Konto wurde aktualisiert.');
            header('Location: /?modul=userverwaltung', true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            http_response_code(400);
            $error = $exception->getMessage();
        } catch (OutOfBoundsException $exception) {
            http_response_code(404);
            $error = $exception->getMessage();
        } catch (DomainException $exception) {
            http_response_code(403);
            echo '<p class="notice" role="alert">Du hast keine Berechtigung, Konten zu verwalten.</p>';
            return;
        } catch (RuntimeException $exception) {
            if ($exception instanceof PDOException && (string) $exception->getCode() === '23000') {
                http_response_code(409);
                $error = 'Benutzername oder E-Mail-Adresse ist bereits vergeben.';
            } else {
                error_log('Energiemix: Konto konnte nicht gespeichert werden (' . get_class($exception) . ').');
                http_response_code(503);
                $error = 'Das Konto konnte vorübergehend nicht gespeichert werden.';
            }
        }
    }
}

try {
    $accounts = $users->findAll();
} catch (PDOException $exception) {
    error_log('Energiemix: Nutzerliste konnte nicht geladen werden.');
    http_response_code(503);
    echo '<p class="notice" role="alert">Die Nutzerverwaltung ist vorübergehend nicht verfügbar.</p>';
    return;
}

$csrf = Auth::csrfToken();
$notice = Auth::takeNotice();
?>
<header class="intro">
    <h1>Nutzerverwaltung</h1>
</header>

<?php if ($notice !== null): ?>
    <p class="account-message" role="status"><?= View::e($notice) ?></p>
<?php endif; ?>
<?php if ($error !== null): ?>
    <p class="account-message account-error" role="alert"><?= View::e($error) ?></p>
<?php endif; ?>

<section class="panel account-panel" aria-labelledby="create-user-heading">
    <h2 id="create-user-heading">Neues Konto</h2>
    <form method="post" action="/?modul=userverwaltung" class="account-form account-grid">
        <input type="hidden" name="csrf_token" value="<?= View::e($csrf) ?>">
        <label>
            Benutzername
            <input type="text" name="username" required maxlength="50" autocomplete="off">
        </label>
        <label>
            E-Mail-Adresse
            <input type="email" name="email" required maxlength="190" autocomplete="off">
        </label>
        <label>
            Passwort (mindestens 12 Zeichen)
            <input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password">
        </label>
        <label>
            Rolle
            <select name="role">
                <?php foreach (UserAction::ROLES as $role => $label): ?>
                    <option value="<?= View::e($role) ?>"><?= View::e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit" name="action" value="create">Konto anlegen</button>
    </form>
</section>

<section class="panel account-panel" aria-labelledby="users-heading">
    <h2 id="users-heading">Konten</h2>
    <?php require __DIR__ . '/userverwaltung-list.php'; ?>
</section>
