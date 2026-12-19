<?php
namespace ArchGTi\MundoM\Core\Assets;
use ArchGTi\MundoM\Core\Integrations\Registry;
defined('ABSPATH') || exit;
final class Invalidator {
    public function __construct(private Registry $integrations) {}
    public function boot(): void {
        add_action('wp_head',function(){
            if(is_user_logged_in()||!wp_style_is('archgti-mundom-tokens','enqueued'))return;
            foreach($this->integrations->entries() as $id=>$entry) {
                if(isset($entry['active']) && !($entry['active'])())continue;
                do_action('litespeed_tag_add','agcore_'.sanitize_key($id));
            }
        },1);
        add_action('archgti_mundom/config_published',[$this,'invalidate'],10,3);
        add_action('init',[$this,'syncRelease'],5);
        add_action('archgti_mundom_release_verify',[$this,'verifyRelease']);
        add_action('wp_head',static function(){if(defined('ARCHGTI_MUNDOM_VERSION'))echo '<meta name="agm-release" content="'.esc_attr((string)ARCHGTI_MUNDOM_VERSION).'">'."\n";},1);
    }
    private const SYNC_MAX_ATTEMPTS=4;
    private const SYNC_LOCK_TTL=120;
    private const VERIFY_DELAY=6;
    /** Asset lifecycle (MUNDO-231/234). A deploy swaps CSS/JS files but page caches and aggregated CSS/JS (LiteSpeed, WP Compress) keep serving the previous build.
     *  A provider hook returning proves nothing: LiteSpeed delivers a purge as a response header (dropped if headers are already sent) or as a queue that only
     *  reaches the server on a LATER uncached PHP request (reproduced in an OpenLiteSpeed lab: hook returns, queue stored, every cached URL still stale).
     *  Release states, in order: pending → requested (hook called) → acknowledged (provider shows the purge left PHP: header emitted or queue stored)
     *  → verified (NORMAL cached URLs serve this release's HTML marker, CSS and JS) | stale (verification disagreed: retry, bounded) | failed (attempts exhausted, reported, left alone).
     *  `archgti_mundom_asset_release` is written ONLY on verified. Web requests only (a CLI boot, e.g. the deploy smoke, never counts). One worker at a time (add_option lock with stale TTL);
     *  loopback verification requests never start work. A purge is requested only while unverified, at most SYNC_MAX_ATTEMPTS times per release: no loops, no repeated global flushes.
     *  Never flushes object cache or sessions. */
    /** init:5 — cheap, never blocks a visitor: requests the purge when unverified and hands verification to a detached context (WP-Cron single event, plus a post-response fallback). */
    public function syncRelease(): void { $this->work(false); }
    /** Detached: cron event or post-response shutdown. Verifies what normal URLs serve; on disagreement delivers a queued purge and retries within bounds. */
    public function verifyRelease(): void { $this->work(true); }
    private function work(bool $verify): void {
        if(!defined('ARCHGTI_MUNDOM_VERSION'))return;
        $release=(string)ARCHGTI_MUNDOM_VERSION;
        if(get_option('archgti_mundom_asset_release')===$release)return;
        if(apply_filters('archgti_mundom/release_sync_cli',defined('WP_CLI')&&WP_CLI))return;
        if(!empty($_SERVER['HTTP_X_AGM_VERIFY']))return;
        $state=get_option('archgti_mundom_release_sync');
        if(!is_array($state)||($state['release']??null)!==$release)$state=['release'=>$release,'attempts'=>0,'verifications'=>0,'status'=>'pending'];
        if($state['status']==='failed'&&(int)$state['attempts']>=self::SYNC_MAX_ATTEMPTS)return;
        $liteSpeed=has_action('litespeed_purge_all');$wpCompress=class_exists('wps_ic_cache_integrations');
        if(!$liteSpeed&&!$wpCompress)return;
        if($state['status']==='acknowledged'&&!$verify){   // purge already out: only make sure someone verifies it, off the visitor's path
            $this->scheduleVerify();
            if(time()-(int)($state['acked_at']??0)>=self::VERIFY_DELAY&&!has_action('shutdown',[$this,'verifyAfterResponse']))add_action('shutdown',[$this,'verifyAfterResponse'],PHP_INT_MAX);
            return;
        }
        if(!$this->acquireSyncLock())return;
        try{
            if($state['status']==='acknowledged'){
                if(time()-(int)($state['acked_at']??0)<self::VERIFY_DELAY){$this->scheduleVerify();return;}
                $state=$this->verifyServed($state,$release);
                if($state['status']==='verified'||$state['status']==='failed')return;
                $this->deliverQueuedPurge();
            }elseif($verify)return;
            $state=$this->requestPurge($state,$liteSpeed,$wpCompress);
            if($state['status']==='acknowledged'||$state['status']==='stale')$this->scheduleVerify();
        }finally{delete_option('archgti_mundom_release_sync_lock');}
    }
    public function verifyAfterResponse(): void {
        if(function_exists('litespeed_finish_request'))litespeed_finish_request();elseif(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
        $this->verifyRelease();
    }
    private function save(array $state): array { $state['date']=gmdate('c');update_option('archgti_mundom_release_sync',$state,true);return $state; }
    /** requested → acknowledged | stale (retry) | failed (exhausted). Only the providers present are asked, once each per attempt. */
    private function requestPurge(array $state,bool $liteSpeed,bool $wpCompress): array {
        $state['attempts']=(int)$state['attempts']+1;$state['status']='requested';$state=$this->save($state);
        $providers=[];$warnings=[];
        if($liteSpeed){
            try{
                do_action('litespeed_purge_all');
                $how=$this->liteSpeedAcknowledged();
                if($how!=='')$providers[]='LiteSpeed — cache de páginas e CSS/JS agregados ('.$how.')';
                else $warnings[]='LiteSpeed não confirmou a emissão do expurgo (cabeçalho ausente e fila vazia).';
            }catch(\Throwable $e){$warnings[]='Não foi possível invalidar o LiteSpeed na troca de versão.';}
        }
        if($wpCompress){
            try{
                $r=\wps_ic_cache_integrations::purgeCacheFiles(false,false,'release');
                if($r===false)$warnings[]='O WP Compress recusou a invalidação.';else $providers[]='WP Compress — HTML e ativos derivados';
            }catch(\Throwable $e){$warnings[]='Não foi possível invalidar o WP Compress na troca de versão.';}
        }
        $exhausted=(int)$state['attempts']>=self::SYNC_MAX_ATTEMPTS;
        if($providers!==[]){$state['status']='acknowledged';$state['acked_at']=time();}
        else $state['status']=$exhausted?'failed':'stale';
        $state=$this->save($state);
        $this->record($state,$providers,$warnings);
        return $state;
    }
    /** acknowledged → verified | stale | failed, from what normal URLs actually serve. */
    private function verifyServed(array $state,string $release): array {
        $result=(new ReleaseVerifier($this->fetcher()))->verify($this->verifyUrls(),$release);
        $state['verifications']=(int)($state['verifications']??0)+1;$state['checked_at']=gmdate('c');
        $state['verify']=array_map(static fn($r)=>$r['state'].': '.$r['reason'],array_slice($result['rows'],0,4));
        if($result['ok']){
            $state['status']='verified';$state=$this->save($state);
            update_option('archgti_mundom_asset_release',$release,true);
            do_action('archgti_mundom/release_assets_changed',$release);
            $this->record($state,['verificado nas URLs normais'],[]);
            return $state;
        }
        $state['status']=(int)$state['attempts']>=self::SYNC_MAX_ATTEMPTS?'failed':'stale';$state=$this->save($state);
        $this->record($state,[],$state['verify']);
        return $state;
    }
    private function record(array $state,array $providers,array $warnings): void {
        update_option('archgti_mundom_last_release_purge',['release'=>$state['release'],'date'=>gmdate('c'),'status'=>$state['status'],'attempts'=>$state['attempts'],'verifications'=>$state['verifications']??0,'providers'=>$providers,'warnings'=>$warnings],false);
    }
    /** Provider-specific acknowledgement: LiteSpeed's purge either left PHP as a response header or sits in its queue awaiting a later PHP request. */
    private function liteSpeedAcknowledged(): string {
        $forced=apply_filters('archgti_mundom/litespeed_ack',null);if(is_string($forced))return $forced;
        foreach(headers_list() as $h)if(stripos($h,'X-LiteSpeed-Purge')===0)return 'cabeçalho emitido';
        $queue=get_option('litespeed.purge.queue');
        return is_string($queue)&&$queue!==''&&$queue!=='-1'?'fila armazenada':'';
    }
    /** LiteSpeed's queued purge is only emitted by a later uncached PHP request: make one (admin-ajax, the same call LiteSpeed's own CLI uses). Bounded by the caller's attempts. */
    private function deliverQueuedPurge(): void {
        $queue=get_option('litespeed.purge.queue');
        if(!is_string($queue)||$queue===''||$queue==='-1')return;
        ($this->fetcher())(admin_url('admin-ajax.php'));
    }
    private function scheduleVerify(): void {
        if(!wp_next_scheduled('archgti_mundom_release_verify'))wp_schedule_single_event(time()+self::VERIFY_DELAY+2,'archgti_mundom_release_verify');
    }
    /** @return list<string> normal URLs, no query string, no cache-bypass */
    private function verifyUrls(): array {
        $urls=[home_url('/')];
        if(function_exists('wc_get_page_permalink')){$shop=wc_get_page_permalink('shop');if($shop)$urls[]=$shop;}
        return array_values(array_unique(array_filter((array)apply_filters('archgti_mundom/release_verify_urls',$urls),static fn($u)=>is_string($u)&&$u!==''&&!str_contains($u,'?'))));
    }
    /** @return callable(string):?array */
    private function fetcher(): callable {
        $custom=apply_filters('archgti_mundom/release_verify_fetch',null);if(is_callable($custom))return $custom;
        return static function(string $url): ?array {
            $r=wp_remote_get($url,['timeout'=>6,'redirection'=>0,'headers'=>['User-Agent'=>'ArchGTi-ReleaseVerify/1','X-AGM-Verify'=>'1']]);
            return is_wp_error($r)?null:['status'=>(int)wp_remote_retrieve_response_code($r),'body'=>(string)wp_remote_retrieve_body($r)];
        };
    }
    /** Single winner: add_option is atomic on the unique option_name; a lock older than the TTL (a crashed request) is taken over the same way. */
    private function acquireSyncLock(): bool {
        if(add_option('archgti_mundom_release_sync_lock',time(),'',false))return true;
        $held=(int)get_option('archgti_mundom_release_sync_lock');
        if($held>0&&time()-$held<self::SYNC_LOCK_TTL)return false;
        delete_option('archgti_mundom_release_sync_lock');
        return add_option('archgti_mundom_release_sync_lock',time(),'',false);
    }
    public function invalidate(array $state,array $previous,array $changed): void {
        $urls=[];$affected=[];$providers=[];$warnings=[];$siteHtml=false;$home=wp_parse_url(home_url());
        foreach($this->integrations->entries() as $id=>$entry) {
            $matches=false;
            foreach($entry['settings']??['*'] as $pattern)foreach($changed as $key) {
                $regex='/^'.str_replace('\\*','.*',preg_quote($pattern,'/')).'$/D';
                if(preg_match($regex,$key)){$matches=true;break 2;}
            }
            if(!$matches)continue;
            $affected[]=$id;
            if(($entry['html_scope']??'urls')==='site')$siteHtml=true;
            do_action('litespeed_purge','agcore_'.sanitize_key($id));
            if(!is_callable($entry['urls']??null))continue;
            try{$declared=(array)($entry['urls'])();}catch(\Throwable $e){$warnings[]='Não foi possível listar as URLs de '.$entry['label'].'.';continue;}
            foreach($declared as $url){
                if(!is_string($url))continue;$parts=wp_parse_url($url);
                if(!$parts||!in_array($parts['scheme']??'',['http','https'],true)||($parts['host']??'')!==($home['host']??'')||($parts['port']??null)!==($home['port']??null)||isset($parts['user'])||isset($parts['pass'])||isset($parts['query']))continue;
                $urls[esc_url_raw($url)]=true;
            }
        }
        // Only declared consumer HTML: never flush object cache or sessions.
        if(class_exists('wps_ic_cache_integrations')&&class_exists('wps_ic_url_key')) {
            $providers[]=$siteHtml?'WP Compress — HTML dos consumidores globais':'WP Compress — HTML por URL';
            if($siteHtml){
                // Catalog cards and global dialogs can appear on every public
                // URL, including paginated/filter variants. Only HTML is stale;
                // retain all derived CSS/JS, object cache and visitor sessions.
                try{\wps_ic_cache_integrations::purgeCacheFiles(false,true,'render-flip');}
                catch(\Throwable $e){$warnings[]='Não foi possível invalidar o HTML dos consumidores globais.';}
            }else foreach(array_keys($urls) as $url){
                try{$key=(new \wps_ic_url_key())->setup($url);if($key)\wps_ic_cache_integrations::purgeCacheFiles($key,true);}
                catch(\Throwable $e){$warnings[]='Não foi possível invalidar uma cópia HTML do WP Compress.';}
            }
        }
        if(has_action('litespeed_purge'))$providers[]='LiteSpeed — tags dos consumidores';
        do_action('archgti_mundom/invalidate_urls',array_keys($urls),$changed);
        update_option('archgti_mundom_last_invalidation',['revision'=>$state['revision'],'date'=>gmdate('c'),'integrations'=>$affected,'html_scope'=>$siteHtml?'site-consumers':'declared-urls','url_count'=>count($urls),'providers'=>$providers,'warnings'=>array_values(array_unique($warnings))],false);
    }
}
