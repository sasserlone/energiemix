<?php

declare(strict_types=1);

ob_start();
require __DIR__ . '/modul.php';
$moduleContent = ob_get_clean();
?>
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e(Modules::titel($modulKey)) ?> · Energiemix</title>
    <script src="<?= View::asset('js/theme.js') ?>"></script>
    <link rel="stylesheet" href="<?= View::asset('css/styles.css') ?>">
    <?php if ($modulKey === 'pricemap'): ?>
        <?php if ($chartView === 'map'): ?>
            <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">
            <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous" defer></script>
        <?php endif; ?>
        <script src="<?= View::asset('js/pricemap.js') ?>" defer></script>
    <?php elseif ($modulKey === 'gasspeicher'): ?>
        <script src="<?= View::asset('js/gasspeicher.js') ?>" defer></script>
    <?php endif; ?>
</head>
<body>
    <header class="site-header">
        <div class="shell site-bar">
            <a class="brand" href="/">Energiemix</a>
            <nav class="site-nav" aria-label="Hauptnavigation">
                <a href="/?modul=strommix" <?= $modulKey === 'strommix' ? 'aria-current="page"' : '' ?>>Strommix</a>
                <a href="/?modul=stromhandel" <?= $modulKey === 'stromhandel' ? 'aria-current="page"' : '' ?>>Stromhandel</a>
                <a href="/?modul=pricemap" <?= $modulKey === 'pricemap' ? 'aria-current="page"' : '' ?>>EU Strompreise</a>
                <a href="/?modul=gasspeicher" <?= $modulKey === 'gasspeicher' ? 'aria-current="page"' : '' ?>>Gasspeicher</a>
                <?php if (($currentUser['role'] ?? null) === 'admin'): ?>
                    <a href="/?modul=import" <?= $modulKey === 'import' ? 'aria-current="page"' : '' ?>>Import</a>
                    <a href="/?modul=backup" <?= $modulKey === 'backup' ? 'aria-current="page"' : '' ?>>Backup</a>
                    <a href="/?modul=userverwaltung" <?= $modulKey === 'userverwaltung' ? 'aria-current="page"' : '' ?>>Nutzerverwaltung</a>
                <?php endif; ?>
                <?php if (Auth::userId() !== null): ?>
                    <form method="post" action="/?modul=anmeldung">
                        <input type="hidden" name="csrf_token" value="<?= View::e(Auth::csrfToken()) ?>">
                        <button type="submit" name="action" value="logout">Abmelden</button>
                    </form>
                <?php else: ?>
                    <a href="/?modul=anmeldung" <?= $modulKey === 'anmeldung' ? 'aria-current="page"' : '' ?>>Anmelden</a>
                <?php endif; ?>
                <label class="theme-switch" id="theme-switch" title="Tag- und Nachtmodus" hidden>
                    <input type="checkbox" role="switch" id="night-mode" aria-label="Nachtmodus">
                    <svg class="control-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <use href="<?= View::asset('assets/lucide.svg') ?>#sun-moon"></use>
                    </svg>
                </label>
            </nav>
        </div>
    </header>

    <main class="shell">
        <?= $moduleContent ?>
    </main>
</body>
</html>
