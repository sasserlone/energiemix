'use strict';

(() => {
    const key = 'energiemix-theme';
    const system = window.matchMedia('(prefers-color-scheme: dark)');
    const root = document.documentElement;
    let preference = null;
    let toggle;

    function readPreference() {
        try {
            const saved = window.localStorage.getItem(key);
            return saved === 'day' || saved === 'night' ? saved : null;
        } catch {
            return null;
        }
    }

    function applyTheme() {
        const theme = preference ?? (system.matches ? 'night' : 'day');
        root.dataset.theme = theme;
        if (toggle) toggle.checked = theme === 'night';
    }

    preference = readPreference();
    applyTheme();
    system.addEventListener('change', applyTheme);
    window.addEventListener('storage', event => {
        if (event.key === key || event.key === null) {
            preference = readPreference();
            applyTheme();
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        toggle = document.querySelector('#night-mode');
        applyTheme();
        toggle.addEventListener('change', () => {
            preference = toggle.checked ? 'night' : 'day';
            applyTheme();
            try {
                window.localStorage.setItem(key, preference);
            } catch {
                // The switch still works on this page when browser storage is unavailable.
            }
        });
        document.querySelector('#theme-switch').hidden = false;
    });
})();
