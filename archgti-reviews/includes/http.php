<?php
defined('ABSPATH') || exit;
function agr_request_order($r) { return agr_context($r->get_header('X-AGR-Token')?:'',absint($r['order_id'])); }
function agr_permission($r) {
    if($r->get_header('X-AGR-Token'))return is_wp_error($o=agr_request_order($r))?$o:true;
    if(!get_current_user_id() || !wp_verify_nonce($r->get_header('X-WP-Nonce'),'wp_rest'))return agr_error('Autenticação necessária.',403);
    return is_wp_error($o=agr_request_order($r))?$o:true;
}
function agr_admin_permission($r) {
    return current_user_can('manage_woocommerce') && wp_verify_nonce($r->get_header('X-WP-Nonce'),'wp_rest')?true:agr_error('Acesso negado.',403);
}
// Respostas dependem do cookie de quem pede. Com o cache de REST do LiteSpeed ligado, um GET guardado
// entregaria o token (ou a lista) de um visitante a outro: nenhuma resposta deste namespace é cacheável.
add_filter('rest_pre_dispatch', static function($result,$server,$request) {
    if (str_starts_with($request->get_route(), '/archgti-reviews/')) { do_action('litespeed_control_set_nocache', 'agr rest'); if (!headers_sent()) header('X-LiteSpeed-Cache-Control: no-cache'); }
    return $result;
}, 10, 3);
add_action('rest_api_init',static function() {
    register_rest_route('archgti-reviews/v1','/context',['methods'=>'GET','permission_callback'=>'agr_permission','callback'=>static function($r) {
        $o=agr_request_order($r);if(is_wp_error($o))return $o;
        global $wpdb;$submitted=get_comments(['meta_key'=>'_agr_order_id','meta_value'=>$o->get_id(),'status'=>'all','type'=>'review','number'=>100]);
        $consents=[];foreach($submitted as $c)if(get_comment_meta($c->comment_ID,'_agr_photo_consent',true))$consents[]=(int)$c->comment_ID;
        return ['reviewed_product_ids'=>array_values(array_unique(array_map(static fn($c)=>(int)$c->comment_post_ID,$submitted))),'photo_consents'=>$consents,'products'=>agr_order_products($o),'survey_completed'=>(bool)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.agr_table('surveys').' WHERE order_id=%d',$o->get_id()))];
    }]);
    register_rest_route('archgti-reviews/v1','/review',['methods'=>'POST','permission_callback'=>'agr_permission','callback'=>static function($r) {
        $o=agr_request_order($r);if(is_wp_error($o))return $o;
        $files=$r->get_file_params();$photos=[];
        if(isset($files['photos'])) {
            $f=$files['photos'];if(!is_array($f['name']??null))return agr_error('Formato de fotos inválido.');
            foreach($f['name'] as $k=>$name)if(($f['error'][$k]??4)!==UPLOAD_ERR_NO_FILE)$photos[]=['name'=>$name,'type'=>$f['type'][$k]??'','tmp_name'=>$f['tmp_name'][$k]??'','error'=>$f['error'][$k]??4,'size'=>$f['size'][$k]??0];
        }
        return agr_submit_review($o,$r->get_params(),$photos);
    }]);
    register_rest_route('archgti-reviews/v1','/survey',['methods'=>'POST','permission_callback'=>'agr_permission','callback'=>static function($r) {
        $o=agr_request_order($r);return is_wp_error($o)?$o:agr_submit_survey($o,$r->get_params());
    }]);
    register_rest_route('archgti-reviews/v1','/links',['methods'=>'POST','permission_callback'=>'agr_admin_permission','callback'=>static fn($r)=>agr_issue_link(absint($r['order_id']))]);
    register_rest_route('archgti-reviews/v1','/links/revoke',['methods'=>'POST','permission_callback'=>'agr_admin_permission','callback'=>static function($r) {
        global $wpdb;$id=absint($r['order_id']);if(!current_user_can('edit_shop_order',$id))return agr_error('Pedido não autorizado.',403);
        return $wpdb->update(agr_table('links'),['revoked'=>1],['order_id'=>$id])===false?agr_error('Falha ao revogar.',503):['revoked'=>true];
    }]);
    register_rest_route('archgti-reviews/v1','/photos/(?P<id>\d+)',['methods'=>'GET','permission_callback'=>'__return_true','callback'=>static function($r) {
        global $wpdb;$p=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.agr_table('photos').' WHERE id=%d',absint($r['id'])));$c=$p?get_comment($p->comment_id):null;
        $product=$c?wc_get_product($c->comment_post_ID):false;
        if(!$p || !$c || !$product || $product->get_status()!=='publish' || ((string)$c->comment_approved!=='1' && !current_user_can('moderate_comments')) || !get_comment_meta($c->comment_ID,'_agr_photo_consent',true))return agr_error('Foto não encontrada.',404);
        $response=new WP_REST_Response(['agr_binary'=>$p->content]);$response->header('Content-Type',$p->mime);$response->header('X-Content-Type-Options','nosniff');return $response;
    }]);
});
add_filter('rest_pre_serve_request',static function($served,$result,$request) {
    if(preg_match('#^/archgti-reviews/v1/photos/\d+$#',$request->get_route()) && $result->get_status()===200) { echo $result->get_data()['agr_binary'];return true; }return $served;
},10,3);
add_filter('rest_post_dispatch',static function($response,$server,$request) {
    if(str_starts_with($request->get_route(),'/archgti-reviews/')) { $response->header('Cache-Control','private, no-store');$response->header('Referrer-Policy','no-referrer');$response->header('X-Robots-Tag','noindex'); }return $response;
},10,3);
add_filter('comment_text',static function($text,$comment) {
    if(!$comment || $comment->comment_type!=='review' || ((string)$comment->comment_approved!=='1' && !(is_admin() && current_user_can('moderate_comments'))) || !get_comment_meta($comment->comment_ID,'_agr_photo_consent',true))return $text;
    global $wpdb;$ids=$wpdb->get_col($wpdb->prepare('SELECT id FROM '.agr_table('photos').' WHERE comment_id=%d',$comment->comment_ID));
    foreach($ids as $id){ $photo_url=rest_url('archgti-reviews/v1/photos/'.$id);if(is_admin() && current_user_can('moderate_comments'))$photo_url=add_query_arg('_wpnonce',wp_create_nonce('wp_rest'),$photo_url);$text.='<a href="'.esc_url($photo_url).'"><img loading="lazy" width="160" height="160" alt="Foto autorizada pelo cliente" src="'.esc_url($photo_url).'"></a>';}return $text;
},20,2);
add_action('template_redirect',static function() {
    if(!isset($_GET['agr_review']))return;
    nocache_headers();header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex');
    get_header();echo '<main class="agr"><h1>Avalie sua experiência</h1>'.agr_view().'</main>';get_footer();exit;
});
add_action('rest_api_init',static function() {
    register_rest_route('archgti-reviews/v1','/photos/revoke',['methods'=>'POST','permission_callback'=>'agr_permission','callback'=>static function($r) {
        $o=agr_request_order($r);if(is_wp_error($o))return $o;
        $id=absint($r['comment_id']);$c=get_comment($id);
        if(!$c || (int)get_comment_meta($id,'_agr_order_id',true)!==(int)$o->get_id())return agr_error('Avaliação fora do escopo.',403);
        global $wpdb;delete_comment_meta($id,'_agr_photo_consent');
        if($wpdb->delete(agr_table('photos'),['comment_id'=>$id])===false)return agr_error('Fotos ocultadas; tente novamente para concluir a remoção.',503);
        return ['revoked'=>true];
    }]);
});
