<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class NativeRouter {
    public function boot(): void { add_action('admin_init',[$this,'redirect'],50); }
    public function redirect(): void {
        global $pagenow;
        if(!Mode::enabled()||!current_user_can('read')||wp_doing_ajax()||is_network_admin()||is_user_admin()||($_SERVER['REQUEST_METHOD']??'')!=='GET'||isset($_GET['archpanel_native'])||isset($_GET['archpanel_editor']))return;
        if($pagenow==='admin.php'&&($_GET['page']??'')==='archgti-panel'&&($_GET['route']??'')==='media'
            &&count($_GET)===2&&current_user_can('upload_files')){
            wp_safe_redirect(admin_url('upload.php'));exit;
        }
        // Only equivalent read-only entry points. Unknown filters, actions and nonce links stay native.
        $allowed=['page','post_type','post_status','status','s','paged','orderby','order','mode'];
        if(array_diff(array_keys($_GET),$allowed))return;
        foreach($_GET as$value)if(!is_string($value))return;
        $route='';$query=[];
        if($pagenow==='index.php'&&!isset($_GET['page']))$route='dashboard';
        if($pagenow==='post-new.php'&&($_GET['post_type']??'')==='product')$route='product-new';
        if(function_exists('WC')){
            if($pagenow==='edit.php'&&!isset($_GET['page']))$route=['product'=>'products','shop_order'=>'orders','shop_coupon'=>'coupons'][$_GET['post_type']??'']??'';
            if($pagenow==='admin.php'&&($_GET['page']??'')==='wc-orders')$route='orders';
        }
        // Sorting and display modes with no equivalent must remain in the complete list.
        if(isset($_GET['orderby'])||isset($_GET['order'])||isset($_GET['mode']))return;
        if(!$route||!archpanel()->registry()->get($route))return;
        if(isset($_GET['s'])&&mb_strlen(wp_unslash($_GET['s']))>100)return;
        if(isset($_GET['paged'])&&absint($_GET['paged'])>10000)return;
        if(isset($_GET['s']))$query['search']=sanitize_text_field(wp_unslash($_GET['s']));
        if(isset($_GET['paged']))$query['p']=max(1,absint($_GET['paged']));
        $status=$_GET['post_status']??$_GET['status']??'';
        if($status!==''){
            $status=$route==='orders'?preg_replace('/^wc-/','',sanitize_key($status)):sanitize_key($status);
            $supported=$route==='products'?['any','publish','draft','pending','private']:($route==='orders'?array_merge(['any'],array_map(static fn($s)=>substr($s,3),array_keys(wc_get_order_statuses()))):[]);
            if(!in_array($status,$supported,true))return;
            $query['status']=$status;
        }
        wp_safe_redirect(add_query_arg($query,Registry::url($route)));exit;
    }
}
