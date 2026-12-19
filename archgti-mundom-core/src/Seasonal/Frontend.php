<?php
namespace ArchGTi\MundoM\Core\Seasonal;
defined('ABSPATH') || exit;
/**
 * Tema sazonal na vitrine. Três camadas, cada uma no seu lugar:
 *  - cores: tokens --ac-* pelo emissor oficial do design (Layout\Design::css, via filtros) — ver Module;
 *  - componentes: faixa, banner de coleção e camada de efeitos, estilizados por assets/frontend/season.css (arquivo versionado);
 *  - efeitos: assets/frontend/season-fx.js (canvas; pausa com a aba oculta; respeita "reduzir movimento").
 * Nada aqui gera CSS. Carrinho, finalização, pedido recebido e conta nunca recebem tema.
 */
final class Frontend {
    private static bool $done=false;
    public static function active(): ?array {
        $s=State::get();if($s['active']==='')return null;
        $d=Themes::get($s['active'])['published']??null;
        return $d&&empty($d['baseline'])?$d:null;
    }
    public static function boot(): void {
        add_action('woocommerce_before_shop_loop',[self::class,'render'],1);
        add_action('wp_body_open',[self::class,'chrome'],1);
        add_filter('body_class',static fn($c)=>self::siteWide()&&($d=self::active())&&($o=self::ornamentKind($d))!=='none'?array_merge((array)$c,['acs-orn-'.$o]):$c);
    }
    /** O tema vale no site todo, menos onde o cliente paga ou mexe na conta. */
    public static function siteWide(): bool {
        if(is_admin()||!isset($GLOBALS['archcore_shell']))return false;
        return !in_array($GLOBALS['archcore_shell']['ctx']??'',['cart','checkout','thankyou','account'],true)&&empty($GLOBALS['archcore_shell']['preview']);
    }
    private static function collection(): bool {
        return self::siteWide()&&function_exists('is_shop')&&(is_shop()||is_product_taxonomy());
    }
    public static function fxKind(array $d): string {
        $k=$d['fx']??(Catalog::FX[$d['base']??($d['id']??'')]??'none');return isset(Catalog::FX_KINDS[$k])?$k:'none';
    }
    public static function ornamentKind(array $d): string {
        $k=$d['ornament']??(Catalog::ORN[$d['base']??($d['id']??'')]??'none');return isset(Catalog::ORN_KINDS[$k])?$k:'none';
    }
    /** Faixa no topo (no fluxo, não fixa) e camada de efeitos. */
    public static function chrome(): void {
        if(!self::siteWide()||!($d=self::active()))return;
        echo self::bandHtml($d),self::fxHtml($d);
    }
    public static function bandHtml(array $d): string {
        $b=$d['banner']??[];$path=Catalog::PATHS[$b['art']??'none']??'';
        $svg=$path!==''?'<span class="acs-band-art" aria-hidden="true"><svg viewBox="0 0 140 120" focusable="false"><path d="'.esc_attr($path).'"/></svg></span>':'';
        $t=(!empty($b['on'])&&($b['title']??'')!=='')?'<span class="acs-band-txt">'.esc_html($b['title']).'</span>':'';
        return '<div class="acs-band" role="region" aria-label="'.esc_attr('Campanha: '.$d['name']).'">'.$svg.'<span class="acs-band-name">'.esc_html($d['name']).'</span>'.$t.$svg.'</div>';
    }
    public static function fxHtml(array $d): string {
        $k=self::fxKind($d);return $k==='none'?'':'<canvas class="acs-fx" data-fx="'.esc_attr($k).'" aria-hidden="true"></canvas>';
    }
    /** Banner de coleção: no fluxo, abaixo da navegação e antes da grade. Só aparece com o botão "ligado" e título aprovado. */
    public static function render(): void {
        if(self::$done||!self::collection())return;
        $d=self::active();if(!$d)return;$h=self::html($d);if($h==='')return;
        self::$done=true;echo $h;
    }
    /** Espaço do ArchCore (main-content): antes da grade. Vazio sem tema ativo ou sem banner aprovado. */
    public static function slot(): string {ob_start();self::render();return (string)ob_get_clean();}
    public static function html(array $d,bool $force=false): string {
        $b=$d['banner']??[];
        if(!$force&&(empty($b['on'])||$b['title']===''))return '';
        $art=($b['art']??'none');$path=Catalog::PATHS[$art]??'';
        $id='acs-'.sanitize_html_class($d['id']??'x');$cta=$b['cta']!==''?$b['cta']:'Ver coleção';
        $h='<section class="acs-wrap" id="'.esc_attr($id).'" aria-labelledby="'.esc_attr($id).'-t"><div class="acs-card"><p class="acs-eyebrow">'.esc_html($d['name']).'</p><div class="acs-copy"><h2 id="'.esc_attr($id).'-t">'.esc_html($b['title']).'</h2>';
        if($b['text']!=='')$h.='<p>'.esc_html($b['text']).'</p>';
        if($b['url']!=='')$h.='<a class="acs-cta" href="'.esc_url($b['url']).'" aria-label="'.esc_attr($cta.': '.$b['title'].' ('.$d['name'].')').'">'.esc_html($cta).'</a>';
        $h.='</div>';
        if($path!=='')$h.='<span class="acs-artbox" aria-hidden="true"><svg viewBox="0 0 140 120" focusable="false"><path d="'.esc_attr($path).'"/></svg></span>';
        return $h.'</div></section>';
    }
}
