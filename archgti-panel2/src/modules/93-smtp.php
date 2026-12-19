<?php
/** FluentSMTP: configuração pelos modelos e validadores do fornecedor; sem envio de teste. */
defined('ABSPATH') || exit;
if(!function_exists('fluentMailGetSettings'))return;
function ap2_smtp_model(){return new \FluentMail\App\Models\Settings();}
function ap2_smtp_providers():array{return fluentMail(\FluentMail\App\Services\Mailer\Manager::class)->getConfig('providers');}
function ap2_smtp_fields(?string $id):array{
    $conn=$id?(ap2_smtp_model()->getConnections()[$id]['provider_settings']??[]):[];$provider=$conn['provider']??'';$defs=ap2_smtp_providers();$opts=[];
    foreach($defs as$k=>$def)if(!in_array($k,['gmail','outlook','simulator'],true))$opts[$k]=wp_strip_all_tags($def['title']);
    $fields=[['key'=>'provider','label'=>'Provedor','type'=>$id?'readonly':'select','options'=>archpanel2_options($opts),'required'=>!$id],['key'=>'sender_email','label'=>'E-mail remetente','type'=>'email','required'=>true,'createOnly'=>true],['key'=>'sender_name','label'=>'Nome do remetente','type'=>'text','required'=>true,'max'=>200]];
    $labels=['force_from_name'=>'Forçar nome do remetente','force_from_email'=>'Forçar e-mail remetente','return_path'=>'Usar remetente no caminho de retorno','host'=>'Servidor SMTP','port'=>'Porta SMTP','auth'=>'Exigir autenticação','username'=>'Usuário SMTP','password'=>'Senha SMTP','auto_tls'=>'TLS automático','encryption'=>'Criptografia','api_key'=>'Chave da API','access_key'=>'Chave de acesso','secret_key'=>'Chave secreta','region'=>'Região','domain'=>'Domínio','key_store'=>'Armazenamento das credenciais'];
    $seen=['sender_name'=>1,'sender_email'=>1];
    foreach($defs as$k=>$def){if($id&&$k!==$provider)continue;if(!$id&&in_array($k,['gmail','outlook','simulator'],true))continue;
        foreach($def['options'] as$key=>$default){if(isset($seen[$key])||is_array($default))continue;$seen[$key]=1;
            if(preg_match('/token|client_id|client_secret|key_store/',$key))continue;
            $f=['key'=>$key,'label'=>$labels[$key]??ucwords(str_replace('_',' ',$key)),'type'=>'text','max'=>500];
            if(preg_match('/password|secret|api_key|access_key/',$key)){$f['type']='password';$f['help']='Preencha apenas para trocar. O valor existente nunca é exibido.';}
            elseif(in_array($key,['force_from_name','force_from_email','return_path','auth','auto_tls'],true))$f['type']='boolean';
            elseif($key==='encryption'){$f['type']='select';$f['options']=archpanel2_options(['none'=>'Sem criptografia','ssl'=>'SSL','tls'=>'TLS']);}
            elseif($key==='port'){$f['type']='integer';$f['min']=1;}
            elseif($key==='region'&&!empty($def['regions'])){$f['type']='select';$f['options']=archpanel2_options(array_map('wp_strip_all_tags',$def['regions']));}
            $fields[]=$f;
        }
    }
    return $fields;
}
function ap2_smtp_values(string $id){$c=ap2_smtp_model()->getConnections()[$id]??null;if(!$c)return archpanel2_error('Conexão não encontrada.',404);$p=$c['provider_settings'];$out=['_title'=>$c['title'],'provider'=>$p['provider'],'sender_email'=>$p['sender_email'],'sender_name'=>$p['sender_name']??''];
    foreach(ap2_smtp_fields($id) as$f){$k=$f['key'];if(isset($out[$k]))continue;$out[$k]=$f['type']==='password'?'':($f['type']==='boolean'?($p[$k]??'no')==='yes':($p[$k]??''));}
    if(in_array($p['provider'],['gmail','outlook'],true))$out['_panels']=[['type'=>'text','text'=>'A conexão OAuth e a renovação de autorização são realizadas no provedor oficial. Os tokens nunca são expostos.']];
    return $out;
}
function ap2_smtp_save(array $d,?string $id=null){
    $m=ap2_smtp_model();$stored=$id?($m->getConnections()[$id]['provider_settings']??null):null;if($id&&!$stored)return archpanel2_error('Conexão não encontrada.',404);
    $provider=$stored['provider']??($d['provider']??'');$def=ap2_smtp_providers()[$provider]??null;if(!$def||in_array($provider,['gmail','outlook','simulator'],true))return archpanel2_error('Use o fluxo oficial para configurar este provedor OAuth.',422);
    $connection=$stored??($def['options']+['provider'=>$provider]);
    foreach(ap2_smtp_fields($id)as$f){$k=$f['key'];if($k==='provider'||!array_key_exists($k,$d)||($id&&$k==='sender_email'))continue;if($f['type']==='password'&&$d[$k]==='')continue;if(!array_key_exists($k,$def['options']))continue;$connection[$k]=$f['type']==='boolean'?($d[$k]?'yes':'no'):$d[$k];}
    if($stored&&$provider==='smtp'&&empty($d['password'])&&($connection['auth']??'no')==='yes'&&($connection['key_store']??'db')!=='wp_config'&&\FluentMail\App\Services\SecretMasker::endpointChanged($connection,$stored))return archpanel2_error('Informe a senha novamente após mudar o servidor, a porta, o usuário ou reduzir a segurança.',422,['password'=>'Confirme a senha para este destino.']);
    if(isset($connection['port'])&&((int)$connection['port']<1||(int)$connection['port']>65535))return archpanel2_error('Porta SMTP inválida.',422,['port'=>'Use uma porta entre 1 e 65535.']);
    if(($connection['key_store']??'db')==='wp_config')foreach(['username','password','api_key','access_key','secret_key']as$k)if(!empty($d[$k]))return archpanel2_error('As credenciais desta conexão são geridas na configuração protegida do servidor.',409);
    try{
        $handler=fluentMail(\FluentMail\App\Services\Mailer\Providers\Factory::class)->make($provider);
        $handler->validateBasicInformation($connection);$handler->validateProviderInformation($connection);$handler->checkConnection($connection);
        $data=['connection'=>$connection,'connection_key'=>$id??'','valid_senders'=>$handler->getValidSenders($connection)];
        $data=apply_filters('fluentmail_saving_connection_data',$data,$provider);$m->store($data);
    }catch(\Throwable $e){return archpanel2_error('O provedor recusou a configuração. Confira o remetente, as credenciais e a conectividade.',422);}
    return $id?true:$m->generateUniqueKey($connection['sender_email']);
}
archpanel2_resource(['id'=>'smtp-gerenciar','label'=>'SMTP: gerenciar conexões','singular'=>'Conexão SMTP','module'=>'E-mails da loja','icon'=>'plug','order'=>49,'caps'=>array_fill_keys(['list','create','update','delete'],'manage_options'),
    'help'=>'Configura e valida provedores pelos serviços do FluentSMTP. Salvar verifica a conexão; não envia e-mail. OAuth continua no fluxo oficial. A configuração em wp-config permanece protegida.',
    'columns'=>[['key'=>'title','label'=>'Conexão'],['key'=>'provider','label'=>'Provedor'],['key'=>'sender','label'=>'Remetente']],
    'list'=>static function($q){$rows=[];foreach(ap2_smtp_model()->getConnections()as$k=>$c){$p=$c['provider_settings'];if($q['search']!==''&&stripos($c['title'].' '.$p['sender_email'],$q['search'])===false)continue;$rows[]=['id'=>$k,'title'=>wp_strip_all_tags($c['title']),'provider'=>$p['provider'],'sender'=>$p['sender_email']];}return ['items'=>array_slice($rows,($q['page']-1)*$q['per_page'],$q['per_page']),'total'=>count($rows)];},
    'fields'=>static fn($id)=>ap2_smtp_fields($id),'defaults'=>['provider'=>'smtp','auth'=>true,'auto_tls'=>true,'encryption'=>'tls','port'=>'587','force_from_email'=>true,'return_path'=>true],
    'get'=>static fn($id)=>ap2_smtp_values($id),'create'=>static fn($d)=>ap2_smtp_save($d),'update'=>static fn($id,$d)=>ap2_smtp_save($d,$id),
    'delete'=>static function($id){$m=ap2_smtp_model();if(!isset($m->getConnections()[$id]))return archpanel2_error('Conexão não encontrada.',404);$misc=$m->getMisc();if(in_array($id,[$misc['default_connection']??'',$misc['fallback_connection']??''],true))return archpanel2_error('Troque a conexão padrão e a alternativa antes de excluir.',409);$m->delete($id);return true;},
]);
archpanel2_settings(['id'=>'smtp-roteamento','label'=>'SMTP: roteamento de envio','module'=>'E-mails da loja','icon'=>'plug','order'=>50,'cap'=>'manage_options',
    'help'=>'Escolhe as conexões padrão e alternativa existentes. Não altera consentimentos, filas ou automações.',
    'fields'=>static function(){$opts=[''=>'Nenhuma'];foreach(ap2_smtp_model()->getConnections()as$k=>$c)$opts[$k]=$c['title'].' · '.$c['provider_settings']['sender_email'];return [['key'=>'default_connection','label'=>'Conexão padrão','type'=>'select','options'=>archpanel2_options($opts)],['key'=>'fallback_connection','label'=>'Conexão alternativa','type'=>'select','options'=>archpanel2_options($opts)]];},
    'load'=>static fn()=>array_intersect_key(ap2_smtp_model()->getMisc(),array_flip(['default_connection','fallback_connection'])),
    'save'=>static function($d){if($d['default_connection']!==''&&$d['default_connection']===$d['fallback_connection'])return archpanel2_error('Escolha conexões diferentes para padrão e alternativa.',422);$m=ap2_smtp_model();$misc=$m->getMisc();$m->updateMiscSettings(array_replace($misc,$d));return true;},
]);
