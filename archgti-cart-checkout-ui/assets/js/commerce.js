(function () {
    'use strict';
    // O mesmo arquivo pode ser solicitado pelo drawer e pela página: uma única inicialização.
    if (window.archgtiCommerceUI) return;
    window.archgtiCommerceUI = true;
    function enhanceQuantities() {
        document.querySelectorAll('.archgti-commerce-shell .woocommerce-cart-form input.qty').forEach(function (input) {
            if (input.closest('.archgti-quantity') || input.type === 'hidden') return;
            var control = document.createElement('div');
            control.className = 'archgti-quantity';
            input.parentNode.insertBefore(control, input);
            function button(label, direction, text) {
                var b = document.createElement('button');
                b.type = 'button'; b.textContent = text;
                b.setAttribute('aria-label', label);
                b.dataset.archgtiQuantity = direction;
                return b;
            }
            control.append(button('Diminuir quantidade', '-1', '−'), input, button('Aumentar quantidade', '1', '+'));
        });
    }
    function dockMobileUtilities() {
        var shell = document.querySelector('.archgti-commerce-shell');
        if (!shell) return;
        var whatsapp = document.querySelector('.e-contact-buttons.has-platform-whatsapp');
        var nodes = [document.getElementById('mundom-cart-trigger'), whatsapp ? whatsapp.closest('.elementor-location-floating_buttons') : null].filter(Boolean);
        if (!nodes.length) return;
        var dock = document.createElement('div');
        dock.className = 'archgti-commerce-utilities';
        dock.setAttribute('role', 'group');
        dock.setAttribute('aria-label', 'Carrinho e atendimento');
        shell.appendChild(dock);
        var origins = nodes.map(function (node) {
            var marker = document.createComment('archgti-utility-origin');
            node.parentNode.insertBefore(marker, node);
            return marker;
        });
        var mobile = window.matchMedia('(max-width: 999px)');
        function sync() {
            nodes.forEach(function (node, index) {
                if (mobile.matches) dock.appendChild(node);
                else if (origins[index].parentNode) origins[index].parentNode.insertBefore(node, origins[index].nextSibling);
            });
            dock.hidden = !mobile.matches;
        }
        if (mobile.addEventListener) mobile.addEventListener('change', sync);
        else mobile.addListener(sync);
        sync();
    }
    function init() {
        enhanceQuantities();
        dockMobileUtilities();
        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-archgti-quantity]');
            if (!button) return;
            var input = button.parentElement.querySelector('input.qty');
            var direction = Number(button.dataset.archgtiQuantity);
            if (direction < 0 && Number(input.value) <= Math.max(1, Number(input.min))) return;
            try { if (direction > 0) input.stepUp(); else input.stepDown(); } catch (error) { return; }
            input.dispatchEvent(new Event('input', {bubbles: true}));
            input.dispatchEvent(new Event('change', {bubbles: true}));
        });
        if (window.jQuery) window.jQuery(document.body).on('updated_wc_div wc_fragments_refreshed', enhanceQuantities);

        var trigger = document.getElementById('mundom-cart-trigger');
        if (trigger) {
            trigger.setAttribute('role', 'button'); trigger.setAttribute('tabindex', '0');
            trigger.setAttribute('aria-label', 'Abrir seu carrinho');
            trigger.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); trigger.click(); }
            });
        }
        var drawer = document.getElementById('mundom-sidecart-menu');
        if (!drawer) return;
        var close = drawer.querySelector('#close-cart-menu');
        drawer.classList.add('wp-dark-mode-ignore');
        drawer.setAttribute('role', 'dialog');
        drawer.setAttribute('aria-label', 'Seu carrinho');
        if (close) {
            close.setAttribute('role', 'button'); close.setAttribute('tabindex', '0');
            close.setAttribute('aria-label', 'Fechar carrinho');
            close.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); close.click(); }
            });
        }
        var previousFocus = null, wasOpen = false;
        function syncDrawer() {
            var open = drawer.classList.contains('active');
            if (trigger) { trigger.setAttribute('aria-controls', drawer.id); trigger.setAttribute('aria-expanded', open ? 'true' : 'false'); trigger.setAttribute('aria-haspopup', 'dialog'); }
            drawer.inert = !open;
            drawer.setAttribute('aria-hidden', String(!open));
            drawer.setAttribute('aria-modal', String(open));
            if (open && !wasOpen) { previousFocus = document.activeElement; if (close) close.focus(); }
            if (!open && wasOpen && previousFocus && previousFocus.isConnected) previousFocus.focus();
            wasOpen = open;
        }
        syncDrawer();
        new MutationObserver(syncDrawer).observe(drawer, {attributes: true, attributeFilter: ['class']});
        drawer.addEventListener('keydown', function (event) {
            if (event.key !== 'Tab' || !wasOpen) return;
            var items = Array.from(drawer.querySelectorAll('a[href],button:not([disabled]),input:not([disabled]),[tabindex="0"]')).filter(function (e) { return !!e.getClientRects().length; });
            if (!items.length) return;
            var first = items[0], last = items[items.length - 1];
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
}());
