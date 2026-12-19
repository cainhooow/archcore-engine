<?php
/**
 * Erros do simulador de frete (CEP inexistente, tempo esgotado, falha do servidor) chegam pelo Modal API da loja,
 * não por alert() nativo. Sem Modal API na página, mantém o comportamento original do simulador.
 */
defined('ABSPATH') || exit;

add_action('wp_footer', static function (): void {
    if (!function_exists('is_product') || !is_product()) return;
    ?>
<script id="delirevey-simulator-modal">
document.addEventListener('wc_shipping_simulator:init', function (e) {
    var config = e.detail, original = config.hooks.errorHandler, id = 'delirevey-sim-error';
    config.hooks.errorHandler = function (message, data) {
        var api = window.ModalAPI;
        if (!api || !api.create) return original(message, data);
        var text = message || (config.errors && config.errors.unexpected) || 'Não foi possível calcular o frete agora. Tente novamente.';
        if (!api.getModal(id)[0]) api.create({ id: id, title: 'Não foi possível consultar o frete', body: '<p></p>', footer: '', width: '420px', showClose: true });
        api.getModal(id)[0].querySelector('.modal-api-body p').textContent = text;
        api.open(id);
        window.setTimeout(function () { api.focusModal(id); }, 250);
    };
});
</script>
    <?php
}, 30);
