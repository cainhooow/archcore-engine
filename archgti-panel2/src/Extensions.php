<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/** Documentos de extensão nativos; nenhum HTML de wp-admin, Elementor ou iframe. */
final class Extensions {
    private static array $apps=[];
    public static function register(array $def): void {
        $id=(string)($def['id']??'');
        if(!preg_match('/^[a-z][a-z0-9-]{2,50}$/D',$id)||isset(self::$apps[$id])||empty($def['cap'])||!self::asset($def['script']??'')){
            _doing_it_wrong(__METHOD__,'Extensão requer identificador único, capacidade e script local do plugin.','2.0');return;
        }
        foreach((array)($def['styles']??[]) as $url)if(!self::asset($url))return;
        self::$apps[$id]=$def;
        Registry::add('view',['id'=>$id,'label'=>$def['label']??$id,'module'=>$def['module']??'Extensões','icon'=>$def['icon']??'box','order'=>$def['order']??150,'cap'=>$def['cap'],'href'=>Routing::url('extensao/'.$id),'blocks'=>static fn()=>[]]);
    }
    private static function asset(string $url): bool {
        $base=untrailingslashit(plugins_url()).'/';
        return str_starts_with($url,$base)&&!str_contains(rawurldecode($url),'..')&&!str_contains($url,'#');
    }
    public static function render(string $id): void {
        Registry::load();$def=self::$apps[$id]??null;
        if(!is_user_logged_in()){nocache_headers();wp_safe_redirect(add_query_arg('redirect',Routing::path('extensao/'.$id),Routing::url('login/')));exit;}
        App::headers();
        if(!$def){status_header(404);echo 'Extensão indisponível.';return;}
        if(!current_user_can('archpanel_access')||!current_user_can($def['cap'])){status_header(403);echo 'Acesso negado.';return;}
        $namespace=trim((string)($def['rest_namespace']??''),'/');
        if(!preg_match('#^[a-z0-9-]+/v[0-9]+$#D',$namespace)){status_header(503);echo 'Contrato da extensão inválido.';return;}
        $boot=['sdk'=>1,'id'=>$id,'rest'=>rest_url($namespace),'wp'=>rest_url('wp/v2'),'nonce'=>wp_create_nonce('wp_rest'),'home'=>Routing::url(),'login'=>Routing::url('login/'),'logout'=>html_entity_decode(wp_logout_url(Routing::url('login/'))),'base'=>Routing::path('extensao/'.$id),'locale'=>get_user_locale(),'version'=>(string)($def['version']??'')];
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><title>'.esc_html($def['label']??$id).'</title>';
        foreach((array)($def['styles']??[]) as $url)echo '<link rel="stylesheet" href="'.esc_url($url).'">';
        echo '</head><body><a href="'.esc_url(Routing::url()).'">← Voltar ao ArchPanel</a><main id="archpanel-extension"></main><script type="application/json" id="archpanel-extension-boot">'.wp_json_encode($boot,JSON_HEX_TAG|JSON_HEX_AMP).'</script><script type="module" src="'.esc_url($def['script']).'"></script></body></html>';
    }
}
