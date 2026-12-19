<?php
defined('ABSPATH') || exit;
// Atende os shortcodes do TI Wishlist já gravados nos templates somente quando o TI não os registra.
// Nenhum conteúdo é reescrito: reativar o TI devolve o comportamento anterior.
function agw_heart_button($product) {
    if(!$product instanceof WC_Product)return '';
    if($product->is_type('variation'))$product=wc_get_product($product->get_parent_id());
    if(!$product)return '';
    agw_assets();
    $label=sprintf('Salvar %s para depois',$product->get_name());
    return '<div class="agw agw-icon"><button type="button" data-agw-add="'.(int)$product->get_id().'" aria-label="'.esc_attr($label).'" title="Salvar para depois"><span aria-hidden="true"></span></button><p role="status" data-agw-status></p></div>';
}
add_action('wp_loaded',static function() {
    if(!shortcode_exists('ti_wishlists_addtowishlist'))add_shortcode('ti_wishlists_addtowishlist',static function() {
        global $product;$p=wc_get_product(get_the_ID());
        return agw_heart_button($p?:$product);
    });
    if(!shortcode_exists('ti_wishlistsview'))add_shortcode('ti_wishlistsview','agw_view');
});
