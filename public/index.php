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
        <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="anonymous">
        <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin="anonymous" defer></script>
        <script src="<?= View::asset('js/pricemap.js') ?>" defer></script>
    <?php endif; ?>
</head>
<body>
    <header class="site-header">
        <div class="shell site-bar">
            <a class="brand" href="/">Energiemix</a>
            <nav class="site-nav" aria-label="Hauptnavigation">
                <a href="/" <?= $modulKey === 'tagesmix' ? 'aria-current="page"' : '' ?>>Tagesmix</a>
                <a href="/?modul=monatsmix" <?= $modulKey === 'monatsmix' ? 'aria-current="page"' : '' ?>>Monatsmix</a>
                <a href="/?modul=jahresmix" <?= $modulKey === 'jahresmix' ? 'aria-current="page"' : '' ?>>Jahresmix</a>
                <a href="/?modul=gesamtmix" <?= $modulKey === 'gesamtmix' ? 'aria-current="page"' : '' ?>>Gesamtmix</a>
                <a href="/?modul=pricemap" <?= $modulKey === 'pricemap' ? 'aria-current="page"' : '' ?>>Preiskarte</a>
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
                <label class="theme-switch" id="theme-switch" hidden>
                    <input type="checkbox" role="switch" id="night-mode">
                    <span>Nachtmodus</span>
                </label>
            </nav>
        </div>
    </header>

    <main class="shell">
        <?= $moduleContent ?>
    </main>
</body>
</html>
