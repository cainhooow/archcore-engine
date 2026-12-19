<?php
namespace ArchGTi\MundoM\Core\Seasonal;
defined('ABSPATH') || exit;
/** REST autenticada (cookie + nonce). Ativar e agendar exigem confirmação explícita do lojista (confirm=true). */
final class Rest {
    public static function can(): bool {return current_user_can('manage_woocommerce')||current_user_can('manage_archgti_mundom');}
    private static function ok(mixed $v): mixed {
        if(is_wp_error($v))return new \WP_Error($v->get_error_code(),$v->get_error_message(),['status'=>422]);
        return $v;
    }
    private static function confirm(\WP_REST_Request $r): ?\WP_Error {
        return filter_var($r->get_param('confirm'),FILTER_VALIDATE_BOOLEAN)?null:new \WP_Error('season_confirm','Confirme a ação para continuar.',['status'=>422]);
    }
    public static function view(): array {
        $themes=Themes::all();$st=State::get();
        $items=[];foreach($themes as $id=>$t)$items[]=['id'=>$id,'base'=>$t['base'],'rev'=>(int)($t['rev']??1),'draft'=>$t['draft'],'live'=>$t['published'],'revisions'=>array_map(static fn($r)=>['t'=>$r['t'],'u'=>$r['u'],'note'=>$r['note'],'doc'=>$r['doc']],$t['revisions']),'schedule'=>$t['schedule'],'problems'=>Contrast::problems($t['draft'])];
        return ['catalog'=>array_values(Catalog::all()),'themes'=>$items,'state'=>['active'=>$st['active'],'mode'=>$st['mode'],'since'=>$st['since'],'manual_end'=>$st['manual_end']?Schedule::fmt($st['manual_end']):'','log'=>$st['log']],'timezone'=>wp_timezone_string(),'now'=>Schedule::fmt(time())];
    }
    public static function routes(): void {
        $ns='archcore/v1';$can=[self::class,'can'];
        $id=['id'=>['validate_callback'=>static fn($v)=>is_string($v)&&preg_match('/^t[0-9a-f]{8}$/D',$v)]];
        $th=new Themes();
        register_rest_route($ns,'/seasons',['methods'=>'GET','permission_callback'=>$can,'callback'=>static fn()=>self::view()]);
        register_rest_route($ns,'/seasons',['methods'=>'POST','permission_callback'=>$can,'callback'=>static function($r)use($th){
            $t=$th->create((string)$r['from'],(string)$r['name']);return is_wp_error($t)?self::ok($t):['theme'=>$t];}]);
        register_rest_route($ns,'/seasons/(?P<id>t[0-9a-f]{8})',[
            ['methods'=>'PUT','permission_callback'=>$can,'args'=>$id,'callback'=>static function($r)use($th){$p=(array)$r->get_json_params();$rev=isset($p['rev'])?(int)$p['rev']:null;unset($p['rev']);$x=$th->saveDraft((string)$r['id'],$p,$rev);
                if(is_wp_error($x))return new \WP_Error($x->get_error_code(),$x->get_error_message(),['status'=>$x->get_error_code()==='season_stale'?409:422]);return ['draft'=>$x,'rev'=>(int)Themes::get((string)$r['id'])['rev']];}],
            ['methods'=>'DELETE','permission_callback'=>$can,'args'=>$id,'callback'=>static fn($r)=>self::ok($th->delete((string)$r['id']))]]);
        register_rest_route($ns,'/seasons/(?P<id>t[0-9a-f]{8})/publish',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>static function($r)use($th){
            $x=$th->publish((string)$r['id'],(string)$r['note']);if(!is_wp_error($x))Schedule::tick(null,true);return self::ok($x);}]);
        register_rest_route($ns,'/seasons/(?P<id>t[0-9a-f]{8})/rollback',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>static fn($r)=>self::ok($th->rollback((string)$r['id'],(int)$r['index']))]);
        register_rest_route($ns,'/seasons/(?P<id>t[0-9a-f]{8})/reset',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>static fn($r)=>self::ok($th->reset((string)$r['id']))]);
        register_rest_route($ns,'/seasons/(?P<id>t[0-9a-f]{8})/schedule',['methods'=>'PUT','permission_callback'=>$can,'args'=>$id,'callback'=>static function($r)use($th){
            $auth=filter_var($r->get_param('authorize'),FILTER_VALIDATE_BOOLEAN);
            if($auth&&($e=self::confirm($r)))return $e;
            $x=$th->schedule((string)$r['id'],(array)$r->get_json_params(),$auth);
            if(!is_wp_error($x)){State::put(['next'=>0]+State::get());Schedule::tick(null,true);}return self::ok($x);}]);
        register_rest_route($ns,'/seasons/(?P<id>t[0-9a-f]{8})/activate',['methods'=>'POST','permission_callback'=>$can,'args'=>$id,'callback'=>static function($r){
            if($e=self::confirm($r))return $e;
            $end=null;if((string)$r->get_param('end')!==''){$end=Schedule::parse((string)$r->get_param('end'));if($end===null)return new \WP_Error('season_date','Data inválida.',['status'=>422]);}
            return self::ok(Schedule::activate((string)$r['id'],get_current_user_id(),$end));}]);
        register_rest_route($ns,'/seasons/deactivate',['methods'=>'POST','permission_callback'=>$can,'callback'=>static function($r){
            if($e=self::confirm($r))return $e;Schedule::deactivate(get_current_user_id());return ['ok'=>true];}]);
        // Prévia: CSS do rascunho (nunca público); o painel o aplica num iframe de desktop ou celular.
        register_rest_route($ns,'/seasons/(?P<id>t[0-9a-f]{8})/preview',['methods'=>'GET','permission_callback'=>$can,'args'=>$id,'callback'=>static function($r){
            $t=Themes::get((string)$r['id']);return $t?['css'=>Tokens::css($t['draft']),'bodyClass'=>(Frontend::ornamentKind($t['draft'])!=='none'?'acs-orn-'.Frontend::ornamentKind($t['draft']):''),'html'=>Frontend::bandHtml($t['draft']).Frontend::fxHtml($t['draft']).Frontend::html($t['draft'],true),'assets'=>['css'=>[plugins_url('assets/frontend/layout.css',ARCHGTI_MUNDOM_FILE).'?ver='.ARCHGTI_MUNDOM_VERSION,plugins_url('assets/frontend/commerce.css',ARCHGTI_MUNDOM_FILE).'?ver='.ARCHGTI_MUNDOM_VERSION,plugins_url('assets/frontend/season.css',ARCHGTI_MUNDOM_FILE).'?ver='.ARCHGTI_MUNDOM_VERSION],'js'=>plugins_url('assets/frontend/season-fx.js',ARCHGTI_MUNDOM_FILE).'?ver='.ARCHGTI_MUNDOM_VERSION]]:new \WP_Error('season_nf','Tema inexistente.',['status'=>404]);}]);
    }
}
