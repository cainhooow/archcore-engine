<?php
namespace ArchGTi\MundoM\Core\Config;
defined('ABSPATH') || exit;
final class Repository {
    public const STATE='archgti_mundom_state_v1';
    public const DRAFT='archgti_mundom_draft_v1';
    private const LOCK='archgti_mundom_publish_lock';
    public function boot(): void {
        $register=static function(){
            register_post_type('ag_core_revision',['public'=>false,'show_ui'=>false,'show_in_rest'=>false,'exclude_from_search'=>true,'supports'=>[]]);
            register_post_type('ag_core_audit',['public'=>false,'show_ui'=>false,'show_in_rest'=>false,'exclude_from_search'=>true,'supports'=>[]]);
        };
        if(did_action('init'))$register();else add_action('init',$register);
    }
    public function state(): array { $v=get_option(self::STATE,[]);return is_array($v)?$v:[]; }
    public function draft(): array { $v=get_option(self::DRAFT,[]);return is_array($v)?$v:[]; }
    public function saveDraft(array $draft): void { update_option(self::DRAFT,$draft,false); }
    public function lock(): string|\WP_Error {
        $token=wp_generate_uuid4();$value=['token'=>$token,'time'=>time()];
        if(!add_option(self::LOCK,$value,'',false)) {
            $old=get_option(self::LOCK);
            if(is_array($old) && (int)($old['time']??0)<time()-120) {
                global $wpdb;
                $wpdb->delete($wpdb->options,['option_name'=>self::LOCK,'option_value'=>maybe_serialize($old)]);
                wp_cache_delete(self::LOCK,'options');
                if(add_option(self::LOCK,$value,'',false)) return $token;
            }
            return new \WP_Error('ag_publish_busy','Outra publicação está em andamento. Tente novamente.',['status'=>409]);
        }
        return $token;
    }
    public function unlock(string $token): void {
        $lock=get_option(self::LOCK);
        if(is_array($lock) && hash_equals((string)$lock['token'],$token)) delete_option(self::LOCK);
    }
    public function revision(int $id): array|\WP_Error {
        $post=get_post($id);
        if(!$post || $post->post_type!=='ag_core_revision') return new \WP_Error('ag_revision_missing','Versão não encontrada.',['status'=>404]);
        $data=json_decode($post->post_content,true);
        return is_array($data)?$data:new \WP_Error('ag_revision_invalid','Versão inválida.',['status'=>422]);
    }
    public function commit(array $state,array $previous,string $reason): array|\WP_Error {
        $changes=[];
        foreach($state['config'] as $key=>$value) if(($previous['config'][$key]??null)!==$value) $changes[$key]=['before'=>$previous['config'][$key]??null,'after'=>$value];
        $record=['schema_version'=>1,'config'=>$state['config'],'previous_revision'=>(int)($previous['revision']??0),'changes'=>$changes,'reason'=>$reason,'created_at'=>gmdate('c'),'author_id'=>get_current_user_id(),'asset'=>$state['asset']];
        $id=wp_insert_post(['post_type'=>'ag_core_revision','post_status'=>'private','post_title'=>'Configuração '.current_time('Y-m-d H:i:s'),'post_content'=>wp_slash(wp_json_encode($record)),'post_author'=>get_current_user_id()],true);
        if(is_wp_error($id)) return $id;
        $state+=['schema_version'=>1,'revision'=>$id,'published_at'=>$record['created_at']];
        if(!update_option(self::STATE,$state,true)) {
            wp_delete_post($id,true);
            return new \WP_Error('ag_commit_failed','A publicação não foi concluída. A versão anterior foi preservada.',['status'=>500]);
        }
        $this->saveDraft(['config'=>$state['config'],'base_revision'=>$id,'version'=>hash('sha256',wp_json_encode($state['config'])),'saved_at'=>gmdate('c'),'author_id'=>get_current_user_id()]);
        $this->audit('published',['revision'=>$id,'reason'=>$reason,'changed_keys'=>array_keys($changes)]);
        try { do_action('archgti_mundom/config_published',$state,$previous,array_keys($changes)); }
        catch(\Throwable $error) { $this->audit('publication.notification_failed',['revision'=>$id,'error_class'=>get_class($error)]); $state['warnings'][]='A configuração foi publicada; uma integração não concluiu a notificação de cache. Consulte o diagnóstico.'; }
        return $state;
    }
    public function history(int $page=1): array {
        $query=new \WP_Query(['post_type'=>'ag_core_revision','post_status'=>'private','posts_per_page'=>20,'paged'=>max(1,$page),'orderby'=>'ID','order'=>'DESC','no_found_rows'=>false]);
        $items=[];
        foreach($query->posts as $post) {
            $r=json_decode($post->post_content,true);
            if(!is_array($r)) continue;
            $author=get_userdata((int)$post->post_author);
            $items[]=['id'=>$post->ID,'date'=>$r['created_at'],'author'=>$author?$author->display_name:'Sistema','changes'=>$r['changes'],'reason'=>$r['reason'],'previous_revision'=>$r['previous_revision']];
        }
        return ['items'=>$items,'pages'=>$query->max_num_pages,'page'=>$page];
    }
    public function audit(string $event,array $details=[]): void {
        wp_insert_post(['post_type'=>'ag_core_audit','post_status'=>'private','post_title'=>$event,'post_author'=>get_current_user_id(),'post_content'=>wp_slash(wp_json_encode(['event'=>$event,'date'=>gmdate('c'),'details'=>$details]))]);
    }
}
