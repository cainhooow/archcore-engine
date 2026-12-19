<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class NativeAdapter {
    private bool $editorHeadRendered=false;

    public function boot():void {
        add_action('admin_enqueue_scripts',[$this,'assets'],100);
        add_action('admin_head',[$this,'editorHead'],1);
        add_action('customize_controls_enqueue_scripts',[$this,'editorAssets']);
        add_action('customize_controls_print_styles',[$this,'editorHead']);
        add_filter('admin_body_class',fn($classes)=>$classes.($this->editor()?' ap-editor':''));
        add_filter('elementor/document/urls/exit_to_dashboard',static fn($url)=>Mode::enabled()&&!isset($_GET['archpanel_native'])?Registry::url('dashboard'):$url);
        add_action('elementor/editor/after_enqueue_scripts',[$this,'editorAssets']);
        add_action('elementor/editor/wp_head',[$this,'editorHead'],0);
        add_action('elementor/app/init',function($app):void{if(!$this->enabled())return;$app->set_settings('return_url',Registry::url('dashboard'));$this->editorAssets();add_action('wp_print_styles',[$this,'editorHead'],0);});
    }
    private function enabled():bool {
        return current_user_can('read')&&Mode::enabled()&&!isset($_GET['archpanel_native'])&&!wp_doing_ajax()&&!is_network_admin()&&!is_user_admin();
    }
    private function editor():bool {
        global $pagenow;
        if(!$this->enabled())return false;
        $screen=get_current_screen();
        return ($screen&&$screen->is_block_editor())||in_array($pagenow,['site-editor.php','customize.php'],true)||($_GET['action']??'')==='elementor'||($_GET['page']??'')==='elementor-app';
    }
    public function assets():void {
        if(!$this->enabled())return;
        if($this->editor()){$this->editorAssets();return;}
        if(class_exists('RyviuSettings')){
            wp_enqueue_style('archpanel-ryviu-notices',plugins_url('assets/ryviu-notices.css',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION);
        }
        if(($_GET['page']??'')==='archgti-panel')return;
        if(!wp_style_is('archpanel-shell','enqueued'))return;
        wp_enqueue_style('archpanel-native',plugins_url('assets/native.css',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION);
        wp_enqueue_script('archpanel-native',plugins_url('assets/native.js',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        $pagenow=$GLOBALS['pagenow']??'';
        $reviews=$pagenow==='edit.php'&&($_GET['post_type']??'')==='product'&&($_GET['page']??'')==='product-reviews';
        if($reviews||(!isset($_GET['page'])&&in_array($pagenow,['edit.php','edit-comments.php','users.php','plugins.php','upload.php','edit-tags.php'],true))){
            wp_enqueue_style('archpanel-system-workspace',plugins_url('assets/system-workspace.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
            wp_enqueue_script('archpanel-system-workspace',plugins_url('assets/system-workspace.js',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        }
        $screen=get_current_screen();
        if (!$screen) return;
        $kind=match($GLOBALS['pagenow']??''){
            'upload.php'=>!isset($_GET['page'])?'library':'',
            'media-new.php'=>'upload',
            'post.php'=>$screen->post_type==='attachment'?'attachment':'',
            default=>'',
        };
        if($kind!=='')$this->mediaWorkspace($kind);
        $appearance=match($screen->id){
            'themes'=>'themes',
            'theme-install'=>'install',
            'widgets'=>'widgets',
            default=>'',
        };
        if($appearance!=='')$this->appearanceWorkspace($appearance);
        $maintenance=match($pagenow){'plugins.php'=>'plugins','plugin-install.php'=>'install','update-core.php'=>'updates',default=>''};
        if($maintenance!==''&&($maintenance!=='updates'||!isset($_GET['action'])))$this->maintenanceWorkspace($maintenance);
        $page=$_GET['page']??'';
        if($pagenow==='upload.php'&&$page==='archgti-video-optimizer'&&defined('ARCHGTI_VIDEO_CAPABILITY')&&current_user_can(ARCHGTI_VIDEO_CAPABILITY)){
            wp_enqueue_style('archpanel-video-workspace',plugins_url('assets/video-workspace.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
            wp_enqueue_script('archpanel-video-workspace',plugins_url('assets/video-workspace.js',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
            wp_localize_script('archpanel-video-workspace','ArchPanelVideo',['library'=>admin_url('upload.php')]);
        }
        $tools=match($pagenow){
            'tools.php'=>$page==='action-scheduler'?'scheduler':($page===''?'tools':''),
            'site-health.php'=>'health',
            'import.php'=>'import',
            'export.php'=>'export',
            'admin.php'=>is_string($_GET['import']??null)?'import':($page==='wc-status'&&($_GET['tab']??'')==='logs'?'logs':''),
            default=>'',
        };
        if($tools!=='')$this->toolsWorkspace($tools);
        $path=$_GET['path']??'';
        if($pagenow==='admin.php'&&($page==='wc-reports'||($page==='wc-admin'&&is_string($path)&&($path==='/customers'||str_starts_with($path,'/analytics/'))))){
            $this->reportsWorkspace();
        }
        $extension=match($page){
            'webp_express_settings_page','webp_express_conversion_page'=>'webp',
            'tinvwl','tinvwl-style-settings','tinvwl-integrations-settings','tinvwl-wishlists','tinvwl-export-import-settings'=>'wishlist',
            'ryviu-setting-admin'=>'ryviu',
            default=>'',
        };
        if($extension!=='')$this->extensionWorkspace($extension,$page);
        $moderation=$reviews?'reviews':match($pagenow){'edit-comments.php'=>'comments','comment.php'=>'edit',default=>''};
        if($moderation!=='')$this->moderationWorkspace($moderation);
        foreach (archpanel()->registry()->adapters() as $adapter) {
            if (!$adapter['screen']($screen)) continue;
            foreach ($adapter['styles'] as $handle) {
                if (wp_style_is($handle,'registered')) wp_enqueue_style($handle);
            }
            foreach ($adapter['scripts'] as $handle) {
                if (wp_script_is($handle,'registered')) wp_enqueue_script($handle);
            }
        }
    }
    private function extensionWorkspace(string $extension,string $current):void {
        $labels=$extension==='ryviu'?['ryviu-setting-admin'=>'Configurações do Ryviu']:($extension==='webp'?[
            'webp_express_settings_page'=>'Configurações do WebP',
            'webp_express_conversion_page'=>'Navegador de conversão',
        ]:[
            'tinvwl'=>'Configurações gerais',
            'tinvwl-style-settings'=>'Aparência',
            'tinvwl-integrations-settings'=>'Integrações',
            'tinvwl-wishlists'=>'Listas de desejos',
            'tinvwl-export-import-settings'=>'Importar e exportar',
        ]);
        $links=[];
        foreach(archpanel()->navigation()->native() as $menu){
            foreach(array_merge([$menu],$menu['children']) as $item){
                if(isset($labels[$item['slug']]))$links[$item['slug']]=$item['url'];
            }
        }
        add_filter('admin_body_class',static fn($classes)=>$classes.' ap-extension-'.$extension);
        add_action('in_admin_header',static function()use($links,$labels,$current,$extension):void{
            if(!$links)return;
            $title=match($extension){'webp'=>'WebP Express','ryviu'=>'Ryviu',default=>'TI Wishlist'};
            echo '<nav class="ap-extension-nav" aria-label="'.esc_attr($title).'">';
            foreach($labels as $slug=>$label){
                if(!isset($links[$slug]))continue;
                $active=$current===$slug?' aria-current="page"':'';
                echo '<a class="ap-button ap-secondary" href="'.esc_url($links[$slug]).'"'.$active.'>'.esc_html($label).'</a>';
            }
            echo '</nav>';
        },100);
        wp_enqueue_style('archpanel-extensions',plugins_url('assets/extensions-workspace.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
    }
    private function reportsWorkspace():void {
        $groups=Hubs::reportGroups();
        if(!$groups)return;
        add_filter('admin_body_class',static fn($classes)=>$classes.' ap-reports-workspace');
        add_action('in_admin_header',static function()use($groups):void{
            $page=$_GET['page']??'';
            $path=$_GET['path']??'';
            echo '<nav class="ap-reports-nav" aria-label="Navegação de relatórios"><a class="ap-button ap-secondary" href="'.esc_url(Registry::url('reports')).'">Central de relatórios</a><form method="get" action="'.esc_url(admin_url('admin.php')).'" class="ap-reports-picker" hidden><label for="ap-report-select">Relatório</label><select id="ap-report-select" required><option value="">Selecionar relatório</option>';
            foreach($groups as $label=>$items){
                echo '<optgroup label="'.esc_attr($label).'">';
                foreach($items as $item){
                    parse_str((string)wp_parse_url($item['url'],PHP_URL_QUERY),$query);
                    $current=($query['page']??'')===$page&&($query['path']??'')===$path;
                    echo '<option value="'.esc_url($item['url']).'"'.selected($current,true,false).'>'.esc_html($item['label']).'</option>';
                }
                echo '</optgroup>';
            }
            echo '</select><button type="submit" class="ap-button ap-secondary">Abrir</button></form></nav>';
        },100);
        wp_enqueue_style('archpanel-reports-workspace',plugins_url('assets/reports-workspace.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
        wp_enqueue_script('archpanel-reports-workspace',plugins_url('assets/reports-workspace.js',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
    }
    private function toolsWorkspace(string $kind):void {
        $entries=[
            ['tools','Ferramentas','tools.php','edit_posts'],
            ['health','Saúde do site','site-health.php','view_site_health_checks'],
            ['import','Importar','import.php','import'],
            ['export','Exportar','export.php','export'],
        ];
        if(get_plugin_page_hook('action-scheduler','tools.php'))$entries[]=['scheduler','Ações agendadas','tools.php?page=action-scheduler','manage_options'];
        if(function_exists('WC'))$entries[]=['logs','Logs do WooCommerce','admin.php?page=wc-status&tab=logs','manage_woocommerce'];
        $routes=[];
        foreach($entries as [$id,$label,$path,$capability]){
            if(current_user_can($capability))$routes[]=['kind'=>$id,'label'=>$label,'url'=>admin_url($path)];
        }
        wp_enqueue_style('archpanel-tools-workspace',plugins_url('assets/tools-workspace.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
        wp_enqueue_script('archpanel-tools-workspace',plugins_url('assets/tools-workspace.js',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        wp_localize_script('archpanel-tools-workspace','ArchPanelTools',['kind'=>$kind,'routes'=>$routes]);
    }
    private function maintenanceWorkspace(string $kind):void {
        $routes=[];
        if(current_user_can('activate_plugins'))$routes[]=['kind'=>'plugins','label'=>'Plugins instalados','url'=>admin_url('plugins.php')];
        if(current_user_can('install_plugins')&&!is_multisite())$routes[]=['kind'=>'install','label'=>'Adicionar plugin','url'=>admin_url('plugin-install.php')];
        if(current_user_can('update_core')||current_user_can('update_plugins')||current_user_can('update_themes')){
            $routes[]=['kind'=>'updates','label'=>'Atualizações','url'=>admin_url('update-core.php')];
        }
        wp_enqueue_style('archpanel-maintenance-workspace',plugins_url('assets/maintenance-workspace.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
        $deps=$kind==='plugins'?['archpanel-system-workspace']:['archpanel-native'];
        wp_enqueue_script('archpanel-maintenance-workspace',plugins_url('assets/maintenance-workspace.js',ARCHPANEL_FILE),$deps,ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        wp_localize_script('archpanel-maintenance-workspace','ArchPanelMaintenance',['kind'=>$kind,'routes'=>$routes]);
    }
    private function moderationWorkspace(string $kind):void {
        $routes=[];
        if(current_user_can('edit_posts'))$routes[]=['kind'=>'comments','label'=>'Comentários','url'=>admin_url('edit-comments.php')];
        if(current_user_can('moderate_comments')&&get_plugin_page_hook('product-reviews','edit.php?post_type=product')){
            $routes[]=['kind'=>'reviews','label'=>'Avaliações de produtos','url'=>admin_url('edit.php?post_type=product&page=product-reviews')];
        }
        $title=['comments'=>'Comentários','reviews'=>'Avaliações de produtos','edit'=>'Editar comentário'][$kind];
        wp_enqueue_style('archpanel-moderation-workspace',plugins_url('assets/moderation-workspace.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
        wp_enqueue_script('archpanel-moderation-workspace',plugins_url('assets/moderation-workspace.js',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        wp_localize_script('archpanel-moderation-workspace','ArchPanelModeration',['kind'=>$kind,'routes'=>$routes,'title'=>$title]);
    }
    private function appearanceWorkspace(string $kind):void {
        $items=[['kind'=>'themes','label'=>'Temas instalados','url'=>admin_url('themes.php')]];
        if(current_user_can('install_themes')&&!is_multisite()){
            $items[]=['kind'=>'install','label'=>'Adicionar tema','url'=>admin_url('theme-install.php')];
        }
        if(current_user_can('edit_theme_options')){
            if(wp_is_block_theme()){
                $editor=admin_url('site-editor.php');
                $items[]=['label'=>'Editor do site','url'=>$editor];
                $items[]=['label'=>'Modelos','url'=>add_query_arg('postType','wp_template',$editor)];
                $items[]=['label'=>'Partes de modelo','url'=>add_query_arg('postType','wp_template_part',$editor)];
            }
            if(current_theme_supports('menus')||current_theme_supports('widgets'))$items[]=['label'=>'Menus','url'=>admin_url('nav-menus.php')];
            if(current_theme_supports('widgets'))$items[]=['kind'=>'widgets','label'=>'Widgets','url'=>admin_url('widgets.php')];
        }
        if(!wp_is_block_theme()&&current_user_can('customize')){
            $items[]=['label'=>'Personalizar','url'=>add_query_arg('return',admin_url('themes.php'),admin_url('customize.php'))];
        }
        wp_enqueue_style('archpanel-appearance-workspace',plugins_url('assets/appearance-workspace.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
        wp_enqueue_script('archpanel-appearance-workspace',plugins_url('assets/appearance-workspace.js',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        wp_localize_script('archpanel-appearance-workspace','ArchPanelAppearance',['kind'=>$kind,'entries'=>$items]);
    }
    private function mediaWorkspace(string $kind):void {
        $video='';
        if(defined('ARCHGTI_VIDEO_CAPABILITY')&&current_user_can(ARCHGTI_VIDEO_CAPABILITY)
            &&get_plugin_page_hook('archgti-video-optimizer','upload.php')){
            $video=admin_url('upload.php?page=archgti-video-optimizer');
        }
        wp_enqueue_style('archpanel-media-workspace',plugins_url('assets/media-workspace.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
        wp_enqueue_script('archpanel-media-workspace',plugins_url('assets/media-workspace.js',ARCHPANEL_FILE),['jquery','archpanel-native'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        wp_localize_script('archpanel-media-workspace','ArchPanelMediaWorkspace',[
            'kind'=>$kind,'library'=>admin_url('upload.php'),'video'=>$video,
        ]);
    }
    public function editorHead():void {
        if($this->editorHeadRendered||!$this->editor())return;
        $this->editorHeadRendered=true;
        echo '<style id="ap-editor-tokens">'.CoreIntegration::css().'</style><script>(function(){var t='.wp_json_encode(Preferences::theme()).';document.documentElement.dataset.apTheme=t==="system"?(matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light"):t})()</script>';
    }
    public function editorAssets():void {
        if(!$this->enabled())return;
        wp_enqueue_style('archpanel-editor',plugins_url('assets/editor.css',ARCHPANEL_FILE),[],ARCHPANEL_VERSION);
        wp_enqueue_style('archpanel-theme',plugins_url('assets/theme.css',ARCHPANEL_FILE),['archpanel-editor'],ARCHPANEL_VERSION);
        $deps=['jquery'];
        foreach(['wp-plugins','wp-element','wp-editor','wp-edit-post','wp-dom-ready']as$handle)if(wp_script_is($handle,'registered'))$deps[]=$handle;
        wp_enqueue_script('archpanel-editor',plugins_url('assets/editor.js',ARCHPANEL_FILE),$deps,ARCHPANEL_VERSION,true);
        $url=Registry::url('dashboard');
        $label='Voltar ao ArchPanel';
        $screen=function_exists('get_current_screen')?get_current_screen():null;
        if($screen&&$screen->is_block_editor()&&$screen->base==='post'&&$screen->post_type&&get_post_type_object($screen->post_type)?->show_ui){
            $url=$screen->post_type==='post'?admin_url('edit.php'):add_query_arg('post_type',$screen->post_type,admin_url('edit.php'));
            $label='Voltar à lista de conteúdo';
        }
        wp_localize_script('archpanel-editor','ArchPanelEditor',['url'=>$url,'theme'=>Preferences::theme(),'label'=>$label]);
    }
}
