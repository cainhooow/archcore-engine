<?php
defined('ABSPATH') || exit;
function agw_table($suffix) { global $wpdb; return $wpdb->prefix . 'agw_' . $suffix; }
function agw_install() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $c = $wpdb->get_charset_collate(); $l = agw_table('lists'); $i = agw_table('items');
    dbDelta("CREATE TABLE $l (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        owner_key varchar(100) NOT NULL,
        owner_user bigint unsigned NOT NULL DEFAULT 0,
        title varchar(200) NOT NULL,
        share_hash varchar(64) DEFAULT NULL,
        created_at datetime NOT NULL,
        provenance longtext NULL,
        source_key varchar(100) DEFAULT NULL,
        PRIMARY KEY  (id),
        KEY owner_user (owner_user),
        UNIQUE KEY owner_key (owner_key),
        UNIQUE KEY source_key (source_key),
        UNIQUE KEY share_hash (share_hash)
    ) ENGINE=InnoDB $c;");
    dbDelta("CREATE TABLE $i (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        list_id bigint unsigned NOT NULL,
        product_id bigint unsigned NOT NULL,
        variation_id bigint unsigned NOT NULL DEFAULT 0,
        created_at datetime NOT NULL,
        provenance longtext NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY favorite (list_id,product_id,variation_id)
    ) ENGINE=InnoDB $c;");
    agw_alert_install();
}
function agw_error($message, $status = 400) { return new WP_Error('agw_error', $message, ['status' => $status]); }
function agw_lock(callable $work) {
    global $wpdb;
    $key = 'agw_' . md5(DB_NAME . $wpdb->prefix);
    if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)', $key))) return agw_error('Lista ocupada. Tente novamente.', 409);
    try { return $work(); } finally { $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $key)); }
}
function agw_guest_secret() {
    $v = $_COOKIE['agw_guest'] ?? '';
    return is_string($v) && preg_match('/^[a-f0-9]{64}$/D', $v) ? $v : '';
}
function agw_owner() {
    return get_current_user_id() ? 'u:' . get_current_user_id() : (agw_guest_secret() ? 'g:' . hash('sha256', agw_guest_secret()) : '');
}
// Produtos salvos em qualquer lista do titular: própria, recuperada ou importada da conta (autor conferido).
function agw_saved_products() {
    global $wpdb; $owner = agw_owner();
    if (!$owner) return [];
    $l = agw_table('lists'); $user = get_current_user_id();
    $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $l WHERE owner_key=%s OR owner_key LIKE %s LIMIT 100", $owner, $wpdb->esc_like('claim:'.hash('sha256', $owner).':').'%'));
    if ($user) {
        foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id,provenance FROM $l WHERE source_key IS NOT NULL AND owner_user=%d ORDER BY id LIMIT 100", $user)) as $x) {
            if ((int) (json_decode((string) $x->provenance, true)['author'] ?? 0) === $user) $ids[] = $x->id;
        }
    }
    if (!$ids) return [];
    $in = implode(',', array_map('intval', array_unique($ids)));
    return array_map('intval', $wpdb->get_col('SELECT DISTINCT product_id FROM '.agw_table('items')." WHERE list_id IN ($in) LIMIT 1000"));
}
function agw_list($id = 0, $create = false) {
    global $wpdb; $t = agw_table('lists'); $owner = agw_owner();
    if (!$owner) return agw_error('Inicie a sessão de favoritos.', 401);
    if ($id) {
        $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $id));
        // Imported authenticated lists retain separate identities; never claim an imported guest list by id.
        $p = $r ? json_decode((string) $r->provenance, true) : [];
        $allowed = $r && ($r->owner_key === $owner || $r->owner_key === ('claim:'.hash('sha256',$owner).':'.substr((string)$r->source_key,3)) || (get_current_user_id() && $r->source_key && (int) ($p['author'] ?? 0) === get_current_user_id()));
        return $allowed ? $r : agw_error('Lista não encontrada.', 404);
    }
    $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE owner_key=%s", $owner));
    if (!$r && $create) {
        if (!$wpdb->insert($t, ['owner_key'=>$owner, 'title'=>'Meus favoritos', 'created_at'=>current_time('mysql', true)])) return agw_error('Não foi possível criar a lista.', 503);
        $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $wpdb->insert_id));
    }
    return $r;
}
function agw_product($product_id, $variation_id = 0) {
    $p = function_exists('wc_get_product') ? wc_get_product($variation_id ?: $product_id) : false;
    if (!$p || ($variation_id && (!$p->is_type('variation') || $p->get_parent_id() !== $product_id)) || (!$variation_id && $p->is_type('variation'))) return agw_error('Produto ou variação inválidos.');
    $parent = $variation_id ? wc_get_product($product_id) : $p;
    if (!$parent || $parent->get_status() !== 'publish' || $p->get_status() !== 'publish') return agw_error('Produto indisponível.', 404);
    return $p;
}
function agw_change($list_id, $product_id, $variation_id, $remove = false) {
    return agw_lock(static function () use ($list_id, $product_id, $variation_id, $remove) {
        global $wpdb; $l = agw_list($list_id, true); if (is_wp_error($l)) return $l;
        $t = agw_table('items'); $key = ['list_id'=>(int)$l->id,'product_id'=>$product_id,'variation_id'=>$variation_id];
        if ($remove) $changed = $wpdb->delete($t, $key);
        else {
            $p = agw_product($product_id, $variation_id); if (is_wp_error($p)) return $p;
            if ((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE list_id=%d", $l->id)) >= 500) return agw_error('Limite de 500 favoritos por lista.', 409);
            $exists = $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE list_id=%d AND product_id=%d AND variation_id=%d", $l->id, $product_id, $variation_id));
            $changed = $exists ? 0 : $wpdb->insert($t, $key + ['created_at'=>current_time('mysql', true)]);
        }
        if ($changed === false) return agw_error('Não foi possível salvar.', 503);
        if ($changed) do_action('archgti_wishlist/item_changed', ['version'=>1,'action'=>$remove?'removed':'added','list_id'=>(int)$l->id,'product_id'=>$product_id,'variation_id'=>$variation_id,'user_id'=>get_current_user_id(),'occurred_at'=>gmdate('c'),'source'=>'native']);
        return ['changed'=>(bool)$changed];
    });
}
// Store policy: stock remains native; CE can supply the storefront projection when present.
function agw_restock_allowed() { return !(function_exists('agce_sellable_only')?(bool)agce_sellable_only():'yes'===get_option('agce_sellable_only','no')); }
function agw_is_available($p) {
    if(!$p instanceof WC_Product)return false;
    if(function_exists('agce_sellable_only')&&agce_sellable_only()&&function_exists('agce_unsellable_ids')){if($p->is_type('variation'))return $p->get_status()==='publish'&&$p->get_stock_status()==='instock'&&$p->get_price()!=='';return !in_array($p->get_id(),agce_unsellable_ids(),true);}
    if($p->is_type('variable')){foreach($p->get_children() as $id){$v=wc_get_product($id);if($v&&$v->get_status()==='publish'&&agw_is_available($v))return true;}return false;}
    return $p->is_in_stock()&&(agw_restock_allowed()||$p->get_stock_status()==='instock')&&(agw_restock_allowed()||!$p->managing_stock()||$p->get_stock_quantity()===null||$p->get_stock_quantity()>0);
}
// Public policy projection precedes pagination/counting. Historical storage and admin views remain complete.
function agw_is_discontinued($p) {
    if(agw_restock_allowed()||!$p instanceof WC_Product)return false;
    if($p->is_type('variable')){foreach($p->get_children() as $id){$v=wc_get_product($id);if($v&&$v->get_status()==='publish'&&!agw_is_discontinued($v))return false;}return true;}
    return $p->get_stock_status()!=='instock'||($p->managing_stock()&&$p->get_stock_quantity()!==null&&$p->get_stock_quantity()<=0);
}
function agw_available_only() {
    return function_exists('agce_sellable_only')&&agce_sellable_only()&&defined('REST_REQUEST')&&REST_REQUEST&&!current_user_can('edit_products');
}
function agw_visible_item_ids($list_id) {
    global $wpdb;$ids=[];
    foreach($wpdb->get_results($wpdb->prepare('SELECT id,product_id,variation_id FROM '.agw_table('items').' WHERE list_id=%d ORDER BY id DESC',$list_id)) as $row){$p=agw_product((int)$row->product_id,(int)$row->variation_id);if(!is_wp_error($p)&&agw_is_available($p))$ids[]=(int)$row->id;}
    return $ids;
}
function agw_items($list_id, $page=1) {
    global $wpdb; $t = agw_table('items');
    $scope=agw_available_only()?' AND id IN ('.implode(',',agw_visible_item_ids($list_id)?:[0]).')':'';
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE list_id=%d $scope ORDER BY id DESC LIMIT 50 OFFSET %d", $list_id, (max(1,min(10,(int)$page))-1)*50)); $out=[];
    foreach ($rows as $r) {
        $p = agw_product((int)$r->product_id, (int)$r->variation_id);
        $out[] = ['item_id'=>(int)$r->id,'alerts'=>agw_alert_preferences((int)$r->id),'product_id'=>(int)$r->product_id,'variation_id'=>(int)$r->variation_id,'created_at'=>$r->created_at,'available'=>!is_wp_error($p) && agw_is_available($p),'discontinued'=>!is_wp_error($p)&&agw_is_discontinued($p),'restock_enabled'=>agw_restock_allowed(),'name'=>is_wp_error($p)?'Produto indisponível':$p->get_name(),'price_html'=>is_wp_error($p)?'':$p->get_price_html(),'url'=>is_wp_error($p)?'':$p->get_permalink(),'interest_url'=>is_wp_error($p)||!agw_is_available($p)?'':agw_interest_url($p),'cart_html'=>is_wp_error($p)?'':agw_cart($p)];
    }
    return $out;
}
function agw_cart($p) {
    if (!$p->is_purchasable() || !agw_is_available($p)) return '';
    if ($p->is_type('variation')) {
        $html='<form method="post" action="'.esc_url(wc_get_cart_url()).'"><input type="hidden" name="add-to-cart" value="'.(int)$p->get_parent_id().'"><input type="hidden" name="variation_id" value="'.(int)$p->get_id().'">';
        foreach ($p->get_variation_attributes() as $k=>$v) {
            if ($v==='') return '<a href="'.esc_url($p->get_permalink()).'">Escolher opções</a>';
            $html.='<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';
        }
        return $html.'<input type="hidden" name="quantity" value="1"><button type="submit">Adicionar ao carrinho</button></form>';
    }
    $old = $GLOBALS['product'] ?? null; $GLOBALS['product']=$p;
    $url=static fn($url,$item)=>$item->is_type('simple')?add_query_arg('add-to-cart',$item->get_id(),wc_get_cart_url()):$url;
    add_filter('woocommerce_product_add_to_cart_url',$url,10,2);
    ob_start();try{woocommerce_template_loop_add_to_cart();$html=ob_get_contents();}finally{ob_end_clean();remove_filter('woocommerce_product_add_to_cart_url',$url,10);$GLOBALS['product']=$old;}return $html;
}
function agw_login_sync($login, $user) {
    $secret=agw_guest_secret(); if (!$secret) return;
    $result=agw_lock(static function() use($secret,$user) {
        global $wpdb; $l=agw_table('lists'); $i=agw_table('items');
        $guest=$wpdb->get_row($wpdb->prepare("SELECT * FROM $l WHERE owner_key=%s",'g:'.hash('sha256',$secret)));
        if (!$guest) return true;
        $owner='u:'.$user->ID; $target=$wpdb->get_row($wpdb->prepare("SELECT * FROM $l WHERE owner_key=%s",$owner));
        if (!$target) return false!==$wpdb->update($l,['owner_key'=>$owner],['id'=>$guest->id]);
        if ((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $i WHERE list_id IN (%d,%d)",$guest->id,$target->id)) > 500) return false; // Keep guest cookie/data to retry; no truncation.
        $wpdb->query('START TRANSACTION');
        $ok=$wpdb->query($wpdb->prepare("INSERT INTO $i (list_id,product_id,variation_id,created_at,provenance) SELECT %d,src.product_id,src.variation_id,src.created_at,src.provenance FROM $i AS src WHERE src.list_id=%d ON DUPLICATE KEY UPDATE created_at=LEAST($i.created_at,VALUES(created_at))",$target->id,$guest->id));
        if ($ok===false || $wpdb->delete($i,['list_id'=>$guest->id])===false || $wpdb->delete($l,['id'=>$guest->id])===false) { $wpdb->query('ROLLBACK'); return false; }
        return false!==$wpdb->query('COMMIT');
    });
    if ($result===true && !headers_sent()) { setcookie('agw_guest','',['expires'=>time()-3600,'path'=>COOKIEPATH ?: '/','secure'=>is_ssl(),'httponly'=>true,'samesite'=>'Lax']); unset($_COOKIE['agw_guest']); }
}
/** Read-only CE adapter: links to its existing consent form; never subscribes on favorite creation. */
function agw_interest_url($product) {
    if(!function_exists('agce_leads_visible') || !function_exists('agce_interest_options') || !agce_leads_visible())return '';
    $parent=$product->is_type('variation')?wc_get_product($product->get_parent_id()):$product;
    if(!$parent || !agce_interest_options($parent))return '';
    return $product->get_permalink().'#agw-product-interests';
}

function agw_item_count($list_id){if(agw_available_only())return count(agw_visible_item_ids($list_id));global $wpdb;return (int)$wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM '.agw_table('items').' WHERE list_id=%d',$list_id));}
