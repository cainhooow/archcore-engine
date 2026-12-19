<?php
/**
 * Integration contracts. Execute via wp eval-file ONLY on the private, isolated lab.
 * Does not call checkout/order/payment endpoints or access production.
 */
if (!defined('WP_CLI') || !WP_CLI || wp_parse_url(home_url(),PHP_URL_HOST)!=='127.0.0.1') throw new RuntimeException('Isolated localhost staging required.');
$core=archgti_mundom();$settings=$core->config();$repo=$settings->repository();$original=$settings->state();$admin=get_current_user_id();wp_set_current_user(1);$results=[];$subject=0;
$check=static function($label,$condition)use(&$results){if(!$condition)throw new RuntimeException('FAILED: '.$label);$results[]=$label;};
$error=static fn($r,$code=null)=>is_wp_error($r)&&($code===null||$r->get_error_code()===$code);
try {
    foreach([
        ['unknown key',['not.registered'=>'x']],
        ['CSS injection',['dark.primary'=>'red;body{display:none}']],
        ['HTML injection',['dark.primary'=>'</style><script>alert(1)</script>']],
        ['out of range',['button.radius'=>500]],
        ['wrong number type',['button.radius'=>'18']],
        ['array as enum',['font.family'=>['system']]],
        ['wrong boolean type',['theme.remember'=>1]],
        ['list not configuration',['x']],
        ['non finite number',['font.size'=>NAN]],
    ] as [$label,$input])$check('reject '.$label,$error($core->schema()->validate($input)));
    $check('compatibility proxy names match WP Dark Mode',str_contains(\ArchGTi\MundoM\Core\Theme\Compatibility::css($core->schema()),'--wp-dark-mode-bg--ag-field:var(--ag-field)'));
    $check('defaults pass contrast',$settings->inspect($original['config'])['valid']);
    $nativePreview=$original['config'];$nativePreview['theme.engine']='native';$preview=new \ArchGTi\MundoM\Core\Admin\Preview($core);$check('native preview includes the same scoped theme bindings',str_contains($preview->document($nativePreview),'ag-preview-state-normal ag-native-theme'));
    $bad=$original['config'];$bad['dark.text']=$bad['dark.surface-start'];
    $draft=$settings->saveDraft($bad,$original['revision']);$check('invalid contrast can remain draft',!is_wp_error($draft));
    $check('contrast blocks publication',$error($settings->publish($original['revision'],$draft['version']),'ag_validation'));
    $check('rejected publish preserves pointer',$repo->state()['revision']===$original['revision']);
    $check('stale base blocks save',$error($settings->saveDraft($original['config'],$original['revision']-1),'ag_stale_revision'));
    $draft=$settings->saveDraft($original['config'],$original['revision']);
    $check('tampered draft hash blocks publish',$error($settings->publish($original['revision'],str_repeat('0',64)),'ag_stale_draft'));
    $lock=$repo->lock();$check('one publisher lock',is_string($lock)&&$error($repo->lock(),'ag_publish_busy'));$repo->unlock('wrong-owner');
    $check('wrong owner cannot release lock',$error($repo->lock(),'ag_publish_busy'));$repo->unlock($lock);
    $reg=new \ArchGTi\MundoM\Core\Config\Registry();$reg->group('extension','Extensão');
    $reg->register('extension.size',['type'=>'number','default'=>22,'min'=>0,'max'=>40,'group'=>'extension','css'=>'--ag-extension-size','unit'=>'px']);
    $check('independent schema extension',$reg->validate(['extension.size'=>30])['extension.size']===30);
    $check('extension default migration',$reg->validate([])['extension.size']===22);
    $compiler=new \ArchGTi\MundoM\Core\Assets\Compiler($reg);
    $check('extension token compiler',str_contains($compiler->css(['extension.size'=>30]),'--ag-extension-size:30px'));
    $reg->register('extension.bad',['type'=>'enum','default'=>'safe','choices'=>['safe'=>'Safe'],'group'=>'extension','css'=>'--ag-extension-bad','serialize'=>static fn()=>'}body{display:none']);
    try{$compiler->css($reg->defaults());$blocked=false;}catch(Throwable $e){$blocked=true;}$check('serializer cannot escape CSS',$blocked);
    $graph=new \ArchGTi\MundoM\Core\Assets\Manager($settings);
    $graph->register('a',['src'=>'a.css','dependencies'=>['b']]);$graph->register('b',['src'=>'b.css','dependencies'=>['a']]);
    $check('dependency cycle blocks enqueue',!$graph->enqueue('a')&&count($graph->problems())>0);
    $check('unknown asset does not enqueue',!$graph->enqueue('unregistered'));
    $html=$core->ui()->render('button',['href'=>'javascript:alert(1)','text'=>'<script>bad()</script>','attributes'=>['onclick'=>'bad()','data-safe'=>'"><script>bad()</script>']]);
    $check('button escapes text and attributes',!str_contains($html,'<script>')&&!str_contains($html,'onclick=')&&!str_contains($html,'href="javascript:'));
    $html=$core->ui()->render('card',['content'=>'<img src=x onerror="bad()"><script>bad()</script>']);
    $check('rich content strips executable markup',!str_contains($html,'onerror=')&&!str_contains($html,'<script>'));
    do_action('rest_api_init');
    wp_set_current_user(0);
    foreach(['/state','/export','/history','/diagnostics'] as $path){$response=rest_do_request(new WP_REST_Request('GET','/archgti-mundom/v1'.$path));$check('anonymous denied '.$path,$response->get_status()===401);}
    $subject=wp_insert_user(['user_login'=>'ag_security_'.wp_generate_password(6,false),'user_pass'=>wp_generate_password(32,true),'role'=>'subscriber']);
    $check('isolated subscriber fixture',!is_wp_error($subject));wp_set_current_user($subject);
    foreach([['GET','/export'],['POST','/draft'],['POST','/publish'],['POST','/import'],['POST','/restore']] as [$method,$path]){$r=rest_do_request(new WP_REST_Request($method,'/archgti-mundom/v1'.$path));$check('subscriber denied '.$path,$r->get_status()===403);}
    wp_set_current_user(1);
    $r=new WP_REST_Request('POST','/archgti-mundom/v1/import');$r->set_body_params(['document'=>['format'=>'archgti-mundom-configuration','schema_version'=>99,'config'=>[]],'base_revision'=>$repo->state()['revision']]);$check('unknown import schema rejected',rest_do_request($r)->get_status()===422);
    $r=new WP_REST_Request('POST','/archgti-mundom/v1/import');$r->set_body(str_repeat('x',131073));$check('oversized import rejected',rest_do_request($r)->get_status()===413);
    $active=get_option('active_plugins');update_option('active_plugins',array_merge($active,['wp-dark-mode/plugin.php']));
    try{$native=$original['config'];$native['theme.engine']='native';$draft=$settings->saveDraft($native,$repo->state()['revision']);$check('second theme engine blocked',$error($settings->publish($repo->state()['revision'],$draft['version']),'ag_theme_conflict'));}finally{update_option('active_plugins',$active);}
    $draft=$settings->saveDraft($original['config'],$repo->state()['revision']);
    $uploadFilter=static function($d){$d['basedir']='/proc/archgti-write-rejection';return $d;};add_filter('upload_dir',$uploadFilter);
    set_error_handler(static fn()=>true);try{$r=$settings->publish($repo->state()['revision'],$draft['version']);}finally{restore_error_handler();remove_filter('upload_dir',$uploadFilter);}
    $check('failed asset write blocks publication',$error($r));$check('failed asset preserves pointer',$repo->state()['revision']===$original['revision']);
    $changed=$original['config'];$changed['button.radius']=$original['config']['button.radius']===17?18:17;$draft=$settings->saveDraft($changed,$original['revision']);$new=$settings->publish($original['revision'],$draft['version']);
    $check('publish advances immutable revision',!is_wp_error($new)&&$new['revision']!==$original['revision']);
    $check('old revision remains reconstructable',$repo->revision($original['revision'])['config']['button.radius']===$original['config']['button.radius']);
    $check('published CSS content matches hash',hash_file('sha256',wp_upload_dir()['basedir'].'/archgti-mundom-core/tokens-'.$new['asset']['hash'].'.css')===$new['asset']['hash']);
    $receipt=get_option('archgti_mundom_last_invalidation');
    $validConsumers=require WP_PLUGIN_DIR.'/archgti-mundom-core/tests/consumers.php';
    $profile=$args[0]??'legacy';
    $entries=$core->integrations()->entries();
    $check('cache invalidation scoped to consumers',$validConsumers($profile,$entries,$receipt,$new['revision']));
    $first=array_key_first($entries);
    $missing=$entries;unset($missing[$first]);
    $check('reject missing registration',!$validConsumers($profile,$missing,$receipt,$new['revision']));
    $check('reject unexpected registration',!$validConsumers($profile,$entries+['unknown'=>$entries[$first]],$receipt,$new['revision']));
    foreach(['compatible'=>false,'settings'=>['*'],'urls'=>null,'active'=>false] as $key=>$value){
        $invalid=$entries;$invalid[$first][$key]=$value;
        $check('reject invalid '.$key,!$validConsumers($profile,$invalid,$receipt,$new['revision']));
    }
    $ids=$receipt['integrations'];
    foreach(['missing'=>array_slice($ids,1),'extra'=>[...$ids,'unknown'],'duplicate'=>[...$ids,$first],
             'substitution'=>['unknown',...array_slice($ids,1)]] as $case=>$badIds){
        $check('reject '.$case.' receipt',!$validConsumers($profile,$entries,['integrations'=>$badIds]+$receipt,$new['revision']));
    }
    $check('reject stale receipt',!$validConsumers($profile,$entries,$receipt,$original['revision']));
    $restored=$settings->restore($original['revision'],$new['revision']);
    $check('rollback creates a new revision',!is_wp_error($restored)&&$restored['revision']!==$new['revision']&&$restored['revision']!==$original['revision']&&$restored['config']===$original['config']);
    $throw=static function(){throw new RuntimeException('test notification failure');};add_action('archgti_mundom/config_published',$throw,99);
    try{$draft=$settings->saveDraft($original['config'],$repo->state()['revision']);$r=$settings->publish($repo->state()['revision'],$draft['version']);}finally{remove_action('archgti_mundom/config_published',$throw,99);}
    $check('post-commit callback failure does not report lost publish',!is_wp_error($r)&&!empty($r['warnings'])&&$repo->state()['revision']===$r['revision']);
    echo wp_json_encode(['passed'=>count($results),'checks'=>$results],JSON_PRETTY_PRINT).PHP_EOL;
}finally{
    wp_set_current_user(1);
    $current=$repo->state();
    if($current['config']!==$original['config'])$settings->restore($original['revision'],$current['revision']);
    $settings->saveDraft($original['config'],$repo->state()['revision']);
    if($subject&&!is_wp_error($subject)){require_once ABSPATH.'wp-admin/includes/user.php';wp_delete_user($subject);}
    wp_set_current_user($admin);
}
