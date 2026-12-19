<?php
/** Optional ArchGTi MundoM Core API 1.x integration; visual configuration only. */
defined('ABSPATH') || exit;
add_action('archgti_mundom/register', static function($core) {
    if (version_compare($core->apiVersion(), '1.0.0', '<') || !function_exists('WC')) return;
    $schema=$core->schema();
    $schema->group('catalog.visual','Produtos e catálogo — medidas existentes','components');
    $schema->register('catalog.card-padding', ['type'=>'number','label'=>'Espaço interno do card de produto','default'=>14,'min'=>6,'max'=>32,'step'=>1,'unit'=>'px','group'=>'catalog.visual','css'=>'--ag-catalog-card-padding','owner'=>'archgti-product-catalog-ui']);
    $schema->register('catalog.mobile-card-radius', ['type'=>'number','label'=>'Arredondamento do produto no celular','default'=>20,'min'=>0,'max'=>48,'step'=>1,'unit'=>'px','group'=>'catalog.visual','css'=>'--ag-catalog-mobile-radius','owner'=>'archgti-product-catalog-ui']);
    $schema->register('catalog.mobile-card-padding', ['type'=>'number','label'=>'Espaço interno do produto no celular','default'=>10,'min'=>6,'max'=>32,'step'=>1,'unit'=>'px','group'=>'catalog.visual','css'=>'--ag-catalog-mobile-padding','owner'=>'archgti-product-catalog-ui']);
    $core->ui()->register('catalog.existing', [
        'label'=>'Produtos e catálogo — componente existente','owner'=>'archgti-product-catalog-ui','version'=>'1.1.2',
        'assets'=>['tokens'],'tokens'=>['theme.*','dark.*','light.*','font.*','layout.*','button.*','field.*','card.*','modal.*','catalog.*'],
        'preview_styles'=>[plugins_url('../assets/css/catalog.css',__FILE__).'?ver=1.1.2'],
        'render'=>static function($props=[]) { $items=wc_get_products(['status'=>'publish','limit'=>1]);if(!$items)return '<p>Cadastre um produto para visualizar o card real.</p>'; $previous=$GLOBALS['product']??null;$GLOBALS['product']=$items[0];ob_start();echo '<div class="woocommerce archgti-native-results"><ul class="products" style="display:grid;grid-template-columns:minmax(0,320px);margin:0;padding:0">';include dirname(__DIR__).'/templates/content-product.php';echo '</ul></div>';$html=ob_get_clean();$GLOBALS['product']=$previous;return $html; }
    ]);
    $core->integrations()->register('catalog', [
        'label'=>'Produtos e catálogo','version'=>'1.1.2','requires_api'=>'1.0.0',
        'components'=>['catalog.existing'],'contexts'=>['home', 'shop', 'product', 'product-category', 'wishlist', 'ajax-cards'],
        'status'=>'token-adapter','description'=>'Tokens publicados e medidas próprias; regras e eventos permanecem no consumidor.',
        'html_scope'=>'site',
        'settings'=>['theme.*','dark.*','light.*','font.*','layout.*','button.*','field.*','card.*','modal.*','catalog.*'],
        'active'=>static function(){return wp_style_is('archgti-product-catalog-ui', 'enqueued');},
        'urls'=>static function(){ if(!function_exists('wc_get_page_permalink'))return []; $urls=[home_url('/'),wc_get_page_permalink('shop')]; foreach(get_posts(['post_type'=>array_values(array_diff(get_post_types(['public'=>true]),['attachment'])),'post_status'=>'publish','numberposts'=>-1,'fields'=>'ids']) as $post_id)$urls[]=get_permalink($post_id); foreach(get_terms(['taxonomy'=>'product_cat','hide_empty'=>false]) as $term){$url=get_term_link($term);if(!is_wp_error($url))$urls[]=$url;} return apply_filters('archgti_mundom/catalog_urls',$urls); }
    ]);
});
add_action('archgti_mundom/enqueue', static function($assets){
    if (wp_style_is('archgti-product-catalog-ui','enqueued')) $assets->enqueue('tokens');
});
