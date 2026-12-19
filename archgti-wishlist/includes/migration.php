<?php
defined('ABSPATH') || exit;
/** Read-only exporter. Bounds permit resumable exports without scanning all production data. */
function agw_export_ti($after=0,$limit=50) {
    global $wpdb;$l=$wpdb->prefix.'tinvwl_lists';$i=$wpdb->prefix.'tinvwl_items';
    foreach([$l,$i] as $t)if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$wpdb->esc_like($t)))!==$t)return agw_error('Tabelas TI Wishlist não disponíveis. Exporte no ambiente autorizado.');
    $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $l WHERE ID>%d ORDER BY ID LIMIT %d",$after,max(1,min(100,$limit))),ARRAY_A);
    foreach($rows as &$row)$row['items']=$wpdb->get_results($wpdb->prepare("SELECT * FROM $i WHERE wishlist_id=%d ORDER BY ID",$row['ID']),ARRAY_A);
    return ['schema'=>1,'source'=>'ti-wishlist','timezone'=>wp_timezone_string(),'lists'=>$rows];
}
function agw_snapshot($id) {
    global $wpdb;$l=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.agw_table('lists').' WHERE id=%d',$id),ARRAY_A);
    $i=$wpdb->get_results($wpdb->prepare('SELECT * FROM '.agw_table('items').' WHERE list_id=%d ORDER BY id',$id),ARRAY_A);
    $a=$wpdb->get_results($wpdb->prepare('SELECT a.* FROM '.agw_table('alerts').' a JOIN '.agw_table('items').' i ON i.id=a.item_id WHERE i.list_id=%d ORDER BY a.item_id',$id),ARRAY_A);
    return hash('sha256',wp_json_encode($a?[$l,$i,$a]:[$l,$i]));
}
function agw_source_date($date,$timezone) {
    try{$d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$date,new DateTimeZone($timezone));if(!$d || $d->format('Y-m-d H:i:s')!==$date)return false;return $d->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');}catch(Throwable $e){return false;}
}
function agw_import_ti($data,$apply=false) {
    if(($data['schema']??0)!==1 || ($data['source']??'')!=='ti-wishlist' || !is_array($data['lists']??null) || count($data['lists'])>100)return agw_error('Formato inválido: até 100 listas por lote.');
    $prepared=[];$seen=[];
    foreach($data['lists'] as $list) {
        $key='ti:'.($list['ID']??'');$date=agw_source_date($list['date']??'', $data['timezone']??'');
        if(!ctype_digit((string)($list['ID']??'')) || (int)$list['ID']<1 || isset($seen[$key]) || !$date || !is_array($list['items']??null) || count($list['items'])>500)return agw_error('Lista inválida, data desconhecida, duplicada ou acima de 500 itens; nada importado.');
        $seen[$key]=true;$items=[];$pairs=[];
        foreach($list['items'] as $item) {
            $pair=($item['product_id']??'').':'.($item['variation_id']??'');$d=agw_source_date($item['date']??'', $data['timezone']??'');
            if(!$d || empty($item['ID']) || (int)($item['wishlist_id']??0)!==(int)$list['ID'] || (int)($item['product_id']??0)<1 || (int)($item['variation_id']??0)<0 || isset($pairs[$pair]))return agw_error('Item inválido/duplicado; reconcilie o export sem descartar registros.');
            $pairs[$pair]=true;$items[]=['product_id'=>(int)$item['product_id'],'variation_id'=>(int)$item['variation_id'],'created_at'=>$d,'provenance'=>wp_json_encode($item)];
        }
        $prepared[]=['key'=>$key,'date'=>$date,'raw'=>$list,'items'=>$items];
    }
    if(!$apply)return ['mode'=>'dry-run','lists'=>count($prepared),'notice'=>'Nenhum dado alterado. Listas importadas ficam privadas; visitantes exigem reconciliação de titularidade.'];
    return agw_lock(static function()use($prepared){
        global $wpdb;$l=agw_table('lists');$i=agw_table('items');$batch=bin2hex(random_bytes(12));$manifest=[];$skipped=0;
        $wpdb->query('START TRANSACTION');
        foreach($prepared as $entry){
            $existing=$wpdb->get_row($wpdb->prepare("SELECT * FROM $l WHERE source_key=%s",$entry['key']));
            if($existing){if($existing->provenance!==wp_json_encode($entry['raw'])){$wpdb->query('ROLLBACK');return agw_error('Origem já importada com conteúdo diferente. Reconcile antes de repetir.',409);}$skipped++;continue;}
            $ok=$wpdb->insert($l,['owner_key'=>'import:'.$entry['key'],'owner_user'=>(int)($entry['raw']['author']??0),'title'=>sanitize_text_field($entry['raw']['title']??'Lista importada'),'created_at'=>$entry['date'],'source_key'=>$entry['key'],'provenance'=>wp_json_encode($entry['raw'])]);$id=(int)$wpdb->insert_id;
            if(!$ok){$wpdb->query('ROLLBACK');return agw_error('Falha ao importar lista.',503);}
            foreach($entry['items'] as $item)if(!$wpdb->insert($i,['list_id'=>$id]+$item)){$wpdb->query('ROLLBACK');return agw_error('Falha ao importar item.',503);}
            $manifest[$id]=agw_snapshot($id);
        }
        if($manifest && !add_option('agw_migration_'.$batch,$manifest,'',false)){$wpdb->query('ROLLBACK');return agw_error('Falha ao registrar rollback.',503);}
        if($wpdb->query('COMMIT')===false)return agw_error('Falha ao confirmar importação.',503);
        return ['batch'=>$batch,'created'=>count($manifest),'skipped'=>$skipped];
    });
}
function agw_rollback_ti($batch,$apply=false) {
    if(!preg_match('/^[a-f0-9]{24}$/D',$batch))return agw_error('Lote inválido.');
    return agw_lock(static function()use($batch,$apply){
        global $wpdb;$manifest=get_option('agw_migration_'.$batch);if(!is_array($manifest))return agw_error('Lote não encontrado.',404);
        foreach($manifest as $id=>$hash)if(!hash_equals($hash,agw_snapshot($id)))return agw_error('Lista alterada após migração; rollback bloqueado para preservar alterações.',409);
        if(!$apply)return ['mode'=>'dry-run','lists'=>count($manifest)];
        $wpdb->query('START TRANSACTION');foreach($manifest as $id=>$hash){if($wpdb->delete(agw_table('items'),['list_id'=>$id])===false || $wpdb->delete(agw_table('lists'),['id'=>$id])===false){$wpdb->query('ROLLBACK');return agw_error('Falha no rollback.',503);}}
        if(!delete_option('agw_migration_'.$batch)){$wpdb->query('ROLLBACK');return agw_error('Falha ao encerrar lote.',503);}$wpdb->query('COMMIT');return ['removed'=>count($manifest)];
    });
}
if(defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('archgti-wishlist',static function($args,$assoc){
        $command=$args[0]??'';$r=agw_error('Use export-ti, import-ti ou rollback-ti.');
        if($command==='export-ti')$r=agw_export_ti(absint($assoc['after']??0),absint($assoc['limit']??50));
        if($command==='import-ti'){$file=$args[1]??'';if(!is_readable($file)||filesize($file)>16*1024*1024)WP_CLI::error('Arquivo ilegível ou maior que 16 MiB.');$r=agw_import_ti(json_decode(file_get_contents($file),true)??[],isset($assoc['apply']));}
        if($command==='rollback-ti')$r=agw_rollback_ti($args[1]??'',isset($assoc['apply']));
        if(is_wp_error($r))WP_CLI::error($r->get_error_message());WP_CLI::line(wp_json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
    });
}
/** Guest ownership adapter for the signed TI credential present in this workspace. Public share keys never suffice. */
function agw_claim_ti_guest($source_id) {
    return agw_lock(static function()use($source_id){
        global $wpdb;$owner=agw_owner();if(!$owner)return agw_error('Inicie a sessão de favoritos.',403);
        $l=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.agw_table('lists').' WHERE source_key=%s','ti:'.$source_id));
        $raw=$l?json_decode($l->provenance,true):[];$token=$_COOKIE['tinv_wishlist_owner']??'';
        if(!$l || !empty($raw['author']) || !is_string($token) || !preg_match('/^([1-9][0-9]*)\.([0-9]{10})\.([a-f0-9]{64})$/D',$token,$m) || (int)$m[1]!==$source_id || (int)$m[2]<=time())return agw_error('Comprovação de titularidade TI ausente ou expirada.',403);
        $expected=hash_hmac('sha256','tinvwl|guest-owner|'.$source_id.'|'.($raw['share_key']??'').'|'.$m[2],wp_salt('auth'));
        if(!hash_equals($expected,$m[3]))return agw_error('Comprovação de titularidade inválida.',403);
        // A separate list prevents collision with the customer's native default. Claims are intentionally rollback-visible.
        $claim='claim:'.hash('sha256',$owner).':'.$source_id;
        if($l->owner_key!==('import:ti:'.$source_id) && $l->owner_key!==$claim)return agw_error('Lista já reconciliada com outro titular.',409);
        if($wpdb->update(agw_table('lists'),['owner_key'=>$claim,'owner_user'=>get_current_user_id()],['id'=>$l->id])===false)return agw_error('Falha ao reconciliar lista.',503);
        return ['list_id'=>(int)$l->id,'claimed'=>true];
    });
}
add_action('rest_api_init',static function(){register_rest_route('archgti-wishlist/v1','/claim-ti',['methods'=>'POST','permission_callback'=>'agw_permission','callback'=>static fn($r)=>agw_claim_ti_guest(absint($r['source_id']))]);});
add_action('wp_login',static function($login,$user){
    $secret=agw_guest_secret();if(!$secret)return;
    agw_lock(static function()use($secret,$user){
        global $wpdb;$t=agw_table('lists');$from='claim:'.hash('sha256','g:'.hash('sha256',$secret)).':';$to='claim:'.hash('sha256','u:'.$user->ID).':';
        $wpdb->query($wpdb->prepare("UPDATE $t SET owner_key=CONCAT(%s,SUBSTRING(owner_key,%d)),owner_user=%d WHERE owner_key LIKE %s",$to,strlen($from)+1,$user->ID,$wpdb->esc_like($from).'%'));
    });
},9,2);
