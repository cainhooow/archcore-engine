<?php
defined('ABSPATH') || exit;
function agr_comment_fingerprint($id) {
    $c=get_comment($id);if(!$c)return '';
    global $wpdb;$children=$wpdb->get_results($wpdb->prepare("SELECT * FROM $wpdb->comments WHERE comment_parent=%d ORDER BY comment_ID",$id),ARRAY_A);
    $photos=$wpdb->get_results($wpdb->prepare('SELECT id,mime,SHA2(content,256) digest,consent_at FROM '.agr_table('photos').' WHERE comment_id=%d ORDER BY id',$id),ARRAY_A);
    return hash('sha256',wp_json_encode(($children||$photos)?[$c->to_array(),get_comment_meta($id),$children,$photos]:[$c->to_array(),get_comment_meta($id),[]]));
}
/** Normalized authorized export; rejects incomplete records rather than inventing content/status. */
function agr_import_ryviu($data,$apply=false) {
    if(($data['schema']??0)!==1 || ($data['source']??'')!=='ryviu' || !is_array($data['reviews']??null) || count($data['reviews'])>100)return agr_error('Formato inválido: até 100 avaliações por lote.');
    $prepared=[];$seen=[];
    foreach($data['reviews'] as $r) {
        $key='ryviu:'.($r['id']??'');$p=wc_get_product((int)($r['product_id']??0));$rating=$r['rating']??0;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)($r['created_at_gmt']??''),new DateTimeZone('UTC'));
        if(!preg_match('/^ryviu:[a-zA-Z0-9_-]{1,100}$/D',$key) || isset($seen[$key]) || !$p || !$p->is_type(['simple','variable','grouped','external']) || !is_int($rating) || $rating<1 || $rating>5 || !is_email($r['email']??'') || !is_string($r['comment']??null) || !trim($r['comment']) || strlen($r['comment'])>10000 || !$date || $date->format('Y-m-d H:i:s')!==$r['created_at_gmt'] || !in_array($r['status']??'',['approved','pending','spam','trash'],true) || !is_string($r['author']??null))return agr_error('Registro incompleto/inválido; não substituir metadados agregados por avaliações.');
        // Remote photos remain in provenance, not published without explicit evidence of permission and a separate media qualification.
        $extras=agr_prepare_extras($r);if(is_wp_error($extras))return $extras;
        $seen[$key]=true;$prepared[]=['key'=>$key,'raw'=>$r,'extras'=>$extras];
    }
    if(!$apply)return ['mode'=>'dry-run','reviews'=>count($prepared),'notice'=>'Compra verificada recalculada localmente; fotos remotas preservadas na origem e aguardam qualificação.'];
    return agr_lock(static function()use($prepared){
        global $wpdb;$t=agr_table('imports');$created=[];$skipped=0;
        foreach($prepared as $entry){
            $r=$entry['raw'];$existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE source_key=%s",$entry['key']));
            if($existing){if($existing->raw_data!==wp_json_encode($r))return agr_error('Origem já importada com conteúdo diferente; lote anterior permanece.',409);$skipped++;continue;}
            // Do not silently merge potentially distinct records or duplicate an existing native review.
            if(get_comments(['post_id'=>$r['product_id'],'author_email'=>$r['email'],'type'=>'review','count'=>true,'status'=>'all']))return agr_error('Possível duplicata local. Reconcilie explicitamente; registros anteriores do lote permanecem.',409);
            $user=get_user_by('email',$r['email']);$order=!empty($r['order_id'])?wc_get_order((int)$r['order_id']):false;
            $verified=$order && strcasecmp($order->get_billing_email(),$r['email'])===0 && agr_verified($order,(int)$r['product_id']);
            $id=wp_insert_comment(['comment_post_ID'=>$r['product_id'],'comment_author'=>sanitize_text_field($r['author']),'comment_author_email'=>$r['email'],'comment_content'=>wp_kses_post($r['comment']),'comment_date_gmt'=>$r['created_at_gmt'],'comment_date'=>get_date_from_gmt($r['created_at_gmt']),'comment_type'=>'review','comment_approved'=>['approved'=>1,'pending'=>0,'spam'=>'spam','trash'=>'trash'][$r['status']],'user_id'=>$user?$user->ID:0,'comment_meta'=>['rating'=>$r['rating'],'verified'=>$verified?1:0,'_agr_source'=>'ryviu','_agr_source_id'=>$r['id']]]);
            if(!$id)return agr_error('Falha ao criar avaliação; registros anteriores permanecem.',503);
            $extras=$entry['extras'];$children=[];$failed=false;
            foreach($extras['replies'] as $reply){
                $child=wp_insert_comment(['comment_post_ID'=>$r['product_id'],'comment_parent'=>$id,'comment_author'=>sanitize_text_field($reply['author']),'comment_content'=>wp_kses_post($reply['comment']),'comment_date_gmt'=>$reply['created_at_gmt'],'comment_date'=>get_date_from_gmt($reply['created_at_gmt']),'comment_type'=>'comment','comment_approved'=>['approved'=>1,'pending'=>0,'spam'=>'spam','trash'=>'trash'][$reply['status']],'comment_meta'=>['_agr_source_id'=>$reply['id']]]);
                if(!$child){$failed=true;break;}$children[]=$child;
            }
            foreach($extras['photos'] as $photo)if(!$wpdb->insert(agr_table('photos'),['comment_id'=>$id,'mime'=>$photo['mime'],'content'=>$photo['content'],'consent_at'=>$photo['consent_at']]))$failed=true;
            if($extras['photos'])update_comment_meta($id,'_agr_photo_consent',$extras['photos'][0]['consent_at']);
            if($failed){foreach($children as $child)wp_delete_comment($child,true);$wpdb->delete(agr_table('photos'),['comment_id'=>$id]);wp_delete_comment($id,true);return agr_error('Falha nos anexos/respostas; registro atual revertido.',503);}
            $ok=$wpdb->insert($t,['source_key'=>$entry['key'],'comment_id'=>$id,'fingerprint'=>agr_comment_fingerprint($id),'raw_data'=>wp_json_encode($r),'created_at'=>current_time('mysql',true)]);
            if(!$ok){foreach($children as $child)wp_delete_comment($child,true);$wpdb->delete(agr_table('photos'),['comment_id'=>$id]);wp_delete_comment($id,true);return agr_error('Falha no registro de procedência; registros anteriores permanecem.',503);}
            $created[]=$entry['key'];if(class_exists('WC_Comments'))WC_Comments::clear_transients($r['product_id']);
        }
        return ['created'=>$created,'skipped'=>$skipped,'rollback'=>'rollback-ryviu SOURCE_ID (prévia por padrão)'];
    });
}
function agr_rollback_ryviu($source_id,$apply=false) {
    return agr_lock(static function()use($source_id,$apply){
        global $wpdb;$t=agr_table('imports');$r=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE source_key=%s",'ryviu:'.$source_id));if(!$r)return agr_error('Origem não encontrada.',404);
        if(!hash_equals($r->fingerprint,agr_comment_fingerprint((int)$r->comment_id)))return agr_error('Avaliação alterada/respondida após importação. Rollback bloqueado.',409);
        if(!$apply)return ['mode'=>'dry-run','comment_id'=>(int)$r->comment_id];
        $tables=[$wpdb->comments,$wpdb->commentmeta,agr_table('photos'),agr_table('imports')];
        $engines=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN (%s,%s,%s,%s) AND ENGINE='InnoDB'",...$tables));
        if($engines!==4)return agr_error('Rollback exige tabelas transacionais InnoDB; nenhuma exclusão realizada.',409);
        $product=get_comment($r->comment_id)->comment_post_ID;
        $children=get_comments(['parent'=>$r->comment_id,'status'=>'all','number'=>0]);
        if($wpdb->query('START TRANSACTION')===false)return agr_error('Não foi possível iniciar rollback.',503);
        $ok=true;
        foreach($children as $child)if(!wp_delete_comment($child->comment_ID,true)){$ok=false;break;}
        if($ok && $wpdb->delete(agr_table('photos'),['comment_id'=>$r->comment_id])===false)$ok=false;
        if($ok && !wp_delete_comment($r->comment_id,true))$ok=false;
        if($ok && $wpdb->delete($t,['id'=>$r->id])===false)$ok=false;
        if(!$ok){$wpdb->query('ROLLBACK');clean_comment_cache($r->comment_id);foreach($children as $child)clean_comment_cache($child->comment_ID);return agr_error('Falha no rollback; exclusões revertidas.',503);}
        if($wpdb->query('COMMIT')===false)return agr_error('Falha ao confirmar rollback. Confira a procedência antes de repetir.',503);
        if(class_exists('WC_Comments'))WC_Comments::clear_transients($product);return ['removed'=>true];
    });
}
if(defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('archgti-reviews',static function($args,$assoc){
        $cmd=$args[0]??'';$r=agr_error('Use import-ryviu ou rollback-ryviu.');
        if($cmd==='import-ryviu'){$f=$args[1]??'';if(!is_readable($f)||filesize($f)>16*1024*1024)WP_CLI::error('Arquivo ilegível ou maior que 16 MiB.');$r=agr_import_ryviu(json_decode(file_get_contents($f),true)??[],isset($assoc['apply']));}
        if($cmd==='rollback-ryviu')$r=agr_rollback_ryviu($args[1]??'',isset($assoc['apply']));
        if(is_wp_error($r))WP_CLI::error($r->get_error_message());WP_CLI::line(wp_json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    });
}
