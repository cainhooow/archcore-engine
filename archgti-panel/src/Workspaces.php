<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/** Complete native forms, presented as ArchPanel workspaces. */
final class Workspaces {
    public function boot():void {
        add_action('admin_init',[$this,'productEntry'],25);
        add_action('admin_enqueue_scripts',[$this,'assets'],110);
        add_filter('mce_css',[$this,'editorStyles']);
        add_filter('admin_body_class',function(string $classes):string{
            $kind=$this->kind();
            return $classes.($kind?' ap-workspace-page ap-workspace-'.$kind:'');
        });
    }
    private function enabled():bool {
        return Mode::enabled()&&current_user_can('read')&&!wp_doing_ajax()&&!is_network_admin()&&!is_user_admin()&&!isset($_GET['archpanel_native']);
    }
    public function productEntry():void {
        if(!$this->enabled()||($_SERVER['REQUEST_METHOD']??'')!=='GET'||($_GET['page']??'')!=='archgti-panel'||($_GET['route']??'')!=='product')return;
        if(array_diff(array_keys($_GET),['page','route','id','section'])||!is_string($_GET['id']??null)||!ctype_digit($_GET['id']))return;
        $id=(int)$_GET['id'];
        if(!$id||get_post_type($id)!=='product'||!current_user_can('edit_product',$id))return;
        $args=['post'=>$id,'action'=>'edit','archpanel_editor'=>'complete'];
        $section=$_GET['section']??'';
        if(is_string($section)&&sanitize_key($section)===$section)$args['section']=$section;
        wp_safe_redirect(add_query_arg($args,admin_url('post.php')));exit;
    }
    private function kind():string {
        if(!$this->enabled())return '';
        $screen=get_current_screen();
        if(!$screen||$screen->is_block_editor())return '';
        if($screen->base==='post'&&$screen->post_type==='product')return 'product';
        if($screen->base==='post'&&$screen->post_type==='shop_coupon')return 'coupon';
        if($screen->base==='post'&&$screen->post_type==='shop_order')return 'order';
        if($screen->base==='post'&&$screen->post_type&&$screen->post_type!=='attachment'&&get_post_type_object($screen->post_type)?->show_ui)return 'content';
        if(function_exists('wc_get_page_screen_id')&&$screen->id===wc_get_page_screen_id('shop-order')
            &&in_array($_GET['action']??'',['edit','new'],true))return 'order';
        if($screen->id==='nav-menus')return 'menus';
        if($screen->post_type==='product'&&($_GET['page']??'')==='product_attributes')return 'attributes';
        if(in_array($screen->base,['edit-tags','term'],true))return 'terms';
        if(str_starts_with($screen->id,'options-')||in_array($screen->id,['profile','user-edit','user-new','woocommerce_page_wc-settings'],true))return 'fields';
        return '';
    }
    public function editorStyles(string $styles):string {
        if(!in_array($this->kind(),['product','content'],true)||!wp_style_is('archpanel-shell','enqueued'))return $styles;
        $url=add_query_arg('ver',ARCHPANEL_VERSION,plugins_url('assets/product-editor-content.css',ARCHPANEL_FILE));
        return trim($styles.','.esc_url_raw($url),' ,');
    }
    public function assets():void {
        $kind=$this->kind();
        if(!$kind||!wp_style_is('archpanel-shell','enqueued'))return;
        wp_enqueue_style('archpanel-workspaces',plugins_url('assets/workspaces.css',ARCHPANEL_FILE),['archpanel-native'],ARCHPANEL_VERSION);
        wp_enqueue_style('archpanel-loading',plugins_url('assets/loading.css',ARCHPANEL_FILE),['archpanel-shell'],ARCHPANEL_VERSION);
        wp_enqueue_script('archpanel-workspaces',plugins_url('assets/workspaces.js',ARCHPANEL_FILE),['jquery','archpanel-native'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        if($kind==='product'){
            wp_enqueue_style('archpanel-product-workspace',plugins_url('assets/product-workspace.css',ARCHPANEL_FILE),['archpanel-workspaces'],ARCHPANEL_VERSION);
            wp_enqueue_style('archpanel-product-variations',plugins_url('assets/product-variations.css',ARCHPANEL_FILE),['archpanel-product-workspace'],ARCHPANEL_VERSION);
            wp_enqueue_script('archpanel-editor-switch',plugins_url('assets/product-editor-switch.js',ARCHPANEL_FILE),['jquery','archpanel-workspaces'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
            wp_enqueue_script('archpanel-product-variations',plugins_url('assets/product-variations.js',ARCHPANEL_FILE),['jquery','archpanel-workspaces'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
            wp_enqueue_style('archpanel-product-layout',plugins_url('assets/product-layout.css',ARCHPANEL_FILE),['archpanel-product-variations'],ARCHPANEL_VERSION);
            wp_enqueue_script('archpanel-product-guide',plugins_url('assets/product-guide.js',ARCHPANEL_FILE),['archpanel-workspaces'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
            wp_enqueue_script('archpanel-product-workspace',plugins_url('assets/product-workspace.js',ARCHPANEL_FILE),['jquery','archpanel-workspaces','archpanel-editor-switch','archpanel-product-variations'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        }
        if($kind==='menus'){
            wp_enqueue_style('archpanel-menu-workspace',plugins_url('assets/menu-workspace.css',ARCHPANEL_FILE),['archpanel-workspaces'],ARCHPANEL_VERSION);
            wp_enqueue_script('archpanel-menu-workspace',plugins_url('assets/menu-workspace.js',ARCHPANEL_FILE),['jquery','archpanel-workspaces'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        }
        $contentList='';
        if($kind==='content'){
            $type=get_current_screen()->post_type;
            $contentList=$type==='post'?admin_url('edit.php'):add_query_arg('post_type',$type,admin_url('edit.php'));
            wp_enqueue_style('archpanel-content-workspace',plugins_url('assets/content-workspace.css',ARCHPANEL_FILE),['archpanel-workspaces'],ARCHPANEL_VERSION);
            wp_enqueue_script('archpanel-editor-switch',plugins_url('assets/product-editor-switch.js',ARCHPANEL_FILE),['jquery','archpanel-workspaces'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
            wp_enqueue_script('archpanel-content-workspace',plugins_url('assets/content-workspace.js',ARCHPANEL_FILE),['archpanel-workspaces'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        }
        if($kind==='fields'){
            wp_enqueue_style('archpanel-settings-workspace',plugins_url('assets/settings-workspace.css',ARCHPANEL_FILE),['archpanel-workspaces'],ARCHPANEL_VERSION);
            wp_enqueue_script('archpanel-settings-workspace',plugins_url('assets/settings-workspace.js',ARCHPANEL_FILE),['archpanel-workspaces'],ARCHPANEL_VERSION,['in_footer'=>true,'strategy'=>'defer']);
        }
        $section=$_GET[$kind==='content'?'archpanel_section':'section']??'';
        $attributesUrl=admin_url('edit.php?post_type=product&page=product_attributes');
        $termsBack = [];
        $sortableAttribute = false;
        if($kind==='terms'){
            $screen=get_current_screen();
            $taxonomy=get_taxonomy($screen->taxonomy);
            $isProduct=$taxonomy&&in_array('product',$taxonomy->object_type,true);
            if($screen->base==='term'){
                $args=['taxonomy'=>$screen->taxonomy];
                if($screen->post_type)$args['post_type']=$screen->post_type;
                $termsBack=['url'=>add_query_arg($args,admin_url('edit-tags.php')),'label'=>'← '.($taxonomy->labels->name??'Itens')];
            }else{
                $termsBack=['url'=>Registry::url($isProduct?'products':'settings'),'label'=>$isProduct?'← Produtos':'← Configurações'];
                if($isProduct&&str_starts_with($screen->taxonomy,'pa_')&&function_exists('wc_attribute_orderby')){
                    $termsBack=['url'=>$attributesUrl,'label'=>'← Atributos globais'];
                    $sortableAttribute=current_user_can($taxonomy->cap->edit_terms)&&current_user_can('edit_products')
                        &&wc_attribute_orderby($screen->taxonomy)==='menu_order'&&!isset($_GET['orderby'])&&empty($_GET['s']);
                }
            }
        }
        wp_localize_script('archpanel-workspaces','ArchPanelWorkspace',[
            'kind'=>$kind,'noRestock'=>Availability::noRestock(),
            'products'=>Registry::url('products'),
            'newProduct'=>Registry::url('product-new'),
            'orders'=>Registry::url('orders'),
            'coupons'=>Registry::url('coupons'),
            'termsBack'=>$termsBack,
            'attributesUrl'=>$attributesUrl,
            'sortableAttribute'=>$sortableAttribute,
            'contentList'=>$contentList,
            'profileBack'=>current_user_can('list_users')?['url'=>admin_url('users.php'),'label'=>'← Usuários']
                :['url'=>Registry::url('preferences'),'label'=>'← Preferências'],
            'settings'=>Registry::url('settings'),
            'section'=>is_string($section)?sanitize_key(wp_unslash($section)):'',
            'loading'=>Loading::html('rows',3),
        ]);
    }
}
