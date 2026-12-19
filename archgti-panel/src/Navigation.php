<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Navigation {
    private array $native = [];
    public function __construct(private Registry $registry) {}
    public function boot(): void {
        add_action('admin_menu', function (): void {
            $hook = add_menu_page('ArchPanel', 'ArchPanel', 'read', 'archgti-panel', [$this->registry,'render'], 'dashicons-layout', 2);
            add_action('load-'.$hook, [$this->registry,'authorizeRequest']);
        }, 30);
        add_action('admin_menu', [$this,'capture'], PHP_INT_MAX);
        add_action('in_admin_header',[$this,'capture'],-100);
    }
    public static function orderCreatePath(): string {
        return self::hpos() ? 'admin.php?page=wc-orders&action=new' : 'post-new.php?post_type=shop_order';
    }
    public static function hpos(): bool {
        return class_exists('Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    }
    public static function orderStatusUrl(string $status): string {
        return add_query_arg(self::hpos()?'status':'post_status','wc-'.$status,admin_url(Shell::ordersPath()));
    }
    public static function statusLabel(string $status): string {
        return ['pending'=>'Pendente de pagamento','processing'=>'Processando','on-hold'=>'Aguardando confirmação','completed'=>'Concluído','cancelled'=>'Cancelado','refunded'=>'Reembolsado','failed'=>'Falhou','checkout-draft'=>'Rascunho'][$status] ?? wc_get_order_status_name($status);
    }
    public function capture(): void {
        global $menu, $submenu;
        $this->native=[];
        foreach ((array)$menu as $item) {
            if (empty($item[0]) || empty($item[1]) || empty($item[2]) || str_starts_with($item[2], 'separator') || !current_user_can($item[1])) continue;
            $children = [];
            foreach (($submenu[$item[2]] ?? []) as $sub) {
                if (!current_user_can($sub[1])) continue;
                $children[] = ['label'=>trim(wp_strip_all_tags(preg_replace('/<span\b[^>]*>.*?<\/span>/s','',$sub[0]))),'capability'=>$sub[1],'slug'=>$sub[2],'url'=>$this->nativeUrl($sub[2], $item[2])];
            }
            $this->native[] = ['label'=>trim(wp_strip_all_tags(preg_replace('/<span\b[^>]*>.*?<\/span>/s','',$item[0]))),'capability'=>$item[1],'slug'=>$item[2],'url'=>($children[0]['url']??$this->nativeUrl($item[2])),'children'=>$children,'section'=>self::section($item[2])];
        }
    }
    private function nativeUrl(string $slug, string $parent = ''): string {
        $slug=html_entity_decode($slug,ENT_QUOTES,'UTF-8');
        $parent=html_entity_decode($parent,ENT_QUOTES,'UTF-8');
        // Menu definitions are trusted PHP, not request parameters. Keep native SPA query fragments.
        if (preg_match('#^https?://#i', $slug)) return $slug;
        $file = explode('?', $slug, 2)[0];
        $hook = get_plugin_page_hook($slug, $parent ?: 'admin.php');
        $pluginFile = $file !== 'index.php' && is_file(WP_PLUGIN_DIR.'/'.$file) && !is_file(ABSPATH.'wp-admin/'.$file);
        if ($hook || $pluginFile) {
            $parentFile = explode('?', $parent, 2)[0];
            $base = $parent && is_file(ABSPATH.'wp-admin/'.$parentFile) ? $parent : 'admin.php';
            return admin_url($base.(str_contains($base,'?')?'&':'?').'page='.$slug);
        }
        if (preg_match('/^[a-zA-Z0-9_-]+\.php(?:[?#]|$)/', $slug)) return admin_url($slug);
        return admin_url('admin.php?page='.$slug);
    }
    public static function section(string $slug): string {
        if (preg_match('/woocommerce|wc-|product|shop_order|shop_coupon|delivery|delire|motorist/', $slug)) return 'COMÉRCIO';
        if (preg_match('/^(edit|upload|media|themes)|elementor/', $slug)) return 'CONTEÚDO';
        if (preg_match('/archgti|tools|health|video/', $slug)) return 'FERRAMENTAS';
        if (preg_match('/^(index|users|profile|plugins|update|options)/', $slug)) return 'SISTEMA';
        return 'INTEGRAÇÕES';
    }
    public function native(): array {
        $items=$this->native; $order=['COMÉRCIO'=>0,'CONTEÚDO'=>1,'FERRAMENTAS'=>2,'INTEGRAÇÕES'=>3,'SISTEMA'=>4];
        usort($items,static fn($a,$b)=>$order[$a['section']]<=>$order[$b['section']]);
        return $items;
    }
    public function primary(): array {
        $items = [];
        foreach ($this->registry->routes() as $id=>$route) if (($route['navigation']??true)!==false) $items[$id] = ['label'=>$route['label'],'icon'=>$route['icon'],'url'=>Registry::url($id),'group'=>$route['group']??''];
        // Antes: ['dashboard','orders','products','catalog-quality','inventory','customers','coupons','media',...] — sem posição para
        // 'opportunities', que caía no fim, depois de Preferências. Agora fica junto de Cupons (área comercial).
        $order=array_flip(['dashboard','orders','products','catalog-quality','inventory','customers','coupons','opportunities','media','reports','tools','settings','preferences']);
        uksort($items,static fn($a,$b)=>($order[$a]??99)<=>($order[$b]??99));
        return $items;
    }
    /** Áreas organizadas pelo trabalho do lojista. Só apresentação: rotas e capacidades continuam as do Registry. */
    private const AREAS = [
        '' => ['dashboard'],
        'Vendas' => ['orders','coupons','reports'],
        'Produtos' => ['products','inventory','catalog-quality','media'],
        'Clientes e marketing' => ['customers','marketing','opportunities','native-reviews','native-wishlist'],
        'Minha loja' => ['business-info','whatsapp-chat','consent','settings','preferences'],
    ];
    private const LABELS = ['opportunities'=>'Ofertas e avisos','native-reviews'=>'Avaliações','native-wishlist'=>'Favoritos','media'=>'Fotos e arquivos','whatsapp-chat'=>'Chat do WhatsApp','consent'=>'Privacidade e cookies'];
    private const PARENTS = ['order'=>'orders','order-new'=>'orders','product'=>'products','product-new'=>'products','product-wizard'=>'products','coupon'=>'coupons','coupon-new'=>'coupons','customer'=>'customers','customer-new'=>'customers','opportunity'=>'opportunities','store-hours'=>'business-info','diagnostics'=>'tools'];
    /** @return array<string,array<string,array>> área => rota => item */
    public function grouped(): array {
        $items = $this->primary(); $out = [];
        foreach (self::AREAS as $area => $ids) foreach ($ids as $id) if (isset($items[$id])) { $out[$area][$id] = $items[$id]; $out[$area][$id]['label'] = self::LABELS[$id] ?? $items[$id]['label']; unset($items[$id]); }
        foreach ($items as $id => $item) $out[$id === 'tools' ? 'Administração técnica' : 'Mais recursos'][$id] = $item;
        return $out;
    }
    public static function parentRoute(string $id): string { return self::PARENTS[$id] ?? $id; }
    /** @return array{0:string,1:string} área e rótulo da rota (ou da rota mãe). */
    public static function crumb(string $id): array {
        $id = self::parentRoute($id);
        if ($id === 'tools') return ['Administração técnica','Ferramentas'];
        foreach (self::AREAS as $area => $ids) if (in_array($id, $ids, true)) return [$area, self::LABELS[$id] ?? ''];
        return ['', ''];
    }
    public function searchItems(): array {
        $items = array_values($this->primary());
        foreach ($this->native as $group) { $items[] = ['label'=>$group['label'],'url'=>$group['url']]; foreach ($group['children'] as $item) $items[] = ['label'=>$group['label'].' / '.$item['label'],'url'=>$item['url']]; }
        foreach ($this->registry->actions() as $item) $items[] = ['label'=>'Criar / '.$item['label'],'url'=>$item['url']];
        return $items;
    }
    public static function strategy(string $slug): string {
        if (str_contains($slug,'elementor') || in_array($slug,['post.php','post-new.php','site-editor.php','customize.php'],true)) return 'native-fullscreen';
        if ($slug === 'archgti-panel') return 'dedicated';
        return 'native-shell';
    }
}
