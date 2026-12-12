'use strict';

const log = document.querySelector('#import-log');

async function refreshLog() {
    try {
        if (document.visibilityState === 'visible') {
            const response = await fetch('/modul.php?modul=import&log=1');
            if (response.status === 403) {
                return;
            }
            if (response.ok) {
                const { log: updated } = await response.json();
                if (typeof updated === 'string' && updated !== log.value) {
                    log.value = updated;
                    log.scrollTop = log.scrollHeight;
                }
            }
        }
    } catch (error) {
        // Der Serverjob läuft auch bei einem unterbrochenen Browserabruf weiter.
    }
    setTimeout(refreshLog, 5000);
}

if (log !== null) {
    log.scrollTop = log.scrollHeight;
    setTimeout(refreshLog, 5000);
}
