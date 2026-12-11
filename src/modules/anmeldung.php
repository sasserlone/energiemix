<?php

declare(strict_types=1);

$error = null;
if ($requestMethod === 'POST') {
    $action = $_POST['action'] ?? null;
    if (!Auth::validateCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Das Formular ist abgelaufen. Bitte versuche es erneut.';
    } elseif ($action === 'logout') {
        Auth::signOut();
        header('Location: /', true, 303);
        exit;
    } elseif ($action !== 'login') {
        http_response_code(400);
        $error = 'Unbekannte Aktion.';
    } else {
        try {
            if ($accountError || $users === null) {
                throw new RuntimeException('Anmeldung nicht verfügbar.');
            }

            if (!$users->allowLoginAttempt($_SERVER['REMOTE_ADDR'] ?? 'unknown')) {
                http_response_code(429);
                $error = 'Zu viele Anmeldeversuche. Bitte warte einige Minuten.';
            } elseif (!UserAction::login($users, $_POST)) {
                http_response_code(401);
                $error = 'Benutzername oder Passwort ist ungültig.';
            } else {
                header('Location: /', true, 303);
                exit;
            }
        } catch (RuntimeException $exception) {
            error_log('Energiemix: Anmeldeversuch fehlgeschlagen (' . get_class($exception) . ').');
            http_response_code(503);
            $error = 'Die Anmeldung ist vorübergehend nicht verfügbar.';
        }
    }
}

$notice = Auth::takeNotice();
?>
<header class="intro">
    <h1>Anmelden</h1>
</header>
<section class="panel account-panel">
    <?php if ($notice !== null): ?>
        <p class="account-message" role="status"><?= View::e($notice) ?></p>
    <?php endif; ?>
    <?php if ($error !== null): ?>
        <p class="account-message account-error" role="alert"><?= View::e($error) ?></p>
    <?php endif; ?>
    <?php if ($currentUser !== null): ?>
        <p>Angemeldet als <strong><?= View::e($currentUser['username']) ?></strong>.</p>
    <?php else: ?>
        <form method="post" action="/?modul=anmeldung" class="account-form">
            <input type="hidden" name="csrf_token" value="<?= View::e(Auth::csrfToken()) ?>">
            <label>
                Benutzername
                <input type="text" name="username" required maxlength="50" autocomplete="username">
            </label>
            <label>
                Passwort
                <input type="password" name="password" required autocomplete="current-password">
            </label>
            <button type="submit" name="action" value="login">Anmelden</button>
        </form>
    <?php endif; ?>
</section>
