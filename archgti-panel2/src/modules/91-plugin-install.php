<?php
/** Instalação pelo catálogo oficial, com as permissões e o Upgrader do WordPress. */
defined('ABSPATH') || exit;
archpanel2_view(['id'=>'instalar-plugin','label'=>'Instalar plugin do WordPress.org','module'=>'Sistema','icon'=>'plug','order'=>115,'cap'=>'install_plugins',
    'help'=>'Instala código do catálogo oficial sem ativá-lo. Use o processo ArchDeploy para plugins internos e rollback coordenado. Não aceita código colado ou editor de arquivos.',
    'blocks'=>static fn()=>[['type'=>'text','text'=>'Confira fornecedor, compatibilidade e backup. Depois de instalar, revise e ative pela lista de plugins. A instalação não ativa integrações nem altera credenciais.']],
    'actions'=>['instalar'=>['label'=>'Instalar do catálogo oficial','cap'=>'install_plugins','confirm'=>'Será instalado código do fornecedor escolhido. Confirme procedência, compatibilidade e backup. Continuar?',
        'fields'=>[['key'=>'slug','label'=>'Identificador no WordPress.org','type'=>'text','required'=>true,'max'=>80,'help'=>'Exemplo: wordpress-importer. Apenas letras minúsculas, números e hífen.']],
        'run'=>static function($d){if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$d['slug']))return archpanel2_error('Identificador inválido.',422,['slug'=>'Use o identificador oficial.']);$ready=ap2_upgrader_ready();if(is_wp_error($ready))return $ready;require_once ABSPATH.'wp-admin/includes/plugin-install.php';$info=plugins_api('plugin_information',['slug'=>$d['slug'],'fields'=>['sections'=>false]]);if(is_wp_error($info))return archpanel2_error('O catálogo oficial não respondeu: '.wp_strip_all_tags($info->get_error_message()),502);$url=(string)($info->download_link??'');if(wp_parse_url($url,PHP_URL_SCHEME)!=='https'||wp_parse_url($url,PHP_URL_HOST)!=='downloads.wordpress.org')return archpanel2_error('O catálogo não forneceu um pacote oficial HTTPS válido.',422);return ap2_upgrade(static fn($skin)=>(new Plugin_Upgrader($skin))->install($url));}
    ]],
]);
