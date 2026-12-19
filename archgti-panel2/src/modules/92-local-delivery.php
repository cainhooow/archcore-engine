<?php
/** Entrega própria: adapta os CPTs e metadados do Delirevey, sem outro motor de frete. */
defined('ABSPATH') || exit;
if (!post_type_exists('motorista') || !post_type_exists('motorista_regra')) return;

function ap2_delivery_post(string $id, string $type) {
    $p = ctype_digit($id) ? get_post((int)$id) : null;
    return $p && $p->post_type === $type ? $p : archpanel2_error('Cadastro não encontrado.',404);
}
function ap2_delivery_values(WP_Post $p): array {
    $v=['name'=>$p->post_title,'publication'=>$p->post_status,'_title'=>$p->post_title];
    if($p->post_type==='motorista') return $v+['phone'=>(string)get_post_meta($p->ID,'_telefone_motorista',true),'status'=>get_post_meta($p->ID,'_status_motorista',true)?:'ativo','user'=>(string)(int)get_post_meta($p->ID,'_ag_user_id',true)];
    return $v+['postcode_start'=>(string)get_post_meta($p->ID,'_cep_inicial',true),'postcode_end'=>(string)get_post_meta($p->ID,'_cep_final',true),'cost'=>(string)get_post_meta($p->ID,'_valor_frete',true),'neighborhoods'=>array_values(array_filter((array)get_post_meta($p->ID,'_bairros_responsaveis',true))),'drivers'=>array_map('strval',array_filter((array)get_post_meta($p->ID,'_motoristas_responsaveis',true)))];
}
function ap2_delivery_save(string $type,array $d,?string $id=null) {
    $o=get_post_type_object($type);$p=$id?ap2_delivery_post($id,$type):null;if(is_wp_error($p))return $p;
    $v=$p?array_replace(ap2_delivery_values($p),$d):$d;
    if(isset($d['publication'])&&in_array($d['publication'],['publish','private'],true)&&!current_user_can($o->cap->publish_posts))return archpanel2_error('Você não pode publicar este cadastro.',403);
    if($type==='motorista_regra'){
        foreach(['postcode_start','postcode_end'] as $k){$cep=preg_replace('/[^0-9]/','',(string)($v[$k]??''));if(strlen($cep)!==8)return archpanel2_error('Informe os CEPs completos com oito dígitos.',422,[$k=>'CEP inválido.']);$v[$k]=$cep;}
        if(strcmp($v['postcode_start'],$v['postcode_end'])>0)return archpanel2_error('O CEP final deve ser maior ou igual ao inicial.',422,['postcode_end'=>'Faixa de CEP invertida.']);
        foreach($v['drivers']??[] as $driver){$dp=ap2_delivery_post((string)$driver,'motorista');if(is_wp_error($dp)||$dp->post_status!=='publish')return archpanel2_error('Selecione motoristas publicados existentes.',422,['drivers'=>'Motorista indisponível.']);}
        if(!isset($v['cost'])||$v['cost']===''||!is_numeric($v['cost'])||(float)$v['cost']<0||!is_finite((float)$v['cost']))return archpanel2_error('Informe um valor de frete válido.',422,['cost'=>'Valor inválido.']);
    }elseif(!empty($v['phone'])&&!preg_match('/^[+0-9() .-]{8,30}$/D',$v['phone']))return archpanel2_error('Informe um telefone válido.',422,['phone'=>'Use DDD e número.']);
    if($type==='motorista'&&!empty($v['user'])&&(int)$v['user']>0&&($e=\ArchGTi\Panel2\Roles::linkError((int)$v['user'],$id?(int)$id:0)))return archpanel2_error($e,422,['user'=>$e]);
    $post=['post_type'=>$type,'post_title'=>$v['name'],'post_status'=>$v['publication']??'draft'];if($id)$post['ID']=(int)$id;
    $saved=$id?wp_update_post(wp_slash($post),true):wp_insert_post(wp_slash($post),true);if(is_wp_error($saved))return archpanel2_error('Não foi possível gravar o cadastro.',422);
    $map=$type==='motorista'?['phone'=>'_telefone_motorista','status'=>'_status_motorista','user'=>'_ag_user_id']:['postcode_start'=>'_cep_inicial','postcode_end'=>'_cep_final','cost'=>'_valor_frete','neighborhoods'=>'_bairros_responsaveis','drivers'=>'_motoristas_responsaveis'];
    foreach($map as $key=>$meta)if(array_key_exists($key,$v))update_post_meta($saved,$meta,wp_slash($key==='drivers'?array_map('intval',$v[$key]):$v[$key]));
    WC_Cache_Helper::get_transient_version('shipping',true);
    return $id?true:(string)$saved;
}
foreach(['motorista'=>['motoristas','Motoristas da loja','Motorista',44],'motorista_regra'=>['entrega-propria-zonas','Zonas de entrega própria','Zona de entrega própria',45]] as $type=>[$screen,$label,$singular,$order]){
    $o=get_post_type_object($type);$caps=['list'=>$o->cap->edit_posts,'create'=>$o->cap->create_posts,'update'=>$o->cap->edit_posts,'delete'=>$o->cap->delete_posts];
    archpanel2_resource(['id'=>$screen,'label'=>$label,'singular'=>$singular,'module'=>'Entrega','icon'=>'truck','order'=>$order,'caps'=>$caps,
        'help'=>$type==='motorista'?'Cadastros da entrega sob responsabilidade da loja. Desativar um motorista preserva seus vínculos e o histórico.':'Faixas de CEP, bairros, preço e motoristas do serviço de entrega própria. As regras existentes continuam calculadas pelo Delirevey; estas zonas são distintas das zonas de transportadoras do WooCommerce.',
        'object_cap'=>static function($verb,$id)use($type){$p=ap2_delivery_post($id,$type);return !is_wp_error($p)&&current_user_can(get_post_type_object($type)->cap->{$verb==='delete'?'delete_post':'edit_post'},(int)$id);},
        'columns'=> $type==='motorista'?[['key'=>'name','label'=>'Nome'],['key'=>'phone','label'=>'Telefone'],['key'=>'status_label','label'=>'Disponibilidade']]:[['key'=>'name','label'=>'Zona'],['key'=>'postcode_range','label'=>'Faixa de CEP'],['key'=>'cost_label','label'=>'Frete'],['key'=>'neighborhood_label','label'=>'Bairros']],
        'fields'=>static function()use($type){$f=[['key'=>'name','label'=>'Nome','type'=>'text','required'=>true,'max'=>200],['key'=>'publication','label'=>'Situação do cadastro','type'=>'select','options'=>archpanel2_options(['draft'=>'Rascunho','publish'=>'Publicado','private'=>'Privado'])]];
            if($type==='motorista')return array_merge($f,[['key'=>'phone','label'=>'Telefone com DDD','type'=>'text','max'=>30],['key'=>'status','label'=>'Disponibilidade','type'=>'select','options'=>archpanel2_options(['ativo'=>'Ativo','inativo'=>'Inativo'])],['key'=>'user','label'=>'Usuário do entregador (acesso ao painel)','type'=>'select','options'=>archpanel2_options(['0'=>'Sem acesso']+\ArchGTi\Panel2\Roles::driverUsers()),'help'=>'Só usuários com a função Entregador. Ele vê apenas as entregas atribuídas a este cadastro.']]);
            $drivers=get_posts(['post_type'=>'motorista','post_status'=>'publish','numberposts'=>-1,'orderby'=>'title','order'=>'ASC']);
            return array_merge($f,[['key'=>'postcode_start','label'=>'CEP inicial','type'=>'text','required'=>true,'max'=>9],['key'=>'postcode_end','label'=>'CEP final','type'=>'text','required'=>true,'max'=>9],['key'=>'cost','label'=>'Valor do frete (R$)','type'=>'money','required'=>true],['key'=>'neighborhoods','label'=>'Bairros atendidos','type'=>'tags','help'=>'Um bairro por item. A correspondência de bairro e CEP segue o serviço atual.'],['key'=>'drivers','label'=>'Motoristas responsáveis','type'=>'multiselect','options'=>array_map(static fn($p)=>['value'=>(string)$p->ID,'label'=>$p->post_title.(get_post_meta($p->ID,'_status_motorista',true)==='inativo'?' (inativo)':'')],$drivers)]]);},
        'defaults'=>['publication'=>'draft','status'=>'ativo','drivers'=>[],'neighborhoods'=>[],'cost'=>'0'],
        'list'=>static function($q)use($type){$r=new WP_Query(['post_type'=>$type,'post_status'=>['publish','draft','private'],'posts_per_page'=>$q['per_page'],'paged'=>$q['page'],'s'=>$q['search'],'orderby'=>'title','order'=>'ASC','perm'=>'editable']);$items=[];foreach($r->posts as$p){$v=ap2_delivery_values($p);$items[]=['id'=>(string)$p->ID]+$v+['status_label'=>($v['status']??'')==='inativo'?'Inativo':'Ativo','postcode_range'=>($v['postcode_start']??'').' – '.($v['postcode_end']??''),'cost_label'=>ap2_money($v['cost']??0),'neighborhood_label'=>implode(', ',$v['neighborhoods']??[])];}return ['items'=>$items,'total'=>(int)$r->found_posts];},
        'get'=>static function($id)use($type){$p=ap2_delivery_post($id,$type);return is_wp_error($p)?$p:ap2_delivery_values($p);},
        'create'=>static fn($d)=>ap2_delivery_save($type,$d),
        'update'=>static fn($id,$d)=>ap2_delivery_save($type,$d,$id),
        'delete'=>static function($id)use($type){$p=ap2_delivery_post($id,$type);if(is_wp_error($p))return $p;if($type==='motorista')return archpanel2_error('Desative o motorista para preservar seus vínculos com as zonas.',409);if(!wp_trash_post((int)$id))return archpanel2_error('Não foi possível mover para a lixeira.',409);WC_Cache_Helper::get_transient_version('shipping',true);return true;},
    ]);
}
WC()->shipping()->load_shipping_methods();
if(class_exists('WC_Motorista_Shipping_Method'))archpanel2_settings(['id'=>'entrega-propria-opcoes','label'=>'Entrega própria: opções','module'=>'Entrega','icon'=>'truck','order'=>46,'cap'=>'manage_woocommerce','help'=>'Opções do método Delirevey existente. Não altera cotações ou contratos de transportadoras.',
    'fields'=>static fn()=>ap2_wcs_fields(new WC_Motorista_Shipping_Method()),
    'load'=>static function(){$m=new WC_Motorista_Shipping_Method();return ap2_wcs_values($m,ap2_wcs_fields($m));},
    'save'=>static function($d){$m=new WC_Motorista_Shipping_Method();return ap2_wcs_save($m,ap2_wcs_fields($m),$d);}
]);
