(() => {
    'use strict';
    const enhance = () => {
        document.querySelectorAll('.elementor-883 button[name="update_cart"]').forEach(button => {
            if (!button.textContent.trim()) button.textContent = 'Atualizar carrinho';
        });
        document.querySelectorAll('.elementor-883 .product-quantity input.qty[type="hidden"]').forEach(input => {
            if (!/^\d+$/.test(input.value)) return;
            let label = input.parentElement.querySelector('.mm-static-quantity');
            if (!label) {
                label = document.createElement('span');
                label.className = 'mm-static-quantity';
                input.parentElement.appendChild(label);
            }
            label.textContent = input.value;
        });
        document.querySelectorAll('.elementor-228 .flex-control-thumbs img').forEach((thumb, index) => {
            thumb.tabIndex = 0;
            thumb.setAttribute('role', 'button');
            thumb.setAttribute('aria-label', `Ver imagem ${index + 1} do produto`);
            if (thumb.dataset.mmKeyboardReady) return;
            thumb.dataset.mmKeyboardReady = 'true';
            thumb.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    thumb.click();
                }
            });
        });
        const recovery = document.querySelector('.elementor-1162 input[name="username_b"]');
        if (recovery) recovery.setAttribute('aria-label', 'E-mail ou nome de usuário');
        const freightCep = document.querySelector('.elementor-228 .containerCalculator #inputCep');
        if (freightCep) {
            freightCep.setAttribute('aria-label', 'CEP para simular o frete');
            freightCep.setAttribute('autocomplete', 'postal-code');
            freightCep.setAttribute('inputmode', 'numeric');

            const freightRoot = freightCep.closest('.containerCalculator');
            const freightLoader = freightRoot && freightRoot.querySelector('#calcular-frete-loader');
            if (freightLoader && !freightLoader.dataset.mmStateReady) {
                freightLoader.dataset.mmStateReady = 'true';
                freightLoader.setAttribute('role', 'status');
                freightLoader.setAttribute('aria-label', 'Calculando opções de frete');

                const syncFreightLoader = () => {
                    const digits = freightCep.value.replace(/\D/g, '');
                    const isValidCep = digits.length === 8;

                    freightLoader.classList.toggle('mm-freight-loading', isValidCep);
                    freightLoader.setAttribute('aria-hidden', String(!isValidCep));
                };

                freightCep.addEventListener('input', syncFreightLoader);
                freightCep.addEventListener('keyup', syncFreightLoader);

                // The shipping plugin writes display:inline styles when its request ends.
                // Remove our loading state as soon as it reports that the request finished.
                new MutationObserver(() => {
                    if (freightLoader.style.display === 'none') {
                        freightLoader.classList.remove('mm-freight-loading');
                        freightLoader.setAttribute('aria-hidden', 'true');
                    }
                }).observe(freightLoader, {attributes: true, attributeFilter: ['style']});

                syncFreightLoader();
            }
        }
        document.querySelectorAll('.elementor-228 .containerCalculator #calcular-frete-loader img').forEach(image => {
            image.setAttribute('alt', '');
            image.setAttribute('aria-hidden', 'true');
        });
        document.querySelectorAll('.elementor-228 .cfvsw-swatches-option').forEach(option => {
            option.tabIndex = 0;
            option.setAttribute('role', 'button');
            option.setAttribute('aria-label', option.dataset.title || option.textContent.trim());
            option.setAttribute('aria-pressed', String(option.classList.contains('cfvsw-selected-swatch')));
            if (option.dataset.mmKeyboardReady) return;
            option.dataset.mmKeyboardReady = 'true';
            option.addEventListener('keydown', event => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    option.click();
                }
            });
            option.addEventListener('click', () => setTimeout(enhance, 0));
        });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', enhance, {once: true});
    else enhance();
    window.addEventListener('load', enhance, {once: true});
    if (window.jQuery) window.jQuery(document.body).on('updated_wc_div updated_cart_totals found_variation reset_data', enhance);
})();
