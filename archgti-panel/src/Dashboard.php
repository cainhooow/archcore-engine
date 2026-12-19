<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Dashboard {
    public function boot(): void {
        Rest::boot();
        add_action('rest_api_init', static function (): void {
            register_rest_route('archpanel/v1','/dashboard', ['methods'=>'GET','permission_callback'=>Rest::permission('view_woocommerce_reports'),'callback'=>[self::class,'data'],'args'=>[
                'after'=>['required'=>true,'type'=>'string','validate_callback'=>[self::class,'validDate']],
                'before'=>['required'=>true,'type'=>'string','validate_callback'=>[self::class,'validDate']],
                'section'=>['type'=>'string','enum'=>['all','revenue','operations','recent','insights'],'default'=>'all'],
            ]]);
        });
        foreach (['woocommerce_new_order','woocommerce_update_order','woocommerce_delete_order','woocommerce_order_refunded','woocommerce_analytics_update_order_stats','woocommerce_product_set_stock','woocommerce_variation_set_stock','woocommerce_update_product','woocommerce_new_product','woocommerce_delete_product','woocommerce_product_set_stock_status','woocommerce_variation_set_stock_status','woocommerce_update_product_variation'] as $hook) add_action($hook, [self::class,'invalidate']);
    }
    public static function invalidate(): void {
        static $invalidated=false;
        if (!$invalidated) { $invalidated=true; update_option('archpanel_data_epoch', wp_generate_uuid4(), false); }
    }
    public static function validDate($value): bool { return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value) && (bool)\DateTimeImmutable::createFromFormat('!Y-m-d',$value) && \DateTimeImmutable::createFromFormat('!Y-m-d',$value)->format('Y-m-d')===$value; }
    public static function page(): void {
        echo '<div class="ap-page-heading"><div><h1>Visão geral</h1><p>O que aconteceu na loja e o que precisa da sua ação hoje.</p></div>';
        if (!function_exists('WC') || !current_user_can('view_woocommerce_reports')) {
            echo '</div><section class="ap-card"><h2>Seu espaço de trabalho</h2><p>Use o menu para acessar os recursos autorizados para sua conta.</p><a class="ap-button" href="'.esc_url(get_edit_profile_url()).'">Meu perfil</a></section>'; return;
        }
        $today = current_datetime()->format('Y-m-d'); $after = current_datetime()->modify('-6 days')->format('Y-m-d');
        echo '<form class="ap-date-filter" data-ap-range><label>Período<select name="period" aria-label="Período"><option value="7">Últimos 7 dias</option><option value="30">Últimos 30 dias</option><option value="today">Hoje</option><option value="month">Este mês</option><option value="custom">Escolher datas</option></select></label><label class="ap-custom-date" hidden>De<input type="date" name="after" value="'.esc_attr($after).'" required></label><label class="ap-custom-date" hidden>Até<input type="date" name="before" value="'.esc_attr($today).'" required></label><button type="submit" class="ap-button ap-secondary" aria-label="Atualizar indicadores">Atualizar</button></form></div>';
        $block = static fn(string $id,string $label,string $kind,int $n=1): string => '<div data-ap-block="'.$id.'" aria-label="'.$label.'" aria-busy="true">'.str_repeat(Loading::html($kind,$n===1?1:$n),1).'</div>';
        echo '<div data-ap-dashboard data-state="loading">'.$block('alerts','O que precisa da sua atenção','rows',2)
            .'<h2 class="ap-section-title">Resultado do período</h2><div class="ap-metrics"><div class="ap-two-metrics" data-ap-block="revenue-metrics" aria-label="Receita, pedidos e ticket médio" aria-busy="true">'.Loading::html('metric').Loading::html('metric').Loading::html('metric').'</div><div class="ap-two-metrics" data-ap-block="operation-metrics" aria-label="Fila e estoque" aria-busy="true">'.Loading::html('metric').Loading::html('metric').'</div></div>'
            .'<div class="ap-dashboard-grid">'.$block('chart','Gráfico de vendas','chart').$block('status','Pedidos por situação','status').'</div>'
            .$block('recent','Pedidos recentes','table',4).$block('insights','Cupons, produtos e clientes','rows',3)
            .'<details class="ap-report-help"><summary>Como estes números são calculados</summary><p class="ap-report-semantics" data-ap-semantics></p></details></div><p class="ap-dashboard-feedback" role="status" aria-live="polite"></p>';
        $shortcuts = array_intersect_key(archpanel()->registry()->actions(),array_flip(Preferences::shortcuts()));
        if ($shortcuts) {
            echo '<section class="ap-card ap-shortcuts"><div class="ap-section-heading"><h2>Ações rápidas</h2><a href="'.esc_url(Registry::url('preferences')).'">Personalizar</a></div><div class="ap-shortcut-links">';
            foreach ($shortcuts as $item) echo '<a class="ap-button ap-secondary" href="'.esc_url($item['url']).'">'.Icons::get($item['icon']).esc_html($item['label']).'</a>';
            echo '</div></section>';
        }
        foreach (archpanel()->registry()->cards() as $card) ($card['render'])();
    }
    /** Cada indicador é null quando a fonte não respondeu; lista vazia significa que não houve movimento. */
    private static function insights(\DateTimeImmutable $after, \DateTimeImmutable $before): array {
        $range = ['after'=>$after->format('Y-m-d\T00:00:00'),'before'=>$before->format('Y-m-d\T23:59:59'),'per_page'=>5,'extended_info'=>true,'order'=>'desc'];
        $list = static function (string $path, array $args, callable $map): ?array {
            $response = Rest::native('GET',$path,$args);
            return is_wp_error($response) ? null : array_map($map, array_values((array)$response->get_data()));
        };
        $products = $list('/wc-analytics/reports/products', $range+['orderby'=>'items_sold'], static function ($row): array {
            $info = (array)($row['extended_info'] ?? []);
            return ['name'=>html_entity_decode((string)($info['name'] ?? ('Produto #'.$row['product_id'])),ENT_QUOTES,'UTF-8'),'value'=>(int)$row['items_sold']];
        });
        $coupons = $list('/wc-analytics/reports/coupons', $range+['orderby'=>'orders_count'], static function ($row): array {
            $info = (array)($row['extended_info'] ?? []);
            return ['name'=>(string)($info['code'] ?? ('#'.$row['coupon_id'])),'value'=>(int)$row['orders_count'],'amount'=>(float)$row['amount']];
        });
        $buyersReport=Rest::native('GET','/wc-analytics/reports/orders/stats',$range+['interval'=>'month','status_is'=>['processing','completed'],'status_is_not'=>[],'match'=>'all']);
        $buyers=is_wp_error($buyersReport)?null:($buyersReport->get_data()['totals']['total_customers']??null);
        $customers = null; $subscribers = null;
        if (current_user_can('list_users')) {
            $utc = new \DateTimeZone('UTC');
            $query = new \WP_User_Query(['role__in'=>['customer','subscriber'],'role__not_in'=>array_values(array_diff(array_keys(wp_roles()->roles),['customer','subscriber'])),'fields'=>'ID','number'=>1,'count_total'=>true,'date_query'=>[['column'=>'user_registered','after'=>$after->setTimezone($utc)->format('Y-m-d H:i:s'),'before'=>$before->setTime(23,59,59)->setTimezone($utc)->format('Y-m-d H:i:s'),'inclusive'=>true]]]);
            $customers = (int)$query->get_total();
            $subscriberArgs=$query->query_vars;
            $subscriberArgs['role__in']=['subscriber'];
            $subscribers=(int)(new \WP_User_Query($subscriberArgs))->get_total();
        }
        $marketing = null;
        if (function_exists('agme_queue_health') && defined('AGME_CAP') && current_user_can(AGME_CAP)) {
            $counts = (array)(agme_queue_health()['counts'] ?? []);
            $sum = static fn(array $keys): int => (int)array_sum(array_intersect_key($counts, array_flip($keys)));
            $marketing = ['sent'=>$sum(['accepted']),'waiting'=>$sum(['queued','retry','sending']),'problem'=>$sum(['failed','ambiguous']),'live'=>function_exists('agme_settings') && 'live' === (agme_settings()['mode'] ?? ''),'url'=>Registry::url('marketing')];
        }
        $drafts = current_user_can('edit_products') ? (int)(wp_count_posts('product')->draft ?? 0) : null;
        return ['products'=>$products,'coupons'=>$coupons,'customers'=>$customers,'subscriber_accounts'=>$subscribers,'buyers'=>$buyers,'marketing'=>$marketing,'drafts'=>$drafts,'links'=>['customers'=>Registry::url('customers'),'coupons'=>Registry::url('coupons'),'quality'=>Registry::url('catalog-quality'),'drafts'=>Registry::url('products',['status'=>'draft'])]];
    }
    public static function data(\WP_REST_Request $request): array|\WP_Error {
        if (!function_exists('wc_get_orders')) return new \WP_Error('archpanel_woocommerce','WooCommerce não está disponível.',['status'=>503]);
        $after = new \DateTimeImmutable($request['after'], wp_timezone()); $before = new \DateTimeImmutable($request['before'], wp_timezone());
        if ($after>$before || $after->diff($before)->days>92 || $before>current_datetime()->setTime(0,0)) return new \WP_Error('archpanel_range','Escolha até 93 dias, encerrando hoje ou antes.',['status'=>422]);
        $section = $request['section'] ?: 'all';
        $result = [];
        // Independent sections permit actual partial loading without duplicate commerce queries.
        if (in_array($section,['all','revenue'],true)) {
        $report = Rest::native('GET','/wc-analytics/reports/revenue/stats', ['after'=>$after->format('Y-m-d\T00:00:00'),'before'=>$before->format('Y-m-d\T23:59:59'),'interval'=>'day','per_page'=>100,'page'=>1,'order'=>'asc','date_type'=>get_option('woocommerce_date_type','date_paid')?:'date_paid']);
        if (is_wp_error($report)) return new \WP_Error('archpanel_analytics','Não foi possível consultar o WooCommerce Analytics. Abra os relatórios nativos e verifique a importação dos dados.',['status'=>503]);
        $result['analytics'] = $report->get_data();
        // Período imediatamente anterior, de mesma duração. Falha vira null (sem comparação), nunca zero.
        $days = (int)$after->diff($before)->days + 1;
        $previous = Rest::native('GET','/wc-analytics/reports/revenue/stats', ['after'=>$after->modify('-'.$days.' days')->format('Y-m-d\T00:00:00'),'before'=>$after->modify('-1 day')->format('Y-m-d\T23:59:59'),'interval'=>'day','per_page'=>1,'date_type'=>get_option('woocommerce_date_type','date_paid')?:'date_paid']);
        $result['previous'] = is_wp_error($previous) ? null : ($previous->get_data()['totals'] ?? null);
        }
        if (in_array($section,['all','insights'],true)) $result['insights'] = self::insights($after,$before);
        if (in_array($section,['all','operations'],true)) {
        $key = 'ap_dash_'.md5(get_current_user_id().'|'.get_option('archpanel_data_epoch','0').'|'.$after->format('Ymd').'|'.$before->format('Ymd'));
        $operational = get_transient($key);
        if (!is_array($operational)) {
            $statuses = [];
            foreach (array_slice(wc_get_order_statuses(),0,50,true) as $status=>$label) $statuses[] = ['status'=>substr($status,3),'label'=>Navigation::statusLabel(substr($status,3)),'count'=>(int)wc_orders_count(substr($status,3)),'url'=>Navigation::orderStatusUrl(substr($status,3))];
            $stock = [];
            foreach (['lowstock','outofstock'] as $type) {
                $response = Rest::native('GET','/wc-analytics/reports/stock', ['type'=>$type,'per_page'=>1,'page'=>1]);
                $headers = is_wp_error($response)?[]:$response->get_headers();
                $stock[$type] = is_wp_error($response)?null:(int)($headers['X-WP-Total'] ?? $headers['x-wp-total'] ?? 0);
            }
            $operational = ['statuses'=>$statuses,'stock'=>$stock];
            set_transient($key,$operational,45);
        }
        $result['operational'] = $operational;
        }
        if (in_array($section,['all','recent'],true)) {
        $recent = [];
        if (current_user_can('edit_shop_orders')) foreach (wc_get_orders(['limit'=>6,'orderby'=>'date','order'=>'DESC','type'=>'shop_order','status'=>array_keys(wc_get_order_statuses())]) as $order) {
            if (!current_user_can('edit_shop_order',$order->get_id())) continue;
            $recent[] = ['id'=>$order->get_id(),'number'=>$order->get_order_number(),'date'=>$order->get_date_created()?->date_i18n('d/m H:i'),'status'=>$order->get_status(),'status_label'=>Navigation::statusLabel($order->get_status()),'total'=>$order->get_total(),'currency'=>$order->get_currency(),'url'=>$order->get_edit_order_url()];
        }
        $result['recent']=$recent;
        }
        // Atalhos de atendimento abrem as listas do ArchPanel já filtradas, quando a conta tem acesso a elas.
        $work = [];
        $registry = archpanel()->registry();
        if ($registry->get('orders')) foreach (['processing','on-hold','pending','failed'] as $status) $work[$status] = Registry::url('orders',['status'=>$status]);
        else foreach (['processing','on-hold','pending','failed'] as $status) $work[$status] = Navigation::orderStatusUrl($status);
        if ($registry->get('inventory')) $work['soldout'] = Registry::url('inventory',['stock_status'=>'outofstock']);
        return $result+['work'=>$work,'currency'=>get_woocommerce_currency(),'decimals'=>wc_get_price_decimals(),'timezone'=>wp_timezone_string(),'period'=>['after'=>$after->format('d/m/Y'),'before'=>$before->format('d/m/Y')],'date_type'=>get_option('woocommerce_date_type','date_paid')?:'date_paid','generated'=>current_datetime()->format('d/m/Y H:i:s'),'links'=>[
            'revenue'=>add_query_arg(['period'=>'custom','after'=>$request['after'],'before'=>$request['before']],admin_url('admin.php?page=wc-admin&path=/analytics/revenue')),'analytics_orders'=>add_query_arg(['period'=>'custom','after'=>$request['after'],'before'=>$request['before']],admin_url('admin.php?page=wc-admin&path=/analytics/orders')),'orders'=>admin_url(Shell::ordersPath()),'pending'=>Navigation::orderStatusUrl('pending'),'processing'=>Navigation::orderStatusUrl('processing'),'lowstock'=>admin_url('admin.php?page=wc-admin&path=/analytics/stock&type=lowstock'),'outofstock'=>admin_url('admin.php?page=wc-admin&path=/analytics/stock&type=outofstock'),
        ]];
    }
}
