<?php
// php tests/layout.php — testes do motor de layout com stubs mínimos do WordPress.
define('ABSPATH','/');
$M=[];$P=[];
function sanitize_text_field($s){return trim(strip_tags((string)$s));}
function sanitize_textarea_field($s){return trim(strip_tags((string)$s));}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);}
function esc_url($s){return esc_attr($s);}
function esc_url_raw($u,$p=[]){return preg_match('#^('.implode('|',$p).'):#i',$u)||str_starts_with($u,'/')?$u:'';}
function wp_kses($h,$a){$h=preg_replace('#<(script|style|iframe|form)\b.*?</\1>#is','',$h);$h=preg_replace('/\son\w+="[^"]*"/i','',$h);return $h;}
function wp_json_encode($v){return json_encode($v,JSON_UNESCAPED_UNICODE);}
function wp_slash($v){return $v;}
function is_user_logged_in(){return false;}
function wp_get_attachment_image($i,$s,$x,$a){return '<img src="/m/'.$i.'" loading="'.$a['loading'].'" class="'.$a['class'].'">';}
function get_post_meta($i,$k,$s=false){global $M;return $M[$i][$k]??'';}
function update_post_meta($i,$k,$v){global $M;$M[$i][$k]=$v;}
function wp_insert_post($a,$e=false){global $P;$id=count($P)+1;$P[$id]=$a;return $id;}
function get_the_title($i){global $P;return $P[$i]['post_title'];}
function get_post_type($i){global $P;return $P[$i]['post_type']??null;}
function get_post_status($i){global $P;return $P[$i]['post_status']??null;}
function get_current_user_id(){return 1;}
function do_action(...$a){}
function is_wp_error($v){return $v instanceof WP_Error;}
class WP_Error{function __construct(public $c='',public $m=''){}function get_error_code(){return $this->c;}function get_error_message(){return $this->m;}}
foreach(['Style','Registry','Schema','Renderer','Components','Store'] as $c)require __DIR__.'/../src/Layout/'.$c.'.php';
use ArchGTi\MundoM\Core\Layout\{Registry,Schema,Renderer,Components,Store};
$fail=0;function t($n,$ok){global $fail;echo ($ok?'PASS ':'FAIL ').$n."\n";if(!$ok)$fail++;}
$r=new Registry();Components::register($r);
$r->source('wc.product.title',fn()=>'Tênis X');$r->source('wc.in_stock',fn()=>false);
$s=new Schema($r);$rd=new Renderer($r);
$doc=fn($root)=>['schema'=>1,'kind'=>'page','root'=>$root];
$ok=$doc(['type'=>'container','props'=>['tag'=>'main','surface'=>'cement-l'],'children'=>[
 ['type'=>'heading','props'=>['text'=>'Olá <b>mundo</b>','level'=>1]],
 ['type'=>'grid','props'=>['cols'=>3],'responsive'=>['mobile'=>['cols'=>1]],'children'=>[['type'=>'button','props'=>['text'=>'Ver','href'=>'https://a.com/x']]]]]]);
$c=$s->clean($ok);t('documento válido',$c!==null);
$html=$rd->render($c);t('HTML semântico e escapado',str_contains($html,'<main')&&str_contains($html,'<h1')&&!str_contains($html,'<b>'));
t('responsivo mobile',str_contains($html,'data-cols-m="1"'));
t('assets só dos componentes usados',$rd->assets()===['ac-layout']);
t('componente desconhecido',$s->clean($doc(['type'=>'script','props'=>[]]))===null);
t('prop desconhecida (onclick)',$s->clean($doc(['type'=>'heading','props'=>['onclick'=>'x']]))===null);
t('javascript: recusado',$s->clean($doc(['type'=>'button','props'=>['href'=>'javascript:alert(1)']]))===null);
t('data: recusado',$s->clean($doc(['type'=>'button','props'=>['href'=>'data:text/html,x']]))===null);
$x=$s->clean($doc(['type'=>'text','props'=>['html'=>'<p>ok</p><script>alert(1)</script><a href="/" onclick="x()">a</a>']]));
$h=$rd->render($x);t('rich sem script/eventos',!str_contains($h,'script')&&!str_contains($h,'onclick'));
t('filhos em não-container',$s->clean($doc(['type'=>'heading','props'=>[],'children'=>[['type'=>'text']]]))===null);
t('enum inválido',$s->clean($doc(['type'=>'container','props'=>['surface'=>'red;x']]))===null);
t('responsivo só em props responsivas',$s->clean($doc(['type'=>'heading','props'=>[],'responsive'=>['mobile'=>['text'=>'x']]]))===null);
$deep=['type'=>'container'];$n=&$deep;for($i=0;$i<15;$i++){$n['children']=[['type'=>'container']];$n=&$n['children'][0];}unset($n);
t('profundidade limitada',$s->clean($doc($deep))===null);
$wide=['type'=>'container','children'=>array_fill(0,401,['type'=>'spacer'])];
t('limite de nós',$s->clean($doc($wide))===null);
t('IDs repetidos entre componentes recusados',$s->clean($doc(['id'=>'root','type'=>'container','children'=>[['id'=>'same','type'=>'heading'],['id'=>'same','type'=>'heading']]]))===null);
t('schema futuro recusado',$s->clean(['schema'=>2,'kind'=>'page','root'=>['type'=>'container']])===null);
$b=$s->clean($doc(['type'=>'heading','props'=>['text'=>'fallback'],'bind'=>['text'=>'wc.product.title']]));
t('vínculo dinâmico resolvido pelo serviço dono',str_contains($rd->render($b),'Tênis X'));
t('vínculo para fonte inexistente',$s->clean($doc(['type'=>'heading','bind'=>['text'=>'sys.exec']]))===null);
$cd=$s->clean($doc(['type'=>'container','children'=>[['type'=>'heading','props'=>['text'=>'A'],'when'=>['op'=>'in_stock']],['type'=>'heading','props'=>['text'=>'B'],'when'=>['op'=>'logged_out']]]]));
$h=$rd->render($cd);t('renderização condicional',!str_contains($h,'>A<')&&str_contains($h,'>B<'));
t('condição inválida',$s->clean($doc(['type'=>'container','when'=>['op'=>'php']]))===null);
// store
$st=new Store($s);$id=$st->create('Home','page',$ok);t('criar',is_int($id));
$legacy=$st->create('x','template',$ok);
t('tipo de modelo legado pode diferir do documento',is_int($legacy));
t('modelo legado aceita salvar o mesmo tipo de documento',!is_wp_error($st->saveDraft($legacy,$ok)));
t('criar inválido',is_wp_error($st->create('x','page',$doc(['type'=>'nope']))));
t('rascunho em ID alheio recusado sem gravar metadados',is_wp_error($st->saveDraft(999,$ok))&&!isset($M[999]));
$P[$id]['post_status']='trash';t('modelo na lixeira não pode ser publicado',is_wp_error($st->publish($id)));$P[$id]['post_status']='publish';
t('publicação em ID alheio recusada',is_wp_error($st->publish(999)));
$wrong=$ok;$wrong['kind']='section';
t('troca de tipo em rascunho recusada',is_wp_error($st->saveDraft($id,$wrong))&&$st->draft($id)['kind']==='page');
$st->publish($id,'v1');$d2=$ok;$d2['root']['props']['surface']='ink';$st->saveDraft($id,$d2);$st->publish($id,'v2');
t('publicado = v2',$st->published($id)['root']['props']['surface']==='ink');
t('revisão guardada',count($st->revisions($id))===1);
$st->rollback($id,0);t('rollback restaura v1',$st->published($id)['root']['props']['surface']==='cement-l');
$pk=$st->export($id);t('export com hash',strlen($pk['sha256'])===64);
t('import ok',is_int($st->import($pk)));
$pk['document']['root']['props']['surface']='white';t('import adulterado recusado',is_wp_error($st->import($pk)));
// Contrato Studio st_*: validação na escrita e persistência da árvore ordenada.
$styled=$doc(['id'=>'root','type'=>'container','props'=>['st_display'=>'grid','st_cols'=>'3','st_gap'=>'12px','st_pt'=>'1.5rem','st_w'=>'90%','st_position'=>'relative','st_z'=>'-2'],'responsive'=>['tablet'=>['st_cols'=>'2','st_w'=>'80vw'],'mobile'=>['st_cols'=>'1','st_w'=>'100%']], 'children'=>[
 ['id'=>'a','type'=>'container','children'=>[['id'=>'x','type'=>'heading','props'=>['text'=>'X','st_ml'=>'-2px']]]],
 ['id'=>'b','type'=>'container','children'=>[['id'=>'y','type'=>'button','props'=>['text'=>'Y']]]],
]]);
$clean=$s->clean($styled);
t('st_* válido base e responsivo',$clean!==null&&$clean['root']['responsive']['mobile']['st_w']==='100%');
foreach(['10px;color:red','var(--x)','calc(100% - 1px)','100qu'] as $bad){
 $invalid=$styled;$invalid['root']['props']['st_w']=$bad;
 t('CSS/unidade recusada: '.$bad,$s->clean($invalid)===null);
}
$invalid=$styled;$invalid['root']['props']['st_pt']='-1px';t('padding negativo recusado',$s->clean($invalid)===null);
$invalid=$styled;$invalid['root']['responsive']['mobile']['st_w']='1px;display:none';t('injeção responsiva recusada',$s->clean($invalid)===null);
$invalid=$styled;$invalid['root']['props']['st_unknown']='1px';t('st_* fora da allowlist recusado',$s->clean($invalid)===null);
$invalid=$styled;$invalid['root']['children'][0]['children'][0]['props']['st_display']='flex';t('layout de container em widget recusado',$s->clean($invalid)===null);
$reset=$styled;$reset['root']['responsive']['mobile']['st_w']='';t('reset vazio aceito',$s->clean($reset)!==null);
$invalid=$styled;$invalid['root']['children'][0]['id']='bad id';t('ID explícito inválido recusado',$s->clean($invalid)===null);
$legacyId=$styled;$legacyId['root']['children'][0]['id']='';$legacyClean=$s->clean($legacyId);t('ID legado vazio recebe ID estável',$legacyClean!==null&&str_starts_with($legacyClean['root']['children'][0]['id'],'n'));
$invalid=$styled;$invalid['root']['children'][0]['id']='root';t('ciclo/ID ancestral repetido recusado',$s->clean($invalid)===null);
$invalid=$styled;$invalid['root']['children'][1]['children'][]=['id'=>'x','type'=>'heading'];t('ID duplicado após reparent recusado',$s->clean($invalid)===null);
$treeId=$st->create('Studio tree','page',$styled);
t('árvore criada',is_int($treeId));
$moved=$styled;$moved['root']['children'][0]['children']=[];$moved['root']['children'][1]['children']=[['id'=>'y','type'=>'button','props'=>['text'=>'Y']],['id'=>'x','type'=>'heading','props'=>['text'=>'X','st_ml'=>'-2px']]];
t('reparent e ordem persistidos',!is_wp_error($st->saveDraft($treeId,$moved))&&array_column($st->draft($treeId)['root']['children'][1]['children'],'id')===['y','x']);
$st->publish($treeId,'move');$pack=$st->export($treeId);$copy=$st->import($pack);
t('export/import conserva árvore e st_*',is_int($copy)&&$st->draft($copy)['root']['children'][1]['children'][1]['id']==='x'&&$st->draft($copy)['root']['props']['st_display']==='grid');
$st->saveDraft($treeId,$styled);$st->publish($treeId,'before move');
t('revisão conserva reparent',count($st->revisions($treeId))===1&&$st->revisionDoc($treeId,0)['root']['children'][1]['children'][1]['id']==='x');
$st->rollback($treeId,0);t('rollback recupera ordem e estilos',$st->published($treeId)['root']['children'][1]['children'][1]['id']==='x'&&$st->published($treeId)['root']['responsive']['mobile']['st_cols']==='1');
$named=$ok;$named['root']['meta']=['name'=>'Bloco principal','locked'=>true,'ignored'=>'discard'];
$named['root']['children'][0]['meta']=['name'=>'<b>Título</b>','locked'=>false];
$cleanNamed=$s->clean($named);
t('metadados de nome e bloqueio preservados',$cleanNamed['root']['meta']===['name'=>'Bloco principal','locked'=>true]&&$cleanNamed['root']['children'][0]['meta']===['name'=>'Título','locked'=>false]);
t('metadados sem efeito na vitrine',$rd->render($cleanNamed)===$rd->render($s->clean($ok)));
$namedId=$st->create('Meta blocks','page',$named);$namedPack=$st->export($namedId);$namedCopy=$st->import($namedPack);
t('metadados sobrevivem exportação/importação',is_int($namedCopy)&&$st->draft($namedCopy)['root']['meta']['locked']===true);
$bad=$named;$bad['root']['meta']['name']=str_repeat('a',81);t('nome acima de 80 recusado',$s->clean($bad)===null);
$bad=$named;$bad['root']['meta']['locked']='true';t('bloqueio não booleano recusado',$s->clean($bad)===null);
$bad=$named;$bad['root']['meta']='locked';t('metadados não estruturados recusados',$s->clean($bad)===null);
echo $fail?"\n$fail FALHA(S)\n":"\nTODOS OS TESTES PASSARAM\n";exit($fail?1:0);
