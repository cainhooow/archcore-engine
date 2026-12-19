/**
 * Algoritmo de recomendação de produtos pós adicionar ao carrinho
 * CreatedBy: Cainhooow
 * With: KairosDev
 */
(function ($) {
    'use strict';

    function escapeHTML(value) {
        const span = document.createElement('span');
        span.textContent = value == null ? '' : String(value);
        return span.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function safeURL(value) {
        try {
            const url = new URL(String(value), document.baseURI);
            return /^(https?:)$/.test(url.protocol) ? escapeHTML(url.href) : '';
        } catch (error) {
            return '';
        }
    }

    const WooUpsellModal = {
        modalId: 'woo-upsell-modal',
        currentProductId: null,
        addedProducts: [],

        init: function () {
            this.bindEvents();
        },

        bindEvents: function () {
            const self = this;

            $(document).on('submit', 'form.cart', function (e) {
                if (!$('body').hasClass('single-product') || e.isDefaultPrevented()) {
                    return true;
                }

                const $form = $(this);
                const $product = $form.closest('.product');
                const isVariable = $product.hasClass('product-type-variable');
                if ((!$product.hasClass('product-type-simple') && !isVariable) ||
                    (!isVariable && $form.find('[name^="attribute_"]').length) ||
                    $form.find('input[type="file"]').length ||
                    $form.find('[name]').filter(function () {
                        return !/^(add-to-cart|product_id|variation_id|quantity|attribute_.+)$/.test(this.name);
                    }).length) {
                    return true;
                }

                const variationId = $form.find('input[name="variation_id"]').val() || 0;
                if (isVariable && !Number(variationId)) {
                    return true;
                }

                e.preventDefault();
                e.stopPropagation();

                const $button = $form.find('button[type="submit"]');
                if ($button.prop('disabled')) {
                    return false;
                }

                $button.prop('disabled', true).addClass('loading');

                const productId = $form.find('input[name="product_id"]').val() ||
                    $form.find('button[name="add-to-cart"]').val();

                const quantity = $form.find('input[name="quantity"]').val() || 1;
                const variation = {};
                $form.find('select[name^="attribute_"], input[name^="attribute_"]:checked').each(function () {
                    const $field = $(this);
                    variation[$field.attr('name')] = $field.val();
                });

                $.ajax({
                    url: wooUpsellModal.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'add_product_show_modal',
                        nonce: wooUpsellModal.nonce,
                        product_id: productId,
                        quantity: quantity,
                        variation_id: variationId,
                        variation: variation
                    },
                    success: function (response) {
                        $button.prop('disabled', false).removeClass('loading');

                        if (response && response.fragments) {
                            $.each(response.fragments, function (key, value) {
                                $(key).replaceWith(value);
                            });

                            $(document.body).trigger('added_to_cart', [response.fragments, response.cart_hash, $button]);

                            self.currentProductId = productId;
                            self.openModal(productId);
                        } else {
                            let errorMsg = 'Erro ao adicionar produto';

                            if (response && response.data && response.data.message) {
                                errorMsg = response.data.message;
                            } else if (response && response.message) {
                                errorMsg = response.message;
                            }

                            alert(errorMsg);
                        }
                    },
                    error: function (xhr, status, error) {
                        $button.prop('disabled', false).removeClass('loading');
                        alert('Erro ao adicionar produto ao carrinho');
                    }
                });

                return false;
            });
        },

        openModal: function (productId) {
            const self = this;

            ModalAPI.create({
                id: this.modalId,
                title: wooUpsellModal.i18n.title,
                body: this.getLoadingHTML(),
                footer: this.getFooterHTML(),
                width: '800px',
                showClose: true,
                onOpen: function () {
                    ModalAPI.getModal(self.modalId).find('.upsell-continue-shopping')
                        .off('click.upsell').on('click.upsell', function () { ModalAPI.close(self.modalId); });
                    self.loadMatchingProducts(productId);
                }
            });
        },

        getLoadingHTML: function () {
            return `
                <div class="upsell-loading">
                    <div class="upsell-loading-spinner"></div>
                    <p>${escapeHTML(wooUpsellModal.i18n.loading)}</p>
                </div>
            `;
        },

        getFooterHTML: function () {
            return `
                <div class="upsell-modal-footer-actions">
                    <button type="button" class="upsell-continue-shopping">
                        ${escapeHTML(wooUpsellModal.i18n.continue)}
                    </button>
                    <a href="${safeURL(wooUpsellModal.cart_url)}" class="upsell-view-cart">
                        ${escapeHTML(wooUpsellModal.i18n.view_cart)}
                    </a>
                </div>
            `;
        },

        loadMatchingProducts: function (productId) {
            const self = this;

            $.ajax({
                url: wooUpsellModal.ajax_url,
                type: 'POST',
                data: {
                    action: 'get_matching_products',
                    nonce: wooUpsellModal.nonce,
                    product_id: productId
                },
                success: function (response) {
                    if (response.success && response.data && response.data.products) {
                        self.renderProducts(response.data.products);
                    } else {
                        const errorMsg = (response.data && response.data.message) || wooUpsellModal.i18n.error;
                        self.renderError(errorMsg);
                    }
                },
                error: function () {
                    self.renderError(wooUpsellModal.i18n.error);
                }
            });
        },

        renderProducts: function (products) {
            if (!products || products.length === 0) {
                this.renderError('Nenhum produto encontrado');
                return;
            }

            let html = `
                <div class="upsell-modal-content">
                    <p class="upsell-modal-subtitle">${escapeHTML(wooUpsellModal.i18n.subtitle)}</p>
                    <div class="upsell-products-grid">
            `;

            products.forEach(product => {
                html += this.getProductCardHTML(product);
            });

            html += `
                    </div>
                </div>
            `;

            ModalAPI.update(this.modalId, { body: html });
            this.bindProductEvents();
        },

        getProductCardHTML: function (product) {
            const isAdded = this.addedProducts.includes(product.id);

            let buttonHTML = '';
            if (product.type !== 'simple') {
                buttonHTML = `
                    <a href="${safeURL(product.url)}" class="upsell-add-to-cart upsell-select-options">
                        Ver opções
                    </a>
                `;
            } else {
                const buttonText = isAdded ? wooUpsellModal.i18n.added : wooUpsellModal.i18n.add_to_cart;
                const buttonClass = isAdded ? 'added' : '';
                buttonHTML = `
                    <button class="upsell-add-to-cart ${buttonClass}" 
                            data-product-id="${escapeHTML(product.id)}"
                            ${isAdded ? 'disabled' : ''}>
                        ${escapeHTML(buttonText)}
                    </button>
                `;
            }

            return `
                <div class="upsell-product-card" data-product-id="${escapeHTML(product.id)}">
                    ${product.image ? `<img src="${safeURL(product.image)}" alt="${escapeHTML(product.name)}" class="upsell-product-image">` : ''}
                    <h4 class="upsell-product-name">${escapeHTML(product.name)}</h4>
                    <div class="upsell-product-price">${product.price}</div>
                    <div class="upsell-product-actions">
                        ${buttonHTML} <a href="${safeURL(product.url)}" class="upsell-view-product" title="Ver detalhes">
                            <svg width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                                <path d="M8 4.754a3.246 3.246 0 1 0 0 6.492 3.246 3.246 0 0 0 0-6.492zM5.754 8a2.246 2.246 0 1 1 4.492 0 2.246 2.246 0 0 1-4.492 0z"/>
                                <path d="M8 2C4.5 2 1.5 4.5 0 8c1.5 3.5 4.5 6 8 6s6.5-2.5 8-6c-1.5-3.5-4.5-6-8-6zm0 10.5c-2.5 0-4.5-1.5-6-4.5 1.5-3 3.5-4.5 6-4.5s4.5 1.5 6 4.5c-1.5 3-3.5 4.5-6 4.5z"/>
                            </svg>
                        </a>
                    </div>
                </div>
            `;
        },

        renderError: function (message) {
            const paragraph = document.createElement('p');
            paragraph.textContent = '⚠️ ' + message;
            const html = `
                <div class="upsell-error">
                    ${paragraph.outerHTML}
                </div>
            `;

            ModalAPI.update(this.modalId, { body: html });
        },

        bindProductEvents: function () {
            const self = this;

            $('button.upsell-add-to-cart').off('click').on('click', function (e) {
                e.preventDefault();
                e.stopPropagation();

                const $button = $(this);
                const productId = $button.data('product-id');

                if ($button.hasClass('added') || $button.prop('disabled')) {
                    return;
                }

                self.addToCart($button, productId);
            });

            $('.upsell-view-product').on('click', function (e) {
                e.stopPropagation();
            });

            $('.upsell-product-card').off('click').on('click', function (e) {
                if (!$(e.target).closest('.upsell-product-actions').length) {
                    const url = $(this).find('.upsell-view-product').attr('href');
                    if (url) {
                        window.location.href = url;
                    }
                }
            });
        },

        addToCart: function ($button, productId) {
            const self = this;

            $button.addClass('adding').prop('disabled', true);

            $.ajax({
                url: wooUpsellModal.ajax_url,
                type: 'POST',
                data: {
                    action: 'add_to_cart_from_modal',
                    nonce: wooUpsellModal.nonce,
                    product_id: productId,
                    quantity: 1
                },
                success: function (response) {
                    if (response.success) {
                        self.addedProducts.push(productId);

                        $button.removeClass('adding')
                            .addClass('added')
                            .text(wooUpsellModal.i18n.added);

                        $(document.body).trigger('wc_fragment_refresh');

                        setTimeout(function () {
                            $button.removeClass('adding');
                        }, 300);
                    } else {
                        const errorMsg = (response.data && response.data.message) || 'Erro ao adicionar produto';
                        alert(errorMsg);
                        $button.removeClass('adding').prop('disabled', false);
                    }
                },
                error: function () {
                    alert('Erro ao adicionar produto ao carrinho');
                    $button.removeClass('adding').prop('disabled', false);
                }
            });
        }
    };

    $(document).ready(function () {
        if ($('body').hasClass('single-product')) {
            WooUpsellModal.init();
        }

        window.WooUpsellModal = WooUpsellModal;
    });

})(jQuery);
/**
 * Algoritmo de recomendação de produtos pós adicionar ao carrinho
 * CreatedBy: Cainhooow
 * With: KairosDev
*/
