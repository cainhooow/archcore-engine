<?php
namespace ArchGTi\MundoM\Core\Seasonal;
defined('ABSPATH') || exit;
/** Liga o módulo sazonal ao Core. Sem tema ativo, nada é emitido: a loja continua como está. */
final class Module {
    public const CRON='archgti_mundom_season_tick';
    public static function boot(): void {
        Frontend::boot();
        // Cores: o tema entra no emissor oficial do design como camada de tokens (escuro no :root, claro em html[data-ag-theme=light]).
        add_filter('archgti_mundom/design/tokens',static fn($t)=>Frontend::siteWide()&&($d=Frontend::active())?array_merge((array)$t,Tokens::dark($d)):$t);
        add_filter('archgti_mundom/design/tokens_light',static fn($t)=>Frontend::siteWide()&&($d=Frontend::active())?array_merge((array)$t,Tokens::light($d)):$t);
        add_action('wp_enqueue_scripts',[self::class,'assets'],20);
        add_action('rest_api_init',[Rest::class,'routes']);
        add_action(self::CRON,static fn()=>Schedule::tick());
        add_action('init',static function(){
            if(!wp_next_scheduled(self::CRON))wp_schedule_event(time()+60,'hourly',self::CRON);
            Schedule::tick(); // recuperação de cron perdido: barato (compara um instante guardado)
        },5);
        add_action('archgti_mundom/season_changed',[self::class,'purge']);
        add_action('archgti_mundom/season_published',static function($id){if(State::get()['active']===$id)self::purge();});
    }
    public const ASSET_STYLE='ac-season',ASSET_FX='ac-season-fx';
    /** Estilo e motor de efeitos: arquivos versionados, carregados só com tema ativo e fora das telas de compra. */
    public static function assets(): void {
        if(!Frontend::siteWide()||!($d=Frontend::active()))return;
        $a=\ArchGTi\MundoM\Core\Runtime::instance()->assets();$b=plugins_url('assets/frontend/',ARCHGTI_MUNDOM_FILE);
        $a->register(self::ASSET_STYLE,['type'=>'style','src'=>$b.'season.css','dependencies'=>['ac-layout','ac-commerce']]);$a->enqueue(self::ASSET_STYLE);
        if(Frontend::fxKind($d)!=='none'){$a->register(self::ASSET_FX,['type'=>'script','src'=>$b.'season-fx.js']);$a->enqueue(self::ASSET_FX);}
    }
    /** Só HTML: CSS/JS/sessões/objeto permanecem. */
    public static function purge(): void {
        do_action('litespeed_purge_all');
        if(class_exists('wps_ic_cache_integrations')){try{\wps_ic_cache_integrations::purgeCacheFiles(false,true,'render-flip');}catch(\Throwable $e){}}
    }
}
