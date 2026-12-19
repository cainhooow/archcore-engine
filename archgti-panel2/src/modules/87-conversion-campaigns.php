<?php
/** Adapta o contrato REST público do Conversion Engine; nenhuma regra comercial duplicada. */
defined('ABSPATH') || exit;
if(!function_exists('agce_meta_schema'))return;
function ap2_ce_request(string $method,string $tail,array $data=[]){$r=new WP_REST_Request($method,'/wp/v2/agce-campaigns'.$tail);foreach($data as$k=>$v)$r->set_param($k,$v);$response=rest_do_request($r);return $response->is_error()?archpanel2_error($response->get_data()['message']??'O Conversion Engine recusou a operação.',$response->get_status()):$response->get_data();}
function ap2_ce_fields():array{
    $fields=[['key'=>'title','label'=>'Nome','type'=>'text','required'=>true],['key'=>'content','label'=>'Conteúdo','type'=>'html'],['key'=>'status','label'=>'Publicação','type'=>'select','options'=>archpanel2_options(['draft'=>'Rascunho','publish'=>'Publicada'])]];
    $labels=['type'=>'Tipo','paused'=>'Pausada','start'=>'Início','end'=>'Término','priority'=>'Prioridade','placement'=>'Locais','products'=>'Produtos (IDs separados por vírgula)','categories'=>'Categorias (IDs separados por vírgula)','brands'=>'Marcas (IDs separados por vírgula)','variations'=>'Variações (IDs separados por vírgula)','audience'=>'Público','open'=>'Abertura','max_views'=>'Limite de exibições','coupon'=>'Cupom','cta_label'=>'Texto do botão','cta_url'=>'Link do botão','whatsapp'=>'WhatsApp','form'=>'Formulário (ID)','dismiss_days'=>'Ocultar após fechar (dias)'];
    foreach(agce_meta_schema() as$key=>$schema){$k=substr($key,6);$f=['key'=>$key,'label'=>$labels[$k]??$k,'type'=>'text'];
        if(in_array($k,['start','end']))$f['type']='datetime';
        if(in_array($k,['priority','max_views','form','dismiss_days']))$f+=['min'=>0];
        if(in_array($k,['priority','max_views','form','dismiss_days']))$f['type']='integer';
        if($k==='paused')$f['type']='boolean';
        if($k==='placement'){$f['type']='multiselect';$f['options']=archpanel2_options(AGCE_PLACEMENTS);}
        if($k==='type'){$f['type']='select';$f['options']=archpanel2_options(array_diff_key(AGCE_TYPES,['reposicao'=>true]));}
        if($k==='audience'){$f['type']='select';$f['options']=archpanel2_options([''=>'Todos','cliente'=>'Clientes']);}
        if($k==='open'){$f['type']='select';$f['options']=archpanel2_options(['click'=>'Por clique','auto'=>'Automática']);}
        if($k==='cta_url')$f['type']='url';
        $fields[]=$f;
    }return $fields;
}
function ap2_ce_payload(array $d):array{$out=['meta'=>[]];foreach($d as$k=>$v){if(in_array($k,['title','content','status'],true))$out[$k]=$v;elseif(isset(agce_meta_schema()[$k]))$out['meta'][$k]=$k==='_agce_placement'?implode(',',$v):($k==='_agce_paused'?($v?'1':''):(string)$v);}return $out;}
archpanel2_resource([
    'id'=>'campanhas-loja','label'=>'Campanhas da loja','singular'=>'Campanha da loja','module'=>'Marketing','icon'=>'tag','order'=>38,
    'help'=>'Campanhas do Conversion Engine. Publicar afeta a vitrine; o cupom e a elegibilidade continuam validados pelo plugin proprietário. Reposição permanece desativada.',
    'caps'=>['list'=>'manage_woocommerce','create'=>'manage_woocommerce','update'=>'manage_woocommerce','delete'=>'manage_woocommerce'],
    'object_cap'=>static fn($verb,$id)=>current_user_can($verb==='delete'?'delete_post':'edit_post',(int)$id),
    'columns'=>[['key'=>'title','label'=>'Campanha'],['key'=>'state','label'=>'Situação']],
    'list'=>static function($q){$r=ap2_ce_request('GET','',['context'=>'edit','page'=>$q['page'],'per_page'=>$q['per_page'],'search'=>$q['search'],'status'=>['publish','draft','pending','private','future']]);if(is_wp_error($r))return $r;$query=new WP_Query(['post_type'=>'agce_campaign','post_status'=>['publish','draft','pending','private','future'],'s'=>$q['search'],'posts_per_page'=>1,'fields'=>'ids']);return ['total'=>(int)$query->found_posts,'items'=>array_map(static fn($p)=>['id'=>(string)$p['id'],'title'=>wp_strip_all_tags($p['title']['raw']??$p['title']['rendered']),'state'=>agce_state(agce_campaign(get_post($p['id'])))],$r)];},
    'fields'=>static fn()=>ap2_ce_fields(),
    'defaults'=>['title'=>'','content'=>'','status'=>'draft','_agce_type'=>'geral','_agce_paused'=>true,'_agce_placement'=>['product'],'_agce_open'=>'click','_agce_audience'=>''],
    'get'=>static function($id){$r=ap2_ce_request('GET','/'.$id,['context'=>'edit']);if(is_wp_error($r))return $r;$out=['title'=>$r['title']['raw'],'content'=>$r['content']['raw'],'status'=>$r['status'],'_title'=>$r['title']['raw']];foreach(agce_meta_schema()as$k=>$s){$v=$r['meta'][$k]??'';$out[$k]=$k==='_agce_placement'?explode(',',$v?:'product'):($k==='_agce_paused'?$v==='1':$v);}return $out;},
    'create'=>static function($d){$r=ap2_ce_request('POST','',ap2_ce_payload($d));return is_wp_error($r)?$r:(string)$r['id'];},
    'update'=>static function($id,$d){$r=ap2_ce_request('POST','/'.$id,ap2_ce_payload($d));return is_wp_error($r)?$r:true;},
    'delete'=>static function($id){$r=ap2_ce_request('DELETE','/'.$id,['force'=>false]);return is_wp_error($r)?$r:true;},
]);
