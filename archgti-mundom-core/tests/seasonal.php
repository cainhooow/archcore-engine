<?php
// php tests/seasonal.php — temas sazonais: paletas, banner de coleção, agenda, precedência, expiração, idempotência, versões.
define('ABSPATH','/');
$O=[];$A=[];$U=1;$EV=[];
function get_option($k,$d=false){global $O;return $O[$k]??$d;}
function update_option($k,$v,$a=null){global $O;$O[$k]=$v;return true;}
function sanitize_text_field($s){return trim(strip_tags((string)$s));}
function sanitize_html_class($s){return preg_replace('/[^A-Za-z0-9_-]/','',(string)$s);}
function esc_url_raw($u,$p=[]){return preg_match('#^(https?):#i',$u)||str_starts_with($u,'/')?$u:'';}
function esc_url($u){return htmlspecialchars((string)$u);}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_html($s){return htmlspecialchars((string)$s);}
function wp_parse_url($u){return parse_url($u);}
function home_url($p=''){return 'https://loja.test'.$p;}
function wp_timezone(){return new DateTimeZone('America/Sao_Paulo');}
function get_current_user_id(){global $U;return $U;}
function do_action($n,...$a){global $A;$A[]=$n;}
function wp_schedule_single_event($t,$h){global $EV;$EV[]=[$t,$h];return true;}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error{function __construct(public $c='',public $m=''){}function get_error_code(){return $this->c;}function get_error_message(){return $this->m;}}
foreach(['Layout/Design','Seasonal/Tokens','Seasonal/Catalog','Seasonal/Contrast','Seasonal/State','Seasonal/Themes','Seasonal/Schedule','Seasonal/Frontend'] as $f)require __DIR__.'/../src/'.$f.'.php';
use ArchGTi\MundoM\Core\Seasonal\{Tokens,Catalog,Contrast,State,Themes,Schedule,Frontend};
$fail=0;function t($n,$ok){global $fail;echo ($ok?'PASS ':'FAIL ').$n."\n";if(!$ok)$fail++;}
$ts=fn($s)=>Schedule::parse($s);
// 1) catálogo e paletas
$all=Catalog::all();
t('Normal + 4 presets + Personalizado',array_keys($all)===['original','natal','ano-novo','black-friday','verao','custom']);
foreach($all as $id=>$p){
  t("$id: contraste AA real (7 tokens x 2 modos)",Contrast::problems($p)===[]);
  if($id!=='original'&&$id!=='custom'){t("$id: identidade completa",count($p['colors']['dark'])===7&&count($p['colors']['light'])===7&&$p['banner']['title']!==''&&$p['banner']['cta']!==''&&isset(Catalog::PATHS[$p['banner']['art']]));}
}
t('Natal = palette.md',$all['natal']['colors']['light']['accent']==='#12604f'&&$all['natal']['colors']['dark']['line']==='#e9bb73');
t('ilustração < 1 KiB e só traço',max(array_map('strlen',Catalog::PATHS))<1024);
t('Normal não altera nada',$all['original']['colors']['dark']===[]&&Frontend::html($all['original'])==='');
// 1b) tokens pelo emissor oficial, componentes em arquivo, efeitos em arquivo
$css0=file_get_contents(dirname(__DIR__).'/assets/frontend/season.css');$js0=file_get_contents(dirname(__DIR__).'/assets/frontend/season-fx.js');
foreach(['natal','ano-novo','black-friday','verao'] as $id){$d=$all[$id];
  foreach(['dark','light'] as $m){$tk=$m==='dark'?Tokens::dark($d):Tokens::light($d);
    t("$id/$m: tokens completos e derivados válidos",count($tk)===15&&isset($tk['--ac-accent2'],$tk['--ac-surface2'],$tk['--ac-accent-rgb'],$tk['--ac-announce-a'])&&preg_match('/^#[0-9a-f]{6}$/',$tk['--ac-accent2'])&&preg_match('/^\d+,\d+,\d+$/',$tk['--ac-accent-rgb']));
    $c=$d['colors'][$m];$ct=fn($x,$y)=>Contrast::ratio($x,$y);
    t("$id/$m: texto sobre a barra de aviso >= 4,5",$ct($tk['--ac-announce-text'],$tk['--ac-announce-a'])>=4.5&&$ct($tk['--ac-announce-text'],$tk['--ac-announce-b'])>=4.5);
    t("$id/$m: acento derivado legível sobre fundo e superfície",$ct($tk['--ac-accent2'],$tk['--ac-bg'])>=3&&$ct('#ffffff',$tk['--ac-accent-fill'])>=4.5);}
  $bh=Frontend::bandHtml($d);t("$id: faixa sem link, ilustração decorativa",str_contains($bh,'role="region"')&&str_contains($bh,'aria-hidden="true"')&&!str_contains($bh,'<a '));
  $k=Frontend::fxKind($d);t("$id: efeito próprio (".$k.")",$k===Catalog::FX[$id]&&str_contains(Frontend::fxHtml($d),'data-fx="'.$k.'"')&&str_contains(Frontend::fxHtml($d),'aria-hidden="true"'));}
t('Normal: sem efeito e sem faixa de tema',Frontend::fxKind($all['original'])==='none'&&Frontend::fxHtml($all['original'])==='');
t('light e dark só diferem no emissor do Design',Tokens::css($all['natal'])!==''&&str_contains(Tokens::css($all['natal']),'html[data-ag-theme="light"]{'));
t('season.css: sem preço/estoque/cupom/frete/pagamento, sem seletor global de produto',!preg_match('/price|stock|coupon|shipping|payment|add_to_cart|\.product\b|woocommerce/i',$css0));
t('season.css: efeito nunca captura clique, some com reduzir movimento e forced-colors',str_contains($css0,'pointer-events:none')&&str_contains($css0,'prefers-reduced-motion:reduce')&&str_contains($css0,'forced-colors:active'));
t('season-fx.js: sem rede, sem eval, pausa oculta e reduz movimento ao vivo',!preg_match('/fetch\(|XMLHttpRequest|eval\(|innerHTML|document\.write/',$js0)&&str_contains($js0,'visibilitychange')&&str_contains($js0,'prefers-reduced-motion'));
t('Design: tokens do tema entram pelos filtros oficiais',str_contains(file_get_contents(dirname(__DIR__).'/src/Layout/Design.php'),"apply_filters('archgti_mundom/design/tokens'"));
// tema criado antes do campo fx (produção): leitura normaliza pelo modelo de origem
update_option('archcore_seasons',['told'=>['id'=>'told','base'=>'natal','rev'=>2,'draft'=>['id'=>'told','name'=>'Natal'],'published'=>['id'=>'told','name'=>'Natal','colors'=>['dark'=>[],'light'=>[]]],'revisions'=>[['doc'=>['id'=>'told','name'=>'v1']]]]]);
$old=Themes::get('told');t('tema antigo ganha o efeito do modelo de origem (natal = neve) em rascunho, publicado e revisões',$old['published']['fx']==='snow'&&$old['draft']['fx']==='snow'&&$old['revisions'][0]['doc']['fx']==='snow'&&Frontend::fxKind($old['published'])==='snow');
update_option('archcore_seasons',['tx'=>['id'=>'tx','base'=>'natal','draft'=>['id'=>'tx','fx'=>'none'],'published'=>['id'=>'tx','fx'=>'none']]]);t('efeito escolhido como nenhum é respeitado',Themes::get('tx')['published']['fx']==='none');
update_option('archcore_seasons',[]);
// enfeite dos cards: neve acumulada só no Natal por padrão, decorativa e abaixo dos controles do card
$cssAll=file_get_contents(dirname(__DIR__).'/assets/frontend/season.css');
t('Natal traz neve acumulada; os demais modelos não enfeitam cards',Frontend::ornamentKind($all['natal'])==='snowcap'&&Frontend::ornamentKind($all['ano-novo'])==='none'&&Frontend::ornamentKind($all['black-friday'])==='none'&&Frontend::ornamentKind($all['verao'])==='none'&&Frontend::ornamentKind($all['original'])==='none');
t('enfeite: CSS decorativo (sem clique, abaixo do coração z-index 2, só dentro da mídia do card)',str_contains($cssAll,'.acs-orn-snowcap .ac-card__media::before{')&&str_contains($cssAll,'pointer-events:none')&&!preg_match('/\.acs-orn-snowcap[^{]*\{[^}]*z-index:\s*([2-9]|\d\d)/',$cssAll)&&str_contains($cssAll,'forced-colors:active'));
update_option('archcore_seasons',['to'=>['id'=>'to','base'=>'natal','draft'=>['id'=>'to'],'published'=>['id'=>'to']]]);t('tema antigo ganha o enfeite do modelo de origem',Themes::get('to')['published']['ornament']==='snowcap');update_option('archcore_seasons',[]);
// chamadas externas ao módulo precisam existir (o Commerce chama Frontend::slot())
$miss=[];foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__).'/src')) as $f){if(!str_ends_with((string)$f,'.php'))continue;
  if(preg_match_all('/Seasonal\\\\(Frontend|Themes|Schedule|State|Tokens|Catalog)::(\w+)\(/',file_get_contents((string)$f),$m,PREG_SET_ORDER))foreach($m as $x){$c='ArchGTi\\MundoM\\Core\\Seasonal\\'.$x[1];if(!method_exists($c,$x[2]))$miss[]=$x[1].'::'.$x[2];}}
t('toda chamada externa ao módulo sazonal existe',$miss===[]);
// 2) banner de coleção
foreach(['natal','ano-novo','black-friday','verao'] as $id){
  t("$id: banner vem desligado (texto só com aprovação)",$all[$id]['banner']['on']===false&&Frontend::html($all[$id])==='');
  $d=$all[$id];$d['banner']['on']=true;$d['banner']['url']='/categoria/x/';$h=Frontend::html($d);
  t("$id: banner com CTA, link real e arte decorativa",str_contains($h,'<a class="acs-cta" href="/categoria/x/"')&&str_contains($h,'aria-hidden="true"')&&str_contains($h,'aria-label="'.$d['banner']['cta'].':'));
  t("$id: banner sem comércio",!preg_match('/price|stock|coupon|shipping|payment|add_to_cart/i',$h));
}
t('banner sem URL mostra só o texto aprovado (sem botão)',($x=Frontend::html(['id'=>'x','name'=>'N','banner'=>['on'=>true,'title'=>'T','text'=>'','cta'=>'','url'=>'','art'=>'none']]))!==''&&!str_contains($x,'acs-cta'));
t('texto escapado',!str_contains(Frontend::html(['id'=>'x','name'=>'<i>N</i>','banner'=>['on'=>true,'title'=>'<b>T</b>','text'=>'','cta'=>'','url'=>'','art'=>'none']]),'<b>T'));
// 3) temas: criar, editar, sanitizar, publicar, rollback, reset, duplicar, versões
$th=new Themes();$n=$th->create('natal');$id=$n['id'];
t('criar a partir do preset',!is_wp_error($n)&&$n['draft']['name']==='Natal'&&$n['rev']===1);
$d=$th->saveDraft($id,['name'=>'Natal 2026','colors'=>['dark'=>['accent'=>'#00ff00','bg'=>'zzz']],'banner'=>['title'=>'<b>Oi</b>','url'=>'https://evil.test/x','art'=>'evil']]);
t('sanitiza (cor, URL externa, arte)',$d['name']==='Natal 2026'&&$d['colors']['dark']['accent']==='#00ff00'&&$d['colors']['dark']['bg']==='#08171a'&&$d['banner']['title']==='Oi'&&$d['banner']['url']===''&&$d['banner']['art']==='natal');
$d=$th->saveDraft($id,['banner'=>['url'=>'https://loja.test/categoria/natal/']]);t('URL da própria loja aceita',$d['banner']['url']==='https://loja.test/categoria/natal/');
t('rascunho não vai ao ar',Themes::get($id)['published']===null&&Frontend::active()===null);
$rev=Themes::get($id)['rev'];
t('escrita antiga (stale) recusada',is_wp_error($th->saveDraft($id,['name'=>'X'],$rev-1))&&$th->saveDraft($id,['name'=>'Natal 2026'],$rev)['name']==='Natal 2026');
$th->saveDraft($id,['colors'=>['light'=>['text'=>'#c0c0c0']]]);
$e=$th->publish($id);t('contraste ruim bloqueia publicar',is_wp_error($e)&&$e->get_error_code()==='season_contrast');
$th->reset($id);t('reset volta ao preset (e não publica)',Themes::get($id)['draft']['colors']['light']['text']==='#101d26'&&Themes::get($id)['published']===null);
t('publicar',$th->publish($id,'v1')===true);
$th->saveDraft($id,['name'=>'Natal v2']);$th->publish($id,'v2');
t('revisão guardada',count(Themes::get($id)['revisions'])===1);
$th->rollback($id,0);t('rollback',Themes::get($id)['published']['name']==='Natal 2026');
$dup=$th->create($id);t('duplicar com ID novo',$dup['id']!==$id&&str_contains($dup['draft']['name'],'cópia'));
// 4) simulação do handoff: A 10–12 p1, B 11–11:30 p2
$a=$th->create('natal','A');$b=$th->create('verao','B');$c=$th->create('black-friday','C');
foreach([$a,$b,$c] as $x)$th->publish($x['id']);
$A_=$a['id'];$B_=$b['id'];$C_=$c['id'];
$th->schedule($A_,['start'=>'2026-12-20T10:00','end'=>'2026-12-20T12:00','priority'=>1],true);
$th->schedule($B_,['start'=>'2026-12-20T11:00','end'=>'2026-12-20T11:30','priority'=>2],true);
$r=fn($h)=>Schedule::resolve($ts("2026-12-20T$h"));$nm=fn($i)=>$i===''?'Normal':($i===$A_?'A':($i===$B_?'B':'C'));
t('09:59 Normal / 10:00 A / 11:00 B / 11:30 A / 12:00 Normal',[$nm($r('09:59')),$nm($r('10:00')),$nm($r('11:00')),$nm($r('11:30')),$nm($r('12:00'))]===['Normal','A','B','A','Normal']);
t('fuso do site -> UTC',Schedule::parse('2026-12-20T10:00')===(new DateTimeImmutable('2026-12-20 13:00:00 UTC'))->getTimestamp());
t('data inválida/ambígua recusada',Schedule::parse('2026-13-40T10:00')===null&&Schedule::parse('x')===null);
t('janela meio-aberta: fim exclusivo',$nm($r('11:29'))==='B'&&$nm($r('11:30'))==='A');
// manual C às 11:05, desativa 11:10 => restaura B
State::put(['next'=>0]+State::get());Schedule::tick($ts('2026-12-20T10:30'),true);
t('tick 10:30 = A',$nm(State::get()['active'])==='A');
// manual usa time() real; simulamos gravando o estado manual no passado
Schedule::activate($C_,7);$s=State::get();t('manual ativo',$s['mode']==='manual'&&$nm($s['active'])==='C');
t('agenda não derruba manual',Schedule::tick($ts('2026-12-20T11:05'),true)===false&&$nm(State::get()['active'])==='C');
$s=State::get();$s['next']=0;State::put($s);
// limpar manual às 11:10 (resolve com o relógio simulado)
$s=State::get();$s['mode']='schedule';$s['active']=Schedule::resolve($ts('2026-12-20T11:10'));State::put($s);
t('limpar manual restaura B',$nm(State::get()['active'])==='B');
// job expirado de B rodando depois das 12 deixa Normal
$s=State::get();$s['next']=0;State::put($s);
t('job de B após 12:00 deixa Normal',Schedule::tick($ts('2026-12-20T12:05'),true)===true&&State::get()['active']==='');
t('job obsoleto repetido é inócuo',Schedule::tick($ts('2026-12-20T12:06'),true)===false&&State::get()['active']==='');
// manual com fim
Schedule::activate($C_,7,time()+60);t('manual com fim agendado',State::get()['manual_end']>0&&State::get()['next']===State::get()['manual_end']);
$s=State::get();$s['manual_end']=time()-1;$s['next']=0;State::put($s);
t('manual expira sozinho',Schedule::tick(time(),true)===true&&State::get()['active']==='');
t('virada agendada no cron',count($GLOBALS['EV'])>0&&$GLOBALS['EV'][0][1]==='archgti_mundom_season_tick');
// idempotência
$A=[];State::put(['next'=>0]+State::get());Schedule::tick($ts('2026-12-20T10:30'),true);Schedule::tick($ts('2026-12-20T10:40'),true);
t('mudança uma só vez (1 invalidação)',count(array_filter($A,fn($x)=>$x==='archgti_mundom/season_changed'))===1);
// 5) autorização do lojista
$un=$th->create('verao','U');$th->publish($un['id']);$th->schedule($un['id'],['start'=>'2026-12-20T10:00','end'=>'2026-12-20T12:00','priority'=>99],false);
t('sem autorização nunca ativa sozinho',Schedule::resolve($ts('2026-12-20T10:30'))===$A_);
$np=$th->create('black-friday','NP');$x=$th->schedule($np['id'],['start'=>'2026-11-20T00:00','end'=>'2026-11-30T00:00'],true);
t('agendar exige publicar',is_wp_error($x)&&$x->get_error_code()==='season_unpub');
t('fim antes do início recusado',is_wp_error($th->schedule($A_,['start'=>'2026-12-10T00:00','end'=>'2026-12-09T00:00'],true)));
t('não ativa rascunho',is_wp_error(Schedule::activate($np['id'],7)));
$ac=State::get()['active'];t('não remove tema ativo',$ac===''||is_wp_error($th->delete($ac)));
echo $fail?"\n$fail FALHAS\n":"\nOK\n";exit($fail?1:0);
