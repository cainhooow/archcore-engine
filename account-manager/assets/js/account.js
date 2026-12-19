(function () {
    'use strict';
    function ready() {
        document.querySelectorAll('.cas-avatar-image').forEach(function (image) {
            function fallback() { image.hidden = true; }
            image.addEventListener('error', fallback);
            if (image.complete && !image.naturalWidth) fallback();
        });
        document.querySelectorAll('.cas-pagination a').forEach(function (link) {
            link.addEventListener('click', function (event) {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
                var history = link.closest('.cas-history');
                history.setAttribute('aria-busy', 'true');
            });
        });
        if (window.location.hash === '#password_current') {
            var password = document.querySelector('.cas-account #password_current');
            if (password) password.focus();
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
    else ready();
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('.cas-history[aria-busy]').forEach(function (history) {
            history.removeAttribute('aria-busy');
        });
    });
}());
