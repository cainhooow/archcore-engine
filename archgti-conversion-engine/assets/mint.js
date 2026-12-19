(() => {
    'use strict';
    let asked = false;
    document.addEventListener('focusin', (event) => {
        const form = event.target.closest ? event.target.closest('form') : null;
        if (asked || !form || !form.querySelector('.mrm-submit-button') || !window.MRM_Frontend_Vars) return;
        asked = true;
        fetch(window.agceMint.ajax, { credentials: 'same-origin', cache: 'no-store' })
            .then((response) => response.json())
            .then((data) => { if (data.success) window.MRM_Frontend_Vars.nonce = data.data.nonce; })
            .catch(() => { asked = false; });
    });
})();
