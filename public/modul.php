<?php

declare(strict_types=1);

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/src/objects/Modules.php';
require_once $projectRoot . '/src/objects/View.php';
require_once $projectRoot . '/src/objects/Auth.php';
require_once $projectRoot . '/src/objects/Database.php';
require_once $projectRoot . '/src/objects/UserRepository.php';
require_once $projectRoot . '/src/objects/UserAction.php';

$modulKey = Modules::auswahl($_GET['modul'] ?? null);
$currentUser = null;
$users = null;
$pdo = null;
$accountError = false;
$requiresAdmin = Modules::requiresAdmin($modulKey);
$isAccountModule = $modulKey === 'anmeldung' || $requiresAdmin;
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($isAccountModule || isset($_COOKIE[Auth::COOKIE])) {
    try {
        Auth::start();
    } catch (RuntimeException $exception) {
        error_log('Energiemix: Start der Sitzung fehlgeschlagen.');
        if ($isAccountModule) {
            http_response_code(503);
            echo '<p class="notice" role="alert">Die Anmeldung ist vorübergehend nicht verfügbar.</p>';
            return;
        }
    }

    $userId = Auth::userId();
    $isLogin = $modulKey === 'anmeldung' && $requestMethod === 'POST'
        && ($_POST['action'] ?? null) === 'login' && Auth::validateCsrf($_POST['csrf_token'] ?? null);
    if ($userId !== null || $isLogin) {
        try {
            $pdo = Database::connect(require $projectRoot . '/config/database.php');
            $users = new UserRepository($pdo);
            if ($userId !== null) {
                $user = $users->findById($userId);
                if (Auth::matches($user)) {
                    $currentUser = $user;
                } else {
                    Auth::signOut();
                }
            }
        } catch (RuntimeException $exception) {
            error_log('Energiemix: Kontodaten konnten nicht geladen werden (' . get_class($exception) . ').');
            $accountError = true;
        }
    }
}

if ($requiresAdmin && ($currentUser['role'] ?? null) !== 'admin') {
    http_response_code($accountError ? 503 : 403);
    if ($accountError) {
        echo '<p class="notice" role="alert">Dieses Modul ist vorübergehend nicht verfügbar.</p>';
    } else {
        echo '<p class="notice" role="alert">Dieses Modul ist Administratoren vorbehalten. <a href="/?modul=anmeldung">Anmelden</a></p>';
    }
    return;
}

require $projectRoot . '/src/modules/' . $modulKey . '.php';
