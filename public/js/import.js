'use strict';

const importForm = document.querySelector('#historical-import');
const importButton = importForm.querySelector('button');
const importLog = importForm.querySelector('textarea');
let activeImport = null;
const importInterval = 60000;

function logImport(message) {
    const time = new Date().toLocaleTimeString('de-DE', { timeZone: 'Europe/Berlin' });
    importLog.value += `${time}  ${message}\n`;
    importLog.scrollTop = importLog.scrollHeight;
}

function waitForImport(milliseconds, signal) {
    if (signal.aborted || milliseconds <= 0) {
        return Promise.resolve();
    }

    return new Promise((resolve) => {
        const timer = setTimeout(finish, milliseconds);

        function finish() {
            clearTimeout(timer);
            signal.removeEventListener('abort', finish);
            resolve();
        }

        signal.addEventListener('abort', finish, { once: true });
    });
}

importForm.addEventListener('submit', async (event) => {
    event.preventDefault();

    if (activeImport !== null) {
        activeImport.abort();
        return;
    }

    activeImport = new AbortController();
    const { signal } = activeImport;
    const body = new URLSearchParams(new FormData(importForm));
    importButton.textContent = 'Import stoppen';
    logImport('Suche den jüngsten fehlenden Tag und lade den ersten Zweijahresblock.');

    try {
        while (!signal.aborted) {
            const startedAt = performance.now();
            const response = await fetch(importForm.action, { method: 'POST', body, signal });
            const result = await response.json().catch(() => null);
            if (signal.aborted) {
                break;
            }

            if (response.status === 429) {
                if (typeof result?.next === 'string') {
                    body.set('cursor', result.next);
                }
                const retryAfter = Number(response.headers.get('Retry-After'));
                const seconds = Number.isFinite(retryAfter) ? Math.max(60, retryAfter) : 60;
                logImport(`${result?.message ?? 'HTTP 429.'} Neuer Versuch in ${seconds} Sekunden.`);
                await waitForImport(seconds * 1000, signal);
                continue;
            }

            if (!response.ok || result === null) {
                throw new Error(result?.message ?? (response.status === 403
                    ? 'Bitte melde dich erneut als Administrator an.'
                    : `Importanfrage fehlgeschlagen (HTTP ${response.status}).`));
            }

            logImport(result.message);
            if (result.unavailable?.length > 0) {
                logImport(`Tage ohne vollständige Daten: ${result.unavailable.join(', ')}.`);
            }
            if (result.next === null) {
                break;
            }

            body.set('cursor', result.next);
            await waitForImport(importInterval - (performance.now() - startedAt), signal);
        }
    } catch (error) {
        if (!signal.aborted) {
            logImport(error.message);
        }
    } finally {
        if (signal.aborted) {
            logImport('Import gestoppt.');
        }
        activeImport = null;
        importButton.textContent = 'Import starten';
    }
});

importButton.disabled = false;
