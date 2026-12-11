<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/HistoricalData.php';

$berlin = new DateTimeZone('Europe/Berlin');
$now = new DateTimeImmutable('now', $berlin);
$yesterday = $now->setTime(0, 0)->modify('-1 day');
$start = $yesterday->modify('-6 days');
$end = $yesterday;
$error = null;
$result = null;

if ($requestMethod === 'POST') {
    try {
        if (!Auth::validateCsrf($_POST['csrf_token'] ?? null)) {
            http_response_code(403);
            $error = 'Das Formular ist abgelaufen. Bitte versuche es erneut.';
        } else {
            $start = EnergyMix::parseDay($_POST['start'] ?? null, $berlin);
            $end = EnergyMix::parseDay($_POST['end'] ?? null, $berlin);
            if ($start === null || $end === null) {
                throw new InvalidArgumentException('Bitte gib einen gültigen Start- und Endtag an.');
            }

            $result = (new HistoricalData($pdo))->import($start, $end, $now);
        }
    } catch (InvalidArgumentException $exception) {
        http_response_code(400);
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        http_response_code(503);
        error_log('Energiemix: Datenbankfehler beim Import (' . $exception->getCode() . ').');
        $error = 'Der Import konnte nicht abgeschlossen werden. Bitte versuche es später erneut.';
    } catch (Exception $exception) {
        http_response_code(502);
        error_log($exception->getMessage());
        $error = 'Die Daten von Energy-Charts konnten nicht vollständig abgerufen werden.';
    }
}

$maxDate = $yesterday->format('Y-m-d');
?>
<header class="intro">
    <h1>Historische Stromdaten importieren</h1>
</header>

<?php if ($error !== null): ?>
    <p class="account-message account-error" role="alert"><?= View::e($error) ?></p>
<?php endif; ?>
<?php if ($result !== null): ?>
    <div class="account-message" role="status">
        <p>Neu gespeichert <?= $result['imported'] ?> · Bereits vorhanden <?= $result['existing'] ?></p>
        <?php if ($result['unavailable'] !== []): ?>
            <p>Keine vollständigen Daten für <?= View::e(implode(', ', $result['unavailable'])) ?>.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<section class="panel account-panel">
    <p>Wähle bis zu <?= HistoricalData::MAX_IMPORT_DAYS ?> aufeinanderfolgende Tage vor heute.</p>
    <form method="post" action="/?modul=import" class="account-form account-grid">
        <input type="hidden" name="csrf_token" value="<?= View::e(Auth::csrfToken()) ?>">
        <label>
            Erster Tag
            <input type="date" name="start" value="<?= $start?->format('Y-m-d') ?>" max="<?= $maxDate ?>" required>
        </label>
        <label>
            Letzter Tag
            <input type="date" name="end" value="<?= $end?->format('Y-m-d') ?>" max="<?= $maxDate ?>" required>
        </label>
        <button type="submit">Daten importieren</button>
    </form>
</section>
