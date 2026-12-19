(() => {
    'use strict';
    const cfg = window.agcoConfig;
    if (!cfg || window.agco) return;
    const keys = ['analytics', 'marketing', 'personalization', 'diagnostics'];
    const read = () => {
        const m = document.cookie.match(new RegExp('(?:^|; )' + cfg.cookie + '=v(\\d+)\\.([01])([01])([01])([01])\\.\\d{10}(?:;|$)'));
        return m && Number(m[1]) === cfg.policy ? { analytics: m[2] === '1', marketing: m[3] === '1', personalization: m[4] === '1', diagnostics: m[5] === '1' } : null;
    };
    let state = read();
    const allows = (category) => !!(state && state[category]);
    window.agco = { allows, open: () => show(true) };

    // Cookies e armazenamentos opcionais que o próprio site consegue apagar.
    const stored = {
        analytics: { cookies: /^(_ga($|_)|_gid$|_gat|agce_ga4$)/, local: [], session: /^agce-seen-/ },
        marketing: { cookies: /^(_gcl|_gac_|_fbp$|_fbc$|sbjs_|agce_c$)/, local: ['_gcl_ls'], session: null },
        personalization: { cookies: null, local: ['agce-interest'], session: null },
        diagnostics: { cookies: null, local: ['wpcVitalsYou', 'wpcVCh'], session: null },
    };
    const clean = () => {
        const host = location.hostname.split('.');
        const domains = [''];
        for (let i = 0; i < host.length - 1; i++) domains.push('.' + host.slice(i).join('.'));
        keys.filter((k) => !allows(k)).forEach((k) => {
            const rule = stored[k];
            if (rule.cookies) {
                document.cookie.split('; ').map((c) => c.split('=')[0]).filter((n) => rule.cookies.test(n)).forEach((name) => {
                    domains.forEach((d) => { document.cookie = name + '=; Max-Age=0; Path=/' + (d ? '; Domain=' + d : ''); });
                });
            }
            try {
                rule.local.forEach((name) => window.localStorage.removeItem(name));
                if (rule.session) Object.keys(window.sessionStorage).filter((n) => rule.session.test(n)).forEach((n) => window.sessionStorage.removeItem(n));
            } catch (e) { /* armazenamento bloqueado */ }
        });
    };

    const needs = (category) => {
        if (category === 'gtm') return allows('analytics') && (cfg.gtm === 'analytics' || allows('marketing'));
        if (category === 'gtag') return allows('analytics') || allows('marketing');
        return allows(category);
    };
    // Personalização de anúncio só vale junto com publicidade; a memória no aparelho é independente.
    const signals = (c) => {
        const grant = (v) => (v ? 'granted' : 'denied');
        return {
            analytics_storage: grant(c.analytics), ad_storage: grant(c.marketing), ad_user_data: grant(c.marketing),
            ad_personalization: grant(c.marketing && c.personalization), personalization_storage: grant(c.personalization),
        };
    };
    let consentSent = false;
    const consentMode = () => {
        if (!allows('analytics') && !allows('marketing')) return;
        if (!consentSent) {
            // Modo básico: nada anterior à permissão pode ser reaproveitado pela tag.
            window.dataLayer = [];
            window.gtag = function () { window.dataLayer.push(arguments); };
            window.gtag('consent', 'default', signals({}));
            consentSent = true;
        }
        window.gtag('consent', 'update', signals(state));
        if (!allows('marketing')) window.gtag('set', 'allow_google_signals', false);
        if (!allows('marketing') || !allows('personalization')) window.gtag('set', 'allow_ad_personalization_signals', false);
    };

    // Executa em ordem os scripts liberados. late: permissão dada com a página aberta, sem repetir o que já aconteceu.
    let chain = Promise.resolve();
    const activate = (late) => {
        window.agcoLate = late;
        // Sem o contêiner, a visualização de página é enviada pela própria tag de medição.
        window.agcoPageView = allows('analytics') && !needs('gtm');
        consentMode();
        document.querySelectorAll('script[type="text/plain"][data-agco]').forEach((node) => {
            if (!needs(node.dataset.agco)) return;
            const copy = document.createElement('script');
            [...node.attributes].forEach((a) => { if (a.name !== 'type' && !a.name.startsWith('data-agco')) copy.setAttribute(a.name, a.value); });
            if (node.dataset.agcoModule) copy.type = 'module';
            const skip = late && node.dataset.agcoEvent;
            let src = node.dataset.agcoSrc;
            if (src && node.dataset.agco === 'gtag' && !allows('marketing') && cfg.ga) src = src.replace(/([?&]id=)[^&]+/, '$1' + encodeURIComponent(cfg.ga));
            const text = node.textContent;
            node.removeAttribute('data-agco');
            if (skip) return;
            chain = chain.then(() => new Promise((done) => {
                if (src) { copy.async = false; copy.onload = copy.onerror = () => done(); copy.src = src; } else { copy.textContent = text; }
                node.after(copy);
                if (!src) done();
            }));
        });
    };

    // Mapas e vídeos de terceiros: só carregam com "Do seu jeito" ligado ou quando a pessoa pede.
    const showEmbed = (frame) => {
        if (!frame.dataset.agcoSrc) return;
        frame.src = frame.dataset.agcoSrc;
        delete frame.dataset.agcoSrc;
        frame.hidden = false;
        if (frame.previousElementSibling?.classList.contains('agco-embed-ask')) frame.previousElementSibling.remove();
    };
    const embeds = () => {
        document.querySelectorAll('iframe[data-agco-src]').forEach((frame) => {
            if (allows('personalization')) { showEmbed(frame); return; }
            if (frame.previousElementSibling?.classList.contains('agco-embed-ask')) return;
            const map = /maps/.test(frame.dataset.agcoSrc);
            const make = (tag, props) => Object.assign(document.createElement(tag), props);
            const ask = make('div', { className: 'agco-embed-ask' });
            // O endereço do mapa vem do próprio quadro; o link externo dispensa carregar o Google aqui.
            let place = '';
            try { place = map ? new URL(frame.dataset.agcoSrc, location.href).searchParams.get('q') || '' : ''; } catch (error) { /* endereço inválido: sem link */ }
            const actions = make('div', { className: 'agco-embed-actions' });
            actions.append(make('button', { type: 'button', textContent: map ? 'Ver o mapa' : 'Ver o vídeo', onclick: () => showEmbed(frame) }));
            if (place) actions.append(make('a', { href: 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(place), target: '_blank', rel: 'noopener noreferrer', textContent: 'Abrir no Google Maps' }));
            ask.append(make('strong', { textContent: map ? 'Como chegar' : 'Vídeo' }));
            if (place) ask.append(make('span', { textContent: place }));
            ask.append(actions, make('small', { textContent: map ? 'O mapa é do Google, que pode guardar cookies.' : 'O vídeo é de outro site, que pode guardar cookies.' }));
            frame.hidden = true;
            frame.before(ask);
        });
    };

    const write = (choice) => {
        const before = state;
        state = choice;
        const bits = keys.map((k) => (choice[k] ? '1' : '0')).join('');
        document.cookie = `${cfg.cookie}=v${cfg.policy}.${bits}.${Math.floor(Date.now() / 1000)}; Max-Age=${cfg.days * 86400}; Path=/; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
        const withdrawn = before && keys.some((k) => before[k] && !choice[k]);
        clean();
        card.hidden = true;
        document.body.classList.remove('agco-visible');
        if (withdrawn) {
            // Uma tag já carregada não pode ser descarregada: recarrega sem ela.
            if (window.gtag) window.gtag('consent', 'update', signals(choice));
            // A página que sai não pode despachar o que tem acumulado.
            if (!choice.analytics && cfg.ga) window['ga-disable-' + cfg.ga] = true;
            if (!choice.diagnostics) {
                try { window.Sentry.getClient().getOptions().enabled = false; } catch (e) { /* sem monitor carregado */ }
            }
            navigator.sendBeacon = () => true;
            location.reload();
            return;
        }
        activate(true);
        embeds();
        document.dispatchEvent(new CustomEvent('agco:change', { detail: { ...choice } }));
    };

    let card;
    const el = (tag, props = {}, ...children) => {
        const node = Object.assign(document.createElement(tag), props);
        node.append(...children.filter(Boolean));
        return node;
    };
    const all = (value) => ({ analytics: value, marketing: value, diagnostics: value });
    const build = () => {
        const boxes = {};
        const option = (key, label, description, benefit, locked) => {
            const box = el('input', { type: 'checkbox', checked: locked || allows(key), disabled: locked });
            if (!locked) boxes[key] = box;
            return el('label', { className: 'agco-option' }, box, el('span', {}, el('strong', { textContent: label }), el('span', { textContent: description }), el('span', { className: 'agco-benefit', textContent: 'Na prática: ' + benefit })));
        };
        const details = el('div', { id: 'agco-details', className: 'agco-details', hidden: true },
            option('necessary', 'Essenciais (sempre ligados)', 'Cuidam do carrinho, do login, do pagamento, da segurança e dos seus favoritos.', 'sem eles não dá para comprar.', true),
            ...keys.map((k) => option(k, ...cfg.categories[k])));
        // Fora da lista que rola, para ficar sempre à vista.
        const save = el('button', { type: 'button', className: 'agco-button agco-save', hidden: true, textContent: 'Salvar minha escolha', onclick: () => write(Object.fromEntries(keys.map((k) => [k, boxes[k].checked]))) });
        const more = el('button', { type: 'button', className: 'agco-more', textContent: 'Quero escolher' });
        more.setAttribute('aria-expanded', 'false');
        more.setAttribute('aria-controls', 'agco-details');
        const expand = (open) => { details.hidden = !open; save.hidden = !open; more.textContent = open ? 'Fechar opções' : 'Quero escolher'; more.setAttribute('aria-expanded', String(open)); };
        more.onclick = () => expand(details.hidden);
        card = el('section', { className: 'agco-card', id: 'agco-card', tabIndex: -1, hidden: true },
            el('h2', { id: 'agco-title', textContent: cfg.title }),
            el('p', {}, cfg.text + ' ', cfg.privacy ? el('a', { href: cfg.privacy, textContent: 'Política de privacidade' }) : null),
            details,
            save,
            el('div', { className: 'agco-actions' },
                el('button', { type: 'button', className: 'agco-button', textContent: 'Aceitar tudo', onclick: () => write(all(true)) }),
                el('button', { type: 'button', className: 'agco-button', textContent: 'Só o essencial', onclick: () => write(all(false)) })),
            more);
        card.setAttribute('role', 'dialog');
        card.setAttribute('aria-labelledby', 'agco-title');
        card.expand = expand;
        card.sync = () => keys.forEach((k) => { boxes[k].checked = allows(k); });
        card.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') return;
            if (!details.hidden) { expand(false); more.focus(); } else if (state) { card.hidden = true; document.body.classList.remove('agco-visible'); }
        });
        document.body.append(card);
    };
    function show(expanded) {
        if (!card) return;
        card.sync();
        card.expand(expanded);
        card.hidden = false;
        document.body.classList.add('agco-visible');
        if (expanded) card.focus();
    }

    clean();
    // Guardar interesse no aparelho depende de personalização: sem ela, o clique abre as preferências.
    document.addEventListener('click', (event) => {
        if (allows('personalization') || !event.target.closest || !event.target.closest('[data-agce-remember]')) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        show(true);
    }, true);
    document.addEventListener('click', (event) => {
        if (!event.target.closest || !event.target.closest('.agco-open, a[href$="#preferencias-de-cookies"]')) return;
        event.preventDefault();
        show(true);
    });
    const ready = () => {
        build();
        if (state) activate(false); else show(false);
        embeds();
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready); else ready();
})();
