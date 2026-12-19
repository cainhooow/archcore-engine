<?php define("WP_USE_THEMES",false);require "/var/www/html/wp-load.php";
$j=function($m,$path,$body=[]){$r=new WP_REST_Request($m,'/archpanel/v2'.$path);if($body){$r->set_header('content-type','application/json');$r->set_body(json_encode($body));}$x=rest_do_request($r);return [$x->get_status(),$x->get_data()];};
$as=function($login){wp_set_current_user(get_user_by('login',$login)->ID);};
update_option('mm_identity_mode','enforce');
foreach(['dono'=>'administrator','gerente'=>'shop_manager'] as $l=>$r){$u=get_user_by('login',$l);$u->add_cap('archpanel_access');}
$as('dono'); [$st,$d]=$j('GET','/r/contas-clientes'); echo "lista dono: $st ",count($d['items']??[])," contas; ", "hash/secret no JSON: ", (preg_match('/argon2id|\$wp\$|secret/i',json_encode($d))?'SIM(ruim)':'nao'),"\n";
$id=$d['items'][0]['id']??''; $email=$d['items'][0]['email']??''; echo "primeiro: ",$email,"\n";
[$st,$d]=$j('GET',"/r/contas-clientes/$id"); echo "detalhe: $st ", (preg_match('/argon2id|\$wp\$|secret/i',json_encode($d))?'SIM(ruim)':'sem segredos'),"\n";
$staff=array_filter($j('GET','/r/contas-clientes')[1]['items'],fn($x)=>in_array($x['email'],['dono@example.test','gerente@example.test'])); echo "equipe listada: ",count($staff),"\n";
$cli=get_user_by('login','cli2'); $acc=MundoMasculino\Identity\Wp\Connector::engine()->linkedAccount('wordpress',(string)$cli->ID);
[$st,$d]=$j('POST',"/r/contas-clientes/$acc/actions/suspender",["confirm"=>true]); echo "dono suspende: $st\n";
$s=MundoMasculino\Identity\Wp\Connector::store(); echo "status no motor: ",$s->find('accounts',['id'=>$acc])['status'],"\n";
[$st,$d]=$j('POST',"/r/contas-clientes/$acc/actions/reativar",["confirm"=>true]); echo "dono reativa: $st ",$s->find('accounts',['id'=>$acc])['status'],"\n";
$as('gerente'); [$st]=$j('GET','/r/contas-clientes'); echo "gerente lista: $st\n";
[$st]=$j('POST',"/r/contas-clientes/$acc/actions/suspender"); echo "gerente suspende (deve negar): $st ",$s->find('accounts',['id'=>$acc])['status'],"\n";
[$st]=$j('POST',"/r/contas-clientes/$acc/actions/zerar-2fa"); echo "gerente zera 2fa (deve negar): $st\n";
wp_set_current_user(get_user_by('login','cli1')->ID); [$st]=$j('GET','/r/contas-clientes'); echo "cliente lista (deve negar): $st\n";
$a=array_values(array_filter($s->all('audit',['account_id'=>$acc]),fn($x)=>str_starts_with($x['event'],'account.operator')));echo "auditoria do operador: ",count($a)," ",json_encode(array_map(fn($x)=>json_decode($x['data'],true)['by']??'?',$a)),"\n";
