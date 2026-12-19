(() => {
    'use strict';
    const holder = document.getElementById('agce-ga4-data');
    if (!holder) return;
    let data;
    try { data = JSON.parse(holder.textContent); } catch (e) { return; }
    window.dataLayer = window.dataLayer || [];
    function gtag() { window.dataLayer.push(arguments); }
    // Sem page_view: a visualização de página já é enviada pela tag existente.
    gtag('config', data.id, { send_page_view: !!window.agcoPageView });
    // Permissão dada com a página já aberta: o que aconteceu antes não é enviado.
    if (window.agcoLate) { data.events = []; data.list = data.list && { name: data.list.name, items: data.list.items, late: true }; data.checkout = null; }
    const send = (name, params) => gtag('event', name, Object.assign({}, params, { send_to: data.id }));
    const flush = () => {
        const match = document.cookie.match(/(?:^|; )agce_ga4=([^;]*)/);
        if (!match) return;
        document.cookie = 'agce_ga4=; Max-Age=0; Path=/';
        try { JSON.parse(decodeURIComponent(match[1])).forEach(([name, params]) => send(name, params)); } catch (e) { /* cookie inválido é descartado */ }
    };
    data.events.forEach(([name, params]) => send(name, params));
    flush();
    // Vitrines: itens vistos na página e produto escolhido.
    if (data.list) {
        const list = { item_list_name: data.list.name };
        const card = (el) => el.closest('[class*="post-"].type-product, li.product');
        const itemOf = (el) => { const match = el && el.className.match(/(?:^| )post-(\d+)(?: |$)/); return match && data.list.items[match[1]]; };
        const seen = [];
        document.querySelectorAll('.type-product[class*="post-"]').forEach((el) => {
            const item = itemOf(el);
            if (item && !seen.includes(item)) seen.push(item);
        });
        if (seen.length && !data.list.late) send('view_item_list', Object.assign({ items: seen.map((item, index) => Object.assign({ index }, item)) }, list));
        document.addEventListener('click', (event) => {
            if (!event.target.closest || !event.target.closest('a[href]') || event.target.closest('.add_to_cart_button')) return;
            const item = itemOf(card(event.target));
            if (item) send('select_item', Object.assign({ items: [item] }, list));
        }, true);
    }
    // Entrega e pagamento: uma vez por carregamento do checkout, só após ação do cliente.
    if (data.checkout) {
        const done = {};
        const chosen = (selector) => document.querySelector(selector + ':checked') || document.querySelector(selector + '[type="hidden"]');
        const once = (name, key, selector) => {
            const field = chosen(selector);
            if (done[name] || !field) return;
            done[name] = true;
            send(name, Object.assign({ [key]: field.value }, data.checkout));
        };
        const shipping = () => once('add_shipping_info', 'shipping_tier', 'input[name^="shipping_method"]');
        const payment = () => once('add_payment_info', 'payment_type', 'input[name="payment_method"]');
        document.addEventListener('change', (event) => {
            if (!event.isTrusted) return;
            const name = event.target.name || '';
            if (name.startsWith('shipping_method')) shipping();
            if (name === 'payment_method') { shipping(); payment(); }
        }, true); // captura: o checkout interrompe a propagação do change
        if (window.jQuery) window.jQuery('form.checkout').on('checkout_place_order', () => { shipping(); payment(); });
    }
    if (window.jQuery) window.jQuery(document.body).on('added_to_cart removed_from_cart wc_fragments_refreshed wc_fragments_loaded updated_wc_div updated_cart_totals applied_coupon applied_coupon_in_checkout updated_checkout', flush);
    // Eventos de campanha no vocabulário padrão do GA4.
    document.addEventListener('agce:campaign', (event) => {
        const names = { impression: 'view_promotion', click: 'select_promotion', copy: 'select_promotion' };
        const name = names[event.detail.metric];
        if (name) send(name, { promotion_id: String(event.detail.id), promotion_name: event.detail.name });
    });
    document.addEventListener('agce:lead', (event) => {
        // Sem e-mail nem outro dado pessoal: apenas o tipo de pedido.
        send('generate_lead', { lead_source: event.detail.types.join(',') });
        if (event.detail.types.includes('price')) send('price_watch', {});
        if (event.detail.types.some((type) => type === 'restock' || type === 'size')) send('restock_watch', {});
    });
})();
