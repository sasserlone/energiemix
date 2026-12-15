'use strict';

const periodDateForm = document.querySelector('[data-period-date-form]');

periodDateForm?.addEventListener('change', () => {
    periodDateForm.requestSubmit();
});
