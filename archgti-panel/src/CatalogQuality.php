<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/** Merchant-reviewed additions. Product data and persistence remain in WooCommerce. */
final class CatalogQuality {
    private const TYPE='ap_catalog_audit';
    public function boot():void {
        add_action('init',static fn()=>register_post_type(self::TYPE,['public'=>false,'show_ui'=>false,'rewrite'=>false,'supports'=>['title'],'can_export'=>false,'capability_type'=>'ap_catalog_audit','map_meta_cap'=>true]));
        add_action('rest_api_init',static function():void {
            foreach(['catalog-quality'=>['GET','listing'],'catalog-quality/preview'=>['POST','preview'],'catalog-quality/history'=>['GET','history'],'catalog-quality/(?P<id>\d+)'=>['GET','detail'],'catalog-quality/(?P<id>\d+)/approve'=>['POST','approve'],'catalog-quality/(?P<id>\d+)/rollback'=>['POST','rollback']] as $path=>[$method,$callback]) {
                register_rest_route('archpanel/v1',$path,['methods'=>$method,'permission_callback'=>Rest::permission('edit_products'),'callback'=>[self::class,$callback]]);
            }
        });
    }
    private static function error(string $message,int $status=400):\WP_Error {return new \WP_Error('ap_quality',$message,['status'=>$status]);}
    private static function product(int $id):\WC_Product|\WP_Error {
        $p=wc_get_product($id);
        return $p && !$p->is_type('variation') && current_user_can('edit_post',$id) ? $p : self::error('Produto indisponível ou sem permissão.',403);
    }
    private static function attributes(\WC_Product $p):array {
        $out=[];foreach($p->get_attributes() as $a)$out[]=['id'=>$a->get_id(),'name'=>$a->get_name(),'options'=>$a->get_options(),'position'=>$a->get_position(),'visible'=>$a->get_visible(),'variation'=>$a->get_variation()];return $out;
    }
    private static function snapshot(\WC_Product $p):array {
        return ['description'=>$p->get_description('edit'),'short_description'=>$p->get_short_description('edit'),'attributes'=>self::attributes($p)];
    }
    private static function images(\WC_Product $p):array {
        $out=[];foreach(array_unique(array_filter(array_merge([$p->get_image_id()],$p->get_gallery_image_ids()))) as $id) {
            if(get_post_type($id)==='attachment')$out[(string)$id]=(string)get_post_meta($id,'_wp_attachment_image_alt',true);
        }return $out;
    }
    private static function revision(\WC_Product $p):string {
        return hash('sha256',wp_json_encode([self::snapshot($p),self::images($p),$p->get_name(),$p->get_sku(),$p->get_status(),$p->get_image_id(),$p->get_gallery_image_ids(),Availability::summary($p,true)]));
    }
    private static function missing(string $html):bool {return trim(html_entity_decode(wp_strip_all_tags($html),ENT_QUOTES,'UTF-8'))==='';}
    private static function view(\WC_Product $p):array {
        $images=self::images($p);$attrs=[];
        foreach($p->get_attributes() as $a) {
            $values=$a->is_taxonomy()?wc_get_product_terms($p->get_id(),$a->get_name(),['fields'=>'names']):$a->get_options();
            if(!is_wp_error($values))$attrs[]=['name'=>wc_attribute_label($a->get_name()),'values'=>array_values($values)];
        }
        return ['id'=>$p->get_id(),'name'=>$p->get_name(),'sku'=>$p->get_sku(),'status'=>$p->get_status(),'revision'=>self::revision($p),'description'=>$p->get_description('edit'),'short_description'=>$p->get_short_description('edit'),'attributes'=>$attrs,'images'=>array_map(static fn($id,$alt)=>['id'=>(int)$id,'alt'=>$alt,'url'=>wp_get_attachment_image_url((int)$id,'thumbnail')?:'','editable'=>current_user_can('edit_post',(int)$id)],array_keys($images),array_values($images)),'missing_description'=>self::missing($p->get_description('edit')),'missing_short'=>self::missing($p->get_short_description('edit')),'missing_attributes'=>!array_filter($attrs,static fn($a)=>count($a['values'])>0),'missing_alt'=>in_array('',array_map('trim',$images),true),'availability'=>Availability::summary($p,true),'editor'=>Registry::url('product',['id'=>$p->get_id()])];
    }
    public static function listing(\WP_REST_Request $r):array|\WP_Error {
        $page=max(1,min(10000,(int)$r->get_param('page')));$filter=(string)$r->get_param('filter');$search=mb_strtolower(mb_substr((string)$r->get_param('search'),0,100));
        $counts=['published_total'=>0,'discontinued'=>0,'total'=>0,'missing_description'=>0,'missing_short'=>0,'missing_attributes'=>0,'missing_alt'=>0,'complete'=>0];$matched=[];
        // Batch the scan, never issue a query for every catalog row. Only authorized published products count.
        for($scan=1;;$scan++) {
            $products=wc_get_products(['status'=>'publish','type'=>array_keys(wc_get_product_types()),'limit'=>100,'page'=>$scan,'orderby'=>'ID','order'=>'ASC']);
            if(!$products)break;
            foreach($products as $p) {
                if(!current_user_can('edit_post',$p->get_id()))continue;
                $v=self::view($p);$counts['published_total']++;if($v['availability']['discontinued'])$counts['discontinued']++;if($v['availability']['discontinued']&&(string)$r->get_param('include_discontinued')!=='1')continue;$counts['total']++;$complete=true;
                foreach(['missing_description','missing_short','missing_attributes','missing_alt'] as $key){if($v[$key]){$counts[$key]++;$complete=false;}}
                if($complete)$counts['complete']++;
                if($filter && isset($v[$filter]) && !$v[$filter])continue;
                if($search && !str_contains(mb_strtolower($v['name'].' '.$v['sku'].' '.$v['id']),$search))continue;
                $matched[]=$v;
            }
        }
        $audit=json_decode((string)file_get_contents(ARCHPANEL_DIR.'data/catalog-quality-priority.json'),true);$rank=$audit['rank']??[];usort($matched,static fn($a,$b)=>(($rank[$a['id']]??PHP_INT_MAX)<=>($rank[$b['id']]??PHP_INT_MAX))?:($a['id']<=>$b['id']));
        return ['priority_source'=>['date'=>$audit['date']??'','sha256'=>$audit['sha256']??''],'counts'=>$counts,'total'=>count($matched),'page'=>$page,'pages'=>max(1,(int)ceil(count($matched)/20)),'items'=>array_slice($matched,($page-1)*20,20),'audit_reference'=>['date'=>'2026-12-05','published'=>224,'missing_description'=>174,'missing_short'=>219,'source'=>'Auditoria W18; contagens atuais acima vêm do WooCommerce.']];
    }
    private static function generated(\WC_Product $p):array {
        $v=self::view($p);$facts=[];
        if($v['sku']!=='')$facts[]='SKU: '.$v['sku'];
        foreach($v['attributes'] as $a)if($a['values'])$facts[]=$a['name'].': '.implode(', ',$a['values']);
        // No inferred material, fit, brand, benefit, availability or measurements.
        $title='<p>'.esc_html($p->get_name()).'.</p>';
        $body=$title.($facts?'<ul><li>'.implode('</li><li>',array_map('esc_html',$facts)).'</li></ul>':'');
        return ['description'=>$v['missing_description']?$body:'','short_description'=>$v['missing_short']?$title:'','facts'=>$facts];
    }
    private static function append(string $before,string $addition):string {return $addition===''?$before:$before.($before!==''?"\n\n":'').$addition;}
    public static function preview(\WP_REST_Request $r):array|\WP_Error {
        $data=$r->get_json_params();$items=$data['items']??null;
        if(!is_array($items)||!$items||count($items)>20)return self::error('Selecione de 1 a 20 produtos.');
        $plan=['version'=>1,'state'=>'draft','author'=>get_current_user_id(),'created'=>gmdate('c'),'products'=>[],'images'=>[]];
        foreach($items as $item) {
            if(!is_array($item))return self::error('Item inválido.');
            $id=absint($item['id']??0);if(isset($plan['products'][$id]))return self::error('Produto repetido.');
            $p=self::product($id);if(is_wp_error($p))return $p;
            if(!hash_equals(self::revision($p),(string)($item['revision']??'')))return self::error('O produto mudou. Atualize a lista antes de preparar a prévia.',409);
            $before=self::snapshot($p);$after=$before;$generated=!empty($item['generate'])?self::generated($p):['description'=>'','short_description'=>'','facts'=>[]];
            foreach(['description','short_description'] as $field) {
                $raw=$item[$field]??'';if(!is_string($raw)||strlen($raw)>30000)return self::error('Texto inválido ou muito extenso.');
                $addition=wp_kses_post($raw);
                $after[$field]=self::append($before[$field],$addition!==''?$addition:$generated[$field]);
            }
            if(!empty($item['attribute'])) {
                $a=$item['attribute'];if(!is_array($a)||!is_string($a['name']??null)||!is_string($a['values']??null))return self::error('Atributo inválido.');
                $name=sanitize_text_field($a['name']);$values=array_values(array_filter(array_map('sanitize_text_field',explode('|',$a['values'])),'strlen'));
                if(!$name||strlen($name)>100||!$values||count($values)>50||strlen($a['values'])>3000)return self::error('Informe nome e valores do atributo (separados por |).');
                foreach($before['attributes'] as $existing)if(sanitize_title($existing['name'])===sanitize_title($name)||sanitize_title(wc_attribute_label($existing['name']))===sanitize_title($name))return self::error('Este atributo já existe; use o editor completo para preservar seus vínculos e variações.');
                $after['attributes'][]=['id'=>0,'name'=>$name,'options'=>$values,'position'=>count($before['attributes']),'visible'=>true,'variation'=>false];
            }
            $images=$item['images']??[];if(!is_array($images)||count($images)>100)return self::error('Imagens inválidas.');
            $owned=self::images($p);
            foreach($images as $image=>$alt) {
                $image=absint($image);
                if(!array_key_exists($image,$owned)||!current_user_can('edit_post',$image)||!is_string($alt)||strlen($alt)>1000)return self::error('Imagem indisponível ou sem permissão.',403);
                $alt=sanitize_text_field($alt);
                if(isset($plan['images'][$image])&&$plan['images'][$image]['after']!==$alt)return self::error('Imagem compartilhada recebeu textos alternativos conflitantes.');
                if($owned[$image]!==$alt)$plan['images'][$image]=['before'=>$owned[$image],'after'=>$alt];
            }
            $plan['products'][$id]=['name'=>$p->get_name(),'before'=>$before,'after'=>$after,'revision'=>self::revision($p),'facts'=>$generated['facts']];
        }
        $changed=(bool)$plan['images'];foreach($plan['products'] as $x)if($x['before']!==$x['after'])$changed=true;
        if(!$changed)return self::error('Nenhuma alteração preparada. Os rascunhos automáticos preenchem somente textos ausentes.');
        $id=wp_insert_post(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>'Revisão do catálogo — '.current_time('mysql'),'post_author'=>get_current_user_id()],true);
        if(is_wp_error($id))return $id;
        update_post_meta($id,'_ap_quality',wp_slash($plan));
        return ['id'=>$id,'plan'=>$plan];
    }
    private static function load(int $id):array|\WP_Error {
        $post=get_post($id);$plan=get_post_meta($id,'_ap_quality',true);
        if(!$post||$post->post_type!==self::TYPE||!is_array($plan)||((int)$post->post_author!==get_current_user_id()&&!current_user_can('manage_woocommerce')))return self::error('Histórico indisponível.',403);
        foreach(array_keys($plan['products']) as $pid){$p=self::product((int)$pid);if(is_wp_error($p))return $p;}
        foreach(array_keys($plan['images']) as $image)if(!current_user_can('edit_post',(int)$image))return self::error('Sem permissão para a imagem.',403);
        return $plan;
    }
    public static function detail(\WP_REST_Request $r):array|\WP_Error {$plan=self::load((int)$r['id']);return is_wp_error($plan)?$plan:['id'=>(int)$r['id'],'plan'=>$plan];}
    public static function history(\WP_REST_Request $r):array {
        $args=['post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>20,'paged'=>max(1,(int)$r->get_param('page'))];
        if(!current_user_can('manage_woocommerce'))$args['author']=get_current_user_id();
        $query=new \WP_Query($args);$items=[];
        foreach($query->posts as $post) {
            $plan=self::load($post->ID);if(is_wp_error($plan))continue;
            $items[]=['id'=>$post->ID,'state'=>$plan['state'],'created'=>$plan['created'],'author'=>(int)$post->post_author,'count'=>count($plan['products']),'approved'=>$plan['approved']??null,'reverted'=>$plan['reverted']??null];
        }return ['items'=>$items,'pages'=>(int)$query->max_num_pages];
    }
    private static function persist(int $id,array $data):void {
        $p=wc_get_product($id);$p->set_description($data['description']);$p->set_short_description($data['short_description']);$attrs=[];
        foreach($data['attributes'] as $value){$a=new \WC_Product_Attribute();foreach($value as $key=>$v){$setter='set_'.$key;$a->$setter($v);}$attrs[]=$a;}
        $p->set_attributes($attrs);$p->save();
    }
    public static function approve(\WP_REST_Request $r):array|\WP_Error {return self::execute($r,false);}
    public static function rollback(\WP_REST_Request $r):array|\WP_Error {return self::execute($r,true);}
    private static function execute(\WP_REST_Request $r,bool $rollback):array|\WP_Error {
        if($r->get_param('confirm')!==true)return self::error('Confirme explicitamente a operação.');
        return Mutation::run($r,'catalog-quality',static function()use($r,$rollback) {
            $id=(int)$r['id'];$plan=self::load($id);if(is_wp_error($plan))return $plan;
            $required=$rollback?'applied':'draft';if($plan['state']!==$required)return self::error('Esta operação já foi concluída ou exige revisão do histórico.',409);
            foreach($plan['products'] as $pid=>$x) {
                $p=self::product((int)$pid);if(is_wp_error($p))return $p;
                if($p->get_status()==='publish'&&!current_user_can('publish_products'))return self::error('Sem permissão para aprovar conteúdo publicado.',403);
                if(!hash_equals($rollback?($x['after_revision']??''):$x['revision'],self::revision($p)))return self::error('Produto alterado após a prévia/operação. Nenhum item foi gravado.',409);
            }
            foreach($plan['images'] as $image=>$x)if((string)get_post_meta($image,'_wp_attachment_image_alt',true)!==$x[$rollback?'after':'before'])return self::error('Imagem alterada após a operação.',409);
            $plan['state']=$rollback?'reverting':'applying';$plan['operation_user']=get_current_user_id();$plan['operation_at']=gmdate('c');$plan['completed_products']=[];$plan['completed_images']=[];update_post_meta($id,'_ap_quality',wp_slash($plan));
            try {
                foreach($plan['products'] as $pid=>$x){$plan['completed_products'][]=(int)$pid;update_post_meta($id,'_ap_quality',wp_slash($plan));if($x['before']!==$x['after'])self::persist((int)$pid,$x[$rollback?'before':'after']);}
                foreach($plan['images'] as $image=>$x){update_post_meta($image,'_wp_attachment_image_alt',wp_slash($x[$rollback?'before':'after']));$plan['completed_images'][]=(int)$image;update_post_meta($id,'_ap_quality',wp_slash($plan));}
                foreach($plan['products'] as $pid=>&$x)$x['after_revision']=self::revision(wc_get_product($pid));unset($x);
                $plan['state']=$rollback?'reverted':'applied';$plan[$rollback?'reverted':'approved']=['user'=>get_current_user_id(),'at'=>gmdate('c')];
            } catch(\Throwable $e) {
                // Compensate completed writes while the workspace lock is held; preserve full audit on failure.
                $plan['state']='failed';$plan['compensated']=true;
                try{foreach($plan['completed_products'] as $pid)self::persist($pid,$plan['products'][$pid][$rollback?'after':'before']);foreach($plan['completed_images'] as $image)update_post_meta($image,'_wp_attachment_image_alt',wp_slash($plan['images'][$image][$rollback?'after':'before']));}catch(\Throwable $ignored){$plan['compensated']=false;}
                update_post_meta($id,'_ap_quality',wp_slash($plan));return self::error('Falha de gravação. Consulte o histórico antes de repetir.',500);
            }
            update_post_meta($id,'_ap_quality',wp_slash($plan));return ['id'=>$id,'state'=>$plan['state']];
        });
    }
    public static function page():void {
        echo '<div class="ap-page-heading"><div><h1>Qualidade do catálogo</h1><p>Confira os dados, prepare adições e aprove cada prévia antes de alterar a loja.</p></div><a class="ap-button ap-secondary" href="'.esc_url(Registry::url('products')).'">Catálogo</a></div><div data-ap-quality><p role="status">Carregando catálogo…</p></div>';
    }
}
