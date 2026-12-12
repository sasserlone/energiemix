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
    <link rel="stylesheet" href="<?= View::asset('css/styles.css') ?>">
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
            </nav>
        </div>
    </header>

    <main class="shell">
        <?= $moduleContent ?>
    </main>
</body>
</html>
