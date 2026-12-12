<?php

declare(strict_types=1);

require_once __DIR__ . '/../objects/HistoricalData.php';

if ($requestMethod === 'POST') {
    $status = 200;
    $day = null;

    try {
        if (!Auth::validateCsrf($_POST['csrf_token'] ?? null)) {
            $status = 403;
            $result = ['message' => 'Das Formular ist abgelaufen. Bitte lade die Seite neu.'];
        } else {
            if (($_POST['mode'] ?? null) !== 'block') {
                throw new InvalidArgumentException('Das Importformular wurde aktualisiert. Bitte lade die Seite neu.');
            }

            $berlin = new DateTimeZone('Europe/Berlin');
            $now = new DateTimeImmutable('now', $berlin);
            $yesterday = $now->setTime(0, 0)->modify('-1 day');
            $cursor = $_POST['cursor'] ?? '';
            $start = $cursor === '' ? $yesterday : EnergyMix::parseDay($cursor, $berlin);
            if ($start === null || $start > $yesterday) {
                throw new InvalidArgumentException('Ungültiger Starttag für den Import.');
            }

            $history = new HistoricalData($pdo);
            $day = $history->latestMissingDay($start);
            if ($day === null) {
                $result = ['message' => 'Import beendet. Keine weiteren fehlenden Tage im verfügbaren Zeitraum.', 'next' => null];
            } else {
                $block = $history->importBlock($day, $now);
                $message = sprintf(
                    '%s bis %s · %d neu gespeichert, %d bereits vorhanden, %d ohne vollständige Daten.',
                    $block['start'],
                    $block['end'],
                    $block['imported'],
                    $block['existing'],
                    count($block['unavailable']),
                );
                $result = [
                    'message' => $block['next'] === null ? $message . ' Import beendet.' : $message,
                    'unavailable' => $block['unavailable'],
                    'next' => $block['next'],
                ];
            }
        }
    } catch (InvalidArgumentException $exception) {
        $status = 400;
        $result = ['message' => $exception->getMessage()];
    } catch (PDOException $exception) {
        $status = 503;
        error_log('Energiemix: Datenbankfehler beim Import (' . $exception->getCode() . ').');
        $result = ['message' => 'Datenbankfehler. Der Import wurde unterbrochen.'];
    } catch (EnergyChartsRateLimit $exception) {
        $status = 429;
        header('Retry-After: ' . $exception->retryAfter);
        $result = [
            'message' => 'HTTP 429 beim Block bis ' . $day->format('d.m.Y') . '.',
            'next' => $day->format('Y-m-d'),
        ];
    } catch (Exception $exception) {
        $status = 502;
        error_log($exception->getMessage());
        $result = ['message' => 'Energy-Charts konnte nicht abgerufen werden. Der Import wurde unterbrochen.'];
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    exit;
}
?>
<header class="intro">
    <h1>Historische Stromdaten importieren</h1>
</header>

<section class="panel account-panel">
    <form method="post" action="/modul.php?modul=import" id="historical-import" class="import-form">
        <input type="hidden" name="csrf_token" value="<?= View::e(Auth::csrfToken()) ?>">
        <input type="hidden" name="mode" value="block">
        <button type="submit" disabled>Import starten</button>
        <p>Der Import ruft pro Minute einen Zeitraum von bis zu zwei Jahren ab.</p>
        <label for="import-log">Importprotokoll</label>
        <textarea id="import-log" rows="12" readonly></textarea>
    </form>
    <noscript><p>JavaScript wird benötigt, um den Import zu starten und das Protokoll live anzuzeigen.</p></noscript>
</section>
<script src="<?= View::asset('js/import.js') ?>" defer></script>
