<?php
define('ABSPATH','/');
$options=[];
function get_option($key,$default=[]){global $options;return $options[$key]??$default;}
function update_option($key,$value,$autoload=false){global $options;$options[$key]=$value;return true;}
function sanitize_text_field($value){return trim(strip_tags($value));}
function wp_timezone(){return new DateTimeZone('America/Sao_Paulo');}
function do_action(...$args){}
function absint($value){return abs((int)$value);}
class WP_Error{public function __construct(public string $code='',public string $message='',public array $data=[]) {}}
require __DIR__.'/../src/Layout/Commerce.php';
require __DIR__.'/../src/Layout/Collections.php';
use ArchGTi\MundoM\Core\Layout\Collections;
$failed=0;
function check($label,$ok){global $failed;echo ($ok?'PASS ':'FAIL ').$label."\n";if(!$ok)$failed++;}
update_option('archcore_vitrine',['products'=>[99],'scheduled'=>[]]);
check('coleção padrão preserva legado',Collections::ids('default')===[99]);
$input=['schema'=>1,'collections'=>[
    ['slug'=>'home','title'=>'Home','products'=>[12,11,12], 'campaign'=>['products'=>[15,16],'start'=>'2026-12-10T10:00','end'=>'2026-12-11T10:00']],
    ['slug'=>'looks','title'=>'Looks','products'=>[21,22]],
]];
$saved=Collections::replace($input);
check('salva duas coleções',is_array($saved)&&count(Collections::all())===2);
check('gravação mantém seleção legada',get_option('archcore_vitrine')['products']===[99]);
check('deduplica IDs e mantém ordem',Collections::ids('home',strtotime('2026-12-09T10:00-03:00'))===[12,11]);
check('campanha ativa no início',Collections::ids('home',strtotime('2026-12-10T10:00-03:00'))===[15,16]);
check('campanha termina no limite',Collections::ids('home',strtotime('2026-12-11T10:00-03:00'))===[12,11]);
check('coleção independente',Collections::ids('looks')===[21,22]);
check('slug desconhecido vazio',Collections::ids('unknown')===[]);
$bad=$input;$bad['collections'][]=$bad['collections'][0];
check('slug repetido rejeitado',Collections::replace($bad) instanceof WP_Error);
$bad=$input;$bad['collections'][0]['campaign']['end']='2026-12-10T09:00';
check('fim anterior rejeitado',Collections::replace($bad) instanceof WP_Error);
$bad=$input;$bad['collections'][0]['campaign']['start']='2026-02-30T10:00';
check('data inexistente rejeitada',Collections::replace($bad) instanceof WP_Error);
check('falha preserva seleção salva',Collections::ids('looks')===[21,22]);
$bad=$input;$bad['collections'][0]['title']=['não é texto'];
check('título não textual rejeitado',Collections::replace($bad) instanceof WP_Error);
$bad=$input;$bad['collections'][0]['products']=['999999999999999999999999999'];
check('ID de produto fora da faixa rejeitado',Collections::replace($bad) instanceof WP_Error);
$ext=['schema'=>1,'features'=>Collections::FEATURES,'collections'=>[['slug'=>'fixos','title'=>'Fixos','products'=>[31],'fill'=>'popular'],['slug'=>'novo','title'=>'Novo','products'=>[41],'draft'=>true]]];
check('aceita preenchimento e rascunho',is_array(Collections::replace($ext))&&Collections::find('fixos')['fill']==='popular');
check('rascunho não é entregue à loja',Collections::ids('novo')===[]&&!empty(Collections::find('novo')['draft']));
$bad=$ext;$bad['collections'][0]['fill']='qualquer';
check('preenchimento desconhecido rejeitado',Collections::replace($bad) instanceof WP_Error);
$rep=['schema'=>1,'features'=>Collections::FEATURES,'collections'=>[['slug'=>'sexta','title'=>'Sexta','products'=>[1],'campaign'=>['products'=>[2],'start'=>'2026-12-11T18:00','end'=>'2026-12-12T23:00','repeat'=>'weekly']],
    ['slug'=>'dia31','title'=>'Dia 31','products'=>[1],'campaign'=>['products'=>[3],'start'=>'2026-12-31T09:00','end'=>'2026-12-31T18:00','repeat'=>'monthly']]]];
check('aceita repetição',is_array(Collections::replace($rep)));
$at=static fn($s)=>strtotime($s.'-03:00');
check('repete na semana seguinte no mesmo horário',Collections::ids('sexta',$at('2026-12-18T18:00'))===[2]&&Collections::ids('sexta',$at('2026-12-18T17:59'))===[1]&&Collections::ids('sexta',$at('2026-12-19T23:00'))===[1]);
check('mensal pula meses sem o dia',Collections::ids('dia31',$at('2027-01-31T10:00'))===[3]&&Collections::ids('dia31',$at('2027-03-03T10:00'))===[1]&&Collections::ids('dia31',$at('2027-03-31T10:00'))===[3]);
$bad=$rep;$bad['collections'][0]['campaign']['end']='';
check('repetição sem fim rejeitada',Collections::replace($bad) instanceof WP_Error);
$bad=$rep;$bad['collections'][0]['campaign']['end']='2026-12-20T18:00';
check('duração maior que o intervalo rejeitada',Collections::replace($bad) instanceof WP_Error);
$look=['schema'=>1,'features'=>Collections::FEATURES,'collections'=>[['slug'=>'lk','title'=>'Look','products'=>[1,2],'optional'=>[2],'swaps'=>[9],'cover'=>5,'from'=>'2026-12-01T00:00','until'=>'2026-12-10T00:00']]];
check('aceita peças, capa e período',is_array(Collections::replace($look))&&Collections::find('lk')['cover']===5);
$c=Collections::find('lk');
check('estados do período',Collections::state($c,strtotime('2026-11-30T12:00-03:00'))==='scheduled'&&Collections::state($c,strtotime('2026-12-05T12:00-03:00'))==='active'&&Collections::state($c,strtotime('2026-12-11T12:00-03:00'))==='expired'&&Collections::state(['draft'=>true])==='draft');
check('fora do período nada é entregue',Collections::ids('lk',strtotime('2026-12-11T12:00-03:00'))===[]);
$bad=$look;$bad['collections'][0]['until']='2026-11-01T00:00';
check('fim antes do começo rejeitado',Collections::replace($bad) instanceof WP_Error);
// Gravação antiga (painel sem 'features') não publica o que está oculto.
$hidden=['schema'=>1,'features'=>Collections::FEATURES,'collections'=>[['slug'=>'natal','title'=>'Natal','products'=>[7],'draft'=>true]]];
check('rascunho grava no esquema protegido',is_array(Collections::replace($hidden))&&get_option('archcore_vitrine')['schema']===Collections::GUARDED_SCHEMA);
$before=get_option('archcore_vitrine');
$old=['schema'=>1,'collections'=>[['slug'=>'natal','title'=>'Natal','products'=>[7]]]];
check('gravação antiga sobre rascunho é recusada',Collections::replace($old) instanceof WP_Error);
check('recusa não altera nada',get_option('archcore_vitrine')===$before&&Collections::ids('natal')===[]);
$half=$old;$half['features']=['period'];
check('gravador que não conhece rascunho é recusado',Collections::replace($half) instanceof WP_Error);
$publish=$old;$publish['features']=Collections::FEATURES;
check('painel atual publica de propósito e volta ao esquema 1',is_array(Collections::replace($publish))&&Collections::ids('natal')===[7]&&get_option('archcore_vitrine')['schema']===Collections::SCHEMA);
check('sem conteúdo protegido a gravação antiga continua valendo',is_array(Collections::replace($old)));
// Leitor publicado antes dos períodos (alpha.37, compara o esquema com 1): não mostra nada em vez de mostrar o rascunho.
Collections::replace($hidden);
$legacy=__DIR__.'/../../.codex-work/round6/prod38/archgti-mundom-core/src/Layout/Collections.php';
if(is_file($legacy)){$code=str_replace(['<?php','namespace ArchGTi\\MundoM\\Core\\Layout;',"defined('ABSPATH') || exit;",'final class Collections'],['','','','final class LegacyCollections'],file_get_contents($legacy));
    eval('namespace ArchGTi\\MundoM\\Core\\Layout;'.$code);
    check('alpha.37 real não entrega o rascunho',\ArchGTi\MundoM\Core\Layout\LegacyCollections::ids('natal')===[]&&\ArchGTi\MundoM\Core\Layout\LegacyCollections::all()===[]);}
exit($failed?1:0);
