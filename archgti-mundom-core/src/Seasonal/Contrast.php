<?php
namespace ArchGTi\MundoM\Core\Seasonal;
defined('ABSPATH') || exit;
final class Contrast {
    public static function lum(string $hex): float {
        $c=array_map('hexdec',str_split(ltrim($hex,'#'),2));
        $f=static fn($v)=>($v/=255)<=.03928?$v/12.92:(($v+.055)/1.055)**2.4;
        return .2126*$f($c[0])+.7152*$f($c[1])+.0722*$f($c[2]);
    }
    public static function ratio(string $a,string $b): float {$x=self::lum($a);$y=self::lum($b);return (max($x,$y)+.05)/(min($x,$y)+.05);}
    /** Cor de texto (branco ou quase preto) que melhor lê sobre $bg. */
    public static function on(string $bg): string {return self::ratio('#ffffff',$bg)>=self::ratio('#111111',$bg)?'#ffffff':'#111111';}
    /** Problemas de leitura (WCAG AA 4,5:1) que impedem publicar: texto/secundário/destaque sobre fundo e cartão; branco sobre o botão. */
    public static function problems(array $doc): array {
        $out=[];if(!empty($doc['baseline']))return $out;
        foreach(['dark'=>'escuro','light'=>'claro'] as $m=>$label){
            $c=$doc['colors'][$m]??[];if(!$c)continue;
            foreach([['text','bg','texto e fundo'],['text','surface','texto e cartão'],['muted','bg','texto secundário e fundo'],['muted','surface','texto secundário e cartão'],['accent','bg','destaque e fundo'],['accent','surface','destaque e cartão']] as [$f,$b,$n])
                if(isset($c[$f],$c[$b])&&self::ratio($c[$f],$c[$b])<4.5)$out[]='Modo '.$label.': contraste baixo entre '.$n.'.';
            if(isset($c['accent-fill'])&&self::ratio('#ffffff',$c['accent-fill'])<4.5)$out[]='Modo '.$label.': o texto branco do botão fica difícil de ler.';
        }
        return $out;
    }
}
