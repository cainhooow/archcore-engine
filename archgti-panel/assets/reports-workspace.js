(() => {
    'use strict';
    const picker = document.querySelector('.ap-reports-picker');
    if (!picker) return;

    const select = picker.querySelector('select');
    picker.addEventListener('submit', event => {
        event.preventDefault();
        if (select.value) window.location.assign(select.value);
    });
    picker.hidden = false;

    document.querySelector('.stats_range .range_datepicker.from')?.setAttribute('aria-label', 'Data inicial');
    document.querySelector('.stats_range .range_datepicker.to')?.setAttribute('aria-label', 'Data final');
})();
