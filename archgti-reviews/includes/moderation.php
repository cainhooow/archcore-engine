<?php
defined('ABSPATH') || exit;
function agr_moderation_admin() {
    if(!current_user_can('moderate_comments'))return;
    $page=max(1,absint($_GET['agr_reviews_page']??1));$state=sanitize_key($_GET['agr_state']??'hold');
    if(!in_array($state,['all','hold','approve','spam','trash'],true))$state='hold';
    $rows=get_comments(['type'=>'review','status'=>$state,'number'=>20,'offset'=>($page-1)*20,'parent'=>0,'orderby'=>'comment_ID','order'=>'DESC']);
    echo '<section class="ap-card"><h2>Moderação de avaliações públicas</h2><nav>';
    foreach(['all'=>'Todas','hold'=>'Pendentes','approve'=>'Aprovadas','spam'=>'Spam','trash'=>'Lixeira'] as $k=>$label)echo '<a href="'.esc_url(add_query_arg(['agr_state'=>$k,'agr_reviews_page'=>1])).'">'.esc_html($label).'</a> ';
    echo '</nav>';
    foreach($rows as $c){
        $id=(int)$c->comment_ID;$p=wc_get_product($c->comment_post_ID);$hash=agr_comment_fingerprint($id);
        echo '<article class="agr-case" data-agr-comment="'.$id.'"><h3>#'.$id.' · '.esc_html($p?$p->get_name():'Produto removido').' · '.(int)get_comment_meta($id,'rating',true).'/5</h3><p>'.esc_html($c->comment_author).' · '.esc_html($c->comment_date_gmt).' UTC</p><div>'.apply_filters('comment_text',esc_html($c->comment_content),$c).'</div>';
        foreach(get_comments(['parent'=>$id,'status'=>'all','number'=>100]) as $reply)echo '<blockquote>'.esc_html($reply->comment_author).': '.esc_html($reply->comment_content).'</blockquote>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="agr_moderate"><input type="hidden" name="comment_id" value="'.$id.'"><input type="hidden" name="fingerprint" value="'.esc_attr($hash).'">';wp_nonce_field('agr_moderate');
        echo '<label>Resposta pública <textarea name="reply" maxlength="10000"></textarea></label>';
        foreach(['reply'=>'Responder','approve'=>'Aprovar','hold'=>'Tornar pendente','spam'=>'Marcar spam','trash'=>'Mover à lixeira'] as $k=>$label)echo '<button class="ap-button" name="operation" value="'.$k.'">'.$label.'</button> ';
        echo '</form></article>';
    }
    echo '<nav class="ap-pagination">';if($page>1)echo '<a href="'.esc_url(add_query_arg('agr_reviews_page',$page-1)).'">Anterior</a> ';if(count($rows)===20)echo '<a href="'.esc_url(add_query_arg('agr_reviews_page',$page+1)).'">Próxima</a>';echo '</nav></section>';
}
add_action('admin_post_agr_moderate',static function(){
    if(!current_user_can('manage_woocommerce') || !current_user_can('moderate_comments'))wp_die('Acesso negado.','',403);check_admin_referer('agr_moderate');
    $id=absint($_POST['comment_id']??0);$op=sanitize_key($_POST['operation']??'');
    $result=agr_lock(static function()use($id,$op){
        $c=get_comment($id);if(!$c || $c->comment_type!=='review' || $c->comment_parent || !current_user_can('edit_comment',$id))return agr_error('Avaliação não autorizada.',403);
        if(!hash_equals(agr_comment_fingerprint($id),(string)($_POST['fingerprint']??'')))return agr_error('Avaliação alterada. Recarregue antes de salvar.',409);
        if($op==='reply'){
            $text=sanitize_textarea_field(wp_unslash($_POST['reply']??''));if(!$text || strlen($text)>10000)return agr_error('Informe a resposta, até 10.000 bytes.');
            $u=wp_get_current_user();$ok=wp_insert_comment(['comment_post_ID'=>$c->comment_post_ID,'comment_parent'=>$id,'comment_author'=>$u->display_name,'comment_author_email'=>$u->user_email,'user_id'=>$u->ID,'comment_content'=>$text,'comment_approved'=>1,'comment_type'=>'comment']);
        }elseif(in_array($op,['approve','hold','spam','trash'],true))$ok=wp_set_comment_status($id,$op,true);else return agr_error('Operação inválida.');
        return is_wp_error($ok)?$ok:($ok?true:agr_error('Falha ao salvar.',503));
    });
    if(is_wp_error($result))wp_die(esc_html($result->get_error_message()),'',(int)($result->get_error_data()['status']??400));
    wp_safe_redirect(admin_url('admin.php?page=archgti-panel&route=native-reviews'));exit;
});
