jQuery(document).ready(function ($) {
    const HeaderCartIcon = {
        elements: {
            cartIcon: $('[data-cart-trigger], .mundom-header-cart'),
            cartBadge: $('.mundom-header-cart-count'),
            sideCartTrigger: $('#mundom-cart-trigger')
        },

        init: function () {
            this.bindEvents();
            this.syncWithSideCart();
        },

        bindEvents: function () {
            this.elements.cartIcon.on('click', (e) => {
                e.preventDefault();
                this.openSideCart();
            });
        },

        openSideCart: function () {
            window.location.href = 'https://mundomasculino12.com.br/cart/';
        },

        updateCartCount: function (count) {
            // WooCommerce pode substituir o fragmento do contador; atualiza a referência.
            this.elements.cartBadge = $('.mundom-header-cart-count');
            count = Number(count);
            if (!Number.isSafeInteger(count) || count < 0) return;
            if (this.elements.cartBadge.length && this.elements.cartBadge.toArray().every(el => el.textContent === String(count))) return;
            this.elements.cartBadge.text(count);

            if (count > 0) {
                this.elements.cartBadge.removeClass('empty').addClass('updated');
                this.elements.cartIcon.addClass('has-items');

                setTimeout(() => {
                    this.elements.cartBadge.removeClass('updated');
                }, 400);
            } else {
                this.elements.cartBadge.addClass('empty').removeClass('updated');
                this.elements.cartIcon.removeClass('has-items');
            }
        },

        syncWithSideCart: function () {
            const syncCount = () => {
                // WooCommerce fragments replace the badge node. Always read the
                // current badge under the side cart trigger.
                const countText = $('#mundom-cart-trigger .cart-count').first().text();
                const count = parseInt(countText, 10);
                if (!Number.isNaN(count)) {
                    this.updateCartCount(count);
                }
            };

            const trigger = document.getElementById('mundom-cart-trigger');
            if (trigger) {
                const observer = new MutationObserver(syncCount);
                observer.observe(trigger, {
                    childList: true,
                    characterData: true,
                    subtree: true
                });
            }

            $(document.body).on('wc_fragments_refreshed wc_fragments_loaded', syncCount);
        },

        addCartAnimation: function () {
            this.elements.cartIcon.addClass('cart-updated');

            setTimeout(() => {
                this.elements.cartIcon.removeClass('cart-updated');
            }, 600);
        }
    }

    const additionalStyles = `
        <style>
            .header-cart-icon.has-items svg {
                color: #667eea;
            }
            
            .header-cart-icon.cart-updated {
                animation: cartBounce 0.6s ease-in-out;
            }
            
            @keyframes cartBounce {
                0%, 100% { transform: translateY(0) scale(1); }
                25% { transform: translateY(-5px) scale(1.05); }
                50% { transform: translateY(-2px) scale(1.02); }
                75% { transform: translateY(-3px) scale(1.03); }
            }
            
            .cart-count-badge.pulse {
                animation: badgePulse 0.3s ease-in-out;
            }
            
            @keyframes badgePulse {
                0% { transform: scale(1); }
                50% { transform: scale(1.2); }
                100% { transform: scale(1); }
            }
        </style>
    `;

    $('head').append(additionalStyles);

    HeaderCartIcon.init();

    window.HeaderCartIcon = HeaderCartIcon;

    $(document).on('mundom_cart_updated', function (event, data) {
        if (data && typeof data.count !== 'undefined') {
            HeaderCartIcon.updateCartCount(data.count);
        }
    });
    // == SIDECART SYNC END ==
});
