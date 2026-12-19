<?php
defined('ABSPATH') || exit;
function agr_table($s) { global $wpdb;return $wpdb->prefix.'agr_'.$s; }
function agr_error($m,$s=400) { return new WP_Error('agr_error',$m,['status'=>$s]); }
function agr_install() {
    global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';$c=$wpdb->get_charset_collate();
    $tables=[
        'links'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, token_hash varchar(64) NOT NULL, order_id bigint unsigned NOT NULL, binding_hash varchar(64) NOT NULL, expires_at datetime NOT NULL, revoked tinyint NOT NULL DEFAULT 0, automated tinyint NOT NULL DEFAULT 0, created_at datetime NOT NULL, PRIMARY KEY  (id), UNIQUE KEY token_hash (token_hash), KEY order_id (order_id)",
        'claims'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, subject varchar(64) NOT NULL, comment_id bigint unsigned NOT NULL DEFAULT 0, created_at datetime NOT NULL, PRIMARY KEY  (id), UNIQUE KEY subject (subject)",
        'surveys'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, order_id bigint unsigned NOT NULL, product tinyint NOT NULL, service tinyint NOT NULL, delivery tinyint NOT NULL, packaging tinyint NOT NULL, overall tinyint NOT NULL, recommend tinyint NOT NULL, feedback text NOT NULL, complaint_status varchar(20) NOT NULL DEFAULT 'open', merchant_note text NULL, created_at datetime NOT NULL, updated_at datetime NOT NULL, PRIMARY KEY  (id), UNIQUE KEY order_id (order_id)",
        'photos'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, comment_id bigint unsigned NOT NULL, mime varchar(40) NOT NULL, content longblob NOT NULL, consent_at datetime NOT NULL, PRIMARY KEY  (id), KEY comment_id (comment_id)",
        'imports'=>"id bigint unsigned NOT NULL AUTO_INCREMENT, source_key varchar(120) NOT NULL, comment_id bigint unsigned NOT NULL, fingerprint varchar(64) NOT NULL, raw_data longtext NOT NULL, created_at datetime NOT NULL, PRIMARY KEY  (id), UNIQUE KEY source_key (source_key)"
    ];
    foreach($tables as $suffix=>$fields) { $t=agr_table($suffix);dbDelta("CREATE TABLE $t (\n".str_replace(', ',",\n",$fields)."\n) ENGINE=InnoDB $c;"); }
}
function agr_lock(callable $work) {
    global $wpdb;$key='agr_'.md5(DB_NAME.$wpdb->prefix);
    if('1'!==(string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)',$key)))return agr_error('Operação ocupada. Tente novamente.',409);
    try{return $work();}finally{$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key));}
}
// Tokens never appear in events or administrative listings. One token grants only its order's review/survey scopes.
function agr_issue_link($order_id,$days=30) {
    global $wpdb;$o=wc_get_order($order_id);
    if(!$o || !current_user_can('manage_woocommerce') || !current_user_can('edit_shop_order',$order_id))return agr_error('Pedido não autorizado.',403);
    if(!in_array($o->get_status(),['processing','completed'],true))return agr_error('O pedido precisa estar em processamento ou concluído.');
    $token=bin2hex(random_bytes(32));
    if(!$wpdb->insert(agr_table('links'),['token_hash'=>hash('sha256',$token),'order_id'=>$order_id,'binding_hash'=>agr_link_binding($o),'expires_at'=>gmdate('Y-m-d H:i:s',time()+max(1,min(90,$days))*DAY_IN_SECONDS),'created_at'=>current_time('mysql',true)]))return agr_error('Falha ao criar link.',503);
    return ['url'=>add_query_arg('agr_review','1',home_url('/')).'#token='.$token,'expires_in_days'=>max(1,min(90,$days))];
}
function agr_context($token='',$order_id=0) {
    global $wpdb;
    if($token) {
        if(!is_string($token)||!preg_match('/^[a-f0-9]{64}$/D',$token))return agr_error('Link inválido.',403);
        $r=$wpdb->get_row($wpdb->prepare('SELECT * FROM '.agr_table('links').' WHERE token_hash=%s',hash('sha256',$token)));
        if(!$r || $r->revoked || $r->expires_at<=gmdate('Y-m-d H:i:s'))return agr_error('Link inválido ou expirado.',403);
        $order_id=(int)$r->order_id;
    }
    $o=function_exists('wc_get_order')?wc_get_order($order_id):false;
    if(!$o || (!$token && (!get_current_user_id() || (int)$o->get_customer_id()!==get_current_user_id())))return agr_error('Pedido não autorizado.',403);
    if(!in_array($o->get_status(),['processing','completed'],true))return agr_error('Pedido indisponível para avaliação.',403);
    if($token && !hash_equals($r->binding_hash,agr_link_binding($o)))return agr_error('Pedido alterado; solicite novo link.',403);
    return $o;
}
function agr_link_binding($o){$items=[];foreach($o->get_items() as $id=>$i)$items[]=[$id,$i->get_product_id(),$i->get_variation_id(),$i->get_quantity()];return hash('sha256',wp_json_encode([$o->get_customer_id(),strtolower($o->get_billing_email()),$items]));}
function agr_order_products($order) {
    $out=[];foreach($order->get_items() as $item) {
        $p=wc_get_product($item->get_product_id());
        if($p && $p->get_status()==='publish')$out[$p->get_id()]=['id'=>$p->get_id(),'name'=>$p->get_name()];
    }return array_values($out);
}
function agr_subject($email,$product) { return hash_hmac('sha256',strtolower(trim($email)).':'.$product,wp_salt('auth')); }
function agr_verified($order,$product_id) {
    // An export's "verified" flag never participates. Require a real eligible local order and matching item.
    if(!in_array($order->get_status(),['processing','completed'],true))return false;
    foreach($order->get_items() as $item) if((int)$item->get_product_id()===$product_id && $item->get_quantity()>0)return true;
    return false;
}
function agr_submit_review($order,$raw,$photos=[]) {
    return agr_lock(static function() use($order,$raw,$photos) {
        global $wpdb;$id=filter_var($raw['product_id']??null,FILTER_VALIDATE_INT);$rating=filter_var($raw['rating']??null,FILTER_VALIDATE_INT);
        $text=sanitize_textarea_field($raw['comment']??'');
        $p=$id?wc_get_product($id):false;
        if(!$p || $p->get_status()!=='publish' || !$p->get_reviews_allowed() || !agr_verified($order,$id))return agr_error('Produto fora do escopo do pedido.',403);
        if(!$rating || $rating<1 || $rating>5 || !$text || strlen($text)>10000)return agr_error('Informe nota de 1 a 5 e comentário de até 10.000 bytes.');
        $email=$order->get_billing_email();if(!is_email($email))return agr_error('Pedido sem e-mail válido.');
        $subject=agr_subject($email,$id);$claims=agr_table('claims');
        if($wpdb->get_var($wpdb->prepare("SELECT id FROM $claims WHERE subject=%s",$subject)) || get_comments(['post_id'=>$id,'author_email'=>$email,'type'=>'review','count'=>true,'status'=>'all']))return agr_error('Já existe uma avaliação deste cliente para o produto.',409);
        if(count($photos)>3)return agr_error('Envie até três fotos.');
        if($photos && ($raw['photo_consent']??'')!=='yes')return agr_error('Autorize a publicação das fotos.');
        $checked=[];foreach($photos as $photo) { $r=agr_validate_photo($photo);if(is_wp_error($r))return $r;$checked[]=$r; }
        if(!$wpdb->insert($claims,['subject'=>$subject,'created_at'=>current_time('mysql',true)]))return agr_error('Avaliação duplicada ou indisponível.',409);
        $name=trim($order->get_billing_first_name().' '.$order->get_billing_last_name());
        // Always pending, independent of rating. Standard WordPress moderation controls publication.
        $comment=wp_insert_comment(['comment_post_ID'=>$id,'comment_author'=>$name?:'Cliente','comment_author_email'=>$email,'comment_content'=>$text,'comment_type'=>'review','comment_approved'=>0,'user_id'=>$order->get_customer_id(),'comment_meta'=>['rating'=>$rating,'verified'=>1,'_agr_order_id'=>$order->get_id(),'_agr_source'=>'native','_agr_photo_consent'=>$photos?current_time('mysql',true):'']]);
        if(!$comment){$wpdb->delete($claims,['subject'=>$subject]);return agr_error('Não foi possível salvar a avaliação.',503);}
        $ok=$wpdb->update($claims,['comment_id'=>$comment],['subject'=>$subject])!==false;
        foreach($checked as $photo) if(!$wpdb->insert(agr_table('photos'),['comment_id'=>$comment,'mime'=>$photo['mime'],'content'=>$photo['content'],'consent_at'=>current_time('mysql',true)]))$ok=false;
        if(!$ok){wp_delete_comment($comment,true);$wpdb->delete(agr_table('photos'),['comment_id'=>$comment]);$wpdb->delete($claims,['subject'=>$subject]);return agr_error('Não foi possível salvar as fotos. Tente novamente.',503);}
        do_action('archgti_reviews/review_submitted',['version'=>1,'comment_id'=>(int)$comment,'product_id'=>$id,'order_id'=>(int)$order->get_id(),'rating'=>$rating,'verified'=>true,'status'=>'pending','occurred_at'=>gmdate('c')]);
        return ['comment_id'=>(int)$comment,'status'=>'pending','message'=>'Avaliação recebida para moderação.'];
    });
}
function agr_validate_photo($file) {
    if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']??'') || ($file['size']??0)>1024*1024)return agr_error('Foto inválida; máximo de 1 MiB por foto.');
    return agr_process_photo($file['tmp_name']);
}
function agr_process_photo($path) {
    $info=@getimagesize($path);
    if(!$info || !in_array($info['mime'],['image/jpeg','image/png','image/webp'],true) || $info[0]>6000 || $info[1]>6000 || $info[0]*$info[1]>16000000)return agr_error('Use JPEG, PNG ou WebP de até 16 megapixels.');
    // Re-encode through WP image editor to discard EXIF/location and non-image payloads.
    require_once ABSPATH.'wp-admin/includes/file.php';
    $editor=wp_get_image_editor($path);if(is_wp_error($editor))return agr_error('Processamento de imagem indisponível.',503);
    if($info[0]>1600 || $info[1]>1600){$resized=$editor->resize(1600,1600,false);if(is_wp_error($resized))return agr_error('Falha ao redimensionar imagem.');}
    $tmp=wp_tempnam('agr-photo.jpg');if(!$tmp)return agr_error('Armazenamento temporário indisponível.',503);$saved=$editor->save($tmp,'image/jpeg');
    if(is_wp_error($saved)){@unlink($tmp);return agr_error('Falha ao processar imagem.');}
    $content=file_get_contents($saved['path']);@unlink($saved['path']);if($tmp!==$saved['path'])@unlink($tmp);
    if(!$content || strlen($content)>1024*1024)return agr_error('Foto processada muito grande.');
    return ['mime'=>'image/jpeg','content'=>$content];
}
function agr_submit_survey($order,$raw) {
    global $wpdb;$data=[];
    foreach(['product','service','delivery','packaging','overall'] as $k) {
        $n=filter_var($raw[$k]??null,FILTER_VALIDATE_INT);if($n===false || $n<1 || $n>5)return agr_error('Preencha cada nota de 1 a 5.');$data[$k]=$n;
    }
    $rec=filter_var($raw['recommend']??null,FILTER_VALIDATE_INT);
    if(!in_array($rec,[0,1],true))return agr_error('Informe se recomenda a loja.');
    $text=sanitize_textarea_field($raw['feedback']??'');if(strlen($text)>10000)return agr_error('Comentário muito longo.');
    $now=current_time('mysql',true);
    return agr_lock(static function()use($wpdb,$order,$data,$rec,$text,$now) {
        $t=agr_table('surveys');
        if($wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE order_id=%d",$order->get_id())))return agr_error('Pesquisa já respondida para este pedido.',409);
        if(!$wpdb->insert($t,$data+['order_id'=>$order->get_id(),'recommend'=>$rec,'feedback'=>$text,'created_at'=>$now,'updated_at'=>$now]))return agr_error('Não foi possível salvar a pesquisa.',503);
        $id=(int)$wpdb->insert_id;
        do_action('archgti_reviews/survey_submitted',['version'=>1,'survey_id'=>$id,'order_id'=>(int)$order->get_id(),'overall'=>$data['overall'],'recommend'=>$rec,'occurred_at'=>gmdate('c'),'visibility'=>'private']);
        return ['survey_id'=>$id,'message'=>'Pesquisa privada recebida.'];
    });
}
// Protect native WooCommerce submissions too, without changing rating-based moderation.
add_filter('preprocess_comment',static function($data) {
    if(($data['comment_type']??'')!=='review' || !empty($data['comment_parent']))return $data;
    $email=$data['comment_author_email']??'';
    if(is_user_logged_in()){$u=wp_get_current_user();$email=$u->user_email;$data['comment_author_email']=$email;$data['user_id']=$u->ID;}
    global $wpdb;
    $key='agr_'.md5(DB_NAME.$wpdb->prefix);
    if('1'!==(string)$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,3)',$key)))wp_die('Operação ocupada. Tente novamente.','',409);
    add_action('shutdown',static function()use($wpdb,$key){$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$key));});
    if(get_comments(['post_id'=>(int)$data['comment_post_ID'],'author_email'=>$email,'type'=>'review','status'=>'all','count'=>true]))wp_die('Já existe uma avaliação deste cliente para o produto.','Avaliação duplicada',['response'=>409]);
    return $data;
},20);

// Native WooCommerce accepts an email field; that alone is not proof of identity.
add_action('comment_post',static function($id) {
    $c=get_comment($id);if(!$c || $c->comment_type!=='review')return;
    $u=wp_get_current_user();
    $verified=$u->ID && (int)$c->user_id===$u->ID && wc_customer_bought_product('', $u->ID, $c->comment_post_ID);
    update_comment_meta($id,'verified',$verified?1:0);
},100);
