<?php
/** Estado vazio. Preserva o hook WooCommerce e a navegação nativa. Base template @version 7.0.1. */
defined('ABSPATH') || exit;
ArchGTi_Cart_Checkout_UI::heading('cart');
?>
<section class="archgti-card archgti-empty-cart" aria-label="Carrinho vazio">
    <span class="archgti-empty-icon" aria-hidden="true"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M5 7h14l1 14H4L5 7Z"/><path d="M8 8V6a4 4 0 0 1 8 0v2"/></svg></span>
    <h2>Sua próxima escolha começa aqui</h2>
    <p>Seu carrinho ainda está vazio. Encontre algo que combine com você.</p>
    <div class="archgti-empty-native"><?php do_action('woocommerce_cart_is_empty'); ?></div>
    <?php
    $shop_url=apply_filters('woocommerce_return_to_shop_redirect', wc_get_page_permalink('shop'));
    if (function_exists('archgti_mundom') && version_compare(archgti_mundom()->apiVersion(),'1.0.0','>=')) {
        echo archgti_mundom()->ui()->render('button', ['appearance'=>'consumer','class'=>'button archgti-primary-action','href'=>$shop_url,'text'=>'Explorar produtos','suffix'=>'→']);
    } else { ?>
        <a class="button archgti-primary-action" href="<?php echo esc_url($shop_url); ?>">Explorar produtos <span aria-hidden="true">→</span></a>
    <?php } ?>
</section>
