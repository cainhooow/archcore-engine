<?php
/** Optional ArchGTi MundoM Core API 1.x integration; visual configuration only. */
defined('ABSPATH') || exit;
add_action('archgti_mundom/register', static function($core) {
    if (version_compare($core->apiVersion(), '1.0.0', '<') || !function_exists('WC')) return;
    $schema=$core->schema();
    $schema->group('modal-api.visual','Modal API — medidas existentes','components');
    $schema->register('dialogs.mobile-radius', ['type'=>'number','label'=>'Arredondamento do modal no celular','default'=>24,'min'=>0,'max'=>48,'step'=>1,'unit'=>'px','group'=>'modal-api.visual','css'=>'--ag-dialogs-mobile-radius','owner'=>'modal-api']);
    $core->ui()->register('modal-api.existing', [
        'label'=>'Modal API — componente existente','owner'=>'modal-api','version'=>'1.2.0',
        'assets'=>['tokens'],'tokens'=>['theme.*','dark.*','light.*','font.*','layout.*','button.*','field.*','card.*','modal.*','dialogs.*'],
        'preview_styles'=>[plugins_url('../assets/css/modal-api.css',__FILE__).'?ver=1.2.0'],
        'render'=>static function($props=[]) { return '<div class="modal-api-container archgti-modal active" style="position:relative;inset:auto;transform:none;z-index:auto;margin:auto;max-width:100%"><header class="modal-api-header"><h3 class="modal-api-title">Modal API</h3><span aria-hidden="true">×</span></header><div class="modal-api-body"><p>Este é o estilo do modal existente. Sua API e callbacks continuam com o plugin de origem.</p><label>Nome <input placeholder="Seu nome"></label></div><footer class="modal-api-footer"><button type="button" class="primary">Continuar</button></footer></div>'; }
    ]);
    $core->integrations()->register('modal-api', [
        'label'=>'Modal API','version'=>'1.2.0','requires_api'=>'1.0.0',
        'components'=>['modal-api.existing'],'contexts'=>['dialogs', 'dynamic-dialogs'],
        'status'=>'token-adapter','description'=>'Tokens publicados e medidas próprias; regras e eventos permanecem no consumidor.',
        'html_scope'=>'site',
        'settings'=>['theme.*','dark.*','light.*','font.*','layout.*','button.*','field.*','card.*','modal.*','dialogs.*'],
        'active'=>static function(){return wp_style_is('modal-api-styles', 'enqueued');},
        'urls'=>static function(){ if(!function_exists('wc_get_page_permalink'))return []; return apply_filters('archgti_mundom/dialog_urls',[home_url('/'),wc_get_page_permalink('shop')]); }
    ]);
});
add_action('archgti_mundom/enqueue', static function($assets){
    if (wp_style_is('modal-api-styles','enqueued')) $assets->enqueue('tokens');
});
