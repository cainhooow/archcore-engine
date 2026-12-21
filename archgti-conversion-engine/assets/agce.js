(() => {
    'use strict';
    const config = window.agce || {};
    const store = {
        get: (k) => { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
        set: (k, v) => { try { window.localStorage.setItem(k, v); } catch (e) { /* armazenamento bloqueado */ } },
    };
    const post = (url, data, extraHeaders) => fetch(url, { method: 'POST', credentials: 'same-origin', keepalive: true, headers: Object.assign({ 'Content-Type': 'application/json' }, extraHeaders || {}), body: JSON.stringify(data) });

    /*
     * Diálogo da Modal API em volta de nós já existentes: eles são movidos (não copiados),
     * então formulários, contagem e eventos continuam funcionando. Sem a Modal API, o conteúdo fica no local.
     */
    let sequence = 0;
    const dialog = (host, title, onClose) => {
        const sheet = host.querySelector(':scope > .agce-sheet');
        const trigger = host.querySelector(':scope > .agce-trigger, :scope > .agce-trigger-plain');
        const content = sheet.querySelector(':scope > .agce-content');
        const actions = sheet.querySelector(':scope > .agce-actions');
        const id = `agce-modal-${++sequence}`;
        let created = false;
        // A Modal API pede o foco antes de o diálogo ficar visível: repete após a transição.
        const focus = () => window.setTimeout(() => window.ModalAPI.focusModal(id), 250);
        const open = () => {
            const api = window.ModalAPI;
            if (!api) {
                sheet.hidden = !sheet.hidden;
                return false;
            }
            if (created) {
                api.open(id);
                focus();
                return true;
            }
            created = true;
            api.create({ id, title, body: '<span></span>', footer: actions ? '<span></span>' : '', width: '480px', onClose });
            const modal = api.getModal(id)[0];
            modal.classList.add('agce-modal');
            modal.querySelector('.modal-api-body').replaceChildren(content);
            if (actions) modal.querySelector('.modal-api-footer').replaceChildren(...actions.childNodes);
            focus();
            return true;
        };
        trigger.addEventListener('click', open);
        return { open, close: () => { if (created && window.ModalAPI.isOpen(id)) window.ModalAPI.close(id); } };
    };
    // Um único diálogo automático por página, e nunca por cima de outro diálogo ou de quem está digitando.
    let autoTaken = false;
    const autoOpen = (run) => {
        if (autoTaken) return;
        autoTaken = true;
        window.setTimeout(() => {
            const busy = window.ModalAPI?.openOrder?.length || /^(INPUT|SELECT|TEXTAREA)$/.test(document.activeElement?.tagName || '') || document.hidden;
            if (window.ModalAPI && !busy) run();
        }, Number(config.delay ?? 3500));
    };

    // Categoria e marca: o bloco impresso no rodapé é colocado antes da grade de produtos.
    document.querySelectorAll('[data-agce-slot="category"]').forEach((slot) => {
        const grid = document.querySelector('main ul.products, .elementor-widget-loop-grid, .elementor-widget-wc-archive-products, .elementor-widget-woocommerce-products, ul.products');
        if (!grid) return;
        grid.parentNode.insertBefore(slot, grid);
        slot.hidden = false;
    });

    const today = new Date().toISOString().slice(0, 10);
    document.querySelectorAll('.agce-offer').forEach((offer) => {
        const id = offer.dataset.agceId;
        const preview = offer.dataset.agcePreview === '1';
        const now = Date.now() / 1000;
        const start = Number(offer.dataset.agceStart);
        const end = Number(offer.dataset.agceEnd);
        // O HTML pode estar em cache: o prazo é conferido novamente no navegador.
        // Limite de frequência por visitante: exibições por dia neste navegador.
        // Frequência vale para a abertura automática; o atalho na página continua disponível.
        const max = Number(offer.dataset.agceMax);
        const [day, views] = (store.get('agce-views-' + id) || '').split(':');
        const used = day === today ? Number(views) : 0;
        if (!preview && ((start && now < start) || (end && now >= end))) {
            offer.remove();
            return;
        }
        const only = (offer.dataset.agceVariations || '').split(',').filter(Boolean);
        if (preview || !only.length) {
            offer.hidden = false;
        } else if (window.jQuery) {
            window.jQuery('form.variations_form')
                .on('found_variation', (event, variation) => { offer.hidden = !(only.includes(String(variation.variation_id)) && variation.is_in_stock); })
                .on('reset_data', () => { offer.hidden = true; });
        }
        const counters = [...offer.querySelectorAll('.agce-countdown')];
        const cta = offer.querySelector('.agce-cta');
        const copy = offer.querySelector('[data-agce-copy]');
        let automatic = false;
        const sheet = dialog(offer, offer.dataset.agceName, () => {
            if (!automatic) return;
            automatic = false;
            // Fechou o que abriu sozinho: não volta a abrir pelo período configurado (mínimo 1 dia).
            store.set('agce-hide-' + id, String(Date.now() + Math.max(1, Number(offer.dataset.agceDays)) * 864e5));
            track('dismiss');
        });
        if (counters.length && end) {
            const tick = () => {
                const left = Math.max(0, Math.floor(end - Date.now() / 1000));
                if (!left && !preview) { sheet.close(); offer.remove(); return; }
                const d = Math.floor(left / 86400);
                const hms = [Math.floor(left / 3600) % 24, Math.floor(left / 60) % 60, left % 60].map((n) => String(n).padStart(2, '0')).join(':');
                counters.forEach((counter) => { counter.textContent = `Termina em ${d ? d + (d > 1 ? ' dias e ' : ' dia e ') : ''}${hms}`; });
                window.setTimeout(tick, 1000);
            };
            tick();
        }
        const allows = (category) => !window.agcoConfig || !!window.agco?.allows(category);
        const track = (metric) => {
            if (preview || !allows('analytics')) return;
            post(config.events, { campaign: Number(id), metric }).catch(() => {});
            document.dispatchEvent(new CustomEvent('agce:campaign', { detail: { id, metric, name: offer.dataset.agceName } }));
        };
        // Uma exibição por campanha e por sessão, somente quando realmente visível.
        const seen = () => {
            if (!allows('analytics')) return;
            try {
                if (window.sessionStorage.getItem('agce-seen-' + id)) return;
                window.sessionStorage.setItem('agce-seen-' + id, '1');
            } catch (e) { /* sem sessionStorage conta por carregamento */ }
            track('impression');
        };
        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) { observer.disconnect(); seen(); }
            }, { threshold: 0.5 });
            observer.observe(offer);
        } else {
            seen();
        }
        const engaged = (metric) => {
            if (!preview && allows('marketing')) document.cookie = `agce_c=${id}; Max-Age=604800; Path=/; SameSite=Lax${location.protocol === 'https:' ? '; Secure' : ''}`;
            track(metric);
        };
        cta?.addEventListener('click', () => { automatic = false; engaged('click'); });
        copy?.addEventListener('click', (event) => {
            const button = event.currentTarget;
            navigator.clipboard?.writeText(button.dataset.agceCopy).then(() => { button.textContent = 'Copiado'; }).catch(() => {});
            engaged('copy');
        });
        // A oferta não abre por cima do pedido de consentimento ainda sem resposta.
        const pending = !!window.agcoConfig && !document.cookie.includes(`${window.agcoConfig.cookie}=v${window.agcoConfig.policy}.`);
        const allowed = !pending && offer.dataset.agceAuto === '1' && Number(store.get('agce-hide-' + id) || 0) <= Date.now() && !(max && used >= max);
        if (preview ? offer.dataset.agceAuto === '1' : allowed) {
            autoOpen(() => {
                automatic = !preview;
                if (!preview && max) store.set('agce-views-' + id, `${today}:${used + 1}`);
                if (sheet.open()) seen();
            });
        }
    });

    // Avisos de produto acompanham a variação escolhida.
    if (window.jQuery) {
        document.querySelectorAll('.agce-lead[data-agce-product]').forEach((form) => {
            const box = form.closest('.agce-lead-box');
            const option = form.querySelector('[data-agce-option="size"]');
            const choose = (id, soldOut) => {
                form.elements.variation.value = id;
                if (option) {
                    option.hidden = !soldOut;
                    option.querySelector('input').checked = soldOut;
                }
                if (box?.hasAttribute('data-agce-only-size')) box.hidden = !soldOut;
            };
            choose(0, false);
            window.jQuery('form.variations_form')
                .on('found_variation', (event, variation) => choose(variation.variation_id, !variation.is_in_stock))
                .on('reset_data', () => choose(0, false));
        });
    }

    // Interesse escolhido na central: guardado somente neste aparelho, sem dados pessoais.
    document.querySelectorAll('[data-agce-remember]').forEach((button) => {
        button.addEventListener('click', () => {
            store.set('agce-interest', JSON.stringify([button.dataset.agceRemember, button.dataset.agceLabel]));
            button.textContent = 'Interesse salvo neste aparelho';
        });
    });
    const mine = document.querySelector('.agce-mine');
    if (mine) {
        let saved = null;
        try { saved = JSON.parse(store.get('agce-interest')); } catch (e) { /* valor inválido */ }
        const link = saved && [...document.querySelectorAll('[data-agce-interest]')].find((a) => a.dataset.agceInterest === saved[0]);
        if (link) {
            const go = document.createElement('a');
            go.href = link.href;
            go.textContent = `Ver promoções do seu interesse: ${link.textContent}`;
            const forget = document.createElement('button');
            forget.type = 'button';
            forget.className = 'agce-item-button';
            forget.textContent = 'Esquecer';
            forget.addEventListener('click', () => { store.set('agce-interest', ''); mine.hidden = true; });
            mine.append(go, ' ', forget);
            mine.hidden = false;
        }
    }

    // Os formulários entram no diálogo depois que os campos de variação já foram ligados acima.
    document.querySelectorAll('[data-agce-dialog]').forEach((host) => {
        dialog(host, host.dataset.agceDialog);
    });

    document.querySelectorAll('.agce-lead').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = form.querySelector('button[type="submit"]');
            const status = form.querySelector('.agce-status');
            if (button.disabled) return;
            const values = (name) => [...form.querySelectorAll(`input[name="${name}"], input[name="${name}[]"]`)].filter((input) => input.checked && !input.closest('[hidden]')).map((input) => input.value);
            const prefs = form.classList.contains('agce-prefs');
            const types = prefs ? ['prefs'] : values('types');
            if (!types.length || (prefs && !values('interests').length)) {
                status.textContent = 'Marque ao menos uma opção.';
                return;
            }
            button.disabled = true;
            status.textContent = 'Enviando…';
            const data = { email: form.elements.email.value, consent: form.elements.consent.checked, website: form.elements.website.value, types };
            if (prefs) {
                Object.assign(data, { interests: values('interests'), categories: values('categories'), brands: values('brands') });
            } else {
                Object.assign(data, { product: Number(form.dataset.agceProduct), variation: Number(form.elements.variation.value) });
            }
            try {
                // Desafio do Core (quando ligado): a resposta é de uso único, então cada envio leva a sua e pede outra depois.
                const challenge = form.querySelector('[name="cf-turnstile-response"]');
                if (form.querySelector('.ag-turnstile') && !(challenge && challenge.value)) {
                    status.textContent = 'Aguarde a verificação de segurança e envie de novo.';
                    button.disabled = false;
                    return;
                }
                const response = await post(config.leads, data, challenge && challenge.value ? { 'X-Turnstile-Token': challenge.value } : {});
                const result = await response.json();
                status.textContent = result.message || 'Não foi possível enviar.';
                if (response.ok) {
                    form.elements.email.value = '';
                    document.dispatchEvent(new CustomEvent('agce:lead', { detail: { types } }));
                }
            } catch (e) {
                status.textContent = 'Não foi possível enviar. Tente novamente.';
            }
            button.disabled = false;
            if (window.agTurnstileReset) window.agTurnstileReset();
        });
    });
})();
