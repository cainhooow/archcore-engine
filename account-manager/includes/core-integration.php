<?php
/** Optional ArchGTi MundoM Core API 1.x integration; visual configuration only. */
defined('ABSPATH') || exit;
add_action('archgti_mundom/register', static function($core) {
    if (version_compare($core->apiVersion(), '1.0.0', '<') || !function_exists('WC')) return;
    $schema=$core->schema();
    $schema->group('account.visual','Minha conta — medidas existentes','components');
    $schema->register('account.card-radius', ['type'=>'number','label'=>'Arredondamento do perfil','default'=>28,'min'=>0,'max'=>48,'step'=>1,'unit'=>'px','group'=>'account.visual','css'=>'--ag-account-card-radius','owner'=>'account-manager']);
    $schema->register('account.card-padding', ['type'=>'number','label'=>'Espaço interno do perfil','default'=>32,'min'=>16,'max'=>48,'step'=>1,'unit'=>'px','group'=>'account.visual','css'=>'--ag-account-card-padding','owner'=>'account-manager']);
    $schema->register('account.width', ['type'=>'number','label'=>'Largura máxima do perfil','default'=>680,'min'=>480,'max'=>1000,'step'=>1,'unit'=>'px','group'=>'account.visual','css'=>'--ag-account-width','owner'=>'account-manager']);
    $core->ui()->register('account.existing', [
        'label'=>'Minha conta — componente existente','owner'=>'account-manager','version'=>'2.4.0',
        'assets'=>['tokens'],'tokens'=>['theme.*','dark.*','light.*','font.*','layout.*','button.*','field.*','card.*','modal.*','account.*'],
        'preview_styles'=>[plugins_url('../assets/css/account.css',__FILE__).'?ver=2.4.0'],
        'render'=>static function($props=[]) { return do_shortcode('[mundom_account]'); }
    ]);
    $core->integrations()->register('account', [
        'label'=>'Minha conta','version'=>'2.4.0','requires_api'=>'1.0.0',
        'components'=>['account.existing'],'contexts'=>['account', 'account-endpoints'],
        'status'=>'token-adapter','description'=>'Tokens publicados e medidas próprias; regras e eventos permanecem no consumidor.',
        'settings'=>['theme.*','dark.*','light.*','font.*','layout.*','button.*','field.*','card.*','modal.*','account.*'],
        'active'=>static function(){return wp_style_is('cas-account', 'enqueued');},
        'urls'=>static function(){ if(!function_exists('wc_get_page_permalink'))return []; return [wc_get_page_permalink('myaccount')]; }
    ]);
});
add_action('archgti_mundom/enqueue', static function($assets){
    if (wp_style_is('cas-account','enqueued')) $assets->enqueue('tokens');
    if (function_exists('is_account_page') && (is_account_page() || is_checkout())) $assets->enqueue('auth');
});
