<?php
defined('ABSPATH') || exit;
// Atende os shortcodes do Ryviu somente quando nenhum fornecedor os registra. Usa apenas notas reais do WooCommerce.
function agr_stars_html($product,$show_count) {
    if(!$product instanceof WC_Product)return '';
    wp_enqueue_style('dashicons');
    $total=(int)$product->get_rating_count();$average=(float)$product->get_average_rating();$rounded=round($average*2)/2;
    $label=$total?sprintf('Avaliação de %s de 5 estrelas',number_format_i18n($average,1)):'Ainda sem avaliações';
    $out='<div class="rv-stars-shortcode-reviews"><div class="rv-stars-shortcode-stars" role="img" aria-label="'.esc_attr($label).'">';
    for($i=1;$i<=5;$i++)$out.='<span class="dashicons dashicons-'.($i<=floor($rounded)?'star-filled':($i-0.5==$rounded?'star-half':'star-empty')).'" aria-hidden="true"></span>';
    $out.='</div>';
    if($show_count)$out.='<span class="meu-shortcode-count">('.esc_html($total).' avaliações)</span>';
    return $out.'</div>';
}
add_action('wp_loaded',static function() {
    if(!shortcode_exists('ryviu_shortcode_loop'))add_shortcode('ryviu_shortcode_loop',static function() {
        return in_the_loop() && get_post_type()==='product'?agr_stars_html(wc_get_product(get_the_ID()),false):'';
    });
    if(!shortcode_exists('ryviu_shortcode_stars'))add_shortcode('ryviu_shortcode_stars',static function() {
        return function_exists('is_product') && is_product()?agr_stars_html(wc_get_product(get_queried_object_id()),true):'';
    });
    if(!shortcode_exists('ryviu_widget'))add_shortcode('ryviu_widget',static function() {
        static $busy=false;
        if($busy || !function_exists('is_product') || !is_product())return '';
        $busy=true;ob_start();comments_template();$html=ob_get_clean();$busy=false;
        return '<div class="woocommerce agr-product-reviews">'.$html.'</div>';
    });
});
