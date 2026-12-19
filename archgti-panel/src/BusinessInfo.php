<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/** Administrative adapter to CE's single business-data service. No second option or schedule engine. */
final class BusinessInfo {
    private const TYPE='ap_business_audit';
    private const DAYS=['mon','tue','wed','thu','fri','sat','sun'];
    public function boot():void {
        add_action('init',static fn()=>register_post_type(self::TYPE,['public'=>false,'show_ui'=>false,'show_in_rest'=>false,'rewrite'=>false,'capability_type'=>'ap_business_audit','map_meta_cap'=>true,'supports'=>['title']]));
        add_action('update_option_agce_business',static fn($old,$new)=>self::audit($old,$new),10,2);
        add_action('add_option_agce_business',static fn($name,$new)=>self::audit(function_exists('agce_business_defaults')?agce_business_defaults():[],$new),10,2);
        add_action('archpanel/register',static function($registry):void{if($registry->get('store-hours'))$registry->presentation('store-hours',[self::class,'page'],'Informações do negócio',false);},100);
        add_action('rest_api_init',static function():void {
            foreach(['business-info'=>[['GET','read'],['POST','save']],'business-info/preview'=>[['POST','preview']],'business-info/history'=>[['GET','history']]] as $path=>$definitions){$routes=[];foreach($definitions as [$method,$fn])$routes[]=['methods'=>$method,'permission_callback'=>Rest::permission('manage_woocommerce'),'callback'=>[self::class,$fn]];register_rest_route('archpanel/v1',$path,$routes);}
        });
    }
    private static function error(string $message,int $status=422):\WP_Error{return new \WP_Error('ap_business',$message,['status'=>$status]);}
    private static function available():bool{return function_exists('agce_business')&&function_exists('agce_business_save')&&function_exists('agce_business_status');}
    public static function revision(array $data):string{return hash('sha256',wp_json_encode($data));}
    public static function read():array|\WP_Error {
        if(!self::available())return self::error('O serviço central de informações do negócio precisa estar ativo no Conversion Engine.',503);
        $data=agce_business();return ['data'=>$data,'revision'=>self::revision($data),'timezone'=>defined('AGCE_BUSINESS_TZ')?AGCE_BUSINESS_TZ:'America/Sao_Paulo','provider'=>'agce_business'];
    }
    private static function text(mixed $value,int $max=200):string|\WP_Error {
        if(!is_string($value)||mb_strlen($value)>$max)return self::error('Campo textual inválido ou muito extenso.');
        return sanitize_text_field($value);
    }
    private static function date(string $value,bool $annual=false):bool {
        $format=$annual&&strlen($value)===5?'m-d':'Y-m-d';$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$format==='m-d'?'2000-'.$value:$value);
        return $date&&$date->format($format)===$value;
    }
    private static function ranges(mixed $input):array|\WP_Error {
        if(is_string($input)){$input=trim($input);$input=$input===''||mb_strtolower($input)==='fechado'?[]:array_map(static fn($r)=>array_map('trim',explode('-',trim($r))),explode(',',$input));}
        if(!is_array($input)||count($input)>8)return self::error('Use até oito intervalos por dia.');
        $out=[];foreach($input as $pair){if(!is_array($pair)||count($pair)!==2)return self::error('Intervalo inválido. Use 09:30-18:00.');[$from,$to]=array_values($pair);if(!is_string($from)||!is_string($to)||!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$from)||!preg_match('/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/D',$to)||$from>=$to)return self::error('Horários inválidos: início deve ser anterior ao fim no mesmo dia.');$out[]=[$from,$to];}
        sort($out);for($i=1;$i<count($out);$i++)if($out[$i][0]<$out[$i-1][1])return self::error('Os intervalos do dia não podem se sobrepor.');return $out;
    }
    public static function validate(mixed $input):array|\WP_Error {
        if(!is_array($input)||!is_array($input['locations']??null)||count($input['locations'])<1||count($input['locations'])>20||strlen(wp_json_encode($input))>120000)return self::error('Informe de uma a vinte unidades.');
        $out=$input;
        foreach($out['locations'] as $id=>&$row){
            if(!is_string($id)||!preg_match('/^[a-z][a-z0-9_-]{0,49}$/D',$id)||!is_array($row))return self::error('Identificador de unidade inválido.');
            foreach(['name','street','district','city','state','zip','phone','whatsapp','legal_name','tax_id'] as $key){$value=self::text($row[$key]??'');if(is_wp_error($value))return $value;$row[$key]=$value;}
            if($row['name']==='')return self::error('Informe o nome de cada unidade.');
            foreach(['phone','whatsapp'] as $key)if($row[$key]!==''&&(!preg_match('/^\+?[0-9 ()-]{8,30}$/D',$row[$key])||strlen(preg_replace('/\D/','',$row[$key]))<8||strlen(preg_replace('/\D/','',$row[$key]))>15))return self::error('Telefone/WhatsApp inválido.');
            $row['email']=$row['email']??'';if(!is_string($row['email'])||($row['email']!==''&&!is_email($row['email'])))return self::error('E-mail da unidade inválido.');
            foreach(['instagram'] as $key){$value=$row[$key]??'';if(!is_string($value)||($value!==''&&(!filter_var($value,FILTER_VALIDATE_URL)||wp_parse_url($value,PHP_URL_SCHEME)!=='https')))return self::error('Use uma URL HTTPS válida nas redes sociais.');$row[$key]=$value;}
            $links=$row['social_links']??[];if(!is_array($links)||count($links)>10)return self::error('Links sociais inválidos.');foreach($links as $key=>$url)if(!is_string($key)||!preg_match('/^[a-z][a-z0-9_-]{0,24}$/D',$key)||!is_string($url)||($url!==''&&(!filter_var($url,FILTER_VALIDATE_URL)||wp_parse_url($url,PHP_URL_SCHEME)!=='https')))return self::error('Use URLs HTTPS válidas nos links sociais.');$row['social_links']=$links;
            foreach(['hours','service_hours'] as $key){$week=$row[$key]??null;if($week!==null){if(!is_array($week)||array_diff(array_keys($week),self::DAYS))return self::error('Agenda semanal inválida.');foreach(self::DAYS as $day){$ranges=self::ranges($week[$day]??[]);if(is_wp_error($ranges))return $ranges;$week[$day]=$ranges;}}$row[$key]=$week;}
            $exceptions=$row['exceptions']??[];if(!is_array($exceptions)||count($exceptions)>100)return self::error('Use até cem exceções por unidade.');$seen=[];
            foreach($exceptions as &$exception){if(!is_array($exception)||!is_string($exception['date']??null)||!self::date($exception['date'],true)||isset($seen[$exception['date']]))return self::error('Data de exceção inválida ou repetida.');$seen[$exception['date']]=true;$label=self::text($exception['label']??'');if(is_wp_error($label))return $label;$exception['label']=$label;foreach(['hours','service_hours'] as $key){if($key==='service_hours'&&(!array_key_exists($key,$exception)||$exception[$key]===null)){$exception[$key]=null;continue;}$ranges=self::ranges($exception[$key]??[]);if(is_wp_error($ranges))return $ranges;$exception[$key]=$ranges;}}unset($exception);$row['exceptions']=$exceptions;
            $closure=$row['closure']??[];if(!is_array($closure))return self::error('Fechamento inválido.');foreach(['from','to'] as $key)if(!is_string($closure[$key]??'')||(($closure[$key]??'')!==''&&!self::date($closure[$key])))return self::error('Data de fechamento inválida.');$from=$closure['from']??'';$to=$closure['to']??'';if(($to!==''&&$from==='')||($to!==''&&$to<$from))return self::error('Fim do fechamento deve ser igual ou posterior ao início.');$message=self::text($closure['message']??'',500);if(is_wp_error($message))return $message;$row['closure']=['from'=>$from,'to'=>$to,'message'=>$message];
        }unset($row);
        $out['identity']=$out['identity']??[];if(!is_array($out['identity']))return self::error('Identificação inválida.');foreach(['trade_name','legal_name','tax_id','state_registration'] as $key){$v=self::text($out['identity'][$key]??'');if(is_wp_error($v))return $v;$out['identity'][$key]=$v;}
        if(!is_array($out['messages']??null))return self::error('Mensagens inválidas.');foreach(['greeting_open','greeting_closed','cta_open','cta_closed'] as $key){$v=self::text($out['messages'][$key]??'',1000);if(is_wp_error($v))return $v;$out['messages'][$key]=$v;}
        return $out;
    }
    public static function save(\WP_REST_Request $r):array|\WP_Error {
        if(!self::available())return self::error('Serviço central indisponível.',503);
        $data=$r->get_json_params();$clean=self::validate($data['data']??null);if(is_wp_error($clean))return $clean;
        // Refuse a provider that would silently discard fields introduced by the shared contract.
        if(function_exists('agce_business_sanitize')){$normalized=agce_business_sanitize($clean);if(is_wp_error($normalized))return $normalized;
            foreach(['identity','messages','locations'] as $section)if(!is_array($normalized[$section]??null))return self::error('O contrato central precisa ser atualizado antes desta gravação.',503);
            $normalized=self::validate($normalized);if(is_wp_error($normalized))return self::error('O serviço central retornou dados incompatíveis.',503);
            foreach($clean['identity'] as $key=>$value)if($value!==''&&($normalized['identity'][$key]??null)!==$value)return self::error('O serviço central ainda não preserva a identificação informada.',503);
            foreach($clean['messages'] as $key=>$value)if($value!==''&&($normalized['messages'][$key]??null)!==$value)return self::error('O serviço central ainda não preserva a mensagem informada.',503);
            foreach($clean['locations'] as $id=>$row){
                foreach(['whatsapp','legal_name','tax_id'] as $key)if(($row[$key]??'')!==''&&($normalized['locations'][$id][$key]??null)!==$row[$key])return self::error('O contrato central descartaria dados de '.$id.'.',503);
                foreach($row['social_links']??[] as $key=>$url)if($url!==''&&($normalized['locations'][$id]['social_links'][$key]??null)!==$url)return self::error('O serviço central descartaria um link social.',503);
                foreach(['hours','service_hours','exceptions'] as $key)if(($normalized['locations'][$id][$key]??null)!=($row[$key]??null))return self::error('O serviço central descartaria uma agenda ou exceção.',503);
            }
        }
        if(($data['confirm']??false)!==true)return self::error('Confirme as informações antes de salvar.');
        return Mutation::run($r,'business-info',static function()use($data,$clean){$current=agce_business();if(!hash_equals(self::revision($current),(string)($data['revision']??'')))return self::error('As informações mudaram. Recarregue antes de gravar.',409);$result=agce_business_save($clean);if(is_wp_error($result))return $result;return self::read();});
    }
    public static function preview(\WP_REST_Request $r):array|\WP_Error {
        if(!self::available())return self::error('Serviço central indisponível.',503);
        $payload=$r->get_json_params();$data=self::validate($payload['data']??null);if(is_wp_error($data))return $data;
        $raw=$payload['at']??'';if(!is_string($raw))return self::error('Instante inválido.');$zone=new \DateTimeZone(defined('AGCE_BUSINESS_TZ')?AGCE_BUSINESS_TZ:'America/Sao_Paulo');$when=$raw===''?new \DateTimeImmutable('now',$zone):\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,$zone);if(!$when||($raw!==''&&$when->format('Y-m-d\TH:i')!==$raw))return self::error('Informe uma data e hora válidas.');
        $filter=static fn()=>$data;add_filter('agce_business',$filter,PHP_INT_MAX);try{$states=[];foreach($data['locations'] as $id=>$row)$states[$id]=['store'=>agce_business_status($id,'store',$when->getTimestamp()),'service'=>agce_business_status($id,'service',$when->getTimestamp())];return ['states'=>$states,'at'=>$when->format(DATE_ATOM),'timezone'=>$zone->getName(),'saved'=>false];}finally{remove_filter('agce_business',$filter,PHP_INT_MAX);}
    }
    private static function audit(mixed $before,mixed $after):void {
        if($before===$after)return;$id=wp_insert_post(['post_type'=>self::TYPE,'post_status'=>'private','post_title'=>'Informações do negócio — '.current_time('mysql'),'post_author'=>get_current_user_id()],true);if(!is_wp_error($id))update_post_meta($id,'_ap_business',wp_slash(['user'=>get_current_user_id(),'at'=>gmdate('c'),'before'=>$before,'after'=>$after]));
    }
    public static function history(\WP_REST_Request $r):array {
        $q=new \WP_Query(['post_type'=>self::TYPE,'post_status'=>'private','posts_per_page'=>20,'paged'=>max(1,(int)$r->get_param('page'))]);$rows=[];foreach($q->posts as $p){$entry=get_post_meta($p->ID,'_ap_business',true);if(is_array($entry))$rows[]=['id'=>$p->ID]+$entry;}return ['items'=>$rows,'pages'=>(int)$q->max_num_pages];
    }
    public static function page():void {echo '<div class="ap-page-heading"><div><h1>Informações do negócio</h1><p>Unidades, contatos e agendas compartilhados com vitrine, WhatsApp, rodapé e SEO.</p></div></div><div data-ap-business aria-busy="true"><p role="status">Carregando informações verificadas…</p></div>';}
}
