<?php
/** Optional ArchGTi MundoM Core API 1.x integration; visual configuration only. */
defined('ABSPATH') || exit;
add_action('archgti_mundom/register', static function($core) {
    if (version_compare($core->apiVersion(), '1.0.0', '<') || !function_exists('WC')) return;
    $schema=$core->schema();
    $schema->group('commerce.visual','Carrinho e checkout — medidas existentes','components');
    $schema->register('commerce.card-radius', ['type'=>'number','label'=>'Arredondamento dos painéis de compra','default'=>28,'min'=>0,'max'=>48,'step'=>1,'unit'=>'px','group'=>'commerce.visual','css'=>'--ag-commerce-card-radius','owner'=>'archgti-cart-checkout-ui']);
    $schema->register('commerce.card-padding', ['type'=>'number','label'=>'Espaço interno dos painéis de compra','default'=>28,'min'=>12,'max'=>48,'step'=>1,'unit'=>'px','group'=>'commerce.visual','css'=>'--ag-commerce-card-padding','owner'=>'archgti-cart-checkout-ui']);
    $schema->register('commerce.width', ['type'=>'number','label'=>'Largura máxima da compra','default'=>1200,'min'=>960,'max'=>1600,'step'=>1,'unit'=>'px','group'=>'commerce.visual','css'=>'--ag-commerce-width','owner'=>'archgti-cart-checkout-ui']);
    $core->ui()->register('commerce.existing', [
        'label'=>'Carrinho e checkout — componente existente','owner'=>'archgti-cart-checkout-ui','version'=>'1.2.1',
        'assets'=>['tokens'],'tokens'=>['theme.*','dark.*','light.*','font.*','layout.*','button.*','field.*','card.*','modal.*','commerce.*'],
        'preview_styles'=>[plugins_url('../assets/css/commerce.css',__FILE__).'?ver=1.2.1'],
        'render'=>static function($props=[]) { ob_start();echo '<div class="archgti-commerce-shell"><div class="woocommerce">';include dirname(__DIR__).'/templates/cart/cart-empty.php';echo '</div></div>';return ob_get_clean(); }
    ]);
    $core->integrations()->register('commerce', [
        'label'=>'Carrinho e checkout','version'=>'1.2.1','requires_api'=>'1.0.0',
        'components'=>['commerce.existing'],'contexts'=>['cart', 'checkout', 'sidecart'],
        'status'=>'token-adapter','description'=>'Tokens publicados e medidas próprias; regras e eventos permanecem no consumidor.',
        'settings'=>['theme.*','dark.*','light.*','font.*','layout.*','button.*','field.*','card.*','modal.*','commerce.*'],
        'active'=>static function(){return wp_style_is('archgti-commerce-ui', 'enqueued') || wp_style_is('archgti-sidecart-ui', 'enqueued');},
        'urls'=>static function(){ if(!function_exists('wc_get_page_permalink'))return []; return [wc_get_cart_url(),wc_get_checkout_url()]; }
    ]);
});
add_action('archgti_mundom/enqueue', static function($assets){
    if (wp_style_is('archgti-commerce-ui','enqueued') || wp_style_is('archgti-sidecart-ui','enqueued')) $assets->enqueue('tokens');
});
