<?php
if(!defined('WP_CLI')||!WP_CLI||wp_parse_url(home_url(),PHP_URL_HOST)!=='127.0.0.1')throw new RuntimeException('Local isolated stage only');
if(class_exists('wps_ic_cache_integrations')||has_action('litespeed_purge_all'))throw new RuntimeException('Run without any cache provider');
$checks=[];$assert=static function($name,$condition)use(&$checks){if(!$condition)throw new RuntimeException($name);$checks[]=$name;};
$registry=new \ArchGTi\MundoM\Core\Integrations\Registry();$cache=new \ArchGTi\MundoM\Core\Assets\Invalidator($registry);
foreach(['archgti_mundom_asset_release','archgti_mundom_release_sync','archgti_mundom_release_sync_lock','archgti_mundom_last_release_purge']as $o)delete_option($o);
add_filter('archgti_mundom/release_sync_cli','__return_false');
for($i=0;$i<6;$i++)$cache->syncRelease();
$assert('sem provedor de cache nada é registrado como sucesso nem consome tentativas',get_option('archgti_mundom_asset_release')===false&&get_option('archgti_mundom_release_sync')===false&&get_option('archgti_mundom_last_release_purge')===false);
$purged=0;add_action('litespeed_purge_all',static function()use(&$purged){$purged++;});
$cache->syncRelease();
$assert('provedor instalado depois passa a ser atendido, mas só a verificação registra a versão',$purged===1&&get_option('archgti_mundom_asset_release')===false&&in_array(get_option('archgti_mundom_release_sync')['status'],['acknowledged','stale'],true));
echo wp_json_encode(['passed'=>count($checks),'checks'=>$checks],JSON_PRETTY_PRINT).PHP_EOL;
