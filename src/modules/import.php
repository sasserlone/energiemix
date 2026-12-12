<?php

declare(strict_types=1);

$stateDir = getenv('ENERGIEMIX_IMPORT_STATE_DIR') ?: '/var/lib/energiemix';
$requestFile = $stateDir . '/import.request';
$logFile = $stateDir . '/import.log';
$error = null;

if ($requestMethod === 'POST') {
    if (!Auth::validateCsrf($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Das Formular ist abgelaufen. Bitte lade die Seite neu.';
    } elseif (($_POST['action'] ?? null) !== 'start') {
        http_response_code(400);
        $error = 'Bitte lade das aktualisierte Importmodul neu.';
    } elseif (!@touch($requestFile)) {
        http_response_code(503);
        $error = 'Der Importjob konnte nicht angefordert werden.';
    } else {
        Auth::notify('Der Start des Importjobs wurde angefordert.');
        header('Location: /?modul=import', true, 303);
        exit;
    }
}

$log = '';
$stream = @fopen($logFile, 'rb');
if ($stream !== false) {
    $offset = max(0, (fstat($stream)['size'] ?? 0) - 24000);
    fseek($stream, $offset);
    if ($offset > 0) {
        fgets($stream);
    }
    $log = stream_get_contents($stream) ?: '';
    fclose($stream);
}

if (isset($_GET['log']) && $requestMethod === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['log' => $log], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$notice = Auth::takeNotice();
?>
<header class="intro">
    <h1>Historische Stromdaten importieren</h1>
</header>

<section class="panel account-panel">
    <?php if ($error !== null): ?>
        <p class="account-message account-error" role="alert"><?= View::e($error) ?></p>
    <?php endif; ?>
    <?php if ($notice !== null): ?>
        <p class="account-message" role="status"><?= View::e($notice) ?></p>
    <?php endif; ?>
    <form method="post" action="/?modul=import" class="import-form">
        <input type="hidden" name="csrf_token" value="<?= View::e(Auth::csrfToken()) ?>">
        <button type="submit" name="action" value="start">Import jetzt starten</button>
        <p>Der Serverjob läuft täglich um 03:15 Uhr (Berlin) und arbeitet auch bei geschlossenem Tab weiter.</p>
        <label for="import-log">Importprotokoll</label>
        <textarea id="import-log" rows="12" readonly><?= View::e($log) ?></textarea>
    </form>
</section>
<script src="<?= View::asset('js/import.js') ?>" defer></script>
