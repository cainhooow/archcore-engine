<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;
final class Shell {
    public function __construct(private Registry $registry, private Navigation $navigation) {}
    public function boot(): void {
        add_action('admin_enqueue_scripts', [$this,'assets']);
        add_action('admin_enqueue_scripts',function(){if($this->active()&&wp_style_is('media-views','enqueued'))wp_enqueue_style('archpanel-media',plugins_url('assets/media.css',ARCHPANEL_FILE),['archpanel-shell','media-views'],ARCHPANEL_VERSION);},99);
        add_action('admin_enqueue_scripts',function():void{if($this->active()){wp_enqueue_style('archpanel-theme',plugins_url('assets/theme.css',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION);wp_enqueue_style('archpanel-design',plugins_url('assets/design.css',ARCHPANEL_FILE),['archpanel-theme'],ARCHPANEL_VERSION);}},PHP_INT_MAX);
        add_action('admin_head', [$this,'head'], 0);
        add_filter('admin_body_class', fn($classes) => $classes.($this->active()?' ap-enabled wp-dark-mode-ignore'.((isset($_GET['page'])&&$_GET['page']==='archgti-panel')?' ap-app-page':' ap-native-page'):''));
        add_action('in_admin_header', [$this,'header']);
        add_action('admin_footer', [$this,'footer']);
        add_action('admin_notices', [$this,'fallbackNotice']);
        add_filter('wp_admin_notice_markup',[$this,'schedulerNotice'],10,2);
        add_filter('wp_dark_mode_excluded_elements', static fn($selectors) => (is_string($selectors)?$selectors.', ':'').'body.ap-enabled, body.ap-enabled *');
    }
    public function schedulerNotice(string $markup,$message):string {
        if(!is_string($message)||!str_contains($message,'<strong>Action Scheduler:</strong>')||!str_contains($message,'%1$d')||!$this->active())return $markup;
        $actions=add_query_arg(['page'=>'action-scheduler','status'=>'past-due','order'=>'asc'],admin_url('tools.php'));
        return str_replace(['%1$d ','href="%2$s"'],['','href="'.esc_url($actions).'"'],$markup);
    }
    public function active(): bool {
        global $pagenow;
        if ((defined('ARCHPANEL_DISABLED') && ARCHPANEL_DISABLED) || !current_user_can('read') || is_network_admin() || is_user_admin() || wp_doing_ajax() || isset($_GET['archpanel_native'])) return false;
        $screen = get_current_screen();
        if (($screen && $screen->is_block_editor()) || in_array($pagenow,['customize.php','site-editor.php','async-upload.php','media-upload.php'],true) || (isset($_GET['action']) && $_GET['action']==='elementor')) return false;
        return (isset($_GET['page']) && $_GET['page']==='archgti-panel') || Mode::enabled();
    }
    public function head(): void {
        if (!$this->active()) return;
        echo '<style id="ap-tokens">'.CoreIntegration::css().'</style><script id="ap-theme-init">(function(){var t='.wp_json_encode(Preferences::theme()).';document.documentElement.dataset.apPreference=t;document.documentElement.dataset.apTheme=t==="system"?(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light"):t})();</script>';
    }
    public function assets(): void {
        if (!$this->active()) return;
        wp_enqueue_style('archpanel-shell', plugins_url('assets/shell.css', ARCHPANEL_FILE), [], ARCHPANEL_VERSION);
        wp_enqueue_script('archpanel-shell', plugins_url('assets/shell.js', ARCHPANEL_FILE), [], ARCHPANEL_VERSION, ['in_footer'=>true,'strategy'=>'defer']);
        wp_register_script('archpanel-media-picker',plugins_url('assets/media-picker.js',ARCHPANEL_FILE),['media-views'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        wp_localize_script('archpanel-shell','ArchPanelConfig',['search'=>$this->navigation->searchItems(),'user'=>get_current_user_id(),'theme'=>Preferences::theme(),'admin'=>admin_url()]);
        if (isset($_GET['page']) && $_GET['page']==='archgti-panel') {
            $route = isset($_GET['route']) && is_string($_GET['route']) ? sanitize_key(wp_unslash($_GET['route'])) : 'dashboard';
            wp_enqueue_style('archpanel-components',plugins_url('assets/components.css',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION);
            wp_enqueue_script('archpanel-layout',plugins_url('assets/layout.js',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
            wp_enqueue_style('archpanel-loading',plugins_url('assets/loading.css',ARCHPANEL_FILE),['archpanel-components'],ARCHPANEL_VERSION);
            // Oportunidades usa os componentes de operations.css sem o JavaScript das operações (telas renderizadas no servidor).
            // Antes: não havia ramo para estas rotas; o conversion engine enfileirava operations.css por conta própria.
            if(in_array($route,['opportunities','opportunity'],true)){
                wp_enqueue_style('archpanel-operations',plugins_url('assets/operations.css',ARCHPANEL_FILE),['archpanel-loading'],ARCHPANEL_VERSION);
                wp_enqueue_style('archpanel-opportunities',plugins_url('assets/opportunities.css',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION.'-cro2');
                // Seletores de catálogo e prévia na Modal API (antes: nenhuma interação em JavaScript nestas telas).
                wp_enqueue_script('archpanel-opportunities',plugins_url('assets/opportunities.js',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION.'-cro2',['in_footer'=>true,'strategy'=>'defer']);
                wp_localize_script('archpanel-opportunities','ArchPanelOpportunities',['search'=>rest_url('agce/v1/search'),'nonce'=>wp_create_nonce('wp_rest')]);
            }
            if(in_array($route,['tools','settings','media','reports','diagnostics'],true)){
                wp_enqueue_style('archpanel-hubs',plugins_url('assets/hubs.css',ARCHPANEL_FILE),['archpanel-components'],ARCHPANEL_VERSION);
                wp_enqueue_script('archpanel-hubs',plugins_url('assets/hubs.js',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
                wp_localize_script('archpanel-hubs','ArchPanelHubConfig',['rest'=>rest_url('archpanel/v1/'),'nonce'=>wp_create_nonce('wp_rest')]);
            }
            if ($route==='dashboard' && function_exists('WC') && current_user_can('view_woocommerce_reports')) {
                wp_enqueue_style('archpanel-dashboard',plugins_url('assets/dashboard.css',ARCHPANEL_FILE),['archpanel-loading'],ARCHPANEL_VERSION);
                wp_enqueue_script('archpanel-dashboard',plugins_url('assets/dashboard.js',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
                wp_localize_script('archpanel-dashboard','ArchPanelData',['rest'=>rest_url('archpanel/v1/'),'nonce'=>wp_create_nonce('wp_rest'),'today'=>current_datetime()->format('Y-m-d')]);
            }
            if (in_array($route,['business-info','catalog-quality','orders','order','order-new','products','inventory','product','product-wizard','product-new','coupons','coupon','coupon-new','customers','customer','customer-new'],true)) {
                wp_enqueue_style('archpanel-operations',plugins_url('assets/operations.css',ARCHPANEL_FILE),['archpanel-loading'],ARCHPANEL_VERSION);
                wp_enqueue_script('archpanel-operations',plugins_url('assets/operations.js',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
                wp_localize_script('archpanel-operations','ArchPanelOps',['rest'=>rest_url('archpanel/v1/'),'native'=>rest_url('wc/v3/'),'media'=>rest_url('wp/v2/media'),'nonce'=>wp_create_nonce('wp_rest'),'admin'=>admin_url('admin.php'),'currency'=>get_woocommerce_currency(),'timezone'=>wp_timezone_string(),'noRestock'=>Availability::noRestock(),'canBulkProducts'=>current_user_can('edit_others_products'),'canPublish'=>current_user_can('publish_products'),'canUpload'=>current_user_can('upload_files'),'loading'=>['table'=>Loading::html('table',5),'details'=>Loading::html('details'),'notes'=>Loading::html('notes'),'rows'=>Loading::html('rows',3)]]);
                if($route==='business-info'){wp_enqueue_style('archpanel-business',plugins_url('assets/business-info.css',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION);wp_enqueue_script('archpanel-business',plugins_url('assets/business-info.js',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);}
                if($route==='catalog-quality'){wp_enqueue_style('archpanel-quality',plugins_url('assets/catalog-quality.css',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION);wp_enqueue_script('archpanel-quality',plugins_url('assets/catalog-quality.js',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);}
                if (in_array($route,['orders','order','order-new'],true)) wp_enqueue_script('archpanel-orders',plugins_url('assets/orders.js',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
                if (in_array($route,['coupons','coupon','coupon-new'],true)) wp_enqueue_script('archpanel-coupons',plugins_url('assets/coupons.js',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
                if(in_array($route,['customers','customer','customer-new'],true)){wp_localize_script('archpanel-operations','ArchPanelCustomerOptions',['countries'=>WC()->countries->get_countries()]);wp_enqueue_script('archpanel-customers',plugins_url('assets/customers.js',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);}
                if (in_array($route,['products','inventory','product','product-wizard','product-new'],true)) {
                    wp_enqueue_style('archpanel-catalog',plugins_url('assets/catalog.css',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION);
                    if (in_array($route,['products','inventory'],true)) wp_enqueue_script('archpanel-catalog',plugins_url('assets/catalog.js',ARCHPANEL_FILE),['archpanel-operations'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
                    if (in_array($route,['product','product-wizard'],true)) {
                        $deps=['archpanel-operations'];
                        if (current_user_can('upload_files')) {
                            wp_enqueue_media();
                            wp_enqueue_script('archpanel-media-picker');
                            $deps[]='archpanel-media-picker';
                        }
                        wp_enqueue_script('archpanel-product-editor',plugins_url('assets/product-editor.js',ARCHPANEL_FILE),$deps,ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
                    }
                }
            }
        }
    }
    private function brand(): string { return '<span class="ap-brand">Arch<span>Panel</span></span>'; }
    public function header(): void {
        if (!$this->active()) return;
        $user = wp_get_current_user();
        echo '<a class="ap-skip" href="#wpbody">Pular para o conteúdo</a><aside id="ap-sidebar" class="ap-sidebar" aria-label="Navegação administrativa"><div class="ap-sidebar-brand">'.$this->brand().'<button type="button" class="ap-icon-button" data-ap-collapse aria-label="Recolher navegação" aria-expanded="true">'.Icons::get('menu').'</button><button type="button" class="ap-icon-button ap-drawer-dismiss" data-ap-drawer-dismiss aria-label="Fechar menu">'.Icons::get('close').'</button></div><a class="ap-store" href="'.esc_url(home_url('/')).'">'.esc_html(get_bloginfo('name')).Icons::get('external').'</a><label class="ap-drawer-search"><span class="screen-reader-text">Filtrar navegação</span><input type="search" placeholder="Buscar no menu…" data-ap-menu-search></label><nav><div class="ap-nav-section">OPERAÇÃO</div>';
        $current = isset($_GET['route']) && is_string($_GET['route']) ? sanitize_key(wp_unslash($_GET['route'])) : 'dashboard';
        $current = Navigation::parentRoute($current);
        $areas = $this->navigation->grouped(); $technical = $areas['Administração técnica'] ?? []; unset($areas['Administração técnica']);
        echo '<div data-ap-primary>';
        foreach ($areas as $label=>$items) {
            if ($label!=='') echo '<div class="ap-nav-section">'.esc_html($label).'</div>';
            foreach ($items as $id=>$item) {
                echo '<div class="ap-nav-row"><a class="ap-nav-link '.((isset($_GET['page'])&&$_GET['page']==='archgti-panel'&&$id===$current)?'is-active':'').'" '.((isset($_GET['page'])&&$_GET['page']==='archgti-panel'&&$id===$current)?'aria-current="page"':'').' aria-label="'.esc_attr($item['label']).'" title="'.esc_attr($item['label']).'" href="'.esc_url($item['url']).'">'.Icons::get($item['icon']).'<span>'.esc_html($item['label']).'</span></a></div>';
            }
        }
        echo '</div>';
        echo '<div class="ap-favorites" hidden><div class="ap-nav-section">FAVORITOS</div><div data-ap-favorite-list></div></div><div class="ap-nav-section">WORDPRESS E INTEGRAÇÕES</div>';
        $section = '';
        foreach ($this->navigation->native() as $group) {
            if ($group['slug']==='archgti-panel') continue;
            if ($section !== $group['section']) { $section = $group['section']; echo '<div class="ap-nav-section">'.esc_html($section).'</div>'; }
            echo '<details class="ap-nav-group" data-ap-native-label="'.esc_attr($group['label']).'"><summary>'.Icons::get('pages').'<span>'.esc_html($group['label']).'</span>'.Icons::get('arrow').'</summary>';
            if (!in_array($group['url'],array_column($group['children'],'url'),true)) {
                echo '<a class="ap-nav-link" href="'.esc_url($group['url']).'">'.esc_html($group['label']).'</a>';
            }
            foreach ($group['children'] as $child) echo '<div class="ap-nav-row"><a class="ap-nav-link" href="'.esc_url($child['url']).'">'.esc_html($child['label']).'</a><button type="button" class="ap-favorite" data-ap-favorite="'.esc_attr($child['url']).'" data-ap-label="'.esc_attr($child['label']).'" aria-label="Favoritar '.esc_attr($child['label']).'" aria-pressed="false">'.Icons::get('star').'</button></div>';
            echo '</details>';
        }
        echo '</details>';
        // Assinatura do fornecedor de tecnologia (contrato central do Conversion Engine).
        if (function_exists('agce_provider_on') && agce_provider_on('admin')) echo '<p class="ap-provider" style="margin:16px 12px;font-size:12px;line-height:1.6;opacity:.8">'.str_replace('<a ','<a style="color:inherit;text-decoration:underline" ',agce_provider_signature()).'</p>';
        echo '</nav></aside><div class="ap-drawer-overlay" data-ap-drawer-close hidden></div><header class="ap-topbar"><button type="button" class="ap-icon-button ap-hamburger" data-ap-drawer aria-controls="ap-sidebar" aria-expanded="false" aria-label="Abrir menu">'.Icons::get('menu').'</button><span class="ap-mobile-brand">'.$this->brand().'</span><button class="ap-global-search" type="button" data-ap-open="ap-search" aria-label="Pesquisar páginas e ações">'.Icons::get('search').'<span>Pesquisar páginas e ações…</span><kbd>⌘ K</kbd></button><div class="ap-topbar-actions"><button type="button" class="ap-button ap-create" data-ap-open="ap-actions">'.Icons::get('plus').'Criar novo</button><button type="button" class="ap-icon-button" data-ap-open="ap-notifications" aria-label="Notificações">'.Icons::get('bell').'</button><button type="button" class="ap-avatar" data-ap-open="ap-profile" aria-label="Abrir menu da conta">';
        $avatar = get_avatar_url($user->ID, ['size'=>64,'default'=>'mystery']);
        echo '<img src="'.esc_url($avatar).'" width="36" height="36" alt="" loading="eager"></button></div></header>';
    }
    public function footer(): void {
        if (!$this->active()) return;
        echo '<nav class="ap-bottom-nav" aria-label="Navegação principal">';
        foreach ([['dashboard','Início','dashboard'],['orders','Pedidos','orders'],['actions','Ações','plus'],['products','Produtos','product'],['customers','Clientes','customers']] as [$id,$label,$icon]) {
            if ($id==='actions') echo '<button type="button" class="ap-bottom-item ap-fab-wrap" data-ap-open="ap-actions" aria-expanded="false" aria-controls="ap-actions"><span class="ap-fab">'.Icons::get($icon).'</span><span>'.$label.'</span></button>';
            else {
                $route = $this->registry->get($id);
                $fallback = $id==='orders' ? admin_url(self::ordersPath()) : ($id==='products'?admin_url('edit.php?post_type=product'):($id==='customers'?admin_url('users.php'):admin_url('index.php')));
                $allowed = $route || current_user_can($id==='orders'?'edit_shop_orders':($id==='products'?'edit_products':($id==='customers'?'list_users':'read')));
                if ($allowed) echo '<a class="ap-bottom-item" href="'.esc_url($route?Registry::url($id):$fallback).'">'.Icons::get($icon).'<span>'.esc_html($label).'</span></a>';
                else echo '<span class="ap-bottom-item" aria-disabled="true">'.Icons::get($icon).'<span>'.esc_html($label).'</span></span>';
            }
        }
        echo '</nav><dialog id="ap-actions" class="ap-dialog ap-sheet" aria-labelledby="ap-actions-title"><div class="ap-sheet-handle"></div><header><div><h2 id="ap-actions-title">Ações rápidas</h2><p>O que deseja fazer?</p></div><button class="ap-icon-button" type="button" data-ap-close aria-label="Fechar ações">'.Icons::get('close').'</button></header><div class="ap-action-grid">';
        foreach ($this->registry->actions() as $item) echo '<a aria-label="'.esc_attr($item['label']).'" title="'.esc_attr($item['label']).'" href="'.esc_url($item['url']).'">'.Icons::get($item['icon']).'<span>'.esc_html($item['label']).'</span></a>';
        echo '</div><button type="button" class="ap-sheet-close" data-ap-close aria-label="Fechar ações rápidas">'.Icons::get('close').'</button></dialog><dialog id="ap-search" class="ap-dialog" aria-labelledby="ap-search-title"><header><h2 id="ap-search-title">Pesquisar páginas e ações</h2><button type="button" class="ap-icon-button" data-ap-close aria-label="Fechar pesquisa">'.Icons::get('close').'</button></header><label><span class="screen-reader-text">Digite para pesquisar</span><input type="search" data-ap-search placeholder="Digite o nome de uma página ou ação…" autocomplete="off"></label><div data-ap-search-results class="ap-search-results" role="status"></div></dialog><dialog id="ap-profile" class="ap-dialog ap-profile" aria-labelledby="ap-profile-title"><header><h2 id="ap-profile-title">Sua conta</h2><button type="button" class="ap-icon-button" data-ap-close aria-label="Fechar conta">'.Icons::get('close').'</button></header><a href="'.esc_url(get_edit_profile_url()).'">Meu perfil</a><a href="'.esc_url(Registry::url('preferences')).'">Preferências</a>';
        Preferences::form(true);
        echo '<a href="'.esc_url(home_url('/')).'">Visitar loja</a><a href="'.esc_url(wp_logout_url()).'">Sair</a></dialog><dialog id="ap-notifications" class="ap-dialog" aria-labelledby="ap-notifications-title"><header><h2 id="ap-notifications-title">Notificações</h2><button class="ap-icon-button" type="button" data-ap-close aria-label="Fechar notificações">'.Icons::get('close').'</button></header><div data-ap-notices>';
        $notifications=$this->registry->notifications();
        foreach ($notifications as $notice) {
            $label=esc_html($notice['label']);
            echo '<div class="ap-preserved-notice"><strong>';
            echo isset($notice['url'])?'<a href="'.esc_url($notice['url']).'">'.$label.'</a>':$label;
            echo '</strong>';
            if ($notice['description']!=='') echo '<p>'.esc_html($notice['description']).'</p>';
            echo '</div>';
        }
        echo '<p data-ap-no-notices'.($notifications?' hidden':'').'>Nenhum novo aviso nesta página.</p></div></dialog><div id="ap-status" class="screen-reader-text" role="status" aria-live="polite"></div>';
    }
    public static function ordersPath(): string { return Navigation::hpos() ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order'; }
    public function fallbackNotice(): void {
        if ($this->active() || !current_user_can('read') || (!Mode::enabled()&&!isset($_GET['archpanel_native']))) return;
        echo '<div class="notice notice-info"><p><a href="'.esc_url(Registry::url('dashboard')).'">Voltar ao ArchPanel</a> · Esta página está na interface nativa do WordPress.</p></div>';
    }
}
