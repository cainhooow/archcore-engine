<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;
/** Adaptação administrativa compatível: versão condicional e trava para mutações REST do Studio. */
final class StudioContract {
    private static array $locks=[];
    private static function revision(int $id):string {
        wp_cache_delete($id,'post_meta');
        return hash('sha256',serialize(array_map(static fn($k)=>get_post_meta($id,$k,true),['_ac_draft','_ac_published','_ac_revisions'])));
    }
    public static function boot():void {
        add_filter('rest_request_before_callbacks',static function($response,$handler,$r){
            if($response!==null||!preg_match('#^/archcore/v1/layouts/(\d+)(?:/(publish|rollback|meta|trash))?$#D',$r->get_route(),$m)||!in_array($r->get_method(),['POST','PUT','DELETE'],true))return $response;
            // Executado após os permission_callbacks do Core; não concede permissões nem substitui nonce/MFA.
            if(!current_user_can('manage_archgti_mundom'))return $response;
            $id=(int)$m[1];if(get_post_type($id)!=='archcore_layout')return new \WP_Error('archcore_nf','Modelo inexistente.',['status'=>404]);
            $key='_ap2_studio_lock_'.$id;$old=get_option($key);if(is_array($old)&&($old['at']??time())<time()-600)delete_option($key);
            $token=['at'=>time(),'token'=>wp_generate_uuid4()];
            if(!add_option($key,$token,'','no'))return new \WP_Error('archcore_busy','Este modelo está sendo gravado. Tente novamente.',['status'=>409]);
            self::$locks[$key]=['token'=>$token,'request'=>spl_object_id($r)];
            $expected=(string)$r->get_header('X-ArchCore-Revision');
            if($expected!==''&&!hash_equals(self::revision($id),$expected)){self::release($r);return new \WP_Error('archcore_conflict','Este modelo mudou em outra sessão. Recarregue antes de salvar ou publicar.',['status'=>409]);}
            return $response;
        },10,3);
        add_filter('rest_post_dispatch',static function($response,$server,$r){
            if(str_starts_with($r->get_route(),'/archcore/v1/')&&!str_starts_with($r->get_route(),'/archcore/v1/quickview/')){
                $response->header('Cache-Control','private, no-store, max-age=0');$response->header('X-LiteSpeed-Cache-Control','no-cache');
                if(current_user_can('manage_archgti_mundom')&&$response->get_status()<400&&preg_match('#^/archcore/v1/layouts/(\d+)(?:/(publish|rollback|meta|trash))?$#D',$r->get_route(),$m))$response->header('X-ArchCore-Revision',self::revision((int)$m[1]));
            }
            self::release($r);return $response;
        },20,3);
        register_shutdown_function([self::class,'release']);
    }
    public static function release(?\WP_REST_Request $request=null):void {foreach(self::$locks as$key=>$lock){if($request&&$lock['request']!==spl_object_id($request))continue;if(get_option($key)===$lock['token'])delete_option($key);unset(self::$locks[$key]);}}
}
