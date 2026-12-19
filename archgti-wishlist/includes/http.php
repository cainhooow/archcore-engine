<?php
defined('ABSPATH') || exit;
function agw_origin($request) {
    $origin=$request->get_header('Origin');
    if($origin){$a=wp_parse_url($origin);$b=wp_parse_url(home_url());foreach(['scheme','host','port'] as $k)if(($a[$k]??null)!==($b[$k]??null))return agw_error('Origem não autorizada.',403);}
    return $request->get_header('Sec-Fetch-Site')==='cross-site'?agw_error('Origem não autorizada.',403):true;
}
function agw_permission($request) {
    $origin=agw_origin($request);if(is_wp_error($origin))return $origin;
    if (get_current_user_id()) return wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest') ? true : agw_error('Sessão expirada.',403);
    $s=agw_guest_secret(); $csrf=$request->get_header('X-AGW-CSRF');
    return $s && is_string($csrf) && hash_equals(hash_hmac('sha256',$s,wp_salt('nonce')),$csrf) ? true : agw_error('Sessão de favoritos inválida.',403);
}
// Respostas dependem do cookie de quem pede. Com o cache de REST do LiteSpeed ligado, um GET guardado
// entregaria o token (ou a lista) de um visitante a outro: nenhuma resposta deste namespace é cacheável.
add_filter('rest_pre_dispatch', static function($result,$server,$request) {
    if (str_starts_with($request->get_route(), '/archgti-wishlist/')) { do_action('litespeed_control_set_nocache', 'agw rest'); if (!headers_sent()) header('X-LiteSpeed-Cache-Control: no-cache'); }
    return $result;
}, 10, 3);
add_action('rest_api_init', static function() {
    register_rest_route('archgti-wishlist/v1','/session',['methods'=>'GET','permission_callback'=>'agw_origin','callback'=>static function() {
        if (!function_exists('wc_get_product')) return agw_error('WooCommerce indisponível.',503);
        if (!get_current_user_id() && !agw_guest_secret()) {
            $s=bin2hex(random_bytes(32));
            if (headers_sent()) return agw_error('Não foi possível iniciar a sessão.',503);
            setcookie('agw_guest',$s,['expires'=>time()+30*DAY_IN_SECONDS,'path'=>COOKIEPATH ?: '/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']); $_COOKIE['agw_guest']=$s;
        }
        if (get_current_user_id() && agw_guest_secret()) agw_login_sync('',wp_get_current_user());
        // Só o identificador, lido do próprio cookie; a titularidade é conferida pela assinatura em claim-ti.
        $ti=$_COOKIE['tinv_wishlist_owner']??'';
        return ['csrf'=>get_current_user_id()?'':hash_hmac('sha256',agw_guest_secret(),wp_salt('nonce')),'ti_list'=>is_string($ti) && preg_match('/^([1-9][0-9]*)\.[0-9]{10}\.[a-f0-9]{64}$/D',$ti,$m)?(int)$m[1]:0];
    }]);
    // Só leitura e sem criar sessão: devolve os produtos já salvos pelo próprio titular, para marcar os botões.
    register_rest_route('archgti-wishlist/v1','/saved',['methods'=>'GET','permission_callback'=>'agw_origin','callback'=>static function() {
        return ['product_ids'=>agw_saved_products()];
    }]);
    register_rest_route('archgti-wishlist/v1','/list',[
        ['methods'=>'GET','permission_callback'=>'agw_permission','callback'=>static function($r) {
            global $wpdb; $l=agw_list(absint($r['list_id'])); if (is_wp_error($l)) return $l;
            $owned=$wpdb->get_results($wpdb->prepare('SELECT id,title FROM '.agw_table('lists').' WHERE owner_key=%s OR owner_key LIKE %s',agw_owner(),$wpdb->esc_like('claim:'.hash('sha256',agw_owner()).':').'%'),ARRAY_A);
            // Separate imported lists are discoverable only by the associated authenticated customer.
            if (get_current_user_id()) {
                $imports=$wpdb->get_results($wpdb->prepare('SELECT id,title,provenance FROM '.agw_table('lists').' WHERE source_key IS NOT NULL AND owner_user=%d ORDER BY id LIMIT 100',get_current_user_id()));
                foreach ($imports as $x) if ((int)(json_decode((string)$x->provenance,true)['author']??0)===get_current_user_id()) $owned[]=['id'=>$x->id,'title'=>$x->title];
            }
            // Sem lista própria com itens, abre a primeira recuperada/importada que tenha: senão ela some ao recarregar.
            if (!absint($r['list_id']) && (!$l || !agw_item_count((int)$l->id))) {
                foreach ($owned as $x) {
                    $x=(object)$x;
                    if (agw_item_count((int)$x->id)) { $other=agw_list((int)$x->id); if (!is_wp_error($other)) { $l=$other; break; } }
                }
            }
            return ['list_id'=>$l?(int)$l->id:0,'lists'=>$owned,'shared'=>$l?(bool)$l->share_hash:false,'total'=>$l?agw_item_count((int)$l->id):0,'items'=>$l?agw_items((int)$l->id,absint($r['page'])?:1):[]];
        }],
        ['methods'=>'POST','permission_callback'=>'agw_permission','callback'=>static function($r) {
            foreach (['product_id','variation_id','list_id'] as $k) if (isset($r[$k]) && (!is_numeric($r[$k]) || (string)(int)$r[$k] !== (string)$r[$k] || (int)$r[$k]<0)) return agw_error('Identificador inválido.');
            if (empty($r['product_id'])) return agw_error('Informe o produto.');
            if (!in_array($r['action'],['add','remove'],true)) return agw_error('Ação inválida.');
            return agw_change(absint($r['list_id']),absint($r['product_id']),absint($r['variation_id']),$r['action']==='remove');
        }]
    ]);
    register_rest_route('archgti-wishlist/v1','/share',['methods'=>'POST','permission_callback'=>'agw_permission','callback'=>static function($r) {
        return agw_lock(static function() use($r) {
            global $wpdb; $l=agw_list(absint($r['list_id']),true); if(is_wp_error($l))return $l;
            if (!is_bool($r['enabled'])) return agw_error('Informe enabled booleano.');
            $token=$r['enabled']?bin2hex(random_bytes(32)):'';
            if ($wpdb->update(agw_table('lists'),['share_hash'=>$token?hash('sha256',$token):null],['id'=>$l->id])===false) return agw_error('Falha ao atualizar compartilhamento.',503);
            return ['url'=>$token?add_query_arg('agw_share',$token,home_url('/')):''];
        });
    }]);
    register_rest_route('archgti-wishlist/v1','/shared/(?P<token>[a-f0-9]{64})',['methods'=>'GET','permission_callback'=>'__return_true','callback'=>static function($r) {
        global $wpdb; $id=$wpdb->get_var($wpdb->prepare('SELECT id FROM '.agw_table('lists').' WHERE share_hash=%s',hash('sha256',$r['token'])));
        return $id?['total'=>agw_item_count((int)$id),'items'=>array_map(static function($item){unset($item['item_id'],$item['alerts']);return $item;},agw_items((int)$id,absint($r['page'])?:1))]:agw_error('Lista não encontrada.',404);
    }]);
});
add_filter('rest_post_dispatch',static function($response,$server,$request) {
    if (str_starts_with($request->get_route(),'/archgti-wishlist/')) { $response->header('Cache-Control','private, no-store'); $response->header('Referrer-Policy','no-referrer'); $response->header('X-Robots-Tag','noindex'); }
    return $response;
},10,3);
// Shared capability URLs are rendered without owner identity; no cache or referrer leakage.
add_action('template_redirect', static function() {
    if (!isset($_GET['agw_share'])) return;
    nocache_headers(); header('Referrer-Policy: no-referrer'); header('X-Robots-Tag: noindex');
    get_header(); echo '<main class="agw"><h1>Lista compartilhada</h1>'; echo agw_view(); echo '</main>'; get_footer(); exit;
});
