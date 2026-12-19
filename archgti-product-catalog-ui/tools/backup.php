<?php
defined('ABSPATH') || exit;
// Private server-side snapshot. Does not export customer/session/order data.
$dir = getenv('ARCHGTI_CATALOG_BACKUP');
if (!$dir || strpos(realpath($dir), realpath(ABSPATH)) === 0) throw new RuntimeException('Use a private directory outside the web root.');
$state=['created_at'=>gmdate('c'),'active_plugins'=>get_option('active_plugins'),'documents'=>[],'catalog_hash'=>null];
foreach(get_posts(['post_type'=>'elementor_library','post_status'=>'publish','numberposts'=>-1,'fields'=>'ids']) as $id) $state['documents'][$id]=get_post_meta($id,'_elementor_data',true);
$state['documents'][get_option('page_on_front')]=get_post_meta(get_option('page_on_front'),'_elementor_data',true);
global $wpdb;
$rows=$wpdb->get_results("SELECT post_id,meta_key,meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_price','_regular_price','_sale_price','_stock','_stock_status','_manage_stock','_backorders') ORDER BY post_id,meta_id",ARRAY_A);
$state['catalog_hash']=hash('sha256',wp_json_encode($rows));
$state['plugin_preexisted']=is_dir(WP_PLUGIN_DIR.'/archgti-product-catalog-ui');
file_put_contents($dir.'/baseline.private.json',wp_json_encode($state,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
chmod($dir.'/baseline.private.json',0600);
echo 'Snapshot saved; catalog SHA256: '.$state['catalog_hash'].PHP_EOL;
