<?php
/** Fluid Checkout: consome as definições e o controle de acesso do fornecedor. */
defined('ABSPATH') || exit;
if(!class_exists('FluidCheckout_Settings'))return;
function ap2_fluid_page(){
    static $page;if($page)return $page;
    require_once WP_PLUGIN_DIR.'/fluid-checkout/inc/admin/admin.php';
    $admin=FluidCheckout_Admin::instance();$admin->load_settings_page();$admin->load_settings_providers();
    return $page=FluidCheckout_Admin_Settings_Page::instance();
}
function ap2_fluid_definitions(array $data=[]):array{
    $page=ap2_fluid_page();$out=[];
    foreach($page->get_tabs()as$tab=>$args){
        if(($args['type']??'')!=='tab'||in_array($tab,['tools','license_keys'],true))continue;
        foreach($page->get_saveable_settings($page->get_tab_settings($tab),$data)as$f){
            if(empty($f['id'])||!empty($f['disabled'])||($f['is_option']??true)===false||str_contains($f['id'],'['))continue;
            if(!in_array($f['type']??'',['text','email','url','textarea','number','color','checkbox','select','multiselect','fc_layout_selector','fc_template_selector','fc_select','fc_css_value','fc_image_uploader'],true))continue;
            $f['_section']=wp_strip_all_tags($args['label']??$tab);$out[$f['id']]=$f;
        }
    }
    return $out;
}
function ap2_fluid_fields():array{
    $out=[];foreach(ap2_fluid_definitions()as$k=>$f){
        $type=$f['type'];$opts=[];foreach($f['options']??[]as$v=>$l){if(is_array($l)&&!empty($l['disabled']))continue;$opts[(string)$v]=wp_strip_all_tags(is_array($l)?($l['label']??$v):$l);}
        $type=match($type){'checkbox'=>'boolean','fc_layout_selector','fc_template_selector','fc_select'=>'select','fc_css_value'=>'text','fc_image_uploader'=>'media',default=>$type};
        $out[]=['key'=>$k,'label'=>wp_strip_all_tags($f['title']??$k),'type'=>$type,'options'=>archpanel2_options($opts),'section'=>$f['_section'],'help'=>mb_substr(wp_strip_all_tags($f['desc']??''),0,300)];
    }return $out;
}
archpanel2_settings(['id'=>'fluid-checkout-config','label'=>'Fluid Checkout: operação','module'=>'Configurações','icon'=>'store','order'=>69,'cap'=>'manage_woocommerce',
    'help'=>'Configurações disponíveis nesta instalação, descobertas pelo registro do Fluid Checkout. Campos e opções bloqueados pelo fornecedor são respeitados. Grava no perfil ativo pelo serviço original.',
    'fields'=>static fn()=>ap2_fluid_fields(),
    'load'=>static function(){$out=[];foreach(ap2_fluid_fields()as$f){$v=FluidCheckout_Settings::instance()->get_option($f['key']);$out[$f['key']]=match($f['type']){'boolean'=>$v==='yes','media'=>(int)$v,'multiselect'=>(array)$v,default=>(string)$v};}return $out;},
    'save'=>static function($d){
        $post=[];foreach(ap2_fluid_fields()as$f){$k=$f['key'];if(!array_key_exists($k,$d))continue;$post[$k]=$f['type']==='boolean'?($d[$k]?'yes':'no'):$d[$k];}
        $defs=ap2_fluid_definitions($post);
        if(array_diff(array_keys($post),array_keys($defs)))return archpanel2_error('Uma configuração foi bloqueada pelo fornecedor. Recarregue a tela.',409);
        FluidCheckout_Settings::instance()->save_settings(array_values($defs),wp_slash($post));
        return true;
    },
]);
