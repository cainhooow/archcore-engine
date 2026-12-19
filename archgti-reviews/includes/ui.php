<?php
defined('ABSPATH') || exit;
function agr_assets() {
    if(wp_script_is('agr','enqueued'))return;
    wp_enqueue_style('agr',plugins_url('assets/reviews.css',AGR_FILE),[],'0.2.4');
    wp_enqueue_script('agr',plugins_url('assets/reviews.js',AGR_FILE),[],'0.2.4',true);
    wp_localize_script('agr','AGR',['api'=>rest_url('archgti-reviews/v1/'),'nonce'=>is_user_logged_in()?wp_create_nonce('wp_rest'):'']);
}
function agr_view($atts=[]) { agr_assets();return '<section class="agr" data-agr-order="'.absint($atts['order_id']??0).'"><div data-agr-forms></div><p role="status" data-agr-status>Carregando…</p></section>'; }
add_shortcode('archgti_reviews','agr_view');
add_action('woocommerce_order_details_after_order_table',static function($o) { if(get_current_user_id() && (int)$o->get_customer_id()===get_current_user_id())echo agr_view(['order_id'=>$o->get_id()]); });
add_action('archgti_mundom/register',static function($core) {
    if(version_compare($core->apiVersion(),'1.0.0','<'))return;
    $core->integrations()->register('archgti-reviews',['label'=>'ArchGTi Reviews','version'=>'0.2.4','requires_api'=>'1.0.0','components'=>[],'contexts'=>['reviews','order'],'settings'=>['theme.*','button.*','field.*','card.*'],'active'=>static fn()=>wp_style_is('agr','enqueued'),'urls'=>static fn()=>[home_url('/')]]);
});
add_action('archgti_mundom/enqueue',static function($assets) { if(wp_style_is('agr','enqueued'))$assets->enqueue('tokens'); });
add_action('archpanel/register',static function($registry) {
    $registry->route('native-reviews',['label'=>'Avaliações ArchGTi','capability'=>'manage_woocommerce','icon'=>'orders','owner'=>'archgti-reviews','render'=>'agr_admin']);
});
function agr_admin_form($action,$label,$fields=[]) {
    echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="agr_manage"><input type="hidden" name="operation" value="'.esc_attr($action).'">';wp_nonce_field('agr_manage');
    foreach($fields as $k=>$v)echo '<input type="hidden" name="'.esc_attr($k).'" value="'.esc_attr($v).'">';
    echo '<button class="ap-button" type="submit">'.esc_html($label).'</button></form>';
}
function agr_admin() {
    if(!current_user_can('manage_woocommerce'))return;
    agr_moderation_admin();
    global $wpdb;$t=agr_table('surveys');
    $stats=$wpdb->get_row("SELECT COUNT(*) n, AVG(product) product, AVG(service) service, AVG(delivery) delivery, AVG(packaging) packaging, AVG(overall) overall, AVG(recommend)*100 recommendation, SUM(complaint_status='open') open_cases FROM $t");
    echo '<header class="ap-section-heading"><h2>Satisfação dos clientes</h2></header><section class="ap-card"><h2>Indicadores privados</h2><p>'.(int)$stats->n.' pesquisas · '.(int)$stats->open_cases.' manifestações abertas</p><ul>';
    foreach(['product'=>'Produto','service'=>'Atendimento','delivery'=>'Entrega','packaging'=>'Embalagem','overall'=>'Experiência geral','recommendation'=>'Recomendação (%)'] as $k=>$label)echo '<li>'.esc_html($label).': '.($stats->$k===null?'Sem dados':esc_html(number_format_i18n($stats->$k,1))).'</li>';
    echo '</ul><p>Avaliações públicas e respostas usam a moderação nativa. Notas negativas seguem a mesma política das positivas.</p><a class="ap-button" href="'.esc_url(admin_url('edit.php?post_type=product&page=product-reviews')).'">Moderar avaliações e responder</a></section>';
    echo '<section class="ap-card"><h2>Link de avaliação por pedido</h2><form class="agr-link-form" method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="agr_manage">';wp_nonce_field('agr_manage');
    echo '<label>Pedido <input required type="number" min="1" name="order_id"></label><button class="ap-button" name="operation" value="issue">Criar link (30 dias)</button><button class="ap-button" name="operation" value="revoke">Revogar links do pedido</button></form></section>';
    $page=max(1,absint($_GET['agr_page']??1));$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM $t ORDER BY id DESC LIMIT 20 OFFSET %d",($page-1)*20));
    echo '<section class="ap-card"><h2>Manifestações privadas</h2>';
    foreach($rows as $r) {
        echo '<article class="agr-case"><h3>Pedido #'.(int)$r->order_id.' · '.esc_html($r->complaint_status==='resolved'?'Resolvida':($r->complaint_status==='in_progress'?'Em atendimento':'Aberta')).'</h3><p>Geral: '.(int)$r->overall.'/5 · '.esc_html($r->created_at).' UTC</p><p>'.nl2br(esc_html($r->feedback)).'</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="agr_manage"><input type="hidden" name="operation" value="case"><input type="hidden" name="survey_id" value="'.(int)$r->id.'"><input type="hidden" name="base_updated_at" value="'.esc_attr($r->updated_at).'">';wp_nonce_field('agr_manage');
        echo '<label>Andamento <select name="complaint_status">';foreach(['open'=>'Aberta','in_progress'=>'Em atendimento','resolved'=>'Resolvida'] as $key=>$label)echo '<option value="'.esc_attr($key).'" '.selected($r->complaint_status,$key,false).'>'.esc_html($label).'</option>';
        echo '</select></label><label>Nota interna <textarea name="merchant_note" maxlength="10000">'.esc_textarea($r->merchant_note??'').'</textarea></label><button class="ap-button">Salvar atendimento</button></form></article>';
    }
    echo '<nav class="ap-pagination">';if($page>1)echo '<a href="'.esc_url(add_query_arg('agr_page',$page-1)).'">Anterior</a>';if(count($rows)===20)echo '<a href="'.esc_url(add_query_arg('agr_page',$page+1)).'">Próxima</a>';echo '</nav></section>';
}
add_action('admin_post_agr_manage',static function() {
    if(!current_user_can('manage_woocommerce'))wp_die('Acesso negado.','',403);check_admin_referer('agr_manage');
    global $wpdb;$op=sanitize_key($_POST['operation']??'');
    if($op==='issue') {
        $r=agr_issue_link(absint($_POST['order_id']??0));if(is_wp_error($r))wp_die(esc_html($r->get_error_message()));
        // One-time display; never persist plaintext in an option/transient or send a message automatically.
        wp_die('<p>Link válido por 30 dias. Compartilhe somente com o cliente deste pedido.</p><p><a rel="noreferrer" href="'.esc_url($r['url']).'">'.esc_html($r['url']).'</a></p><a href="'.esc_url(admin_url('admin.php?page=archgti-panel&route=native-reviews')).'">Voltar</a>','Link de avaliação');
    } elseif($op==='revoke') {
        $id=absint($_POST['order_id']??0);if(!current_user_can('edit_shop_order',$id))wp_die('Pedido não autorizado.','',403);
        if($wpdb->update(agr_table('links'),['revoked'=>1],['order_id'=>$id])===false)wp_die('Falha ao revogar.');
    } elseif($op==='case') {
        $id=absint($_POST['survey_id']??0);$state=sanitize_key($_POST['complaint_status']??'');$note=sanitize_textarea_field(wp_unslash($_POST['merchant_note']??''));
        if(!in_array($state,['open','in_progress','resolved'],true)||strlen($note)>10000)wp_die('Dados inválidos.');
        $r=agr_lock(static function()use($wpdb,$id,$state,$note){
            $t=agr_table('surveys');$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d",$id));
            if(!$row || !hash_equals($row->updated_at,(string)($_POST['base_updated_at']??'')))return agr_error('Manifestação alterada. Recarregue.',409);
            $now=gmdate('Y-m-d H:i:s',max(time(),strtotime($row->updated_at.' UTC')+1));
            if($wpdb->update($t,['complaint_status'=>$state,'merchant_note'=>$note,'updated_at'=>$now],['id'=>$id])===false)return agr_error('Falha ao salvar.',503);
            do_action('archgti_reviews/complaint_updated',['version'=>1,'survey_id'=>$id,'order_id'=>(int)$row->order_id,'status'=>$state,'actor_id'=>get_current_user_id(),'occurred_at'=>gmdate('c')]);return true;
        });if(is_wp_error($r))wp_die(esc_html($r->get_error_message()),'',(int)($r->get_error_data()['status']??400));
    } else wp_die('Operação inválida.');
    wp_safe_redirect(admin_url('admin.php?page=archgti-panel&route=native-reviews'));exit;
});
add_action('admin_enqueue_scripts',static function() {
    if(($_GET['route']??'')==='native-reviews' && ($_GET['page']??'')==='archgti-panel')wp_enqueue_style('agr-admin',plugins_url('assets/reviews.css',AGR_FILE),[],'0.2.4');
});

add_action('wp_enqueue_scripts',static function(){ $post=get_post();if(isset($_GET['agr_review']) || (function_exists('is_account_page') && is_account_page()) || (function_exists('is_order_received_page') && is_order_received_page()) || ($post && has_shortcode($post->post_content,'archgti_reviews')))agr_assets(); },20);
