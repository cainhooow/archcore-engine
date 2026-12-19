/**
 * SideCard MundoM
 * CreatedBy: Cainhooow
 * With: KairosDev
 */

jQuery(document).ready(function ($) {
    'use strict';

    const MundomCart = {
        elements: {
            trigger: $('#mundom-cart-trigger'),
            overlay: $('#mundom-cart-overlay'),
            menu: $('#mundom-sidecart-menu'),
            closeBtn: $('#close-cart-menu'),
            cartCount: $('.cart-count'),
            cartItems: $('#cart-items-list'),
            cartEmpty: $('#cart-empty'),
            cartFooter: $('#cart-footer'),
            cartTotal: $('#cart-total'),
            loading: $('#cart-loading'),
            continueBtn: $('#continue-shopping'),
            viewCartBtn: $('#view-cart'),
            checkoutBtn: $('#checkout')
        },

        state: null,
        pendingRead: null,
        mutating: false,

        // The uncached same-origin read establishes the WooCommerce guest session.
        read: function (bootstrap = false) {
            if (this.pendingRead) return this.pendingRead;
            this.pendingRead = Promise.resolve($.ajax({
                url: mundom_ajax.ajax_url,
                type: 'POST',
                data: { action: bootstrap ? 'mundom_cart_session' : 'mundom_get_cart_data', nonce: this.state ? this.state.nonce : '' }
            })).then(response => {
                if (!response || !response.success) throw new Error('Carrinho indisponível.');
                this.state = response.data;
                return response;
            }).finally(() => { this.pendingRead = null; });
            return this.pendingRead;
        },

        request: function (options) {
            if (this.mutating) {
                if (options.error) options.error({});
                if (options.complete) options.complete();
                return;
            }
            this.mutating = true;
            const ready = this.state ? (this.pendingRead || Promise.resolve()) : this.read(true);
            ready.then(() => {
                const bytes = new Uint8Array(16);
                window.crypto.getRandomValues(bytes);
                const data = Object.assign({}, options.data, {
                    nonce: this.state.nonce,
                    cart_hash: this.state.cart_hash,
                    cart_revision: this.state.cart_revision,
                    request_id: Array.from(bytes, value => value.toString(16).padStart(2, '0')).join('')
                });
                return Promise.resolve($.ajax({ url: mundom_ajax.ajax_url, type: 'POST', data: data }));
            }).then(response => {
                if (response && response.success) {
                    this.state = response.data;
                    Object.entries(response.data.fragments || {}).forEach(([selector, html]) => $(selector).replaceWith(html));
                    // Keep WooCommerce's existing fragment cache coherent without a refresh request.
                    if (window.wc_cart_fragments_params) {
                        try {
                            const params = window.wc_cart_fragments_params;
                            sessionStorage.setItem(params.fragment_name, JSON.stringify(response.data.fragments));
                            sessionStorage.setItem(params.cart_hash_key, response.data.cart_hash);
                            localStorage.setItem(params.cart_hash_key, response.data.cart_hash);
                            if (!sessionStorage.getItem('wc_cart_created')) sessionStorage.setItem('wc_cart_created', Date.now());
                        } catch (error) { /* Storage may be disabled by the browser. */ }
                    }
                    $(document.body).trigger('wc_fragments_loaded');
                }
                if (options.success) options.success(response);
            }).catch(error => {
                // A conflict must be re-read, never retried as a second mutation.
                this.state = null;
                if (options.error) options.error(error);
            }).finally(() => {
                this.mutating = false;
                if (options.complete) options.complete();
            });
        },

        init: function () {
            this.bindEvents();
            this.updateCartCount(parseInt(mundom_ajax.cart_count, 10) || 0);
            this.observeCartChanges();
            this.syncCount();
            // Voltar pelo histórico restaura a página antiga, com a contagem antiga.
            window.addEventListener('pageshow', event => { if (event.persisted) this.syncCount(); });
        },

        // Páginas em cache trazem a contagem de quem as gerou: com itens na sessão, ler a real.
        syncCount: function () {
            const hasCart = /(?:^|;\s*)woocommerce_items_in_cart=1/.test(document.cookie);
            if (!hasCart && !parseInt($('#mundom-cart-trigger .cart-count').first().text(), 10)) return;
            this.read(true).then(response => this.updateCartCount(response.data.count)).catch(() => {});
        },

        bindEvents: function () {
            this.elements.trigger.on('click', this.openMenu.bind(this));
            this.elements.closeBtn.on('click', this.closeMenu.bind(this));
            this.elements.overlay.on('click', this.closeMenu.bind(this));

            this.elements.continueBtn.on('click', this.closeMenu.bind(this));
            this.elements.viewCartBtn.on('click', () => window.location.href = mundom_ajax.cart_url);
            this.elements.checkoutBtn.on('click', () => window.location.href = mundom_ajax.checkout_url);

            $(document).on('keydown', (e) => {
                if (e.key === 'Escape') this.closeMenu();
            });

            this.elements.cartItems.on('click', '.quantity-btn', this.handleQuantityChange.bind(this));
            this.elements.cartItems.on('click', '.remove-btn', this.handleRemoveItem.bind(this));
            this.elements.cartItems.on('change', '.quantity-input', this.handleQuantityInput.bind(this));
        },

        openMenu: function () {
            this.elements.overlay.addClass('active');
            this.elements.menu.addClass('active');
            $('body').addClass('mundom-cart-open');
            this.loadCartData();
        },

        closeMenu: function () {
            this.elements.overlay.removeClass('active');
            this.elements.menu.removeClass('active');
            $('body').removeClass('mundom-cart-open');
        },

        loadCartData: function () {
            this.showLoading();

            this.read(!this.state).then(response => {
                this.updateCartDisplay(response.data);
            }).catch(() => {
                this.restoreCartAfterError('Erro ao carregar dados do carrinho.');
            });
        },

        restoreCartAfterError: function (message) {
            this.hideLoading();
            const hasItems = this.elements.cartItems.children().length > 0;
            this.elements.cartItems.parent().toggle(hasItems);
            this.elements.cartFooter.toggle(hasItems);
            this.elements.cartEmpty.toggle(!hasItems);
            this.showNotification(message || 'Erro ao carregar dados do carrinho.', 'error');
        },

        updateCartDisplay: function (data) {
            this.state = data;
            this.hideLoading();
            this.updateCartCount(data.count);

            if (data.is_empty) {
                this.showEmptyCart();
            } else {
                this.showCartItems(data);
            }
        },

        showLoading: function () {
            this.elements.loading.show();
            this.elements.cartEmpty.hide();
            this.elements.cartItems.parent().hide();
            this.elements.cartFooter.hide();
        },

        hideLoading: function () {
            this.elements.loading.hide();
        },

        showEmptyCart: function () {
            this.elements.cartEmpty.show();
            this.elements.cartItems.parent().hide();
            this.elements.cartFooter.hide();
            this.hideTrigger();
        },

        showCartItems: function (data) {
            this.elements.cartEmpty.hide();
            this.elements.cartItems.parent().show();
            this.elements.cartFooter.show();

            this.renderCartItems(data.items);
            this.elements.cartTotal.html(data.total);
            this.showTrigger();
        },

        renderCartItems: function (items) {
            const itemsHtml = items.map(item => this.createCartItemHtml(item)).join('');
            this.elements.cartItems.html(itemsHtml);
        },

        createCartItemHtml: function (item) {
            const escapeHtml = (value) => $('<div>').text(String(value == null ? '' : value)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;');
            const imageHtml = item.image ?
                `<img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.name)}" loading="lazy">` :
                '<div class="no-image"><i class="ri-image-line"></i></div>';

            const maxQuantity = Number(item.max_quantity);
            const hideQuantityControls = maxQuantity < 2;
            const quantityControlsClass = hideQuantityControls ? 'quantity-controls-hidden' : '';

            return `
                <div class="cart-item" data-key="${escapeHtml(item.key)}" data-max-quantity="${maxQuantity}">
                    <div class="cart-item-image">
                        ${imageHtml}
                    </div>
                    <div class="cart-item-info">
                        <h4 class="cart-item-name">${escapeHtml(item.name)}</h4>
                        <div class="cart-item-price">${item.price}</div>
                        <div class="cart-item-controls">
                            <div class="quantity-controls ${quantityControlsClass}" ${hideQuantityControls ? 'style="display: none;"' : ''}>
                                <button class="quantity-btn decrease" data-action="decrease" ${item.quantity <= 1 || hideQuantityControls ? 'disabled' : ''}>
                                    <i class="ri-subtract-line"></i>
                                </button>
                                <input type="number" class="quantity-input" value="${Number(item.quantity) || 1}" min="1" max="${maxQuantity}" readonly>
                                <button class="quantity-btn increase" data-action="increase" ${item.quantity >= maxQuantity || hideQuantityControls ? 'disabled' : ''}>
                                    <i class="ri-add-line"></i>
                                </button>
                            </div>
                            ${hideQuantityControls ? `<div class="quantity-display">Qtd: ${item.quantity}</div>` : ''}
                            <button class="remove-btn" title="Remover item">
                                <i class="ri-delete-bin-line"></i>
                            </button>
                        </div>
                    </div>
                </div>
            `;
        },

        handleQuantityChange: function (e) {
            e.preventDefault();
            const $btn = $(e.currentTarget);

            if (this.mutating || $btn.prop('disabled')) {
                return;
            }

            const $cartItem = $btn.closest('.cart-item');
            const $quantityInput = $cartItem.find('.quantity-input');
            const cartItemKey = $cartItem.data('key');
            const maxQuantity = $cartItem.data('max-quantity') || 9999;
            const action = $btn.data('action');
            let currentQuantity = parseInt($quantityInput.val());

            if (action === 'increase' && currentQuantity < maxQuantity) {
                currentQuantity++;
            } else if (action === 'decrease' && currentQuantity > 1) {
                currentQuantity--;
            } else {
                return;
            }

            this.updateCartItem(cartItemKey, currentQuantity, $cartItem);
        },

        handleQuantityInput: function (e) {
            if (this.mutating) return;
            const $input = $(e.currentTarget);
            const $cartItem = $input.closest('.cart-item');
            const cartItemKey = $cartItem.data('key');
            const maxQuantity = $cartItem.data('max-quantity') || 9999;
            let quantity = parseInt($input.val());

            if (isNaN(quantity) || quantity < 1) {
                quantity = 1;
            } else if (quantity > maxQuantity) {
                quantity = maxQuantity;
            }

            $input.val(quantity);
            this.updateCartItem(cartItemKey, quantity, $cartItem);
        },

        handleRemoveItem: function (e) {
            e.preventDefault();
            const $btn = $(e.currentTarget);
            const $cartItem = $btn.closest('.cart-item');
            const cartItemKey = $cartItem.data('key');

            if (this.mutating || $cartItem.hasClass('removing')) return;
            $cartItem.addClass('removing');

            setTimeout(() => {
                this.removeCartItem(cartItemKey);
            }, 400);
        },

        updateCartItem: function (cartItemKey, quantity, $cartItem) {
            if (this.mutating) return;
            $cartItem.css('opacity', '0.6');

            this.request({
                url: mundom_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'mundom_update_cart_item',
                    cart_item_key: cartItemKey,
                    quantity: quantity,
                    nonce: mundom_ajax.nonce
                },
                success: (response) => {
                    if (response && response.success) {
                        this.updateCartDisplay(response.data);
                        this.showUpdateFeedback($cartItem, 'success');
                    } else {
                        this.showUpdateFeedback($cartItem, 'error');
                    }
                },
                error: () => {
                    this.showUpdateFeedback($cartItem, 'error');
                    this.loadCartData();
                },
                complete: () => {
                    $cartItem.css('opacity', '1');
                }
            });
        },

        removeCartItem: function (cartItemKey) {
            this.request({
                url: mundom_ajax.ajax_url,
                type: 'POST',
                data: {
                    action: 'mundom_remove_cart_item',
                    cart_item_key: cartItemKey,
                    nonce: mundom_ajax.nonce
                },
                success: (response) => {
                    if (response && response.success) {
                        this.updateCartDisplay(response.data);
                        this.showNotification('Item removido do carrinho', 'success');
                    } else {
                        this.showNotification(response && response.data && response.data.message || 'Erro ao remover item', 'error');
                        this.loadCartData();
                    }
                },
                error: () => {
                    this.showNotification('Erro ao remover item', 'error');
                    this.loadCartData();
                }
            });
        },

        showUpdateFeedback: function ($cartItem, type) {
            const $feedback = $('<div class="update-feedback"></div>');
            $feedback.text(type === 'success' ? '✓' : '✗');
            $feedback.addClass(type);

            $cartItem.append($feedback);

            setTimeout(() => {
                $feedback.fadeOut(() => $feedback.remove());
            }, 1000);
        },

        showNotification: function (message, type = 'info') {
            const $notification = $('<div class="mundom-notification">').addClass(type);
            $notification.append($('<i>').addClass(`ri-${type === 'success' ? 'check' : 'error-warning'}-line`));
            $notification.append($('<span>').text(message));

            $('body').append($notification);

            setTimeout(() => {
                $notification.addClass('show');
            }, 100);

            setTimeout(() => {
                $notification.removeClass('show');
                setTimeout(() => $notification.remove(), 300);
            }, 3000);
        },

        updateCartCount: function (count) {
            // O WooCommerce substitui o span ao aplicar fragments; a referência anterior se solta do DOM.
            this.elements.cartCount = this.elements.trigger.find('.cart-count');
            this.elements.cartCount.text(count);

            if (count > 0) {
                this.showTrigger();
            } else {
                this.hideTrigger();
            }
        },

        showTrigger: function () {
            if (!this.elements.trigger.is(':visible')) {
                this.elements.trigger.show().addClass('bounceIn');
            }
        },

        hideTrigger: function () {
            this.elements.trigger.hide().removeClass('bounceIn');
        },

        observeCartChanges: function () {
            $(document.body).on('removed_from_cart updated_wc_div updated_cart_totals', () => { this.state = null; });

            $(document.body).on('wc_fragment_refresh wc_fragments_refreshed', () => { this.state = null; });
            $(document.body).on('wc_fragments_refreshed wc_fragments_loaded', () => {
                const fragmentCount = parseInt(this.elements.trigger.find('.cart-count').text(), 10) || 0;
                if (this.state && this.state.count !== fragmentCount) this.state = null;
                this.updateCartCount(fragmentCount);
            });

            $(document.body).on('added_to_cart', (event, fragments, cart_hash, button, data) => {
                if (data && data.items) {
                    this.updateCartDisplay(data);
                } else {
                    this.state = null;
                    if (this.elements.menu.hasClass('active')) this.loadCartData();
                }
                this.showNotification('Produto adicionado ao carrinho!', 'success');

                if (this.shouldAutoOpenCart()) {
                    setTimeout(() => this.openMenu(), 500);
                }
            });
        },
        // abrir carrinho automaticamente ao adicionar itens
        shouldAutoOpenCart: function () {
            return false;
        }
    };

    const notificationStyles = `
        <style>
            .mundom-notification {
                position: fixed;
                top: 20px;
                right: 20px;
                background: rgba(31, 32, 32, 0.95);
                backdrop-filter: blur(20px);
                color: white;
                padding: 1rem 1.5rem;
                border-radius: 8px;
                display: flex;
                align-items: center;
                gap: 0.5rem;
                z-index: 100000;
                transform: translateX(100%);
                transition: transform 0.3s ease;
                border-left: 3px solid #667eea;
            }

            .mundom-notification.success {
                border-left-color: #2ed573;
            }

            .mundom-notification.error {
                border-left-color: #ff4757;
            }

            .mundom-notification.show {
                transform: translateX(0);
            }

            .update-feedback {
                position: absolute;
                top: 50%;
                right: 1rem;
                transform: translateY(-50%);
                width: 24px;
                height: 24px;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-weight: bold;
                font-size: 14px;
            }

            .update-feedback.success {
                background: #2ed573;
                color: white;
            }

            .update-feedback.error {
                background: #ff4757;
                color: white;
            }

            body.mundom-cart-open {
                overflow: hidden;
            }

            .quantity-controls-hidden,
            .quantity-controls[style*="display: none"] {
                display: none !important;
            }

            .quantity-display {
                background: rgba(255, 255, 255, 0.1);
                padding: 0.5rem 1rem;
                border-radius: 8px;
                color: #fff;
                font-size: 0.9rem;
            }

            .quantity-btn:disabled {
                opacity: 0.3;
                cursor: not-allowed;
            }

            @media (max-width: 480px) {
                .mundom-notification {
                    top: 10px;
                    right: 10px;
                    left: 10px;
                    transform: translateY(-100%);
                }

                .mundom-notification.show {
                    transform: translateY(0);
                }
            }
        </style>
    `;

    $('head').append(notificationStyles);

    // Inicializar o carrinho
    MundomCart.init();

    // Expor para uso global se necessário
    window.MundomCart = MundomCart;
});
/**
 * SideCard MundoM
 * CreatedBy: Cainhooow
 * With: KairosDev
 */
