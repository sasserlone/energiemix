'use strict';

const mixTable = document.querySelector('[data-expand-groups]');

mixTable?.addEventListener('click', (event) => {
    const button = event.target.closest('.mix-group-row')?.querySelector('.mix-group-toggle');
    if (!button) {
        return;
    }

    const expanded = button.getAttribute('aria-expanded') === 'false';
    button.setAttribute('aria-expanded', String(expanded));
    for (const id of button.getAttribute('aria-controls').split(' ')) {
        const row = document.getElementById(id);
        if (row) {
            row.hidden = !expanded;
        }
    }
});
