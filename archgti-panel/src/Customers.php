<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Customers {
    private const FIELDS=['first_name','last_name','email','billing','shipping'];
    public function boot():void {
        add_action('rest_api_init',static function():void{
            $read=Rest::permission('list_users');
            register_rest_route('archpanel/v1','/customers',[
                ['methods'=>'GET','permission_callback'=>$read,'callback'=>[self::class,'listing'],'args'=>['page'=>['type'=>'integer','default'=>1,'minimum'=>1,'maximum'=>10000],'search'=>['type'=>'string','default'=>'','maxLength'=>100],'search_by'=>['type'=>'string','enum'=>['name','email','id'],'default'=>'name']]],
                ['methods'=>'POST','permission_callback'=>Rest::permission('create_customers'),'callback'=>[self::class,'save']],
            ]);
            register_rest_route('archpanel/v1','/customers/(?P<id>\d+)',[
                ['methods'=>'GET','permission_callback'=>$read,'callback'=>[self::class,'detail']],
                ['methods'=>'POST','permission_callback'=>$read,'callback'=>[self::class,'save']],
            ]);
        });
    }
    private static function eligible(int $id):bool {
        $user=get_userdata($id);
        return $user&&$user->roles&&!array_diff($user->roles,['customer','subscriber'])&&is_user_member_of_blog($id);
    }
    private static function view(array $data):array {
        $view=array_intersect_key($data,array_flip(array_merge(['id'],self::FIELDS)));
        $view['revision']=hash('sha256',wp_json_encode($view));
        $view['can_edit']=wc_rest_check_user_permissions('edit',(int)$data['id']);
        return $view;
    }
    public static function page():void {
        echo '<div class="ap-page-heading"><div><h1>Clientes</h1><p>Quem tem conta na loja (clientes e assinantes), com contato e acesso aos pedidos. Perfil assinante é um tipo de conta, não prova consentimento de marketing nem compra. Compras sem cadastro aparecem só nos pedidos.</p></div>';
        if(current_user_can('create_customers'))echo '<a class="ap-button" href="'.esc_url(Registry::url('customer-new')).'">'.Icons::get('plus').'Novo cliente</a>';
        echo '</div><form class="ap-filter-bar" data-ap-customer-filters><label>Buscar cliente<input type="search" name="search" maxlength="100" placeholder="Nome do cliente"></label><label>Buscar por<select name="search_by"><option value="name">Nome</option><option value="email">E-mail</option><option value="id">Número do cadastro</option></select></label><button type="submit" class="ap-button ap-secondary">Buscar</button></form><div data-ap-customers aria-label="Clientes" aria-busy="true">'.Loading::html('table',5).'</div><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
    public static function editorPage():void {
        echo '<div class="ap-page-heading"><div><a href="'.esc_url(Registry::url('customers')).'">← Clientes</a><h1>Cadastro do cliente</h1></div></div><div data-ap-customer-editor aria-label="Cadastro do cliente" aria-busy="true">'.Loading::html('rows',4).'</div><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
    public static function listing(\WP_REST_Request $request):array|\WP_Error {
        if(!wc_rest_check_user_permissions('read'))return new \WP_Error('archpanel_customers_permission','Você não pode consultar clientes.',['status'=>403]);
        $term=trim($request['search']);
        // Contas da loja: clientes e assinantes. Quem acumula outro perfil (equipe) fica fora, como em eligible(),
        // já na consulta, para a paginação continuar exata.
        $args=['role__in'=>['customer','subscriber'],'role__not_in'=>array_values(array_diff(array_keys(wp_roles()->roles),['customer','subscriber'])),'number'=>20,'offset'=>((int)$request['page']-1)*20,'orderby'=>'registered','order'=>'DESC','count_total'=>true];
        if($term!==''&&$request['search_by']==='name'){
            $tokens=preg_split('/\s+/u',$term,-1,PREG_SPLIT_NO_EMPTY);
            if(count($tokens)>8)return new \WP_Error('archpanel_customer_search','Busque por uma parte do nome.',['status'=>422]);
            $args['meta_query']=['relation'=>'AND'];
            foreach($tokens as$token)$args['meta_query'][]=['relation'=>'OR',['key'=>'first_name','value'=>$token,'compare'=>'LIKE'],['key'=>'last_name','value'=>$token,'compare'=>'LIKE']];
        }elseif($term!==''&&$request['search_by']==='id'){
            if(!ctype_digit($term)||(int)$term<1)return new \WP_Error('archpanel_customer_id','Informe um número de cadastro válido.',['status'=>422]);
            $args['include']=[(int)$term];
        }elseif($term!==''){
            $args['search']='*'.$term.'*';$args['search_columns']=['user_email'];
        }
        $query=new \WP_User_Query($args);$users=$query->get_results();update_meta_cache('user',array_map(static fn($user)=>(int)$user->ID,$users));$items=[];
        foreach($users as$user)if(self::eligible((int)$user->ID)){$customer=new \WC_Customer((int)$user->ID);$items[]=['id'=>$customer->get_id(),'first_name'=>$customer->get_first_name(),'last_name'=>$customer->get_last_name(),'email'=>$customer->get_email()?:$user->user_email,'display_name'=>$user->display_name,'account_role'=>in_array('subscriber',$user->roles,true)?'subscriber':'customer'];}
        $total=(int)$query->get_total();return ['items'=>array_map([self::class,'contact'],$items),'page'=>(int)$request['page'],'pages'=>(int)ceil($total/20),'total'=>$total];
    }
    private static function contact(array $item):array {
        $customer=new \WC_Customer((int)$item['id']);
        return $item+['phone'=>$customer->get_billing_phone(),'city'=>trim($customer->get_billing_city().($customer->get_billing_state()!==''?' · '.$customer->get_billing_state():''),' ·')];
    }
    public static function detail(\WP_REST_Request $request):array|\WP_Error {
        $id=(int)$request['id'];if(!self::eligible($id))return new \WP_Error('archpanel_customer','Cliente não disponível para esta operação.',['status'=>403]);
        $response=Rest::native('GET','/wc/v3/customers/'.$id);return is_wp_error($response)?$response:self::view($response->get_data());
    }
    public static function save(\WP_REST_Request $request):array|\WP_Error {
        $id=(int)($request['id']??0);
        if($id&&(!self::eligible($id)||!wc_rest_check_user_permissions('edit',$id))||!$id&&!wc_rest_check_user_permissions('create'))return new \WP_Error('archpanel_customer_permission','Você não pode gerenciar este cadastro.',['status'=>403]);
        $body=$request->get_json_params();if(!is_array($body)||count(array_diff(array_keys($body),['customer','revision','confirm']))||($body['confirm']??false)!==true||!is_array($body['customer']??null)||count(array_diff(array_keys($body['customer']),self::FIELDS)))return new \WP_Error('archpanel_customer_data','Confirme os dados do cliente.',['status'=>422]);
        foreach(['billing','shipping']as$key)if(isset($body['customer'][$key])){
            $allowed=['first_name','last_name','company','address_1','address_2','city','state','postcode','country','phone'];if($key==='billing')$allowed[]='email';
            if(!is_array($body['customer'][$key])||count(array_diff(array_keys($body['customer'][$key]),$allowed)))return new \WP_Error('archpanel_address','Campos de endereço inválidos.',['status'=>422]);
        }
        return Mutation::run($request,'customer-'.($id?:'new-user-'.get_current_user_id()),static function()use($id,$body){
            if($id){$current=Rest::native('GET','/wc/v3/customers/'.$id);if(is_wp_error($current))return $current;if(!is_string($body['revision']??null)||!hash_equals(self::view($current->get_data())['revision'],$body['revision']))return new \WP_Error('archpanel_stale','O cadastro mudou. Atualize antes de salvar.',['status'=>409]);}
            $response=Rest::native($id?'PUT':'POST','/wc/v3/customers'.($id?'/'.$id:''),$body['customer']);return is_wp_error($response)?$response:self::view($response->get_data());
        });
    }
}
