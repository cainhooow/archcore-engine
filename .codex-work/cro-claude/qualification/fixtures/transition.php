<?php
if(!defined('WP_CLI') || home_url()!=='http://127.0.0.1')throw new RuntimeException('lab only');
wp_set_current_user(1);
$core=archgti_mundom();$s=$core->config();$repo=$s->repository();
$check=static function($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";};
$custom=['account.width'=>744,'commerce.width'=>1250,'catalog.card-padding'=>19,'dialogs.mobile-radius'=>31];
$step=$args[0];$before=$s->state();
if($step==='seed'){
    $draft=$s->saveDraft(['button.radius'=>17]+$custom+$before['config'],$before['revision']);
    $seed=$s->publish($before['revision'],$draft['version']);
    $check(!is_wp_error($seed)&&array_intersect_key($custom,$seed['config'])===$custom&&!array_diff_assoc($custom,$seed['config']),'custom persisted values');
    update_option('final231_source',[$seed['revision'],$repo->revision($seed['revision'])],false);
    return;
}
[$id,$source]=get_option('final231_source');
$check($repo->revision($id)===$source,'immutable original');
$expected=$source['config'];
if($step==='shrink'){
    $check(is_wp_error($s->inspect($expected)),'external unknown fields still rejected');
    $expected=array_diff_key($expected,$custom,['account.card-padding'=>1,'account.card-radius'=>1,'commerce.card-padding'=>1,'commerce.card-radius'=>1,'catalog.mobile-card-radius'=>1,'catalog.mobile-card-padding'=>1]);
    $check($before['config']===$expected,'persistent schema projection');
    $check(is_wp_error($s->restore($id,$before['revision']-1))&&$repo->state()['revision']===$before['revision'],'stale rollback blocked');
}
if($step==='grow'){
    $small=get_option('final231_small');
    $defaults=$core->schema()->defaults();
    $check(array_intersect_key($before['config'],$custom)===array_intersect_key($defaults,$custom),'new fields use defaults');
    $r=$s->restore($small,$before['revision']);
    $check(!is_wp_error($r)&&$r['config']===$before['config'],'small revision restores under expanded schema');
    $before=$r;
}
if($step!=='verify'){
    $r=$s->restore($id,$before['revision']);
    $check(!is_wp_error($r)&&$r['revision']!==$before['revision']&&$r['revision']!==$id&&$r['config']===$expected,'exact restore '.$step);
    if($step==='shrink')update_option('final231_small',$r['revision'],false);
}
$state=$repo->state();
$check($state['config']===$expected&&$s->all()===$expected&&$repo->revision($id)===$source,'pointer and immutable history '.$step);
$check(hash_file('sha256',wp_upload_dir()['basedir'].'/archgti-mundom-core/tokens-'.$state['asset']['hash'].'.css')===$state['asset']['hash'],'compiled CSS');
