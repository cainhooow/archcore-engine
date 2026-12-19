<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/**
 * Tokens editáveis (cores, tipografia, raios, texturas). Só afetam páginas ArchCore; os tokens de produção não mudam.
 * Identidade: Experimento 1 aprovado pelo lojista (fundo escuro, azul elétrico do banner do astronauta, logo branco),
 * com a geometria arredondada do Experimento 2 / protótipo v3. Sem verde na interface.
 */
final class Design {
    public const OPT='archcore_design';
    public const COLORS=['bg'=>'#07090d','surface'=>'#0e1117','surface2'=>'#151922','line'=>'#232a37','text'=>'#f3f5f9','muted'=>'#9aa3b4','accent'=>'#3b7bff','accent2'=>'#7ea8ff','sale'=>'#ff5a5f','paper'=>'#e9eaec','ink'=>'#0b0d12'];
    public const RADII=['r-sm'=>[0,32,12],'r-md'=>[0,48,18],'r-lg'=>[0,48,24],'r-xl'=>[0,64,32],'r-pill'=>[0,999,999]];
    public const FONTS=['Outfit'=>'Outfit','Plus Jakarta Sans'=>'"Plus Jakarta Sans"','system'=>'system-ui,-apple-system,"Segoe UI",sans-serif'];
    public static function defaults(): array {return ['colors'=>self::COLORS,'radii'=>array_map(fn($r)=>$r[2],self::RADII),'font_head'=>'Outfit','font_body'=>'Plus Jakarta Sans','textures'=>['cem-l'=>0,'cem-d'=>0,'space'=>0]];}
    public static function get(): array {$s=get_option(self::OPT);return is_array($s)?array_replace_recursive(self::defaults(),$s):self::defaults();}
    public static function clean(array $in): array {
        $d=self::defaults();$o=$d;
        foreach(self::COLORS as $k=>$_)if(isset($in['colors'][$k])&&is_string($in['colors'][$k])&&preg_match('/^#[0-9a-fA-F]{6}$/D',$in['colors'][$k]))$o['colors'][$k]=strtolower($in['colors'][$k]);
        foreach(self::RADII as $k=>[$mn,$mx])if(isset($in['radii'][$k])&&is_numeric($in['radii'][$k]))$o['radii'][$k]=max($mn,min($mx,(int)$in['radii'][$k]));
        foreach(['font_head','font_body'] as $f)if(isset($in[$f])&&isset(self::FONTS[$in[$f]]))$o[$f]=$in[$f];
        foreach(['cem-l','cem-d','space'] as $t)if(isset($in['textures'][$t])&&is_numeric($in['textures'][$t]))$o['textures'][$t]=max(0,(int)$in['textures'][$t]);
        return $o;
    }
    public static function save(array $in): array {$c=self::clean($in);update_option(self::OPT,$c,false);do_action('archgti_mundom/design_saved');return $c;}
    /** CSS inline curto, gerado só de valores validados. */
    public static function css(): string {
        $d=self::get();$v='';
        foreach($d['colors'] as $k=>$c)$v.='--ac-'.$k.':'.$c.';';
        $v.='--ac-accent-fill:'.self::fill($d['colors']['accent']).';';
        $v.='--ac-accent2-rgb:'.implode(',',array_map('hexdec',str_split(ltrim($d['colors']['accent2'],'#'),2))).';--ac-accent-rgb:'.implode(',',array_map('hexdec',str_split(ltrim($d['colors']['accent'],'#'),2))).';--ac-announce-a:#0a1a3f;--ac-announce-b:#0d2a6b;--ac-announce-text:#dfe7ff;--ac-announce-line:rgba(126,168,255,.18);';
        foreach($d['radii'] as $k=>$n)$v.='--ac-'.$k.':'.(int)$n.'px;';
        $v.='--ac-font-head:'.self::FONTS[$d['font_head']].',system-ui,sans-serif;--ac-font-body:'.self::FONTS[$d['font_body']].',system-ui,sans-serif;';
        foreach($d['textures'] as $k=>$id){if($id&&($u=wp_get_attachment_image_url($id,'large')))$v.='--ac-'.$k.'-img:url("'.esc_url($u).'");';}
        // Camada de tema (ex.: tema sazonal ativo): mesmos tokens, mesmo emissor. Escuro vale no :root; claro, em html[data-ag-theme=light].
        foreach((array)apply_filters('archgti_mundom/design/tokens',[]) as $k=>$val)$v.=$k.':'.$val.';';
        $css=':root{'.$v.'}';$l='';
        foreach((array)apply_filters('archgti_mundom/design/tokens_light',[]) as $k=>$val)$l.=$k.':'.$val.';';
        return $l!==''?$css.'html[data-ag-theme="light"]{'.$l.'}':$css;
    }
    /** 1.2.0-alpha.15: tom do acento para fundos com texto branco — escurece só o necessário para 4,5:1 (WCAG AA). */
    public static function fill(string $hex): string {
        $rgb=array_map('hexdec',str_split(ltrim($hex,'#'),2));
        $lum=static function(array $c):float{$f=static fn($v)=>($v/=255)<=.03928?$v/12.92:(($v+.055)/1.055)**2.4;return .2126*$f($c[0])+.7152*$f($c[1])+.0722*$f($c[2]);};
        for($k=1.0;$k>.3;$k-=.02){$c=array_map(static fn($v)=>(int)round($v*$k),$rgb);if(1.05/($lum($c)+.05)>=4.5)return sprintf('#%02x%02x%02x',...$c);}
        return '#1d4fd8';
    }
}
