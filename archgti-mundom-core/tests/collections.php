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
exit($failed?1:0);
