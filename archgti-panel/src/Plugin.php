<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Plugin {
    private static ?self $instance = null;
    private bool $booted = false;
    private Registry $registry;
    private Navigation $navigation;
    public static function instance(): self { return self::$instance ??= new self(); }
    public function registry(): Registry { return $this->registry; }
    public function navigation(): Navigation { return $this->navigation; }
    public function boot(): void {
        if ($this->booted) return;
        $this->booted = true;
        $this->registry = new Registry();
        $this->navigation = new Navigation($this->registry);
        (new Preferences())->boot();
        add_action('archpanel_cleanup_lock',[Mutation::class,'cleanup'],10,2);
        (new Dashboard())->boot();
        (new Hubs())->boot();
        if (function_exists('WC')) { (new Orders())->boot(); (new FinancialAttestation())->boot(); (new Products())->boot(); (new CatalogQuality())->boot(); (new BusinessInfo())->boot(); (new Coupons())->boot(); (new Customers())->boot(); }
        $this->registerRoutes();
        do_action('archpanel/register', $this->registry);
        if (is_admin()) {
            (new ProductLocalization())->boot();
            (new Mode())->boot();
            (new NativeRouter())->boot();
            (new NativeAdapter())->boot();
            (new Workspaces())->boot();
            $this->navigation->boot();
            (new Shell($this->registry, $this->navigation))->boot();
        }
    }
    private function registerRoutes(): void {
        $this->registry->route('dashboard', ['label'=>'Visão geral','capability'=>'read','icon'=>'dashboard','render'=>[Dashboard::class,'page']]);
        $this->registry->route('preferences', ['label'=>'Preferências','capability'=>'read','icon'=>'settings','render'=>[Preferences::class,'page']]);
        $this->registry->route('tools',['label'=>'Ferramentas','capability'=>'read','icon'=>'tools','render'=>static fn()=>Hubs::page('tools')]);
        $this->registry->route('settings',['label'=>'Configurações','capability'=>'read','icon'=>'settings','render'=>static fn()=>Hubs::page('settings')]);
        $this->registry->route('media',['label'=>'Mídia','capability'=>'upload_files','icon'=>'media','render'=>static fn()=>Hubs::page('media')]);
        $this->registry->route('diagnostics',['label'=>'Diagnóstico','capability'=>'manage_options','icon'=>'tools','navigation'=>false,'render'=>[Hubs::class,'diagnosticsPage']]);
        if (function_exists('WC')) {
            $this->registry->route('orders',['label'=>'Pedidos','capability'=>'edit_shop_orders','icon'=>'orders','render'=>[Orders::class,'page']]);
            $this->registry->route('order',['label'=>'Pedido','capability'=>'edit_shop_orders','icon'=>'orders','navigation'=>false,'render'=>[Orders::class,'detailPage']]);
            $this->registry->route('order-new',['label'=>'Pedido manual','capability'=>'publish_shop_orders','icon'=>'orders','navigation'=>false,'render'=>[Orders::class,'createPage']]);
            $this->registry->route('products',['label'=>'Produtos','capability'=>'edit_products','icon'=>'product','render'=>[Products::class,'page']]);
            $this->registry->route('business-info',['label'=>'Informações do negócio','capability'=>'manage_woocommerce','icon'=>'settings','render'=>[BusinessInfo::class,'page']]);
            $this->registry->route('catalog-quality',['label'=>'Qualidade do catálogo','capability'=>'edit_products','icon'=>'product','render'=>[CatalogQuality::class,'page']]);
            $this->registry->route('inventory',['label'=>'Estoque','capability'=>'edit_products','icon'=>'inventory','render'=>[Products::class,'page']]);
            $this->registry->route('product-new',['label'=>'Novo produto','capability'=>'publish_products','icon'=>'product','navigation'=>false,'render'=>[Products::class,'newPage']]);
            $this->registry->route('product-wizard',['label'=>'Criação guiada','capability'=>'publish_products','icon'=>'product','navigation'=>false,'render'=>[Products::class,'editorPage']]);
            $this->registry->route('product',['label'=>'Editar produto','capability'=>'edit_products','icon'=>'product','navigation'=>false,'render'=>[Products::class,'editorPage']]);
            $this->registry->route('coupons',['label'=>'Cupons','capability'=>'edit_shop_coupons','icon'=>'coupon','render'=>[Coupons::class,'page']]);
            $this->registry->route('coupon',['label'=>'Cadastro de cupom','capability'=>'edit_shop_coupons','icon'=>'coupon','navigation'=>false,'render'=>[Coupons::class,'editorPage']]);
            $this->registry->route('coupon-new',['label'=>'Novo cupom','capability'=>'publish_shop_coupons','icon'=>'coupon','navigation'=>false,'render'=>[Coupons::class,'editorPage']]);
            $this->registry->route('customers',['label'=>'Clientes','capability'=>'list_users','icon'=>'customers','render'=>[Customers::class,'page']]);
            $this->registry->route('customer',['label'=>'Cadastro de cliente','capability'=>'list_users','icon'=>'customers','navigation'=>false,'render'=>[Customers::class,'editorPage']]);
            $this->registry->route('customer-new',['label'=>'Novo cliente','capability'=>'create_customers','icon'=>'customers','navigation'=>false,'render'=>[Customers::class,'editorPage']]);
            $this->registry->route('reports',['label'=>'Relatórios','capability'=>'view_woocommerce_reports','icon'=>'reports','render'=>static fn()=>Hubs::page('reports')]);
            // Oportunidades (CRO-11): só com o archgti-conversion-engine ativo. Antes entrava por `archpanel/register`
            // a partir daquele plugin (ver o histórico comentado em Opportunities.php).
            if (Opportunities::available()) {
                $this->registry->route('opportunities',['label'=>'Oportunidades','capability'=>'manage_woocommerce','icon'=>'coupon','render'=>[Opportunities::class,'page']]);
                $this->registry->route('opportunity',['label'=>'Cadastro de campanha','capability'=>'manage_woocommerce','icon'=>'coupon','navigation'=>false,'render'=>[Opportunities::class,'editorPage']]);
                $this->registry->action('opportunity-new',['label'=>'Campanha','capability'=>'manage_woocommerce','url'=>admin_url('admin.php?page=archgti-panel&route=opportunity'),'icon'=>'coupon']);
            }
        }
        foreach ([
            'product'=>['Produto','publish_products','admin.php?page=archgti-panel&route=product-new','product'],
            'order'=>['Pedido manual','publish_shop_orders','admin.php?page=archgti-panel&route=order-new','orders'],
            'coupon'=>['Cupom','publish_shop_coupons','admin.php?page=archgti-panel&route=coupon-new','coupon'],
            'customer'=>['Cliente','create_customers','admin.php?page=archgti-panel&route=customer-new','customers'],
            'media'=>['Enviar mídia','upload_files','media-new.php','media'],
            'inventory'=>['Ajustar estoque','edit_products','admin.php?page=archgti-panel&route=inventory','inventory'],
            'page'=>['Página','edit_pages','post-new.php?post_type=page','pages'],
            'post'=>['Post','edit_posts','post-new.php','post'],
        ] as $id=>$item) {
            if(!function_exists('WC')&&in_array($id,['product','order','coupon','customer','inventory'],true))continue;
            $this->registry->action($id, ['label'=>$item[0],'capability'=>$item[1],'url'=>admin_url($item[2]),'icon'=>$item[3]]);
        }
    }
}
