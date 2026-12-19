<?php
defined('ABSPATH') || exit;
function agw_alert_install() {
    global $wpdb; $t=agw_table('alerts');$c=$wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $t (
        item_id bigint unsigned NOT NULL,
        email varchar(200) NOT NULL,
        price_drop tinyint NOT NULL DEFAULT 0,
        restock tinyint NOT NULL DEFAULT 0,
        reference_price decimal(20,6) NULL,
        in_stock tinyint NOT NULL DEFAULT 0,
        consent_at datetime NOT NULL,
        PRIMARY KEY  (item_id)
    ) ENGINE=InnoDB $c;");
}
function agw_alert_preferences($id) {
    global $wpdb;$p=$wpdb->get_row($wpdb->prepare('SELECT price_drop,restock FROM '.agw_table('alerts').' WHERE item_id=%d',$id),ARRAY_A);
    return ['price_drop'=>!empty($p['price_drop']),'restock'=>agw_restock_allowed()&&!empty($p['restock']),'restock_recorded'=>!empty($p['restock'])];
}
function agw_set_alerts($id,$price,$stock) {
    if(!is_bool($price)||!is_bool($stock))return agw_error('Informe preferências booleanas.');
    if($stock&&!agw_restock_allowed())return agw_error('Esta loja não trabalha com reposição.',422);
    return agw_lock(static function()use($id,$price,$stock){
        global $wpdb;$i=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.agw_table('items').' WHERE id=%d',$id));
        if(!$i || is_wp_error(agw_list((int)$i->list_id)))return agw_error('Item não encontrado.',404);
        // Only an authenticated owner can authorize mail to the authenticated account address; no arbitrary recipient field.
        $u=wp_get_current_user();if(!$u->ID || !is_email($u->user_email))return agw_error('Entre na sua conta para escolher avisos por e-mail.',403);
        $p=agw_product((int)$i->product_id,(int)$i->variation_id);if(is_wp_error($p) && ($price||$stock))return $p;
        $t=agw_table('alerts');
        if(!agw_restock_allowed())$stock=(bool)$wpdb->get_var($wpdb->prepare("SELECT restock FROM $t WHERE item_id=%d",$id));
        if(!$price&&!$stock){$ok=$wpdb->delete($t,['item_id'=>$id]);}
        else {$ok=$wpdb->replace($t,['item_id'=>$id,'email'=>strtolower($u->user_email),'price_drop'=>(int)$price,'restock'=>(int)$stock,'reference_price'=>$p->get_price()===''?null:$p->get_price(),'in_stock'=>(int)$p->is_in_stock(),'consent_at'=>current_time('mysql',true)]);}
        return $ok===false?agw_error('Falha ao salvar preferências.',503):['saved'=>true];
    });
}
function agw_alert_active($active,$id,$type) {
    if(!in_array($type,['price_drop','restock'],true)||($type==='restock'&&!agw_restock_allowed()))return false;
    global $wpdb;$a=agw_table('alerts');$i=agw_table('items');$l=agw_table('lists');
    $r=$wpdb->get_row($wpdb->prepare("SELECT a.*,i.product_id,i.variation_id,l.owner_key,l.owner_user,l.provenance,l.source_key FROM $a a JOIN $i i ON i.id=a.item_id JOIN $l l ON l.id=i.list_id WHERE a.item_id=%d",$id));
    if(!$r || !$r->$type)return false;
    $product=agw_product((int)$r->product_id,(int)$r->variation_id);if(is_wp_error($product)||!agw_is_available($product))return false;
    $uid=str_starts_with($r->owner_key,'u:')?(int)substr($r->owner_key,2):($r->source_key?(int)$r->owner_user:0);
    $u=$uid?get_userdata($uid):false;
    if(function_exists('agme_alert_covered') && agme_alert_covered($r->email,(int)$r->product_id,(int)$r->variation_id,$type))return false;
    return $u && strcasecmp($u->user_email,$r->email)===0;
}
add_filter('agme_wishlist_active','agw_alert_active',10,3);
add_action('action_scheduler_init',static function(){
    if(!as_has_scheduled_action('agw_alert_scan',[], 'agw'))as_schedule_recurring_action(time()+60,300,'agw_alert_scan',[],'agw',true);
});
/** Bounded keyset scan; detection and Marketing events run only in Action Scheduler. */
add_action('agw_alert_scan',static function(){
    agw_lock(static function(){
        global $wpdb;$t=agw_table('alerts');$i=agw_table('items');$cursor=(int)get_option('agw_alert_cursor',0);
        $rows=$wpdb->get_results($wpdb->prepare("SELECT a.*,i.product_id,i.variation_id FROM $t a JOIN $i i ON i.id=a.item_id WHERE a.item_id>%d ORDER BY a.item_id LIMIT 100",$cursor));
        foreach($rows as $r){
            $p=agw_product((int)$r->product_id,(int)$r->variation_id);if(is_wp_error($p))continue;
            $price=$p->get_price();$stock=$p->is_in_stock();
            $types=[];if($price!=='' && $r->reference_price!==null && (float)$price>0 && (float)$price<(float)$r->reference_price)$types[]='price_drop';
            if(agw_restock_allowed() && $stock && !$r->in_stock)$types[]='restock';
            foreach($types as $type)if(agw_alert_active(false,(int)$r->item_id,$type))do_action('agme_wishlist_alert',['type'=>$type,'item_id'=>(int)$r->item_id,'email'=>$r->email,'product_id'=>(int)$r->product_id,'variation_id'=>(int)$r->variation_id,'price'=>$price]);
            $wpdb->update($t,['reference_price'=>$price===''?null:$price,'in_stock'=>(int)$stock],['item_id'=>$r->item_id]);
        }
        // Remove orphan preferences without touching source data or imported provenance.
        $wpdb->query("DELETE a FROM $t a LEFT JOIN $i i ON i.id=a.item_id WHERE i.id IS NULL");
        update_option('agw_alert_cursor',count($rows)===100?(int)end($rows)->item_id:0,false);
    });
});
add_action('rest_api_init',static function(){register_rest_route('archgti-wishlist/v1','/alerts',['methods'=>'POST','permission_callback'=>'agw_permission','callback'=>static fn($r)=>agw_set_alerts(absint($r['item_id']),$r['price_drop'],$r['restock'])]);});
// Recheck recipient identity as well as preference when the Marketing queue dispatches.
add_filter('agme_dispatch_veto',static function($veto,$message,$contact){
    if($veto || !str_starts_with($message['idempotency_key'],'wf:') || !function_exists('agme_execution'))return $veto;
    $parts=explode(':',$message['idempotency_key']);$e=agme_execution((int)($parts[2]??0));$lead=$e['context']['lead']??'';
    if(!preg_match('/^wl:([0-9]+):(price_drop|restock)$/D',$lead,$m))return $veto;
    global $wpdb;$email=$wpdb->get_var($wpdb->prepare('SELECT email FROM '.agw_table('alerts').' WHERE item_id=%d',$m[1]));
    return $email && strcasecmp($email,$contact['email'])===0 && agw_alert_active(false,(int)$m[1],$m[2])?$veto:'preferência de favoritos revogada ou destinatário alterado';
},20,3);
