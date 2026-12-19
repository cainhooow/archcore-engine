<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/** Short-lived request deduplication. Commerce objects remain exclusively in WooCommerce. */
final class Mutation {
    public static function cleanup(string $lock, string $token): void {
        $value=get_option($lock);
        if(is_array($value) && ($value['token']??'')===$token && ($value['created']??0)<time()-899) delete_option($lock);
    }
    public static function run(\WP_REST_Request $request, string $scope, callable $callback): array|\WP_Error {
        $token = (string)$request->get_header('X-ArchPanel-Request');
        if (!preg_match('/^[a-f0-9-]{36}$/D',$token)) return new \WP_Error('archpanel_request','Identificador de operação inválido.',['status'=>400]);
        $key = 'ap_mut_'.md5(get_current_user_id().'|'.$scope.'|'.$token);
        $hash = hash('sha256',wp_json_encode($request->get_json_params()));
        $previous = get_transient($key);
        if (is_array($previous)) return hash_equals($previous['hash'],$hash) ? $previous['result'] : new \WP_Error('archpanel_conflict','Identificador já utilizado em outra operação.',['status'=>409]);
        $lock = 'archpanel_lock_'.md5($scope);
        $existing=get_option($lock);
        if(is_array($existing)&&($existing['created']??time())<time()-900)self::cleanup($lock,(string)($existing['token']??''));
        if (!add_option($lock,['created'=>time(),'user'=>get_current_user_id(),'token'=>$token], '', false)) return new \WP_Error('archpanel_busy','Existe uma operação em andamento. Confira o resultado antes de tentar novamente.',['status'=>409]);
        $cleanup=time()+900;
        wp_schedule_single_event($cleanup,'archpanel_cleanup_lock',[$lock,$token]);
        try {
            $result = $callback();
            if (!is_wp_error($result)) set_transient($key,['hash'=>$hash,'result'=>$result],2*HOUR_IN_SECONDS);
            return $result;
        } catch (\Throwable $exception) {
            return new \WP_Error('archpanel_operation','A operação não pôde ser concluída. Confira o estado atual antes de tentar novamente.',['status'=>500]);
        } finally {
            if ((get_option($lock)['token']??'')===$token) delete_option($lock);
            wp_unschedule_event($cleanup,'archpanel_cleanup_lock',[$lock,$token]);
        }
    }
}
