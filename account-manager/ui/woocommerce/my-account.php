<?php
/** Apresentação da conta; mantém os dois hooks oficiais. Base WooCommerce @version 3.5.0. */
defined('ABSPATH') || exit;
do_action('woocommerce_account_navigation');
$has_custom_cards = is_wc_endpoint_url('edit-account') || is_wc_endpoint_url('edit-address') || is_wc_endpoint_url('orders');
$titles = array('downloads'=>'Seus arquivos','payment-methods'=>'Formas de pagamento','add-payment-method'=>'Adicionar forma de pagamento','view-order'=>'Detalhes do pedido','wishlist'=>'Lista de desejos');
$current = WC()->query->get_current_endpoint();
?>
<div class="woocommerce-MyAccount-content">
    <?php if (!$has_custom_cards): ?>
        <div class="cas-endpoint-heading"><p class="cas-eyebrow">MINHA CONTA</p><h1><?php echo esc_html($titles[$current] ?? 'Minha conta'); ?></h1></div>
        <section class="cas-card cas-generic-card">
    <?php endif; ?>
    <?php do_action('woocommerce_account_content'); ?>
    <?php if (!$has_custom_cards): ?></section><?php endif; ?>
</div>
