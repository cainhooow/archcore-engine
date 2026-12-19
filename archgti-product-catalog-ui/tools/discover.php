<?php
defined('ABSPATH') || exit;
// Read-only discovery; run with wp eval-file. No customer/order data is exported.
$ids = get_posts(['post_type'=>'elementor_library','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids']);
$ids = array_merge($ids, get_posts(['post_type'=>'page','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids']));
$ids[] = (int) get_option('page_on_front');
$out = ['site'=>home_url('/'),'shop'=>wc_get_page_permalink('shop'),'theme'=>get_stylesheet(),'templates'=>[],'products'=>[],'taxonomies'=>[]];
function archgti_discover_nodes($nodes) {
    $out=[];
    foreach ((array)$nodes as $n) {
        $s=$n['settings']??[];
        $keep=array_intersect_key($s,array_flip(['_css_classes','css_classes','_element_id','shortcode','html','loop_template_id','template_id','query_post_type','query_query_id','query_include','query_include_term_ids','query_related','content_width','width','min_height','gap','padding','margin','custom_css','title']));
        if(isset($keep['html'])) $keep['html']=substr($keep['html'],0,250);
        $out[]=['id'=>$n['id'],'type'=>$n['widgetType']??$n['elType'],'settings'=>$keep,'children'=>archgti_discover_nodes($n['elements']??[])];
    }
    return $out;
}
foreach(array_unique($ids) as $id) $out['templates'][$id]=['title'=>get_the_title($id),'url'=>get_permalink($id),'conditions'=>get_post_meta($id,'_elementor_conditions',true),'nodes'=>archgti_discover_nodes(json_decode(get_post_meta($id,'_elementor_data',true),true))];
foreach(['simple','variable'] as $type){
    foreach(wc_get_products(['type'=>$type,'status'=>'publish','limit'=>5,'orderby'=>'title','order'=>'ASC']) as $p) $out['products'][]=['id'=>$p->get_id(),'type'=>$type,'url'=>$p->get_permalink(),'name'=>$p->get_name(),'stock'=>$p->get_stock_status(),'sale'=>$p->is_on_sale(),'upsells'=>$p->get_upsell_ids(),'cross_sells'=>$p->get_cross_sell_ids()];
}
foreach(['product_cat','product_tag'] as $tax) $out['taxonomies'][$tax]=array_map(function($t){return ['id'=>$t->term_id,'slug'=>$t->slug,'count'=>$t->count,'url'=>get_term_link($t)];},get_terms(['taxonomy'=>$tax,'hide_empty'=>true]));
echo wp_json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
