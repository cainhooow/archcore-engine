<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/** REST autenticada (cookie + nonce do WP) e restrita à capacidade do Core. Nenhuma rota pública. */
final class Rest {
    public function __construct(private Studio $s){}
    public function routes(): void {
        $ns='archcore/v1';$can=static fn()=>current_user_can('manage_archgti_mundom');
        $id=['id'=>['validate_callback'=>static fn($v)=>ctype_digit((string)$v)]];
        $this->more($ns,$can,$id);
        register_rest_route($ns,'/components',['methods'=>'GET','permission_callback'=>$can,'callback'=>fn()=>['components'=>$this->s->registry->describe(),'sources'=>$this->s->registry->sources(),'schema'=>Schema::VERSION]]);
        register_rest_route($ns,'/layouts',[
            ['methods'=>'GET','permission_callback'=>$can,'callback'=>fn()=>array_map(static fn($p)=>['id'=>$p->ID,'title'=>$p->post_title,'kind'=>get_post_meta($p->ID,'_ac_kind',true),'live'=>(bool)get_post_meta($p->ID,'_ac_published',true),'modified'=>get_post_modified_time('c',true,$p)],get_posts(['post_type'=>Store::CPT,'numberposts'=>200]))],
            ['methods'=>'POST','permission_callback'=>$can,'callback'=>fn($r)=>$this->wrap($this->s->store->create((string)$r['title'],(string)$r['kind']))]]);
        register_rest_route($ns,'/layouts/(?P<id>\d+)',[
            ['methods'=>'GET','permission_callback'=>$can,'args'=>$id,'callback'=>fn($r)=>['draft'=>$this->s->store->draft((int)$r['id']),'live'=>$this->s->store->published((int)$r['id']),'revisions'=>$this->s->store->revisions((int)$r['id'])]],
            ['methods'=>'PUT','permission_callback'=>$can,'args'=>$id,'callback'=>fn($r)=>$this->wrap($this->s->store->saveDraft((int)$r['id'],$r['document']))]]);
        register_rest_route($ns,'/layouts/(?P<id>\d+)/publish',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>fn($r)=>$this->wrap($this->s->store->publish((int)$r['id'],(string)$r['note']))]);
        register_rest_route($ns,'/layouts/(?P<id>\d+)/rollback',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>fn($r)=>$this->wrap($this->s->store->rollback((int)$r['id'],(int)$r['index']))]);
        register_rest_route($ns,'/layouts/(?P<id>\d+)/export',['methods'=>'GET','permission_callback'=>$can,'args'=>$id,'callback'=>fn($r)=>$this->s->store->export((int)$r['id'])]);
        register_rest_route($ns,'/import',['methods'=>'POST','permission_callback'=>$can,'callback'=>fn($r)=>$this->wrap($this->s->store->import((array)$r['pack']))]);
        // Prévia: renderiza o RASCUNHO validado; o editor a exibe em iframe sandbox. Nunca é público.
        register_rest_route($ns,'/layouts/(?P<id>\d+)/preview',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>function($r){
            $doc=$r['document']?$this->s->schema->clean($r['document']):$this->s->store->draft((int)$r['id']);
            return $doc?['html'=>$this->s->output($doc,['preview'=>true,'editor'=>true]),'head'=>$this->s->previewHead()]:new \WP_Error('archcore_invalid',implode(' | ',$this->s->schema->errors()),['status'=>422]);
        }]);
    }
    private function more(string $ns,callable $can,array $id): void {
        $st=$this->s->store;
        $merchant=static fn()=>current_user_can('manage_woocommerce');
        register_rest_route($ns,'/collections',[
            ['methods'=>'GET','permission_callback'=>$merchant,'callback'=>static fn()=>['schema'=>Collections::SCHEMA,'collections'=>Collections::all()]],
            ['methods'=>'PUT','permission_callback'=>$merchant,'callback'=>static fn($r)=>Collections::replace($r->get_json_params())],
        ]);
        register_rest_route($ns,'/quickview/(?P<id>\d+)',['methods'=>'GET','permission_callback'=>'__return_true','args'=>$id,'callback'=>function($r){
            $p=Commerce::product((int)$r['id']);if(!$p)return new \WP_Error('archcore_nf','Produto indisponível.',['status'=>404]);
            $html=Storefront::quick($p);
            $res=new \WP_REST_Response(['html'=>$html]);$res->header('Cache-Control','public, max-age=60');return $res;}]);
        register_rest_route($ns,'/design',[['methods'=>'GET','permission_callback'=>$can,'callback'=>fn()=>['design'=>Design::get(),'fonts'=>array_keys(Design::FONTS)]],
            ['methods'=>'PUT','permission_callback'=>$can,'callback'=>fn($r)=>['design'=>Design::save((array)$r['design'])]]]);
        register_rest_route($ns,'/routes',[['methods'=>'GET','permission_callback'=>$can,'callback'=>fn()=>['routes'=>Router::routes(),'contexts'=>Router::CONTEXTS]],
            ['methods'=>'PUT','permission_callback'=>$can,'callback'=>fn($r)=>['routes'=>Router::saveRoutes((array)$r['routes'])]]]);
        register_rest_route($ns,'/presets',[['methods'=>'GET','permission_callback'=>$can,'callback'=>fn()=>array_map(fn($p)=>['title'=>$p['title'],'kind'=>$p['kind'],'ctx'=>$p['ctx']],Presets::all())],
            ['methods'=>'POST','permission_callback'=>$can,'callback'=>function($r){ // instala o modelo como NOVO layout (rascunho); nunca sobrescreve
                $all=Presets::all();$k=(string)$r['key'];if(!isset($all[$k]))return new \WP_Error('archcore_preset','Modelo inexistente.',['status'=>404]);
                return $this->wrap($this->s->store->create($all[$k]['title'],$all[$k]['kind'],$all[$k]['doc']));}]]);
        register_rest_route($ns,'/layouts/(?P<id>\d+)/duplicate',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>function($r)use($st){$d=$st->draft((int)$r['id']);return $d?$this->wrap($st->create(get_the_title((int)$r['id']).' (cópia)',$d['kind'],$d)):new \WP_Error('archcore_nf','Sem rascunho.',['status'=>404]);}]);
        register_rest_route($ns,'/layouts/(?P<id>\d+)/meta',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>function($r){$i=(int)$r['id'];if(get_post_type($i)!==Store::CPT)return new \WP_Error('archcore_nf','Layout inexistente.',['status'=>404]);wp_update_post(['ID'=>$i,'post_title'=>sanitize_text_field((string)$r['title'])]);return ['ok'=>true];}]);
        register_rest_route($ns,'/layouts/(?P<id>\d+)/trash',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>function($r){$i=(int)$r['id'];if(get_post_type($i)!==Store::CPT)return new \WP_Error('archcore_nf','Layout inexistente.',['status'=>404]);wp_trash_post($i);return ['ok'=>true];}]);
        register_rest_route($ns,'/layouts/(?P<id>\d+)/revision/(?P<n>\d+)',['methods'=>'GET','permission_callback'=>$can,'args'=>$id,'callback'=>fn($r)=>['document'=>$st->revisionDoc((int)$r['id'],(int)$r['n'])]]);
        register_rest_route($ns,'/products',['methods'=>'GET','permission_callback'=>$can,'callback'=>function($r){ // seletor de produtos para o editor
            if(!function_exists('wc_get_products'))return [];return array_map(fn($p)=>['id'=>$p->get_id(),'name'=>$p->get_name(),'stock'=>$p->is_in_stock()],wc_get_products(['limit'=>20,'s'=>(string)$r['q'],'status'=>'publish']));}]);
        register_rest_route($ns,'/terms',['methods'=>'GET','permission_callback'=>$can,'callback'=>fn()=>array_map(fn($t)=>['slug'=>$t->slug,'name'=>$t->name],array_filter((array)get_terms(['taxonomy'=>'product_cat','hide_empty'=>false,'number'=>100]),fn($t)=>$t instanceof \WP_Term))]);
    }
    private function wrap(mixed $v): mixed {
        if(is_wp_error($v))return new \WP_Error($v->get_error_code(),$v->get_error_message(),['status'=>422]);
        return is_int($v)?['id'=>$v]:(is_array($v)?['document'=>$v]:['ok'=>true]);
    }
}
