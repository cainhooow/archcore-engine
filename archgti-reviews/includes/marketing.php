<?php
defined('ABSPATH') || exit;
/** Scheduler-safe signed capabilities, hash only at rest, 31-day validity and binding to the current order. */
function agr_marketing_token($r) {
    return hash_hmac('sha256','marketing:'.$r->order_id.':'.$r->binding_hash.':'.$r->expires_at.':'.$r->created_at,wp_salt('auth'));
}
function agr_marketing_links($links,$id) {
    $result=agr_lock(static function()use($id){
        global $wpdb;$o=wc_get_order($id);if(!$o || !in_array($o->get_status(),['processing','completed'],true) || !is_email($o->get_billing_email()))return [];
        $binding=agr_link_binding($o);$t=agr_table('links');
        $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE order_id=%d AND binding_hash=%s AND automated=1 AND revoked=0 AND expires_at>=%s ORDER BY id DESC LIMIT 1",$id,$binding,gmdate('Y-m-d H:i:s',time()+30*DAY_IN_SECONDS)));
        if(!$r){
            $r=(object)['order_id'=>$id,'binding_hash'=>$binding,'expires_at'=>gmdate('Y-m-d H:i:s',time()+31*DAY_IN_SECONDS),'created_at'=>current_time('mysql',true)];
            if(!$wpdb->insert($t,(array)$r+['automated'=>1,'token_hash'=>hash('sha256',agr_marketing_token($r))]))return [];
        }
        $token=agr_marketing_token($r);$out=[];
        foreach(['product','order'] as $kind)$out[$kind]=add_query_arg(['agr_review'=>'1','agr_kind'=>$kind],set_url_scheme(home_url('/'),'https')).'#token='.$token;
        return $out;
    });
    return is_wp_error($result)?[]:$result;
}
add_filter('agme_review_links','agr_marketing_links',10,2);
add_filter('agme_review_submitted',static function($submitted,$id){
    global $wpdb;
    return $submitted || (bool)$wpdb->get_var($wpdb->prepare('SELECT id FROM '.agr_table('surveys').' WHERE order_id=%d',$id)) || (bool)get_comments(['type'=>'review','status'=>'all','meta_key'=>'_agr_order_id','meta_value'=>$id,'count'=>true]);
},10,2);
add_action('archgti_reviews/review_submitted',static function($r){do_action('agme_review_received',['review_id'=>'agr:product:'.$r['comment_id'],'order_id'=>$r['order_id'],'kind'=>'product','rating'=>$r['rating'],'product_id'=>$r['product_id']]);});
add_action('archgti_reviews/survey_submitted',static function($r){do_action('agme_review_received',['review_id'=>'agr:order:'.$r['survey_id'],'order_id'=>$r['order_id'],'kind'=>'order','rating'=>$r['overall'],'product_id'=>0]);});
