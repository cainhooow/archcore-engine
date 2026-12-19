<?php
/** Native loop card. WooCommerce content-product.php 9.4.0; all five extension hooks retained. */
defined('ABSPATH') || exit;
global $product;
if (!$product instanceof WC_Product || !$product->is_visible()) return;
?>
<li <?php wc_product_class('archgti-card-native wp-dark-mode-ignore', $product); ?>>
    <?php
    do_action('woocommerce_before_shop_loop_item');
    do_action('woocommerce_before_shop_loop_item_title');
    do_action('woocommerce_shop_loop_item_title');
    do_action('woocommerce_after_shop_loop_item_title');
    do_action('woocommerce_after_shop_loop_item');
    ?>
</li>
