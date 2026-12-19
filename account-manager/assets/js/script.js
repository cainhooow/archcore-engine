jQuery(document).ready(function ($) {
    if (window.casLegacyBound) return;
    window.casLegacyBound = true;
    // Delegação preserva formulários copiados pela Modal API e fragmentos AJAX.
    $(document).off('change.casStates', '.cas-address-form select[id$="_country"]')
        .on('change.casStates', '.cas-address-form select[id$="_country"]', function () {
        var $country = $(this);
        var $form = $country.closest('form');
        var type = this.id.indexOf('shipping_') === 0 ? 'shipping' : 'billing';
        var $state = $form.find('[name="' + type + '_state"]');
        if (!$state.length || !/^[A-Z]{2}$/.test(this.value)) return;
        var country = this.value;
        var pending = $form.data('casStatesRequest');
        if (pending) pending.abort();
        var $status = $form.find('.cas-states-status');
        if (!$status.length) $status = $('<p>', {class: 'cas-states-status', role: 'status', 'aria-live': 'polite'}).insertAfter($state);
        $status.text('Carregando estados...');
        var request = $.post(casAjax.url, {action: 'cas_get_states', country: country, address_type: type});
        $form.data('casStatesRequest', request);
        request.done(function (response) {
            if ($form.data('casStatesRequest') !== request || !$form[0].isConnected || $country.val() !== country) return;
            if (!response || !response.success || !response.data || !['input', 'select'].includes(response.data.type)
                || !response.data.options || typeof response.data.options !== 'object') {
                $status.text('Não foi possível carregar os estados. Selecione o país novamente.');
                return;
            }
            var attributes = {name: type + '_state', id: $state.attr('id') || type + '_state'};
            var $replacement = response.data.type === 'input'
                ? $('<input>', $.extend({type: 'text', placeholder: 'Estado'}, attributes))
                : $('<select>', attributes);
            if (response.data.type === 'select') {
                $replacement.append($('<option>', {value: '', text: 'Selecione um estado...'}));
                $.each(response.data.options, function (code, label) {
                    $replacement.append($('<option>', {value: code, text: label}));
                });
            }
            $replacement.prop('required', $state.prop('required'));
            $state.replaceWith($replacement);
            $status.text('');
        }).fail(function (xhr, status) {
            if (status !== 'abort' && $form[0].isConnected && $form.data('casStatesRequest') === request) {
                $status.text('Não foi possível carregar os estados. Selecione o país novamente.');
            }
        }).always(function () {
            if ($form.data('casStatesRequest') === request) $form.removeData('casStatesRequest');
        });
    });
    // Abrir modal (fecha outros antes)
    $(document).on("click", "[data-cas-modal]", function (e) {
        e.preventDefault();
        var modalId = $(this).data("cas-modal");

        // Fechar todos os modais primeiro
        $(".cas-modal").removeClass("cas-modal-show").hide();

        // Abrir o modal solicitado
        setTimeout(function () {
            $("#" + modalId).addClass("cas-modal-show").fadeIn();
            $("body").addClass("cas-modal-open");
        }, 150);
    });

    // Fechar modal
    $(document).on("click", ".cas-close, .cas-modal", function (e) {
        if (e.target === this) {
            $(".cas-modal").removeClass("cas-modal-show").fadeOut();
            $("body").removeClass("cas-modal-open");
        }
    });

    // Prevenir fechamento ao clicar no conteúdo
    $(document).on("click", ".cas-modal-content", function (e) {
        e.stopPropagation();
    });

    // ESC para fechar modal
    $(document).keyup(function (e) {
        if (e.keyCode === 27) {
            $(".cas-modal").removeClass("cas-modal-show").fadeOut();
            $("body").removeClass("cas-modal-open");
        }
    });
});
