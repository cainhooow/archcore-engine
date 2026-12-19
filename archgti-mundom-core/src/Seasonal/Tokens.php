<?php
namespace ArchGTi\MundoM\Core\Seasonal;
defined('ABSPATH') || exit;
/**
 * Tokens do tema sazonal no vocabulário do ArchCore (--ac-*). Função pura: o mesmo documento gera sempre os mesmos tokens.
 * O ArchCore usa tons derivados (accent2, surface2, acento em rgb, fundo do botão, barra de aviso); eles saem daqui, calculados
 * a partir das 6 cores que o lojista edita, e passam pelo mesmo emissor do design (Layout\Design::css), sem CSS de exceção.
 */
final class Tokens {
    private static function rgb(string $h): array {return array_map('hexdec',str_split(ltrim($h,'#'),2));}
    private static function hex(array $c): string {return sprintf('#%02x%02x%02x',...array_map(static fn($v)=>max(0,min(255,(int)round($v))),$c));}
    /** t=0 devolve a; t=1 devolve b. */
    public static function mix(string $a,string $b,float $t): string {$x=self::rgb($a);$y=self::rgb($b);return self::hex([$x[0]+($y[0]-$x[0])*$t,$x[1]+($y[1]-$x[1])*$t,$x[2]+($y[2]-$x[2])*$t]);}
    private static function ok(string $h): bool {return (bool)preg_match('/^#[0-9a-f]{6}$/Di',$h);}
    /** @return array<string,string> token => valor, ou [] se o modo não tem as cores essenciais. */
    public static function resolve(array $c): array {
        foreach(['bg','surface','text','muted','accent','line'] as $k)if(!isset($c[$k])||!self::ok($c[$k]))return [];
        $t=[];foreach(['bg','surface','text','muted','accent','line'] as $k)$t['--ac-'.$k]=strtolower($c[$k]);
        $t['--ac-accent-fill']=\ArchGTi\MundoM\Core\Layout\Design::fill($c['accent']);
        $t['--ac-accent2']=self::mix($c['accent'],'#ffffff',.28);
        $t['--ac-accent2-rgb']=implode(',',self::rgb($t['--ac-accent2']));
        $t['--ac-surface2']=self::mix($c['surface'],$c['text'],.08);
        $t['--ac-accent-rgb']=implode(',',self::rgb($c['accent']));
        $t['--ac-announce-a']=self::mix($c['bg'],$c['accent'],.16);
        $t['--ac-announce-b']=self::mix($c['bg'],$c['accent'],.30);
        $t['--ac-announce-text']=$c['text'];
        $t['--ac-announce-line']=self::mix($c['bg'],$c['accent'],.45);
        return $t;
    }
    public static function dark(array $d): array {return self::resolve($d['colors']['dark']??[]);}
    public static function light(array $d): array {return self::resolve($d['colors']['light']??[]);}
    /** Bloco CSS único, para a prévia do painel (o site usa o emissor do Design). */
    public static function css(array $d): string {
        $f=static function(array $t){$o='';foreach($t as $k=>$v)$o.=$k.':'.$v.';';return $o;};
        $css=':root{'.$f(self::dark($d)).'}';$l=self::light($d);if($l)$css.='html[data-ag-theme="light"]{'.$f($l).'}';return $css;
    }
}
