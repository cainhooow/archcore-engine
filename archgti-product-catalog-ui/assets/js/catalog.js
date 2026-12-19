/* ArchGTi/Cainhooow: progressive enhancement only. Queries, cart requests and calculations remain with their owners. */
(() => {
    'use strict';
    const set = (el, key, value) => { if (el.getAttribute(key) !== String(value)) el.setAttribute(key, String(value)); };
    const states = new WeakMap();
    const mobile = window.matchMedia('(max-width: 900px)');
    let feedbackId = 0;
    let scheduled = false;

    function syncForm(form) {
        let status = form.querySelector('.archgti-variation-feedback');
        if (!status) {
            status = document.createElement('p');
            status.className = 'archgti-variation-feedback';
            status.id = `archgti-variation-feedback-${++feedbackId}`;
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            const table = form.querySelector('.variations');
            if (table) table.after(status); else form.append(status);
        }
        const selects = [...form.querySelectorAll('.variations select')];
        const complete = selects.length > 0 && selects.every(select => select.value);
        const variation = states.get(form);
        const selectedId = Number(form.querySelector('[name=variation_id]')?.value || 0);
        const productUnavailable = !!form.parentElement.querySelector('.archgti-product-stock');
        const available = !productUnavailable && complete && selectedId > 0 && variation && variation.is_in_stock && variation.is_purchasable && variation.variation_is_visible !== false;
        const text = productUnavailable ? 'Este produto está indisponível no momento.' : !complete ? 'Selecione as opções para continuar.' : available ? 'Opções selecionadas. Confira a quantidade e adicione ao carrinho.' : 'Esta combinação está indisponível. Escolha outra opção.';
        if (status.textContent !== text) status.textContent = text;
        form.querySelectorAll('.animated-add-to-cart-button').forEach(button => {
            // Mirror WooCommerce's resolved variation, including unavailable combinations.
            // Never choose a variation, invent stock or call an add-to-cart endpoint here.
            button.disabled = !available;
            button.classList.toggle('disabled', !available);
            set(button, 'aria-disabled', !available);
            set(button, 'aria-describedby', status.id);
            set(button, 'aria-busy', button.classList.contains('loading') || button.classList.contains('adding'));
        });
        syncSwatches(form);
    }

    function syncSwatches(form) {
        const selects = [...form.querySelectorAll('.variations select')];
        let variants = null;
        try { const data = JSON.parse(form.dataset.product_variations || 'null'); if (Array.isArray(data)) variants = data; } catch (_) {}
        form.querySelectorAll('.cfvsw-swatches-option').forEach(option => {
            let disabled = option.classList.contains('cfvsw-swatches-disabled') || option.classList.contains('cfvsw-swatches-out-of-stock');
            const attr = option.closest('[swatches-attr]')?.getAttribute('swatches-attr');
            if (variants && attr) {
                // Reflect the stock data already supplied by WooCommerce, including wildcards.
                disabled = !variants.some(candidate => candidate.is_in_stock && candidate.is_purchasable && candidate.variation_is_active !== false &&
                    (!candidate.attributes[attr] || candidate.attributes[attr] === option.dataset.slug) && selects.every(select =>
                        select.name === attr || !select.value || !candidate.attributes[select.name] || candidate.attributes[select.name] === select.value));
            }
            set(option, 'role', 'button');
            set(option, 'tabindex', '0');
            set(option, 'aria-pressed', option.classList.contains('cfvsw-selected-swatch'));
            set(option, 'aria-disabled', disabled);
            const title = option.dataset.title || option.textContent.trim();
            set(option, 'aria-label', disabled ? `${title} — indisponível` : title);
            if (!option.dataset.archgtiKeyboard) {
                option.dataset.archgtiKeyboard = 'true';
                option.addEventListener('click', event => {
                    if (option.getAttribute('aria-disabled') === 'true') { event.preventDefault(); event.stopImmediatePropagation(); }
                }, true);
                option.addEventListener('keydown', event => {
                    if (event.key === 'Enter' || event.key === ' ') {
                        event.preventDefault();
                        if (option.getAttribute('aria-disabled') !== 'true') option.click();
                    }
                });
            }
        });
    }

    function nativeLayout() {
        const filters = document.querySelector('body.archgti-catalog main.site-main > .archgti-native-filters');
        if (!filters) return;
        const main = filters.parentElement;
        const layout = document.createElement('div');
        layout.className = 'archgti-native-layout';
        const results = document.createElement('div');
        results.className = 'archgti-native-results';
        // Move the existing nodes and their handlers, without rebuilding forms or lists.
        let next = filters.nextSibling;
        while (next) { const current = next; next = next.nextSibling; results.append(current); }
        main.insertBefore(layout, filters);
        layout.append(filters, results);
    }

    function enhance() {
        scheduled = false;
        nativeLayout();
        document.querySelectorAll('.archgti-filters').forEach(details => {
            if (details.dataset.archgtiReady) return;
            details.dataset.archgtiReady = 'true';
            details.open = !mobile.matches;
        });
        document.querySelectorAll('.archgti-product-document form.variations_form').forEach(syncForm);
        document.querySelectorAll('.archgti-card-native .variations_form').forEach(syncSwatches);
        document.querySelectorAll('.archgti-product-document .flex-control-thumbs img').forEach((thumb, index) => {
            set(thumb, 'role', 'button');
            set(thumb, 'tabindex', '0');
            set(thumb, 'aria-label', `Ver imagem ${index + 1} do produto`);
            set(thumb, 'aria-pressed', thumb.classList.contains('flex-active'));
            if (thumb.dataset.archgtiKeyboard) return;
            thumb.dataset.archgtiKeyboard = 'true';
            thumb.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); thumb.click(); }
            });
        });
        document.querySelectorAll('.archgti-product-document #inputCep').forEach(input => {
            set(input, 'aria-label', 'CEP para simular o frete');
            set(input, 'autocomplete', 'postal-code');
            set(input, 'inputmode', 'numeric');
        });
        document.querySelectorAll('.archgti-product-document .qty-manage-button').forEach(button => {
            set(button, 'aria-label', button.id.includes('increment') ? 'Aumentar quantidade' : 'Diminuir quantidade');
            const symbol = button.id.includes('increment') ? '+' : '−';
            if (button.textContent !== symbol) button.textContent = symbol;
        });
        document.querySelectorAll('.archgti-product-document .containerCalculator .resultado-frete').forEach(node => { set(node, 'role', 'status'); set(node, 'aria-live', 'polite'); });
        document.querySelectorAll('.archgti-product-document #calcular-frete-loader').forEach(node => { set(node, 'role', 'status'); set(node, 'aria-label', 'Calculando opções de frete'); });
        document.querySelectorAll('.archgti-product-document #calcular-frete-loader img').forEach(node => { set(node, 'alt', ''); });
        document.querySelectorAll('.archgti-card-wishlist .tinvwl_add_to_wishlist_button').forEach(button => {
            if (!button.getAttribute('aria-label')) set(button, 'aria-label', `Adicionar à lista de desejos: ${button.closest('.archgti-card')?.querySelector('.archgti-card-title')?.textContent.trim() || 'produto'}`);
        });
        document.querySelectorAll('.archgti-wishlist .product-remove button').forEach(button => {
            const name = button.closest('.wishlist_item')?.querySelector('.product-name')?.textContent.trim() || 'produto';
            set(button, 'aria-label', `Remover ${name} dos favoritos`);
        });
        document.querySelectorAll('.archgti-product-document .cart-feedback').forEach(node => set(node, 'role', 'status'));
        document.querySelectorAll('.archgti-product-document .animated-add-to-cart-button').forEach(button => {
            set(button, 'aria-busy', button.classList.contains('loading') || button.classList.contains('adding'));
        });
    }
    function schedule() { if (!scheduled) { scheduled = true; window.requestAnimationFrame(enhance); } }
    function init() {
        enhance();
        // Observe new AJAX cards and native gallery/swatch state; never observe our own ARIA writes.
        new MutationObserver(records => {
            if (records.some(record => record.type === 'childList' || record.target.matches('.cfvsw-swatches-option,.flex-control-thumbs img,.animated-add-to-cart-button'))) schedule();
        }).observe(document.body, {subtree:true, childList:true, attributes:true, attributeFilter:['class']});
        mobile.addEventListener('change', () => { document.querySelectorAll('.archgti-filters').forEach(details => { details.open = !mobile.matches; }); });
        if (window.jQuery) {
            const $ = window.jQuery;
            // The header strips price markup for its compact list. Restore the original WooCommerce
            // del/ins hierarchy from that same response, allowing only inert price formatting tags.
            $(document).ajaxSuccess((event, xhr, settings, response) => {
                const params = typeof settings.data === 'string' ? new URLSearchParams(settings.data) : null;
                const action = params ? params.get('action') : settings.data?.action;
                if (action !== 'search_products' || !response?.success || !Array.isArray(response.data)) return;
                document.querySelectorAll('#search-modal .search-result-item').forEach(row => {
                    const item = response.data[Number(row.dataset.index)];
                    const meta = row.querySelector('.search-result-meta');
                    if (!meta || item?.type !== 'product' || typeof item.price !== 'string') return;
                    const source = new DOMParser().parseFromString(item.price, 'text/html');
                    const copy = node => {
                        if (node.nodeType === Node.TEXT_NODE) return document.createTextNode(node.textContent);
                        if (node.nodeType !== Node.ELEMENT_NODE) return document.createTextNode('');
                        const target = document.createElement(['SPAN','DEL','INS','BDI'].includes(node.tagName) ? node.tagName.toLowerCase() : 'span');
                        if (/^[a-zA-Z0-9_ -]*$/.test(node.className)) target.className = node.className;
                        if (node.getAttribute('aria-hidden') === 'true') target.setAttribute('aria-hidden','true');
                        target.append(...[...node.childNodes].map(copy));
                        return target;
                    };
                    meta.replaceChildren(...[...source.body.childNodes].map(copy));
                });
            });
            $(document).on('found_variation.archgtiCatalog', '.archgti-product-document form.variations_form', function(event, variation) {
                states.set(this, variation);
                schedule();
            });
            $(document).on('reset_data.archgtiCatalog hide_variation.archgtiCatalog', '.archgti-product-document form.variations_form', function() { states.delete(this); schedule(); });
            $(document).on('woocommerce_variation_has_changed.archgtiCatalog', '.archgti-product-document form.variations_form', schedule);
            $(document.body).on('updated_wc_div.archgtiCatalog added_to_cart.archgtiCatalog wc_fragments_refreshed.archgtiCatalog', schedule);
            // The native variation script may have resolved defaults before this script loaded.
            $('.archgti-product-document form.variations_form').trigger('check_variations');
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true}); else init();
})();
