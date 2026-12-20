/*
 * MUNDO-237 · Turnstile: render explícito que sobrevive às trocas por AJAX do checkout e botão de envio
 * disponível só com a verificação concluída. É só a tela: quem barra de fato é o servidor.
 * aria-disabled em vez de disabled: o WooCommerce usa disabled para a força da senha e um não pode desfazer o outro.
 */
(function () {
    var failed = false;
    function ready(el) { var i = el.querySelector('[name="cf-turnstile-response"]'); return !!(i && i.value); }
    function buttons(el) {
        var action = el.dataset.action, form = el.closest('form');
        if (action === 'checkout' || action === 'pay') return document.querySelectorAll('[name="woocommerce_checkout_place_order"],#place_order');
        return form ? form.querySelectorAll('button[type="submit"],input[type="submit"],button:not([type])') : [];
    }
    function note(el) {
        var n = el.nextElementSibling;
        if (!n || !n.classList.contains('ag-turnstile-msg')) { n = document.createElement('p'); n.className = 'ag-turnstile-msg'; n.setAttribute('role', 'status'); el.after(n); }
        return n;
    }
    function sync() {
        document.querySelectorAll('.ag-turnstile').forEach(function (el) {
            var ok = ready(el), n = note(el);
            var text = ok ? '' : (failed || el.dataset.agError
                ? 'Não foi possível carregar a verificação de segurança. Atualize a página ou desative o bloqueador de anúncios.'
                : 'Aguardando a verificação de segurança para liberar o envio.');
            if (n.textContent !== text) n.textContent = text;
            n.hidden = ok;
            buttons(el).forEach(function (b) {
                if (ok) { b.removeAttribute('data-ag-locked'); b.removeAttribute('aria-disabled'); }
                else { b.setAttribute('data-ag-locked', ''); b.setAttribute('aria-disabled', 'true'); }
            });
        });
    }
    // O token entra no campo logo depois do aviso do widget.
    function soon() { setTimeout(sync, 0); }
    // Tema pelo fundo real da página: a loja é escura mesmo quando o aparelho está em modo claro.
    function theme() {
        var m = getComputedStyle(document.body).backgroundColor.match(/[\d.]+/g);
        if (!m || (m.length > 3 && +m[3] === 0)) return document.documentElement.dataset.theme === 'dark' ? 'dark' : 'auto';
        return (0.2126 * m[0] + 0.7152 * m[1] + 0.0722 * m[2]) < 128 ? 'dark' : 'light';
    }
    function run() {
        if (window.turnstile) document.querySelectorAll('.ag-turnstile').forEach(function (el) {
            if (el.dataset.agId && el.querySelector('iframe,input')) return;
            el.innerHTML = '';
            el.dataset.agId = turnstile.render(el, {
                sitekey: el.dataset.sitekey, action: el.dataset.action, size: 'flexible', language: 'pt-br', 'refresh-expired': 'auto', theme: theme(),
                callback: function () { delete el.dataset.agError; soon(); },
                'expired-callback': soon, 'timeout-callback': soon,
                'error-callback': function () { el.dataset.agError = '1'; soon(); }
            });
        });
        sync();
    }
    function reset() {
        if (window.turnstile) document.querySelectorAll('.ag-turnstile').forEach(function (el) { if (el.dataset.agId) turnstile.reset(el.dataset.agId); });
        sync();
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-ag-locked]');
        if (b) { e.preventDefault(); e.stopImmediatePropagation(); }
    }, true);
    document.addEventListener('submit', function (e) {
        var el = e.target.querySelector && e.target.querySelector('.ag-turnstile');
        if (el && !ready(el)) { e.preventDefault(); e.stopImmediatePropagation(); sync(); }
    }, true);
    window.agTurnstileReady = run;
    if (window.jQuery) jQuery(document.body).on('updated_checkout', run).on('checkout_error', reset);
    sync();
    var s = document.createElement('script');
    s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=agTurnstileReady';
    s.async = true; s.defer = true;
    s.onerror = function () { failed = true; sync(); };
    document.head.appendChild(s);
})();
