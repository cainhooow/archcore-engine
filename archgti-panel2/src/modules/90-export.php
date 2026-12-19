<?php
/** Exportação WXR pelo produtor nativo do WordPress, sem executar importações. */
defined('ABSPATH') || exit;
archpanel2_view(['id'=>'exportar-conteudo','label'=>'Exportar conteúdo WordPress','module'=>'Sistema','icon'=>'page','order'=>114,'cap'=>'export',
    'help'=>'Gera XML WXR com conteúdo e metadados. Não exporta pedidos, clientes ou credenciais. Guarde o arquivo em local privado. Não é backup completo do banco nem dos arquivos de mídia.',
    'blocks'=>static fn()=>[['type'=>'text','text'=>'Posts, páginas, referências de mídia e produtos podem ser exportados separadamente. Importar WXR continua dependente do importador oficial do WordPress.']],
    'actions'=>static function(){ $types=['post'=>'Posts','page'=>'Páginas','attachment'=>'Referências de mídia'];if(current_user_can('manage_woocommerce'))$types['product']='Produtos';return ['exportar'=>['label'=>'Baixar XML WXR','cap'=>'export','fields'=>[['key'=>'content','label'=>'Conteúdo','type'=>'select','required'=>true,'options'=>archpanel2_options($types)]],
        'run'=>static function($d){$type=get_post_type_object($d['content']);if(!$type||!$type->can_export)return archpanel2_error('Este conteúdo não permite exportação.',422);require_once ABSPATH.'wp-admin/includes/export.php';ob_start();try{export_wp(['content'=>$d['content']]);$xml=ob_get_contents();}finally{ob_end_clean();header_remove('Content-Description');header_remove('Content-Disposition');header('Content-Type: application/json; charset=UTF-8');}if(strlen($xml)>20*1024*1024)return archpanel2_error('O arquivo excede 20 MB. Use a exportação técnica por WP-CLI.',413);return ['message'=>'Exportação gerada.','download'=>['name'=>'wordpress-'.$d['content'].'-'.gmdate('Ymd').'.xml','mime'=>'application/xml','base64'=>base64_encode($xml)]];}
    ]];},
]);
