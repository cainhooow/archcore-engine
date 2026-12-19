<?php
/** Integrações administrativas por APIs públicas do WooCommerce. */
defined('ABSPATH') || exit;
if(!function_exists('WC'))return;
archpanel2_resource([
    'id'=>'webhooks','label'=>'Webhooks WooCommerce','singular'=>'Webhook','module'=>'Sistema','icon'=>'plug','order'=>112,
    'help'=>'Notificações para sistemas externos. Novos webhooks começam pausados. Ativar pode enviar dados reais ao destino; use apenas destinos confiáveis.',
    'caps'=>['list'=>'manage_woocommerce','create'=>'manage_woocommerce','update'=>'manage_woocommerce','delete'=>'manage_woocommerce'],
    'columns'=>[['key'=>'name','label'=>'Nome'],['key'=>'topic','label'=>'Evento'],['key'=>'status','label'=>'Situação']],
    'fields'=>static fn()=>[['key'=>'name','label'=>'Nome','type'=>'text','required'=>true],['key'=>'topic','label'=>'Evento','type'=>'select','required'=>true,'options'=>archpanel2_options(apply_filters('woocommerce_webhook_topics', ['coupon.created'=>'Cupom criado','coupon.updated'=>'Cupom atualizado','coupon.deleted'=>'Cupom excluído','customer.created'=>'Cliente criado','customer.updated'=>'Cliente atualizado','customer.deleted'=>'Cliente excluído','order.created'=>'Pedido criado','order.updated'=>'Pedido atualizado','order.deleted'=>'Pedido excluído','product.created'=>'Produto criado','product.updated'=>'Produto atualizado','product.deleted'=>'Produto excluído']))],['key'=>'url','label'=>'Destino HTTPS','type'=>'url','required'=>true],['key'=>'secret','label'=>'Segredo (vazio conserva o atual)','type'=>'password'],['key'=>'status','label'=>'Situação','type'=>'select','options'=>archpanel2_options(['paused'=>'Pausado','active'=>'Ativo','disabled'=>'Desativado'])]],
    'defaults'=>['status'=>'paused'],
    'list'=>static function($q){$found=(new WC_Webhook_Data_Store())->search_webhooks(['limit'=>$q['per_page'],'offset'=>($q['page']-1)*$q['per_page'],'search'=>$q['search'],'status'=>'','paginate'=>true]);$items=[];foreach($found->webhooks as$id){$h=wc_get_webhook($id);if($h)$items[]=['id'=>(string)$id,'name'=>$h->get_name(),'topic'=>$h->get_topic(),'status'=>$h->get_status()];}return ['items'=>$items,'total'=>(int)$found->total];},
    'get'=>static function($id){$h=wc_get_webhook($id);return $h?['name'=>$h->get_name(),'topic'=>$h->get_topic(),'url'=>$h->get_delivery_url(),'secret'=>'','status'=>$h->get_status(),'_title'=>$h->get_name()]:archpanel2_error('Webhook não encontrado.',404);},
    'create'=>static function($d){$d['status']='paused';return ap2_webhook_save(null,$d);},
    'update'=>static function($id,$d){$r=ap2_webhook_save($id,$d);return is_wp_error($r)?$r:true;},
    'delete'=>static function($id){$h=wc_get_webhook($id);if(!$h)return archpanel2_error('Webhook não encontrado.',404);$h->delete(true);return true;},
]);
function ap2_webhook_save(?string $id,array $d){
    $h=$id?wc_get_webhook($id):new WC_Webhook();if(!$h)return archpanel2_error('Webhook não encontrado.',404);
    if(isset($d['url'])&&(!str_starts_with($d['url'],'https://')||!wp_http_validate_url($d['url'])))return archpanel2_error('Use um destino HTTPS público válido.',422,['url'=>'Destino inválido.']);
    if(isset($d['name']))$h->set_name($d['name']);if(isset($d['topic']))$h->set_topic($d['topic']);if(isset($d['url']))$h->set_delivery_url($d['url']);if(!empty($d['secret']))$h->set_secret($d['secret']);elseif(!$id)$h->set_secret(wp_generate_password(48,false));if(isset($d['status']))$h->set_status($d['status']);if(!$id)$h->set_user_id(get_current_user_id());return (string)$h->save();
}
archpanel2_view(['id'=>'api-chaves','label'=>'Credenciais da API WooCommerce','module'=>'Sistema','icon'=>'plug','order'=>113,'cap'=>'manage_woocommerce',
    'help'=>'Cria credenciais somente para sua conta e para as permissões escolhidas. O par é exibido uma única vez; revogue na tela Webhooks e chaves de API quando não for necessário.',
    'blocks'=>static fn()=>[['type'=>'text','text'=>'Use a menor permissão necessária. Não compartilhe credenciais no suporte, relatórios ou capturas de tela.']],
    'actions'=>['criar'=>['label'=>'Criar credencial para minha conta','cap'=>'manage_woocommerce','confirm'=>'A credencial concede acesso à API com suas capacidades. Guardar em local privado e revogar após o uso. Continuar?',
        'fields'=>[['key'=>'description','label'=>'Finalidade','type'=>'text','required'=>true,'max'=>200],['key'=>'permissions','label'=>'Permissões','type'=>'select','required'=>true,'options'=>archpanel2_options(['read'=>'Somente leitura','write'=>'Somente escrita','read_write'=>'Leitura e escrita'])]],
        'run'=>static function($d){global $wpdb;$key='ck_'.wc_rand_hash();$secret='cs_'.wc_rand_hash();$ok=$wpdb->insert($wpdb->prefix.'woocommerce_api_keys',['user_id'=>get_current_user_id(),'description'=>$d['description'],'permissions'=>$d['permissions'],'consumer_key'=>wc_api_hash($key),'consumer_secret'=>$secret,'truncated_key'=>substr($key,-7)],['%d','%s','%s','%s','%s','%s']);return $ok?['secret'=>$key."\n".$secret,'message'=>'Credencial criada. Copie o par antes de fechar.']:archpanel2_error('Não foi possível criar a credencial.',500);}
    ]],
]);
