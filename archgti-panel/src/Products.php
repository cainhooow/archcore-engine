<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Products {
    private const FIELDS = ['name','type','status','description','short_description','sku','regular_price','sale_price','manage_stock','stock_quantity','stock_status','backorders','categories','images','attributes','default_attributes'];
    public function boot(): void {
        add_filter('woocommerce_rest_product_object_query',static function($args,$request){
            if($request->get_param('_archpanel_owner')&&!current_user_can('edit_others_products'))$args['author']=get_current_user_id();
            return $args;
        },10,2);
        add_action('rest_api_init',static function():void{
            $permission=Rest::permission('edit_products');
            register_rest_route('archpanel/v1','/products',[
                ['methods'=>'GET','permission_callback'=>$permission,'callback'=>[self::class,'listing'],'args'=>['page'=>['type'=>'integer','default'=>1,'minimum'=>1,'maximum'=>10000],'search'=>['type'=>'string','default'=>'','maxLength'=>100],'status'=>['type'=>'string','default'=>'any','enum'=>['any','publish','draft','pending','private']],'low_stock'=>['type'=>'string','default'=>'','enum'=>['','1']],'availability'=>['type'=>'string','default'=>'','enum'=>['','available','partial','sold_out']],'stock_status'=>['type'=>'string','default'=>'','enum'=>['','instock','outofstock','onbackorder']],'type'=>['type'=>'string','default'=>'','enum'=>['','simple','variable','grouped','external']]]],
                ['methods'=>'POST','permission_callback'=>$permission,'callback'=>[self::class,'create']],
            ]);
            register_rest_route('archpanel/v1','/products/bulk',['methods'=>'POST','permission_callback'=>$permission,'callback'=>[self::class,'bulk']]);
            register_rest_route('archpanel/v1','/products/(?P<id>\d+)',[
                ['methods'=>'GET','permission_callback'=>$permission,'callback'=>[self::class,'detail']],
                ['methods'=>'POST','permission_callback'=>$permission,'callback'=>[self::class,'update']],
            ]);
            register_rest_route('archpanel/v1','/products/(?P<id>\d+)/variations',[
                ['methods'=>'GET','permission_callback'=>$permission,'callback'=>[self::class,'variations'],'args'=>['page'=>['type'=>'integer','default'=>1,'minimum'=>1,'maximum'=>10000]]],
                ['methods'=>'POST','permission_callback'=>$permission,'callback'=>[self::class,'saveVariations']],
            ]);
        });
        add_filter('ajax_query_attachments_args',static function($args){
            $query=$_REQUEST['query']??[];
            if(is_array($query)&&isset($query['archpanel_media'])&&$query['archpanel_media']==='1')$args['meta_query'][]=['key'=>'_m_nfe_order_id','compare'=>'NOT EXISTS'];
            return $args;
        });
    }
    public static function page():void{
        $inventory=isset($_GET['route'])&&$_GET['route']==='inventory';
        echo '<div class="ap-page-heading"><div><h1>'.($inventory?'Estoque':'Produtos').'</h1><p>'.($inventory?'Ajuste quantidades e disponibilidade pelo cadastro do produto.':'Seu catálogo, organizado para o dia a dia.').'</p></div>';
        echo '<div class="ap-list-complete-actions">';
        if(current_user_can('publish_products'))echo '<a class="ap-button" href="'.esc_url(Registry::url('product-new')).'">'.Icons::get('plus').'Novo produto</a>';
        echo '<a class="ap-button ap-secondary" href="'.esc_url(Registry::url('catalog-quality')).'">Qualidade do catálogo</a>';
        echo '<a class="ap-button ap-secondary" data-ap-product-complete href="'.esc_url(admin_url('edit.php?post_type=product&archpanel_editor=complete')).'">Abrir no WooCommerce</a></div>';
        echo '</div><form class="ap-filter-bar" data-ap-product-filters><label>Buscar<input name="search" type="search" maxlength="100" placeholder="Nome ou SKU"></label><label>Status<select name="status"><option value="any">Todos</option><option value="publish">Publicado</option><option value="draft">Rascunho</option><option value="private">Privado</option><option value="pending">Em revisão</option></select></label><label>Estoque<select name="stock_status"><option value="">Todos</option><option value="instock">Em estoque</option><option value="outofstock">Sem estoque</option><option value="onbackorder">Sob encomenda</option></select></label><label>Disponibilidade<select name="availability"><option value="">Todas</option><option value="available">Disponíveis</option><option value="partial">Parcialmente disponíveis</option><option value="sold_out">Esgotados / sem reposição</option></select></label><label>Tipo<select name="type"><option value="">Todos</option><option value="simple">Simples</option><option value="variable">Com variações</option><option value="grouped">Agrupado</option><option value="external">Externo</option></select></label><button class="ap-button ap-secondary" type="submit">Filtrar</button></form><div class="ap-bulk-bar" data-ap-product-bulk hidden></div><div data-ap-products data-mode="'.($inventory?'inventory':'catalog').'" aria-label="'.($inventory?'Estoque':'Catálogo').'" aria-busy="true">'.Loading::html('table',5).'</div><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
    public static function newPage():void{
        echo '<div class="ap-page-heading"><div><a href="'.esc_url(Registry::url('products')).'">← Produtos</a><h1>Novo produto</h1><p>Comece pelo tipo de produto e escolha o cadastro adequado à sua rotina.</p></div></div><div class="ap-creation-options"><a class="ap-card ap-creation-option" href="'.esc_url(Registry::url('product-wizard')).'">'.Icons::get('product').'<span class="ap-badge">Passo a passo</span><h2>Criação guiada</h2><p>Para produtos simples ou com tamanho e cor. Organize os dados em cinco etapas e revise antes de salvar.</p><ul><li>Nome, resumo e categorias</li><li>Preço e estoque por produto ou variação</li><li>Fotos e revisão final</li></ul><span class="ap-button">Começar criação guiada</span></a><a class="ap-card ap-creation-option" href="'.esc_url(admin_url('post-new.php?post_type=product&archpanel_editor=complete')).'">'.Icons::get('pages').'<h2>Editor completo</h2><p>Para descrições formatadas, entrega, produtos relacionados e campos de integrações.</p><ul><li>Seções por assunto</li><li>Todos os tipos de produto do WooCommerce</li><li>Campos e gravação nativos</li></ul><span class="ap-button ap-secondary">Abrir editor completo</span></a></div><section class="ap-card"><h2>Antes de começar</h2><p>Separe nome, categoria, fotos, preço e estoque. Para tamanho ou cor, anote as opções e a quantidade de cada uma. O cadastro guiado salva como rascunho por padrão; a publicação exige sua confirmação.</p><a href="'.esc_url(Registry::url('products',['status'=>'draft'])).'">Continuar um rascunho existente →</a></section>';
    }
    public static function editorPage():void{
        $wizard=isset($_GET['route'])&&$_GET['route']==='product-wizard';
        echo '<div class="ap-page-heading"><div><a href="'.esc_url(Registry::url('products')).'">← Produtos</a><h1>'.($wizard?'Criação guiada':'Editar produto').'</h1><p>'.($wizard?'Cadastre com calma. Revise tudo antes de salvar.':'Edite os dados essenciais sem perder os campos das integrações.').'</p></div></div><div data-ap-product-editor data-mode="'.($wizard?'wizard':'edit').'" aria-label="Cadastro do produto" aria-busy="true">'.Loading::html('rows',4).'</div><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
    private static function object(int $id): \WC_Product|\WP_Error {
        $product=wc_get_product($id);
        if(!$product||$product->is_type('variation'))return new \WP_Error('archpanel_product','Produto não encontrado.',['status'=>404]);
        if(!current_user_can('edit_product',$id))return new \WP_Error('archpanel_product_permission','Você não pode acessar este produto.',['status'=>403]);
        return $product;
    }
    private static function view(array $data):array{
        $keys=array_merge(self::FIELDS,['id','date_modified_gmt','price','permalink','parent_id']);
        $view=array_intersect_key($data,array_flip($keys));
        $p=wc_get_product((int)$data['id']);if($p)$view['availability']=Availability::summary($p,true);
        $view['native_url']=add_query_arg('archpanel_editor','complete',get_edit_post_link($data['id'],'raw'));
        $view['revision']=hash('sha256',wp_json_encode(array_intersect_key($data,array_flip(array_merge(self::FIELDS,['date_modified_gmt','meta_data'])))));
        $view['description']=wp_kses_post($view['description']??'');$view['short_description']=wp_kses_post($view['short_description']??'');
        return $view;
    }
    public static function listing(\WP_REST_Request $request):array|\WP_Error{
        $params=['page'=>$request['page'],'per_page'=>20,'search'=>$request['search'],'status'=>$request['status'],'orderby'=>'date','order'=>'desc','_archpanel_owner'=>true];
        foreach(['stock_status','type']as$key)if($request[$key]!=='')$params[$key]=$request[$key];
        $availability=(string)$request['availability'];
        $lowStock=$request['low_stock']==='1';
        if($availability!==''||$lowStock){
            // Scan only IDs through the same native query/hooks. Serialize full records only for this page.
            $cacheParams=$params;unset($cacheParams['page']);
            $key='ap_product_match_'.md5(wp_json_encode([$cacheParams,$availability,$lowStock,get_current_user_id(),wp_get_current_user()->allcaps,Availability::noRestock(),get_option('archpanel_data_epoch','0'),\WC_Cache_Helper::get_transient_version('product')]));
            $matching=get_transient($key);
            if(!is_array($matching)){
            $matching=[];$scan=$params;$scan['page']=1;$scan['per_page']=100;$scan['_fields']='id';
            do{
                $part=Rest::native('GET','/wc/v3/products',$scan);if(is_wp_error($part))return $part;
                foreach($part->get_data() as $row){
                    $p=wc_get_product($row['id']);
                    if(!$p||!current_user_can('edit_product',$row['id']))continue;
                    if($availability!==''&&Availability::summary($p)['state']!==$availability)continue;
                    if($lowStock&&(!$p->managing_stock()||$p->get_stock_quantity()===null||$p->get_stock_quantity()>wc_get_low_stock_amount($p)))continue;
                    $matching[]=(int)$row['id'];
                }
                $pages=(int)($part->get_headers()['X-WP-TotalPages']??1);$scan['page']++;
            }while($scan['page']<=$pages);
            set_transient($key,$matching,30);
            }
            $total=count($matching);$ids=array_slice($matching,((int)$request['page']-1)*20,20);
            if($ids){$response=Rest::native('GET','/wc/v3/products',array_merge($params,['page'=>1,'include'=>$ids]));if(is_wp_error($response))return $response;}
            else $response=new \WP_REST_Response([]);
            $response->header('X-WP-Total',$total);$response->header('X-WP-TotalPages',max(1,(int)ceil($total/20)));
        }else{$response=Rest::native('GET','/wc/v3/products',$params);if(is_wp_error($response))return $response;}
        $items=[];foreach($response->get_data() as $data){if(!current_user_can('edit_product',$data['id']))continue;$item=array_intersect_key(self::view($data),array_flip(['id','name','type','status','sku','price','manage_stock','stock_quantity','stock_status','images','native_url','revision','availability']));$items[]=$item;}
        $headers=$response->get_headers();return ['items'=>$items,'page'=>(int)$request['page'],'pages'=>(int)($headers['X-WP-TotalPages']??1),'total'=>(int)($headers['X-WP-Total']??count($items))];
    }
    public static function detail(\WP_REST_Request $request):array|\WP_Error{
        $product=self::object((int)$request['id']);if(is_wp_error($product))return $product;
        $response=Rest::native('GET','/wc/v3/products/'.$product->get_id(),['context'=>'edit']);return is_wp_error($response)?$response:self::view($response->get_data());
    }
    private static function validate(mixed $data,bool $variation=false):array|\WP_Error{
        if(Availability::noRestock()&&is_array($data)&&(($data['stock_status']??'')==='onbackorder'||(isset($data['backorders'])&&$data['backorders']!=='no')))return new \WP_Error('archpanel_no_restock','Esta loja não aceita encomendas ou reposição.',['status'=>422]);
        $allowed=$variation?['id','regular_price','sale_price','sku','manage_stock','stock_quantity','stock_status','attributes','image','status']:self::FIELDS;
        if(!is_array($data)||count(array_diff(array_keys($data),$allowed)))return new \WP_Error('archpanel_product_data','Campos de produto inválidos.',['status'=>422]);
        foreach(['regular_price','sale_price']as$key)if(isset($data[$key])&&(!is_string($data[$key])||($data[$key]!==''&&!preg_match('/^\d{1,12}(?:\.\d{1,6})?$/D',$data[$key]))))return new \WP_Error('archpanel_price','Informe preços válidos.',['status'=>422]);
        if(isset($data['stock_quantity'])&&(!is_int($data['stock_quantity'])||abs($data['stock_quantity'])>10000000))return new \WP_Error('archpanel_stock','Quantidade inválida.',['status'=>422]);
        foreach(['attributes'=>20,'images'=>30,'categories'=>100]as$key=>$max)if(isset($data[$key])&&(!is_array($data[$key])||count($data[$key])>$max))return new \WP_Error('archpanel_product_size','Use o editor completo para cadastros maiores.',['status'=>422]);
        $images=$data['images']??(isset($data['image'])?[$data['image']]:[]);
        foreach($images as $image)if(!is_array($image)||count(array_diff(array_keys($image),['id']))||!is_int($image['id']??null)||$image['id']<1||!wp_attachment_is_image($image['id'])||get_post_meta($image['id'],'_m_nfe_order_id',true))return new \WP_Error('archpanel_image','Escolha imagens de produto válidas. Documentos fiscais permanecem privados.',['status'=>422]);
        foreach($data['attributes']??[] as $attribute)if(!is_array($attribute)||isset($attribute['options'])&&(!is_array($attribute['options'])||count($attribute['options'])>100))return new \WP_Error('archpanel_attributes','Atributos inválidos ou muito extensos.',['status'=>422]);
        return $data;
    }
    public static function create(\WP_REST_Request $request):array|\WP_Error{
        if(!current_user_can('publish_products'))return new \WP_Error('archpanel_create','Você não pode criar produtos.',['status'=>403]);
        $body=$request->get_json_params();if(!is_array($body)||count(array_diff(array_keys($body),['product'])))return new \WP_Error('archpanel_payload','Cadastro inválido.',['status'=>422]);
        $data=self::validate($body['product']??null);if(is_wp_error($data))return $data;
        if(!in_array($data['type']??'',['simple','variable'],true)||empty($data['name']))return new \WP_Error('archpanel_type','Informe nome e tipo do produto.',['status'=>422]);
        $data['status']='draft';
        return Mutation::run($request,'create-product-user-'.get_current_user_id(),static function()use($data){$response=Rest::native('POST','/wc/v3/products',$data);return is_wp_error($response)?$response:self::view($response->get_data());});
    }
    public static function update(\WP_REST_Request $request):array|\WP_Error{
        $product=self::object((int)$request['id']);if(is_wp_error($product))return $product;
        $body=$request->get_json_params();if(!is_array($body)||count(array_diff(array_keys($body),['product','revision','confirm']))||!is_string($body['revision']??null))return new \WP_Error('archpanel_payload','Atualização inválida.',['status'=>422]);
        $data=self::validate($body['product']??null);if(is_wp_error($data))return $data;
        if(isset($data['type'])&&$data['type']!==$product->get_type())return new \WP_Error('archpanel_type','Altere o tipo pelo editor completo.',['status'=>422]);
        if(($data['status']??'')==='publish'&&(($body['confirm']??false)!==true||!current_user_can('publish_products')))return new \WP_Error('archpanel_publish','Confirme a publicação com uma conta autorizada.',['status'=>403]);
        return Mutation::run($request,'product-'.$product->get_id(),static function()use($product,$body,$data){$current=Rest::native('GET','/wc/v3/products/'.$product->get_id(),['context'=>'edit']);if(is_wp_error($current))return $current;if(!hash_equals(self::view($current->get_data())['revision'],$body['revision']))return new \WP_Error('archpanel_stale','O produto mudou. Atualize antes de salvar.',['status'=>409]);$response=Rest::native('PUT','/wc/v3/products/'.$product->get_id(),$data);return is_wp_error($response)?$response:self::view($response->get_data());});
    }
    public static function variations(\WP_REST_Request $request):array|\WP_Error{
        $product=self::object((int)$request['id']);if(is_wp_error($product))return $product;
        $response=Rest::native('GET','/wc/v3/products/'.$product->get_id().'/variations',['per_page'=>20,'page'=>$request['page']]);if(is_wp_error($response))return $response;
        $items=[];foreach($response->get_data()as$data)$items[]=array_intersect_key($data,array_flip(['id','sku','regular_price','sale_price','manage_stock','stock_quantity','stock_status','attributes','image','status']));
        $headers=$response->get_headers();return ['items'=>$items,'page'=>(int)$request['page'],'pages'=>(int)($headers['X-WP-TotalPages']??1),'total'=>(int)($headers['X-WP-Total']??count($items))];
    }
    public static function saveVariations(\WP_REST_Request $request):array|\WP_Error{
        $product=self::object((int)$request['id']);if(is_wp_error($product))return $product;
        if(!$product->is_type('variable'))return new \WP_Error('archpanel_type','Este produto não possui variações.',['status'=>422]);
        $body=$request->get_json_params();if(!is_array($body)||count(array_diff(array_keys($body),['create','update','confirm']))||($body['confirm']??false)!==true)return new \WP_Error('archpanel_variations','Confirme as alterações nas variações.',['status'=>422]);
        $payload=[];$count=0;
        foreach(['create','update']as$operation){$rows=$body[$operation]??[];if(!is_array($rows)||count($rows)>20)return new \WP_Error('archpanel_variations','Salve até 20 variações por lote.',['status'=>422]);foreach($rows as$row){$row=self::validate($row,true);if(is_wp_error($row))return $row;if($operation==='update'){$variation=wc_get_product((int)($row['id']??0));if(!$variation||$variation->get_parent_id()!==$product->get_id()||!current_user_can('edit_product',$product->get_id()))return new \WP_Error('archpanel_variation_parent','Variação fora deste produto.',['status'=>403]);}elseif(isset($row['id']))return new \WP_Error('archpanel_variation_id','Identificador inválido para uma nova variação.',['status'=>422]);$payload[$operation][]=$row;$count++;}}
        if(!$count)return new \WP_Error('archpanel_variations','Nenhuma variação informada.',['status'=>422]);
        return Mutation::run($request,'product-variations-'.$product->get_id(),static function()use($product,$payload){$response=Rest::native('POST','/wc/v3/products/'.$product->get_id().'/variations/batch',$payload);if(is_wp_error($response))return $response;$result=[];foreach($response->get_data()as$key=>$rows)foreach($rows as$row)$result[$key][]=isset($row['error'])?['error'=>$row['error']]:['id'=>$row['id']];return $result;});
    }
    public static function bulk(\WP_REST_Request $request):array|\WP_Error{
        $body=$request->get_json_params();if(!is_array($body)||count(array_diff(array_keys($body),['ids','status','stock_status','confirm']))||($body['confirm']??false)!==true||!is_array($body['ids']??null)||!count($body['ids'])||count($body['ids'])>20)return new \WP_Error('archpanel_bulk','Selecione até 20 produtos e confirme a ação.',['status'=>422]);
        $updates=[];foreach(array_unique($body['ids'])as$id){if(!is_int($id))return new \WP_Error('archpanel_id','Identificador inválido.',['status'=>422]);$p=self::object($id);if(is_wp_error($p))return $p;$update=['id'=>$id];if(isset($body['status'])){if(!in_array($body['status'],['draft','publish'],true))return new \WP_Error('archpanel_status','Status inválido.',['status'=>422]);if($body['status']==='publish'&&!current_user_can('publish_products'))return new \WP_Error('archpanel_publish','Publicação não autorizada.',['status'=>403]);$update['status']=$body['status'];}if(isset($body['stock_status'])){if(Availability::noRestock()&&$body['stock_status']==='onbackorder')return new \WP_Error('archpanel_no_restock','Encomendas desativadas nesta loja.',['status'=>422]);if(!in_array($body['stock_status'],['instock','outofstock','onbackorder'],true))return new \WP_Error('archpanel_stock_status','Status de estoque inválido.',['status'=>422]);$update['stock_status']=$body['stock_status'];}$updates[]=$update;}
        return Mutation::run($request,'product-bulk-user-'.get_current_user_id(),static function()use($updates){$response=Rest::native('POST','/wc/v3/products/batch',['update'=>$updates]);if(is_wp_error($response))return $response;$result=[];foreach($response->get_data()['update']??[]as$row)$result[]=isset($row['error'])?['error'=>$row['error']]:['id'=>$row['id']]+array_intersect_key($row,array_flip(['status','stock_status']));return ['items'=>$result];});
    }
}
