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
        <div class="shell">
            <a class="brand" href="/">Energiemix</a>
        </div>
    </header>

    <main class="shell">
        <?= $moduleContent ?>
    </main>
</body>
</html>
