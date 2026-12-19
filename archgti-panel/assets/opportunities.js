/* Oportunidades: seletores de catálogo (busca paginada, chips) e prévia responsiva na Modal API. */
(() => {
    'use strict';
    const config = window.ArchPanelOpportunities || {};
    const el = (tag, props = {}, ...children) => {
        const node = Object.assign(document.createElement(tag), props);
        node.append(...children.filter(Boolean));
        return node;
    };
    const face = (item) => [
        item.thumb ? el('img', { src: item.thumb, alt: '', loading: 'lazy', width: 36, height: 36 }) : null,
        el('span', { className: 'agce-picker-text' }, el('strong', { textContent: item.label }), el('small', { textContent: item.meta || '' })),
    ];

    document.querySelectorAll('.agce-picker').forEach((root, index) => {
        const type = root.dataset.type;
        const value = root.querySelector('.agce-picker-value');
        let chosen = JSON.parse(root.dataset.chips || '[]');
        let parent = 0, page = 1, timer = 0, request = 0;
        const chips = el('ul', { className: 'agce-chips' });
        const search = el('input', { type: 'search', id: `agce-search-${index}`, placeholder: type === 'category' || type === 'brand' ? 'Buscar por nome' : 'Buscar por nome ou SKU', autocomplete: 'off' });
        search.setAttribute('aria-label', `Buscar em ${root.querySelector('span').textContent}`);
        const results = el('div', { className: 'agce-results', hidden: true });
        const status = el('small', { className: 'ap-field-help' });
        status.setAttribute('role', 'status');
        value.type = 'hidden';
        root.append(chips, search, status, results);

        const sync = () => {
            value.value = chosen.map((item) => item.id).join(',');
            chips.replaceChildren(...chosen.map((item) => {
                const remove = el('button', { type: 'button', textContent: '×' });
                remove.setAttribute('aria-label', `Remover ${item.label}`);
                remove.addEventListener('click', () => { chosen = chosen.filter((other) => other.id !== item.id); sync(); search.focus(); });
                return el('li', {}, ...face(item), remove);
            }));
        };
        const close = () => { results.hidden = true; parent = 0; status.textContent = ''; };
        const load = async (append = false) => {
            const current = ++request;
            page = append ? page + 1 : 1;
            status.textContent = 'Buscando…';
            const url = new URL(config.search, window.location.origin);
            Object.entries({ type, q: parent ? '' : search.value, page, parent }).forEach(([key, v]) => url.searchParams.set(key, v));
            let data;
            try {
                const response = await fetch(url, { headers: { 'X-WP-Nonce': config.nonce }, credentials: 'same-origin' });
                if (!response.ok) throw new Error(response.status);
                data = await response.json();
            } catch (error) {
                if (current === request) status.textContent = 'Não foi possível buscar. Tente novamente.';
                return;
            }
            if (current !== request) return;
            if (!append) results.replaceChildren();
            results.querySelector('.agce-more')?.remove();
            if (parent && !append) {
                const back = el('button', { type: 'button', className: 'agce-back', textContent: '← Voltar aos produtos' });
                back.addEventListener('click', () => { parent = 0; load(); });
                results.append(back);
            }
            data.items.forEach((item) => {
                const picked = chosen.some((other) => other.id === item.id);
                const option = el('button', { type: 'button', className: 'agce-option', disabled: picked }, ...face(item));
                if (item.drill) option.append(el('span', { textContent: '›' }));
                option.addEventListener('click', () => {
                    if (item.drill) { parent = item.id; load(); return; }
                    chosen.push(item);
                    option.disabled = true;
                    sync();
                });
                results.append(option);
            });
            if (data.more) {
                const more = el('button', { type: 'button', className: 'agce-more', textContent: 'Carregar mais' });
                more.addEventListener('click', () => load(true));
                results.append(more);
            }
            results.hidden = false;
            status.textContent = data.items.length ? '' : 'Nenhum resultado.';
        };
        search.addEventListener('input', () => { clearTimeout(timer); parent = 0; timer = setTimeout(load, 300); });
        search.addEventListener('focus', () => { if (results.hidden) load(); });
        search.addEventListener('keydown', (event) => { if (event.key === 'Enter') event.preventDefault(); });
        root.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !results.hidden) { event.preventDefault(); close(); } });
        document.addEventListener('pointerdown', (event) => { if (!root.contains(event.target)) close(); });
        sync();
    });

    let sequence = 0;
    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-agce-preview]');
        const api = window.ModalAPI;
        if (!link || !api) return; // Sem a Modal API o link abre em nova aba.
        event.preventDefault();
        const id = `agce-preview-${++sequence}`;
        api.create({ id, title: 'Prévia da campanha', body: '<span></span>', width: 'min(96vw, 1420px)' });
        const body = api.getModal(id)[0].querySelector('.modal-api-body');
        const frame = el('iframe', { src: link.href, title: 'Prévia da campanha na loja', className: 'agce-preview-frame' });
        const sizes = el('div', { className: 'agce-preview-sizes' });
        [375, 768, 1366].forEach((width) => {
            const button = el('button', { type: 'button', className: 'ap-button ap-secondary', textContent: `${width} px` });
            button.addEventListener('click', () => {
                frame.style.width = `${width}px`;
                sizes.querySelectorAll('button').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
            });
            sizes.append(button);
        });
        body.replaceChildren(sizes, el('p', { className: 'ap-field-help', textContent: 'Visível só para administradores; não conta métricas. Salve antes de pré-visualizar.' }), el('div', { className: 'agce-preview-scroll' }, frame));
        sizes.querySelector('button').click();
    });
})();
