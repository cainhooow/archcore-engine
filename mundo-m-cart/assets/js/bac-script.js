jQuery(document).ready(function ($) {
    var $btn = $(".animated-add-to-cart-button");
    var $form = $("form.variations_form");

    // Para produtos variáveis - habilita o botão quando uma variação é selecionada
    if ($form.length) {
        $form.on("found_variation", function (event, variation) {
            $btn.toggleClass("disabled", !variation.is_purchasable || !variation.is_in_stock).prop("disabled", !variation.is_purchasable || !variation.is_in_stock);
            $btn.data("variation-id", variation.variation_id);
            var selected = {};
            $form.find('[name^="attribute_"]').each(function () { selected[this.name] = $(this).val(); });
            $btn.data("variation", selected);
        });

        $form.on("reset_data", function () {
            $btn.addClass("disabled").prop("disabled", true);
            $btn.removeData("variation-id");
            $btn.removeData("variation");
        });
    }

    $btn.on("click", function (e) {
        e.preventDefault();

        var $thisBtn = $(this);

        if ($thisBtn.hasClass("adding") || $thisBtn.hasClass("success") || $thisBtn.hasClass("loading") || $thisBtn.hasClass("disabled")) {
            return;
        }

        var productId = $thisBtn.data("product-id");
        var productType = $thisBtn.data("product-type");
        var quantity = $thisBtn.closest("form.cart").find("input.qty").first().val() || 1;
        var variationId = $thisBtn.data("variation-id") || 0;
        var variation = $thisBtn.data("variation") || {};

        if (!window.MundomCart || window.MundomCart.mutating) return;
        $thisBtn.addClass("adding");

        setTimeout(function () {
            $thisBtn.removeClass("adding").addClass("loading");

            var ajaxData = {
                action: "animated_add_to_cart",
                product_id: productId,
                quantity: quantity,
                nonce: animatedCartButton.nonce
            };

            // Adiciona dados de variação se for produto variável
            if (productType === "variable" && variationId) {
                ajaxData.variation_id = variationId;
                ajaxData.variation = variation;
            }

            window.MundomCart.request({
                url: animatedCartButton.ajax_url,
                type: "POST",
                data: ajaxData,
                success: function (response) {
                    if (!response || !response.success) {
                        $thisBtn.removeClass("loading");
                        showFeedback(response && response.data && response.data.message ? response.data.message : "Não foi possível adicionar o produto.", "error");
                        return;
                    }
                    $thisBtn.removeClass("loading").addClass("success");
                    $thisBtn.find(".button-text").text("Adicionado!");

                    showFeedback(response.data.message, "success");

                    // Atualiza contador do carrinho
                    $(".cart-contents-count").text(response.data.cart_count);

                    // Trigger do WooCommerce para atualizar mini cart
                    $(document.body).trigger("added_to_cart", [response.data.fragments, response.data.cart_hash, $thisBtn, response.data]);

                    if (typeof window.WooUpsellModal !== 'undefined' && typeof window.WooUpsellModal.openModal === 'function') {
                        window.WooUpsellModal.openModal(productId);
                    }
                    setTimeout(function () {
                        $thisBtn.removeClass("success");
                        $thisBtn.find(".button-text").text("Adicionar ao Carrinho");
                    }, 2000);
                },
                error: function (xhr, status, error) {
                    $thisBtn.removeClass("loading");

                    var errorMsg = "Erro ao adicionar produto";
                    if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                        errorMsg = xhr.responseJSON.data.message;
                    }

                    showFeedback(errorMsg, "error");
                }
            });
        }, 600);
    });

    function showFeedback(message, type) {
        var $feedback = $(".cart-feedback");
        if (!$feedback.length) {
            $btn.after('<div class="cart-feedback"></div>');
            $feedback = $(".cart-feedback");
        }
        $feedback.text(message).addClass("show " + type);

        setTimeout(function () {
            $feedback.removeClass("show " + type);
        }, 3000);
    }
});
