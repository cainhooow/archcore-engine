<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Orders {
    public function boot(): void {
        add_action('rest_api_init', static function (): void {
            $permission = Rest::permission('edit_shop_orders');
            register_rest_route('archpanel/v1','/orders',[
                ['methods'=>'GET','permission_callback'=>$permission,'callback'=>[self::class,'listing'],'args'=>[
                    'page'=>['type'=>'integer','default'=>1,'minimum'=>1,'maximum'=>10000],
                    'search'=>['type'=>'string','default'=>'','maxLength'=>100],
                    'status'=>['type'=>'string','default'=>'any','enum'=>array_merge(['any'],array_map(static fn($s)=>substr($s,3),array_keys(wc_get_order_statuses())))],
                    'after'=>['type'=>'string','default'=>''],'before'=>['type'=>'string','default'=>''],
                    'payment_method'=>['type'=>'string','default'=>'','maxLength'=>100,'pattern'=>'^[a-zA-Z0-9_-]*$'],
                ]],
                ['methods'=>'POST','permission_callback'=>$permission,'callback'=>[self::class,'create']],
            ]);
            register_rest_route('archpanel/v1','/orders/(?P<id>\d+)',[
                ['methods'=>'GET','permission_callback'=>$permission,'callback'=>[self::class,'detail']],
                ['methods'=>'POST','permission_callback'=>$permission,'callback'=>[self::class,'update']],
            ]);
            register_rest_route('archpanel/v1','/orders/(?P<id>\d+)/notes',['methods'=>'GET','permission_callback'=>$permission,'callback'=>[self::class,'notes']]);
        });
    }
    public static function page(): void {
        echo '<div class="ap-page-heading"><div><h1>Pedidos</h1><p>Da confirmação ao atendimento.</p></div>';
        echo '<div class="ap-list-complete-actions">';
        if (current_user_can('publish_shop_orders')) echo '<a class="ap-button" href="'.esc_url(Registry::url('order-new')).'">'.Icons::get('plus').'Pedido manual</a>';
        echo '<a class="ap-button ap-secondary" href="'.esc_url(admin_url(Shell::ordersPath().'&archpanel_editor=complete')).'">Abrir no WooCommerce</a></div>';
        echo '</div><form class="ap-filter-bar" data-ap-order-filters><label>Buscar<input type="search" name="search" placeholder="Número, nome ou e-mail" maxlength="100"></label><label>Status<select name="status"><option value="any">Todos os status</option>';
        foreach (wc_get_order_statuses() as $status=>$label) echo '<option value="'.esc_attr(substr($status,3)).'">'.esc_html(Navigation::statusLabel(substr($status,3))).'</option>';
        echo '</select></label><label>Pagamento<select name="payment_method"><option value="">Todos os métodos</option>';
        foreach (WC()->payment_gateways()->payment_gateways() as $id=>$gateway) {
            $label=$gateway->get_title() ?: $gateway->get_method_title() ?: $id;
            echo '<option value="'.esc_attr($id).'">'.esc_html(wp_strip_all_tags($label)).'</option>';
        }
        echo '</select></label><label>De<input type="date" name="after"></label><label>Até<input type="date" name="before"></label><button class="ap-button ap-secondary" type="submit">Filtrar</button></form><div data-ap-orders aria-label="Listagem de pedidos" aria-busy="true">'.Loading::html('table',5).'</div><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
    public static function detailPage(): void {
        echo '<div class="ap-page-heading"><div><a href="'.esc_url(Registry::url('orders')).'">← Pedidos</a><h1>Detalhes do pedido</h1></div></div><div data-ap-order-detail aria-label="Detalhes do pedido" aria-busy="true">'.Loading::html('details').'</div><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
    public static function createPage(): void {
        echo '<div class="ap-page-heading"><div><a href="'.esc_url(Registry::url('orders')).'">← Pedidos</a><h1>Pedido manual</h1></div><a class="ap-button ap-secondary" href="'.esc_url(admin_url(Navigation::orderCreatePath())).'">Pedido com frete e taxas</a></div><div data-ap-order-create></div><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
    public static function listing(\WP_REST_Request $request): array|\WP_Error {
        $params = ['page'=>$request['page'],'per_page'=>20,'status'=>$request['status'],'search'=>$request['search'],'orderby'=>'date','order'=>'desc'];
        foreach (['after','before'] as $field) if ($request[$field]!=='') {
            if (!Dashboard::validDate($request[$field])) return new \WP_Error('archpanel_date','Data inválida.',['status'=>422]);
            $date = new \DateTimeImmutable($request[$field],wp_timezone());
            $params[$field] = $date->setTime($field==='after'?0:23,$field==='after'?0:59,$field==='after'?0:59)->format(DATE_ATOM);
        }
        if (!empty($request['after']) && !empty($request['before']) && $request['after']>$request['before']) return new \WP_Error('archpanel_date','O início deve anteceder o fim.',['status'=>422]);
        $response = self::queryOrders($params,(string)$request['payment_method']);
        if (is_wp_error($response)) return $response;
        $items = [];
        foreach ($response->get_data() as $order) {
            if (!current_user_can('edit_shop_order',(int)$order['id'])) continue;
            $items[] = ['id'=>$order['id'],'number'=>$order['number'],'date'=>$order['date_created'],'date_display'=>$order['date_created_gmt']?wp_date('d/m/Y H:i',strtotime($order['date_created_gmt'].'Z')):null,'status'=>$order['status'],'status_label'=>Navigation::statusLabel($order['status']),'total'=>$order['total'],'currency'=>$order['currency'],'customer'=>trim($order['billing']['first_name'].' '.$order['billing']['last_name']),'payment_method'=>wp_strip_all_tags($order['payment_method_title']?:$order['payment_method']),'url'=>Registry::url('order',['id'=>$order['id']])];
        }
        $headers = $response->get_headers();
        return ['items'=>$items,'page'=>(int)$request['page'],'pages'=>(int)($headers['X-WP-TotalPages']??1),'total'=>(int)($headers['X-WP-Total']??count($items))];
    }
    private static function queryOrders(array $params,string $payment): \WP_REST_Response|\WP_Error {
        if ($payment==='') return Rest::native('GET','/wc/v3/orders',$params);
        $native=new \WP_REST_Request('GET','/wc/v3/orders');
        $native->set_query_params($params);
        $filter=static function(array $args,\WP_REST_Request $request)use($native,$payment):array {
            if ($request!==$native) return $args;
            if (Navigation::hpos()) {
                $args['payment_method']=$payment;
            } else {
                $clause=['key'=>'_payment_method','value'=>$payment,'compare'=>'='];
                $args['meta_query']=empty($args['meta_query'])?[$clause]:['relation'=>'AND',$args['meta_query'],$clause];
            }
            return $args;
        };
        add_filter('woocommerce_rest_orders_prepare_object_query',$filter,100,2);
        try {
            $response=rest_do_request($native);
            return $response->is_error()?$response->as_error():$response;
        } finally {
            remove_filter('woocommerce_rest_orders_prepare_object_query',$filter,100);
        }
    }
    private static function order(int $id): \WC_Order|\WP_Error {
        $order = wc_get_order($id);
        if (!$order || !($order instanceof \WC_Order)) return new \WP_Error('archpanel_order','Pedido não encontrado.',['status'=>404]);
        if (!current_user_can('edit_shop_order',$id)) return new \WP_Error('archpanel_order_permission','Você não pode acessar este pedido.',['status'=>403]);
        return $order;
    }
    public static function revision(\WC_Order $order): string { return hash('sha256',wp_json_encode([$order->get_status(),$order->get_total(),$order->get_currency(),$order->get_date_modified()?->getTimestamp(),$order->get_billing_email()])); }
    public static function transitions(\WC_Order $order): array {
        // Refunds, payments and third-party fulfillment remain in their native workflows.
        $allowed = array_diff(array_map(static fn($s)=>substr($s,3),array_keys(wc_get_order_statuses())),['refunded','checkout-draft',$order->get_status()]);
        if ($order->get_status()==='refunded') $allowed=[];
        $filtered = apply_filters('archpanel/order_transitions',$allowed,$order);
        return array_values(array_intersect($allowed,is_array($filtered)?$filtered:[]));
    }
    public static function detail(\WP_REST_Request $request): array|\WP_Error {
        $order = self::order((int)$request['id']); if (is_wp_error($order)) return $order;
        $items=[]; foreach ($order->get_items() as $item) $items[]=['id'=>$item->get_id(),'name'=>$item->get_name(),'quantity'=>$item->get_quantity(),'subtotal'=>$item->get_subtotal(),'total'=>$item->get_total()];
        $shipping=[];foreach($order->get_items('shipping') as $item)$shipping[]=['method'=>$item->get_method_title(),'total'=>$item->get_total()];
        $documents=[];
        if (class_exists('NFNoPedido')) foreach (['_nfe_attachment_id'=>'NF-e','_danfe_attachment_id'=>'DANFE'] as $key=>$label) {
            $id = (int)$order->get_meta($key,true);
            $file = $id ? get_attached_file($id, true) : false;
            if ($id && (int)get_post_meta($id,'_m_nfe_order_id',true)===$order->get_id()
                && get_post_type($id)==='attachment' && $file && is_file($file) && is_readable($file)) {
                $url = wp_get_attachment_url($id);
                if ($url) $documents[]=['label'=>$label,'url'=>$url];
            }
        }
        return ['id'=>$order->get_id(),'number'=>$order->get_order_number(),'status'=>$order->get_status(),'status_label'=>Navigation::statusLabel($order->get_status()),'created'=>$order->get_date_created()?->date_i18n('d/m/Y H:i'),'revision'=>self::revision($order),'currency'=>$order->get_currency(),'items'=>$items,'shipping'=>$shipping,'billing'=>$order->get_address('billing'),'shipping_address'=>$order->get_address('shipping'),'total'=>$order->get_total(),'tax'=>$order->get_total_tax(),'discount'=>$order->get_discount_total(),'shipping_total'=>$order->get_shipping_total(),'refunded'=>$order->get_total_refunded(),'payment_method'=>$order->get_payment_method_title(),'transaction'=>$order->get_transaction_id(),'paid'=>$order->get_date_paid()?->date_i18n('d/m/Y H:i'),'payment_confirmation'=>self::paymentConfirmation($order),'native_url'=>add_query_arg('archpanel_editor','complete',$order->get_edit_order_url()),'documents'=>$documents,'fiscal_available'=>class_exists('NFNoPedido'),'transitions'=>array_map(static fn($s)=>['value'=>$s,'label'=>Navigation::statusLabel($s)],self::transitions($order))];
    }
    private static function paymentConfirmation(\WC_Order $order): array {
        return FinancialConfirmation::read($order);
    }

    public static function notes(\WP_REST_Request $request): array|\WP_Error {
        $order=self::order((int)$request['id']);if(is_wp_error($order))return $order;
        $notes=[];
        foreach(wc_get_order_notes(['order_id'=>$order->get_id(),'limit'=>30,'orderby'=>'date_created','order'=>'DESC']) as $note)$notes[]=['id'=>$note->id,'date'=>$note->date_created?->date_i18n('d/m/Y H:i'),'content'=>html_entity_decode(wp_strip_all_tags($note->content),ENT_QUOTES|ENT_HTML5,'UTF-8'),'customer'=>(bool)$note->customer_note,'author'=>$note->added_by];
        return $notes;
    }
    public static function update(\WP_REST_Request $request): array|\WP_Error {
        $order=self::order((int)$request['id']);if(is_wp_error($order))return $order;
        $data=$request->get_json_params();
        if (!is_array($data) || count(array_diff(array_keys($data),['status','note','revision','confirm'])) || !is_string($data['revision']??null)) return new \WP_Error('archpanel_payload','Operação inválida.',['status'=>422]);
        $status=$data['status']??null;$note=$data['note']??null;
        if (($status===null)==($note===null)) return new \WP_Error('archpanel_payload','Escolha uma operação por solicitação.',['status'=>422]);
        if ($status!==null && (!is_string($status) || ($data['confirm']??false)!==true)) return new \WP_Error('archpanel_status','Confirme uma transição de status permitida.',['status'=>422]);
        if ($note!==null && (!is_string($note) || trim($note)==='' || mb_strlen($note)>2000)) return new \WP_Error('archpanel_note','Informe uma nota de até 2.000 caracteres.',['status'=>422]);
        return Mutation::run($request,'order-'.$order->get_id(),static function()use($order,$status,$note,$data){
            if (!hash_equals(self::revision($order),$data['revision'])) return new \WP_Error('archpanel_stale','O pedido mudou. Recarregue antes de salvar.',['status'=>409]);
            if ($status!==null && !in_array($status,self::transitions($order),true)) return new \WP_Error('archpanel_status','Transição indisponível nesta interface. Use as ações nativas para pagamentos e reembolsos.',['status'=>422]);
            $response=$status!==null?Rest::native('PUT','/wc/v3/orders/'.$order->get_id(),['status'=>$status]):Rest::native('POST','/wc/v3/orders/'.$order->get_id().'/notes',['note'=>$note,'customer_note'=>false]);
            if(is_wp_error($response))return $response;
            return ['id'=>$order->get_id(),'saved'=>true];
        });
    }
    public static function create(\WP_REST_Request $request): array|\WP_Error {
        if (!current_user_can('publish_shop_orders')) return new \WP_Error('archpanel_create','Você não pode criar pedidos.',['status'=>403]);
        $data=$request->get_json_params();
        if (!is_array($data) || count(array_diff(array_keys($data),['line_items','billing','confirm'])) || ($data['confirm']??false)!==true || !is_array($data['line_items']??null) || count($data['line_items'])<1 || count($data['line_items'])>30) return new \WP_Error('archpanel_create','Confirme um pedido com 1 a 30 itens.',['status'=>422]);
        $items=[];
        foreach($data['line_items'] as $item){
            if(!is_array($item) || count(array_diff(array_keys($item),['product_id','variation_id','quantity'])) || !is_int($item['product_id']??null) || !is_int($item['quantity']??null) || $item['quantity']<1 || $item['quantity']>999)return new \WP_Error('archpanel_items','Produto ou quantidade inválidos.',['status'=>422]);
            if (isset($item['variation_id'])) {
                $variation=is_int($item['variation_id'])&&$item['variation_id']>0?wc_get_product($item['variation_id']):false;
                if (!$variation instanceof \WC_Product_Variation || $variation->get_parent_id()!==$item['product_id']) {
                    return new \WP_Error('archpanel_items','A variação informada não pertence ao produto.',['status'=>422]);
                }
            }
            $items[]=$item;
        }
        $billing=$data['billing']??[];
        if(!is_array($billing)||count(array_diff(array_keys($billing),['first_name','last_name','email','phone']))||array_filter($billing,static fn($v)=>!is_string($v)||strlen($v)>200))return new \WP_Error('archpanel_billing','Dados de cobrança inválidos.',['status'=>422]);
        return Mutation::run($request,'create-order-user-'.get_current_user_id(),static function()use($items,$billing){
            $response=Rest::native('POST','/wc/v3/orders',['status'=>'pending','line_items'=>$items,'billing'=>$billing,'set_paid'=>false]);
            if(is_wp_error($response))return $response;
            return ['id'=>$response->get_data()['id'],'saved'=>true];
        });
    }
}
