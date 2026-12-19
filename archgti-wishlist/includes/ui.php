<?php
defined('ABSPATH') || exit;
function agw_assets() {
    if(wp_script_is('agw','enqueued'))return;
    wp_enqueue_style('agw',plugins_url('assets/wishlist.css',AGW_FILE),[],'0.2.7');
    wp_enqueue_script('agw',plugins_url('assets/wishlist.js',AGW_FILE),['jquery'],'0.2.7',true);
    wp_localize_script('agw','AGW',['api'=>rest_url('archgti-wishlist/v1/'),'nonce'=>is_user_logged_in()?wp_create_nonce('wp_rest'):'']);
}
function agw_view() { agw_assets(); return '<section class="agw" data-agw-list><div data-agw-tools></div><div data-agw-items></div><p role="status" data-agw-status>Carregando favoritos…</p></section>'; }
add_shortcode('archgti_wishlist','agw_view');
add_action('woocommerce_after_add_to_cart_form',static function() {
    global $product; if (!$product) return; agw_assets();
    echo '<div class="agw"><button type="button" data-agw-add="'.(int)$product->get_id().'">Salvar para depois</button><p role="status" data-agw-status></p></div>';
    // Existing CE owns lead forms, consent, confirmation and notifications on the product page.
});
add_action('archgti_mundom/register',static function($core) {
    if(version_compare($core->apiVersion(),'1.0.0','<'))return;
    $core->integrations()->register('archgti-wishlist',['label'=>'ArchGTi Wishlist','version'=>'0.2.7','requires_api'=>'1.0.0','components'=>[],'contexts'=>['wishlist','product'],'settings'=>['theme.*','button.*','card.*'],'active'=>static fn()=>wp_style_is('agw','enqueued'),'urls'=>static fn()=>[home_url('/')]]);
});
add_action('archgti_mundom/enqueue',static function($assets) { if(wp_style_is('agw','enqueued'))$assets->enqueue('tokens'); });
add_action('archpanel/register',static function($registry) {
    $registry->route('native-wishlist',['label'=>'Favoritos ArchGTi','capability'=>'manage_woocommerce','icon'=>'product','owner'=>'archgti-wishlist','render'=>'agw_admin']);
});
function agw_admin() {
    if(!current_user_can('manage_woocommerce'))return;
    global $wpdb; $l=agw_table('lists');$i=agw_table('items');
    $detail=absint($_GET['agw_list']??0);
    if($detail){
        $list=$wpdb->get_row($wpdb->prepare("SELECT id,title,source_key,created_at FROM $l WHERE id=%d",$detail));
        if($list){echo '<section class="ap-card"><h2>'.esc_html($list->title).' #'.(int)$list->id.'</h2><p>Origem: '.esc_html($list->source_key?:'Nativa').' · '.esc_html($list->created_at).' UTC</p><ul>';
            $detailpage=max(1,min(10,absint($_GET['agw_items_page']??1)));
            foreach(agw_items($detail,$detailpage) as $item)echo '<li>'.esc_html($item['name']).' · Produto #'.$item['product_id'].' / Variação #'.$item['variation_id'].' · '.esc_html($item['available']?'Disponível':'Indisponível').' · Avisos: '.esc_html(($item['alerts']['price_drop']?'preço ':'').(!empty($item['alerts']['restock_recorded'])?(agw_restock_allowed()?'reposição':'reposição histórica (desabilitada nesta loja)'):'')).'</li>';
            echo '</ul><nav>';if($detailpage>1)echo '<a href="'.esc_url(add_query_arg('agw_items_page',$detailpage-1)).'">Anterior</a> ';if($detailpage*50<agw_item_count($detail))echo '<a href="'.esc_url(add_query_arg('agw_items_page',$detailpage+1)).'">Próxima</a>';echo '</nav></section>';
        }
    }
    $page=max(1,absint($_GET['agw_page']??1));
    agw_admin_top();
    $rows=$wpdb->get_results($wpdb->prepare("SELECT l.id,l.title,l.created_at,l.source_key,l.owner_user,COUNT(i.id) AS n FROM $l l LEFT JOIN $i i ON l.id=i.list_id GROUP BY l.id ORDER BY l.id DESC LIMIT 30 OFFSET %d",($page-1)*30));
    echo '<header class="ap-section-heading"><h2>Listas dos clientes</h2></header><section class="ap-card"><p>Salvar um favorito não autoriza o envio de mensagens: cada cliente escolhe se quer receber avisos.</p><div class="agw-table"><table class="ap-data-table"><thead><tr><th>Lista</th><th>Titular</th><th>Origem</th><th>Criada em (UTC)</th><th>Itens</th></tr></thead><tbody>';
    foreach($rows as $r)echo '<tr><td>'.'<a href="'.esc_url(add_query_arg(['agw_list'=>$r->id,'agw_items_page'=>1])).'">'.esc_html($r->title).' #'.(int)$r->id.'</a>'.'</td><td>'.agw_admin_owner((int)$r->owner_user).'</td><td>'.esc_html($r->source_key?:'Nativa').'</td><td>'.esc_html($r->created_at).'</td><td>'.(int)$r->n.'</td></tr>';
    echo '</tbody></table></div><p>Cada cliente decide se compartilha a própria lista.</p><nav class="ap-pagination">';
    if($page>1)echo '<a href="'.esc_url(add_query_arg('agw_page',$page-1)).'">Anterior</a>';
    if(count($rows)===30)echo '<a href="'.esc_url(add_query_arg('agw_page',$page+1)).'">Próxima</a>';
    echo '</nav></section>';
}
function agw_admin_owner($user_id) {
    if(!$user_id)return 'Visitante';
    $u=get_userdata($user_id);
    return $u?esc_html($u->display_name.' (#'.$user_id.')'):'Conta removida (#'.(int)$user_id.')';
}
// Procura por produto: quantas listas guardam cada um. Contagem agregada, sem identificar titulares.
function agw_admin_top() {
    if(!current_user_can('manage_woocommerce'))return;
    global $wpdb;
    $top=$wpdb->get_results('SELECT product_id,COUNT(DISTINCT list_id) AS n FROM '.agw_table('items').' GROUP BY product_id ORDER BY n DESC,product_id DESC LIMIT 10');
    if(!$top)return;
    echo '<section class="ap-card"><h2>Produtos mais salvos</h2><div class="agw-table"><table class="ap-data-table"><thead><tr><th>Produto</th><th>Listas</th><th>Estoque</th></tr></thead><tbody>';
    foreach($top as $row) {
        $p=wc_get_product((int)$row->product_id);
        $name=$p?'<a href="'.esc_url((string)get_edit_post_link($p->get_id())).'">'.esc_html($p->get_name()).'</a>':'Produto removido #'.(int)$row->product_id;
        echo '<tr><td>'.$name.'</td><td>'.(int)$row->n.'</td><td>'.($p?($p->is_in_stock()?'Em estoque':'Sem estoque'):'—').'</td></tr>';
    }
    echo '</tbody></table></div></section>';
}
add_action('admin_enqueue_scripts',static function() {
    if(($_GET['route']??'')==='native-wishlist' && ($_GET['page']??'')==='archgti-panel')wp_enqueue_style('agw-admin',plugins_url('assets/wishlist.css',AGW_FILE),[],'0.2.7');
});

add_action('woocommerce_single_product_summary',static function(){ if(function_exists('agce_lead_form'))echo '<span id="agw-product-interests"></span>'; },29);

add_action('wp_enqueue_scripts',static function(){ $post=get_post();if((function_exists('is_shop') && (is_shop() || is_product_taxonomy() || is_account_page())) || isset($_GET['agw_share']) || (function_exists('is_product') && is_product()) || ($post && has_shortcode($post->post_content,'archgti_wishlist')))agw_assets(); },20);

// Catalog and block templates share the same server-rendered control, no DOM scanning.
function agw_catalog_button($product) {
    if(!$product || $product->is_type('variation'))return '';agw_assets();
    return '<div class="agw"><button type="button" data-agw-add="'.(int)$product->get_id().'">Salvar para depois</button><p role="status" data-agw-status></p></div>';
}
add_action('woocommerce_after_shop_loop_item',static function(){global $product;echo agw_catalog_button($product);},20);
add_shortcode('archgti_wishlist_button',static function($atts){return agw_catalog_button(wc_get_product(absint($atts['product_id']??get_the_ID())));});
add_filter('render_block_woocommerce/product-button',static function($html,$block,$instance){
    $id=absint($instance->context['postId']??0);return $html.agw_catalog_button(wc_get_product($id));
},10,3);
add_filter('woocommerce_get_query_vars',static function($vars){$vars['archgti-wishlist']='archgti-wishlist';return $vars;});
add_filter('woocommerce_account_menu_items',static function($items){$items['archgti-wishlist']='Favoritos';return $items;});
add_action('init',static function(){add_rewrite_endpoint('archgti-wishlist',EP_ROOT|EP_PAGES);});
add_filter('woocommerce_get_endpoint_url',static function($url,$endpoint,$value,$permalink){return $endpoint==='archgti-wishlist'?add_query_arg('archgti-wishlist','1',$permalink):$url;},10,4);
add_action('woocommerce_account_archgti-wishlist_endpoint',static function(){echo agw_view();});
