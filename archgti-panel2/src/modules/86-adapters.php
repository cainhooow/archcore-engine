<?php
/** Adaptadores nomeados; regras e persistência continuam nos plugins proprietários. */
defined('ABSPATH') || exit;

if(class_exists('MelhorEnvio\\Services\\Settings\\IntegradorSettingsService')){
    archpanel2_settings([
        'id'=>'melhor-envio-config','label'=>'Melhor Envio: configuração','module'=>'Entrega','icon'=>'truck','order'=>44,
        'cap'=>class_exists('MelhorEnvio\\Support\\Capabilities')?\MelhorEnvio\Support\Capabilities::admin():'manage_woocommerce',
        'help'=>'Configuração do integrador 3.x. Preserva campos não expostos e a conexão da conta. Nenhuma etiqueta é comprada por esta tela.',
        'fields'=>[
            ['key'=>'calculator','label'=>'Calculadora no produto','type'=>'boolean'],
            ['key'=>'position','label'=>'Posição da calculadora','type'=>'select','options'=>archpanel2_options(['woocommerce_after_add_to_cart_form'=>'Após o formulário de compra','woocommerce_before_add_to_cart_form'=>'Antes do formulário de compra','woocommerce_before_add_to_cart_button'=>'Antes do botão de compra','woocommerce_after_single_product_summary'=>'Após o resumo do produto'])],
            ['key'=>'height','label'=>'Altura padrão (cm)','type'=>'number','min'=>0],['key'=>'width','label'=>'Largura padrão (cm)','type'=>'number','min'=>0],['key'=>'length','label'=>'Comprimento padrão (cm)','type'=>'number','min'=>0],['key'=>'weight','label'=>'Peso padrão (kg)','type'=>'number','min'=>0],
            ['key'=>'document_type','label'=>'Documento no checkout','type'=>'select','options'=>archpanel2_options(['both'=>'CPF ou CNPJ','cpf_only'=>'Somente CPF','cnpj_only'=>'Somente CNPJ'])],
            ['key'=>'require_number','label'=>'Exigir número do endereço','type'=>'boolean'],['key'=>'require_neighborhood','label'=>'Exigir bairro','type'=>'boolean'],
        ],
        'load'=>static function(){
            $s=(new \MelhorEnvio\Services\Settings\IntegradorSettingsService())->getSettings();$r=['calculator'=>(bool)($s['calculator']['enabled']??true),'position'=>$s['calculator']['position']??'woocommerce_before_add_to_cart_button','document_type'=>$s['checkout']['document_type']??'both','require_number'=>(bool)($s['checkout']['require_number']??false),'require_neighborhood'=>(bool)($s['checkout']['require_neighborhood']??false)];
            foreach(['height','width','length','weight']as$k)$r[$k]=(string)($s['dimensions_default'][$k]??'');return $r;
        },
        'save'=>static function(array $d){$service=new \MelhorEnvio\Services\Settings\IntegradorSettingsService();$s=$service->getSettings();$s['calculator']=array_replace($s['calculator']??[],['enabled'=>$d['calculator'],'position'=>$d['position']]);foreach(['height','width','length','weight']as$k)$s['dimensions_default'][$k]=(float)$d[$k];$s['checkout']=array_replace($s['checkout']??[],['document_type'=>$d['document_type'],'require_number'=>$d['require_number'],'require_neighborhood'=>$d['require_neighborhood']]);return $service->saveSettings($s)?true:archpanel2_error('O integrador não confirmou a gravação.',500);},
    ]);
    archpanel2_view(['id'=>'melhor-envio-conta','label'=>'Melhor Envio: conexão','module'=>'Entrega','icon'=>'plug','order'=>44,'cap'=>'manage_options',
        'help'=>'Estado local da conexão. A validade remota depende do Melhor Envio. Reconexão OAuth e compra de etiquetas permanecem no fluxo oficial.',
        'blocks'=>static function(){
            $env=(string)get_option('wpmelhorenvio_token_environment','production');$token=get_option($env==='sandbox'?'wpmelhorenvio_token_sandbox':'wpmelhorenvio_token','');$connected=(bool)(new \MelhorEnvio\Services\Auth\SecretService())->getSecret();
            return [['type'=>'stats','items'=>[['label'=>'Integrador 3.x','value'=>$connected?'Conexão registrada':'Sem conexão registrada'],['label'=>'Token legado','value'=>$token?'Preenchido':'Em branco'],['label'=>'Ambiente legado','value'=>$env==='sandbox'?'Teste':'Produção']]],['type'=>'text','text'=>'Credenciais nunca são exibidas. Configuração de cotação e zonas de entrega são nativas; OAuth e transações de etiquetas usam o serviço proprietário.']];
        },
    ]);
}

if(class_exists('ArchGTi\\VideoOptimizer\\Plugin')){
    $video=\ArchGTi\VideoOptimizer\Plugin::instance();$cap=defined('ARCHGTI_VIDEO_CAPABILITY')?ARCHGTI_VIDEO_CAPABILITY:'manage_options';
    archpanel2_settings(['id'=>'video-config','label'=>'Otimização de vídeos','module'=>'Conteúdo','icon'=>'image','order'=>35,'cap'=>$cap,
        'fields'=>static function()use($video){$fields=[];foreach($video->settings->defaults()as$k=>$v)$fields[]=['key'=>$k,'label'=>['auto_optimize'=>'Otimizar automaticamente','delivery_enabled'=>'Entregar arquivos otimizados','queue_paused'=>'Pausar fila','crf'=>'Qualidade (CRF)','max_width'=>'Largura máxima','max_fps'=>'Quadros por segundo','preset'=>'Perfil de processamento','threads'=>'Threads','nice'=>'Prioridade (nice)','webm'=>'Gerar WebM','poster'=>'Gerar capa','audio_bitrate'=>'Áudio (kbps)','job_timeout'=>'Limite por tarefa (s)','jobs_per_run'=>'Tarefas por execução','max_file_size_mb'=>'Arquivo máximo (MB)','max_duration'=>'Duração máxima (s)','scan_batch'=>'Lote de descoberta'][$k]??$k,'type'=>is_bool($v)?'boolean':($k==='preset'?'select':'integer'),'options'=>$k==='preset'?archpanel2_options(array_combine(['ultrafast','superfast','veryfast','faster','fast','medium'],['ultrafast','superfast','veryfast','faster','fast','medium'])):[]];return $fields;},
        'load'=>static fn()=>$video->settings->all(),
        'save'=>static function($d)use($video){foreach($video->settings->defaults()as$k=>$v)if(is_int($v))$d[$k]=(int)$d[$k];return $video->settings->update($d);},
    ]);
    archpanel2_resource(['id'=>'videos-fila','label'=>'Fila de vídeos','singular'=>'Vídeo','module'=>'Conteúdo','icon'=>'image','order'=>36,'caps'=>['list'=>$cap],
        'columns'=>[['key'=>'title','label'=>'Vídeo'],['key'=>'status','label'=>'Situação'],['key'=>'error','label'=>'Última falha']],
        'list'=>static function($q)use($video){$r=$video->repository->list($q);$r['items']=array_map(static fn($j)=>['id'=>(string)$j['attachment_id'],'title'=>get_the_title($j['attachment_id']),'status'=>$j['status'],'error'=>wp_strip_all_tags((string)($j['last_error']??''))],$r['items']);return $r;},
        'actions'=>array_combine(['optimize','cancel','rollback'],array_map(static fn($method,$label)=>['label'=>$label,'cap'=>$cap,'bulk'=>true,'confirm'=>'Aplicar esta operação ao vídeo? O arquivo original será preservado.','run'=>static function($id)use($video,$method){if(!current_user_can('edit_post',(int)$id))return archpanel2_error('Acesso negado.',403);$r=$method==='optimize'?$video->queue->optimize((int)$id):($method==='cancel'?$video->repository->cancel((int)$id):$video->repository->rollback((int)$id));if(!is_wp_error($r)&&$method==='rollback')$video->cache->invalidate((int)$id);return is_wp_error($r)?$r:true;}],['optimize','cancel','rollback'],['Otimizar','Cancelar processamento','Reverter entrega otimizada'])),
    ]);
}

if(function_exists('WC')){
    archpanel2_resource(['id'=>'integracoes-loja','label'=>'Integrações da loja','singular'=>'Integração','module'=>'Configurações','icon'=>'plug','order'=>69,'caps'=>['list'=>'manage_woocommerce','update'=>'manage_woocommerce'],
        'columns'=>[['key'=>'title','label'=>'Integração']],
        'list'=>static function($q){$items=[];foreach(WC()->integrations->get_integrations()as$id=>$obj)if($id==='maxmind_geolocation')$items[]=['id'=>$id,'title'=>wp_strip_all_tags($obj->get_method_title())];return ['items'=>$items,'total'=>count($items)];},
        'fields'=>static function($id){$obj=WC()->integrations->get_integrations()[$id]??null;return $obj&&$id==='maxmind_geolocation'?ap2_wcs_fields($obj):[];},
        'get'=>static function($id){$obj=WC()->integrations->get_integrations()[$id]??null;return $obj&&$id==='maxmind_geolocation'?ap2_wcs_values($obj,ap2_wcs_fields($obj))+['_title'=>wp_strip_all_tags($obj->get_method_title())]:archpanel2_error('Integração não suportada.',404);},
        'update'=>static function($id,$d){$obj=WC()->integrations->get_integrations()[$id]??null;return $obj&&$id==='maxmind_geolocation'?ap2_wcs_save($obj,ap2_wcs_fields($obj),$d):archpanel2_error('Integração não suportada.',404);},
    ]);
}
if(function_exists('fluentMailGetSettings')){
    archpanel2_view(['id'=>'smtp-conexoes','label'=>'SMTP: conexões e diagnóstico','module'=>'E-mails da loja','icon'=>'plug','order'=>48,'cap'=>'manage_options',
        'help'=>'Adaptador FluentSMTP. Conexões são somente leitura; segredos e tokens OAuth não são devolvidos.',
        'blocks'=>static function(){ $model=new \FluentMail\App\Models\Settings();$misc=$model->getMisc();$rows=[];foreach($model->getConnections()as$key=>$c){$p=$c['provider_settings']??[];$rows[]=['cells'=>[wp_strip_all_tags($c['title']??$key),(string)($p['provider']??'—'),(string)($p['sender_email']??'—'),$key===($misc['default_connection']??'')?'Padrão':'Adicional']];}return [['type'=>'table','title'=>'Conexões registradas','columns'=>['Nome','Provedor','Remetente','Uso'],'rows'=>$rows,'empty'=>'Nenhuma conexão configurada.'],['type'=>'text','text'=>'Validade remota e entrega dependem do provedor SMTP. A pré-visualização de e-mails da loja não envia mensagens.']];},
    ]);
}

if(class_exists('MelhorEnvio\\Models\\Token'))archpanel2_settings([
    'id'=>'melhor-envio-token','label'=>'Melhor Envio: token legado','module'=>'Entrega','icon'=>'plug','order'=>44,'cap'=>'manage_options',
    'help'=>'Credenciais do conector legado. Deixe os tokens vazios para conservar os valores existentes. Não altera a conexão OAuth do integrador 3.x.',
    'fields'=>[['key'=>'environment','label'=>'Ambiente','type'=>'select','options'=>archpanel2_options(['production'=>'Produção','sandbox'=>'Teste'])],['key'=>'token','label'=>'Token de produção (somente para trocar)','type'=>'password'],['key'=>'sandbox','label'=>'Token de teste (somente para trocar)','type'=>'password']],
    'load'=>static function(){$d=(new \MelhorEnvio\Models\Token())->get();return ['environment'=>$d['token_environment'],'token'=>'','sandbox'=>''];},
    'save'=>static function($d){$old=(new \MelhorEnvio\Models\Token())->get();$token=$d['token']!==''?$d['token']:$old['token'];$sandbox=$d['sandbox']!==''?$d['sandbox']:$old['token_sandbox'];$ok=(new \MelhorEnvio\Services\TokenService())->save($token,$sandbox,$d['environment']);return $ok?true:archpanel2_error('O conector não confirmou a gravação.',500);},
]);
if(class_exists('ArchGTi\\VideoOptimizer\\Plugin'))archpanel2_view([
    'id'=>'videos-descoberta','label'=>'Descoberta de vídeos','module'=>'Conteúdo','icon'=>'image','order'=>37,'cap'=>ARCHGTI_VIDEO_CAPABILITY,
    'blocks'=>static fn()=>[['type'=>'text','text'=>'Descobre vídeos em lotes, preservando originais. Continue com o cursor retornado até concluir. A otimização é solicitada na fila.']],
    'actions'=>['descobrir'=>['label'=>'Descobrir próximo lote','cap'=>ARCHGTI_VIDEO_CAPABILITY,'fields'=>[['key'=>'cursor','label'=>'Cursor (zero para começar)','type'=>'integer','default'=>0,'min'=>0]],'run'=>static function($d){$r=\ArchGTi\VideoOptimizer\Plugin::instance()->scanner->batch((int)($d['cursor']??0));return is_wp_error($r)?$r:['message'=>wp_json_encode($r,JSON_UNESCAPED_UNICODE)];}]],
]);
