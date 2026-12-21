/*
 * MUNDO-237 · Turnstile: render explícito que sobrevive às trocas por AJAX do checkout e botão de envio
 * disponível só com a verificação concluída. É só a tela: quem barra de fato é o servidor.
 * aria-disabled em vez de disabled: o WooCommerce usa disabled para a força da senha e um não pode desfazer o outro.
 */
(function () {
    var failed = false;
    function fieldOf(el) { return el.dataset.field || 'cf-turnstile-response'; }
    function ready(el) { var i = el.querySelector('[name="' + fieldOf(el) + '"]'); return !!(i && i.value); }
    function buttons(el) {
        var action = el.dataset.action, form = el.closest('form');
        if (el.dataset.agTarget && el.parentElement) return el.parentElement.querySelectorAll(el.dataset.agTarget);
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
            if (!ok && n.textContent !== text) n.textContent = text; // pronto: o texto fica (invisível) para a altura não mudar
            n.classList.toggle('is-ready', ok); // visibility, não hidden: o espaço do aviso fica reservado e nada pula quando o desafio conclui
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
    // Formulário escondido de newsletter/avisos (folha que só abre por clique) não gasta desafio nem baixa o script da Cloudflare antes de ser aberto.
    function lazyHidden(el) { return (el.dataset.action === 'lead' || el.dataset.action === 'newsletter') && !!el.closest('[hidden]'); }
    function wanted() { return [].some.call(document.querySelectorAll('.ag-turnstile'), function (el) { return !lazyHidden(el); }); }
    var apiRequested = false;
    function loadApi() {
        if (apiRequested) return;
        apiRequested = true;
        var s = document.createElement('script');
        s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=agTurnstileReady';
        s.async = true; s.defer = true;
        s.onerror = function () { failed = true; sync(); };
        document.head.appendChild(s);
    }
    function run() {
        if (!window.turnstile) { if (wanted()) loadApi(); sync(); return; }
        document.querySelectorAll('.ag-turnstile').forEach(function (el) {
            if (lazyHidden(el)) return;
            if (el.dataset.agId && el.querySelector('iframe,input')) return;
            el.innerHTML = '';
            el.dataset.agId = turnstile.render(el, {
                sitekey: el.dataset.sitekey, action: el.dataset.action, 'response-field-name': fieldOf(el), appearance: el.dataset.appearance || 'always', size: 'flexible', language: 'pt-br', 'refresh-expired': 'auto', theme: theme(),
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
    // Início do Google: POST de mesma origem com a resposta do desafio, só com o botão liberado. A resposta é de uso único: o botão fica travado até a página sair.
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-ag-post]');
        if (!b || b.hasAttribute('data-ag-locked')) return;
        var box = b.parentElement && b.parentElement.querySelector('.ag-turnstile');
        var field = box && box.querySelector('[name="' + fieldOf(box) + '"]');
        if (!field || !field.value) return;
        e.preventDefault();
        var form = document.createElement('form');
        form.method = 'post';
        form.action = b.dataset.agPost;
        var fields = {};
        try { fields = JSON.parse(b.dataset.agFields || '{}'); } catch (err) { fields = {}; }
        fields[fieldOf(box)] = field.value;
        Object.keys(fields).forEach(function (name) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = fields[name];
            form.appendChild(input);
        });
        b.setAttribute('data-ag-locked', '');
        b.setAttribute('aria-disabled', 'true');
        b.setAttribute('aria-busy', 'true');
        document.body.appendChild(form);
        form.submit();
    });
    // Voltar do provedor pelo histórico: a resposta usada não vale mais; pede outra.
    window.addEventListener('pageshow', function (e) {
        if (!e.persisted) return;
        document.querySelectorAll('[data-ag-post]').forEach(function (b) { b.removeAttribute('aria-busy'); });
        reset();
    });
    document.addEventListener('submit', function (e) {
        // Só os desafios do próprio formulário contam; o do botão do Google (data-ag-target) tem o seu envio.
        var own = e.target.querySelectorAll ? [].filter.call(e.target.querySelectorAll('.ag-turnstile'), function (w) { return !w.dataset.agTarget; }) : [];
        if (own.some(function (w) { return !ready(w); })) { e.preventDefault(); e.stopImmediatePropagation(); sync(); }
    }, true);
    window.agTurnstileReady = run;
    window.agTurnstileReset = reset;
    // Formulário que chega depois (janela modal, troca por AJAX, etapa do cadastro): desenha o desafio dele sem refazer os que já valem.
    if (window.MutationObserver) {
        var pending = 0;
        new MutationObserver(function (list) {
            var added = list.some(function (m) {
                if (m.type === 'attributes') return !!(m.target.querySelector && m.target.querySelector('.ag-turnstile'));
                return [].some.call(m.addedNodes, function (node) {
                    return node.nodeType === 1 && (node.matches('.ag-turnstile') || node.querySelector('.ag-turnstile'));
                });
            });
            if (!added || pending) return;
            pending = setTimeout(function () { pending = 0; run(); }, 50);
        }).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['hidden'] });
    }
    if (window.jQuery) jQuery(document.body).on('updated_checkout', run).on('checkout_error', reset);
    sync();
    if (wanted()) loadApi();
})();
