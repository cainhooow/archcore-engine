<?php
/** Histórico compartilhado com o painel; preserva hooks do endpoint WooCommerce. Base @version 9.5.0. */
defined('ABSPATH') || exit;
?>
<div class="cas-endpoint-heading"><p class="cas-eyebrow">MINHA CONTA</p><h1>Seus pedidos</h1><p>Do primeiro clique à sua próxima entrega.</p></div>
<?php
do_action('woocommerce_before_account_orders', $has_orders);
echo do_shortcode('[account_orders page="' . max(1, absint($current_page)) . '"]');
do_action('woocommerce_after_account_orders', $has_orders);
