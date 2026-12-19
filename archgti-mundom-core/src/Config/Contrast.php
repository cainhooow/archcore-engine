<?php
namespace ArchGTi\MundoM\Core\Config;
defined('ABSPATH') || exit;
final class Contrast {
    public static function ratio(string $a,string $b): float {
        $luminance=static function($color){$c=sscanf($color,'#%02x%02x%02x');$c=array_map(static function($n){$s=$n/255;return $s<=0.04045?$s/12.92:(($s+0.055)/1.055)**2.4;},$c);return .2126*$c[0]+.7152*$c[1]+.0722*$c[2];};
        $x=$luminance($a);$y=$luminance($b);return (max($x,$y)+.05)/(min($x,$y)+.05);
    }
    public static function inspect(array $c): array {
        $checks=[];
        foreach(['dark'=>'Escuro','light'=>'Claro'] as $theme=>$label) {
            foreach(['text'=>'Texto','muted'=>'Texto secundário','success'=>'Sucesso','warning'=>'Aviso','error'=>'Erro'] as $text=>$name) foreach(['bg','surface-start','surface-end','field'] as $surface) {
                $ratio=self::ratio($c[$theme.'.'.$text],$c[$theme.'.'.$surface]);
                $checks[]=['label'=>$label.' · '.$name.' / '.$surface,'ratio'=>round($ratio,2),'minimum'=>4.5,'passed'=>$ratio>=4.5];
            }
            $ratio=self::ratio($c[$theme.'.on-primary'],$c[$theme.'.primary']);
            $checks[]=['label'=>$label.' · Texto do botão','ratio'=>round($ratio,2),'minimum'=>4.5,'passed'=>$ratio>=4.5];
            $ratio=self::ratio($c[$theme.'.on-primary'],$c[$theme.'.primary-hover']);
            $checks[]=['label'=>$label.' · Texto do botão em hover','ratio'=>round($ratio,2),'minimum'=>4.5,'passed'=>$ratio>=4.5];
            foreach(['bg','surface-start','surface-end','field'] as $surface){
                $ratio=self::ratio($c[$theme.'.focus'],$c[$theme.'.'.$surface]);
                $checks[]=['label'=>$label.' · Foco / '.$surface,'ratio'=>round($ratio,2),'minimum'=>3,'passed'=>$ratio>=3];
            }
        }
        return $checks;
    }
}
