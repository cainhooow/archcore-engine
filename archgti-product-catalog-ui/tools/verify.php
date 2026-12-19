<?php
defined('ABSPATH') || exit;
$dir = getenv('ARCHGTI_CATALOG_BACKUP');
$before = json_decode(file_get_contents($dir.'/baseline.private.json'), true);
$changed=[];
foreach($before['documents'] as $id=>$data) if(get_post_meta($id,'_elementor_data',true)!==$data) $changed[]=(int)$id;
global $wpdb;
$rows=$wpdb->get_results("SELECT post_id,meta_key,meta_value FROM {$wpdb->postmeta} WHERE meta_key IN ('_price','_regular_price','_sale_price','_stock','_stock_status','_manage_stock','_backorders') ORDER BY post_id,meta_id",ARRAY_A);
$hash=hash('sha256',wp_json_encode($rows));
echo wp_json_encode(['documents_changed'=>$changed,'wishlist_document_unchanged'=>json_decode(get_post_meta(1043,'_elementor_data',true),true)===json_decode(file_get_contents($dir.'/wishlist-document-before.json'),true),'catalog_unchanged'=>$hash===$before['catalog_hash'],'catalog_hash'=>$hash,'added_plugins'=>array_values(array_diff(get_option('active_plugins'),$before['active_plugins'])),'removed_plugins'=>array_values(array_diff($before['active_plugins'],get_option('active_plugins')))],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES).PHP_EOL;
