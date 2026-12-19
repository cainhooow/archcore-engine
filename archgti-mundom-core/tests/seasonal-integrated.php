<?php
// MUNDO-178: aceite integrado em WordPress real (laboratório). Agenda real por relógio, HTML servido, retorno ao tema anterior e revisão.
require "/var/www/html/wp-load.php";
use ArchGTi\MundoM\Core\Seasonal\{Themes,Schedule,State,Frontend};
$fail=0; function t($n,$c){global $fail; if(!$c)$fail++; echo ($c?'ok   ':'FAIL ').$n."\n";}
$page=function(){ return (string)@file_get_contents(home_url('/').'?qa='.uniqid()); };
$seen=function(string $name) use($page){ return str_contains($page(),'aria-label="Campanha: '.$name.'"'); };
$th=new Themes(); $saved=[get_option(Themes::OPT),get_option('archcore_season_state')]; delete_option(Themes::OPT); State::put(['next'=>0,'active'=>'','mode'=>'none']+State::get());
$body=wp_insert_post(['post_type'=>'page','post_status'=>'publish','post_title'=>'qa-body','post_content'=>'qa']); $prevRoutes=\ArchGTi\MundoM\Core\Layout\Router::routes(); \ArchGTi\MundoM\Core\Layout\Router::saveRoutes(['home'=>['on'=>1,'body'=>$body]]);
$a=$th->create('natal','QA Natal'); $b=$th->create('verao','QA Verao'); $th->publish($a['id']); $th->publish($b['id']);
$now=time(); $end=(int)(ceil($now/60)*60)+60;
$th->schedule($a['id'],['start'=>Schedule::fmt($now-3600),'end'=>Schedule::fmt($now+3600),'priority'=>1],true);
$th->schedule($b['id'],['start'=>Schedule::fmt($now-60),'end'=>Schedule::fmt($end),'priority'=>2],true);
Schedule::tick(null,true);
t('ativação agendada: tema de maior prioridade no ar',State::get()['active']===$b['id'] && $seen('QA Verao'));
while(time()<=$end+2) sleep(3);
$html=$page(); wp_cache_flush();
t('expiração pelo relógio: volta ao tema anterior',State::get()['active']===$a['id'] && $seen('QA Natal') && !$seen('QA Verao'));
$th->saveDraft($a['id'],['name'=>'QA Natal v2']); $th->publish($a['id'],'v2'); t('revisão publicada no ar',$seen('QA Natal v2'));
t('rollback restaura a revisão anterior no ar',$th->rollback($a['id'],0)===true && $seen('QA Natal') && !$seen('QA Natal v2'));
Schedule::tick(time()+7200,true); t('sem janela vigente volta ao normal',State::get()['active']==='' && !str_contains($page(),'class="acs-band"'));
\ArchGTi\MundoM\Core\Layout\Router::saveRoutes($prevRoutes); wp_delete_post($body,true); update_option(Themes::OPT,$saved[0]?:[],false); if($saved[1]) update_option('archcore_season_state',$saved[1]);
exit($fail?1:0);
