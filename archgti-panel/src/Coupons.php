<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Coupons {
    private const FIELDS=['code','discount_type','amount','description','date_expires','usage_limit','usage_limit_per_user','free_shipping','individual_use','exclude_sale_items','minimum_amount','maximum_amount'];
    public function boot():void{
        add_action('rest_api_init',static function():void{
            $permission=Rest::permission('edit_shop_coupons');
            register_rest_route('archpanel/v1','/coupons',[
                ['methods'=>'GET','permission_callback'=>$permission,'callback'=>[self::class,'listing'],'args'=>['page'=>['type'=>'integer','minimum'=>1,'maximum'=>10000,'default'=>1],'search'=>['type'=>'string','maxLength'=>100,'default'=>'']]],
                ['methods'=>'POST','permission_callback'=>$permission,'callback'=>[self::class,'save']],
            ]);
            register_rest_route('archpanel/v1','/coupons/(?P<id>\d+)',[
                ['methods'=>'GET','permission_callback'=>$permission,'callback'=>[self::class,'detail']],
                ['methods'=>'POST','permission_callback'=>$permission,'callback'=>[self::class,'save']],
            ]);
        });
    }
    public static function page():void{
        echo '<div class="ap-page-heading"><div><h1>Cupons</h1><p>Gerencie descontos com as regras do WooCommerce.</p></div>';
        echo '<div class="ap-list-complete-actions">';
        if(current_user_can('publish_shop_coupons'))echo '<a class="ap-button" href="'.esc_url(Registry::url('coupon-new')).'">'.Icons::get('plus').'Novo cupom</a>';
        echo '<a class="ap-button ap-secondary" href="'.esc_url(admin_url('edit.php?post_type=shop_coupon&archpanel_editor=complete')).'">Abrir no WooCommerce</a></div>';
        echo '</div><form class="ap-filter-bar" data-ap-coupon-search><label>Buscar cupom<input type="search" name="search" maxlength="100" placeholder="Código do cupom"></label><button class="ap-button ap-secondary" type="submit">Buscar</button></form><div data-ap-coupons aria-label="Cupons" aria-busy="true">'.Loading::html('table',5).'</div><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
    public static function editorPage():void{
        if(!isset($_GET['id'])&&!current_user_can('publish_shop_coupons'))wp_die('Você não pode criar cupons.','',['response'=>403]);
        echo '<div class="ap-page-heading"><div><a href="'.esc_url(Registry::url('coupons')).'">← Cupons</a><h1>Cadastro de cupom</h1></div></div><div data-ap-coupon-editor aria-label="Cadastro de cupom" aria-busy="true">'.Loading::html('rows',4).'</div><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
    private static function view(array $data):array{
        $view=array_intersect_key($data,array_flip(array_merge(self::FIELDS,['id','usage_count'])));
        $view['revision']=hash('sha256',wp_json_encode(array_intersect_key($data,array_flip(array_merge(self::FIELDS,['date_modified_gmt','meta_data'])))));
        $view['native_url']=add_query_arg('archpanel_editor','complete',get_edit_post_link($data['id'],'raw'));return $view;
    }
    public static function listing(\WP_REST_Request $request):array|\WP_Error{
        $response=Rest::native('GET','/wc/v3/coupons',['page'=>$request['page'],'per_page'=>20,'search'=>$request['search']]);if(is_wp_error($response))return $response;
        $items=[];foreach($response->get_data()as$data)if(current_user_can('edit_shop_coupon',$data['id']))$items[]=self::view($data);$headers=$response->get_headers();return ['items'=>$items,'page'=>(int)$request['page'],'pages'=>(int)($headers['X-WP-TotalPages']??1),'total'=>(int)($headers['X-WP-Total']??count($items))];
    }
    public static function detail(\WP_REST_Request $request):array|\WP_Error{
        if(!current_user_can('edit_shop_coupon',(int)$request['id']))return new \WP_Error('archpanel_coupon_permission','Cupom não autorizado.',['status'=>403]);
        $response=Rest::native('GET','/wc/v3/coupons/'.(int)$request['id'],['context'=>'edit']);return is_wp_error($response)?$response:self::view($response->get_data());
    }
    public static function save(\WP_REST_Request $request):array|\WP_Error{
        $id=(int)($request['id']??0);if($id&&!current_user_can('edit_shop_coupon',$id)||!$id&&!current_user_can('publish_shop_coupons'))return new \WP_Error('archpanel_coupon_permission','Operação não autorizada.',['status'=>403]);
        $body=$request->get_json_params();if(!is_array($body)||count(array_diff(array_keys($body),['coupon','revision','confirm']))||($body['confirm']??false)!==true||!is_array($body['coupon']??null)||count(array_diff(array_keys($body['coupon']),self::FIELDS)))return new \WP_Error('archpanel_coupon_data','Confirme os dados do cupom.',['status'=>422]);
        return Mutation::run($request,'coupon-'.($id?:'new-user-'.get_current_user_id()),static function()use($id,$body){
            if($id){$current=Rest::native('GET','/wc/v3/coupons/'.$id,['context'=>'edit']);if(is_wp_error($current))return $current;if(!is_string($body['revision']??null)||!hash_equals(self::view($current->get_data())['revision'],$body['revision']))return new \WP_Error('archpanel_stale','O cupom mudou. Atualize antes de salvar.',['status'=>409]);}
            $response=Rest::native($id?'PUT':'POST','/wc/v3/coupons'.($id?'/'.$id:''),$body['coupon']);return is_wp_error($response)?$response:self::view($response->get_data());
        });
    }
}
