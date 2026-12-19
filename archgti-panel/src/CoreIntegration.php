<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class CoreIntegration {
    public const PALETTES = [
        'dark'=>['bg'=>'#11141B','sidebar'=>'#191E27','surface'=>'#1B202A','elevated'=>'#202530','border'=>'#303746','control-border'=>'#68758B','primary'=>'#819BFA','text'=>'#F1F3F8','muted'=>'#939DAF','success'=>'#74C9A6','warning'=>'#DCB476','error'=>'#E69A9A','on-primary'=>'#111A32','focus'=>'#A4B8FF'],
        'light'=>['bg'=>'#F4F6FA','sidebar'=>'#FFFFFF','surface'=>'#FFFFFF','elevated'=>'#EDF0F6','border'=>'#CFD5E1','control-border'=>'#7B879A','primary'=>'#405BC1','text'=>'#1B2334','muted'=>'#4A5568','success'=>'#256648','warning'=>'#80570C','error'=>'#AA3434','on-primary'=>'#FFFFFF','focus'=>'#405BC1'],
    ];
    public function boot(): void { add_action('archgti_mundom/register', [$this,'register']); }
    public function register(object $core): void {
        if (!method_exists($core,'apiVersion') || version_compare($core->apiVersion(), '1.0.0', '<')) return;
        foreach (self::PALETTES as $theme=>$colors) {
            $group = 'archpanel.'.$theme;
            $core->schema()->group($group, 'ArchPanel — '.($theme==='dark'?'escuro':'claro'), 'colors');
            $labels=['bg'=>'Fundo principal','sidebar'=>'Navegação','surface'=>'Superfície','elevated'=>'Superfície elevada','border'=>'Bordas dos cards','control-border'=>'Bordas dos controles','primary'=>'Destaque','text'=>'Texto principal','muted'=>'Texto secundário','success'=>'Sucesso','warning'=>'Aviso','error'=>'Erro','on-primary'=>'Texto sobre destaque','focus'=>'Foco'];
            foreach ($colors as $name=>$default) $core->schema()->register('archpanel.'.$theme.'.'.$name, ['type'=>'color','default'=>$default,'group'=>$group,'label'=>$labels[$name],'owner'=>'archgti-panel','public'=>false]);
        }
        $core->integrations()->register('archgti-panel', ['label'=>'ArchPanel','version'=>ARCHPANEL_VERSION,'requires_api'=>'1.0.0','contexts'=>['administration'],'components'=>[],'settings'=>['archpanel.*'],'active'=>static fn()=>false,'urls'=>static fn()=>[]]);
        add_filter('archgti_mundom/config_checks',[self::class,'contrastChecks'],10,2);
    }
    public static function contrastChecks(array $checks,array $config):array {
        foreach(self::PALETTES as$theme=>$defaults){
            $colors=[];foreach($defaults as$key=>$value)$colors[$key]=$config['archpanel.'.$theme.'.'.$key]??$value;
            foreach(['text','muted','primary','success','warning','error']as$text)foreach(['bg','surface','elevated','sidebar']as$surface){$ratio=\ArchGTi\MundoM\Core\Config\Contrast::ratio($colors[$text],$colors[$surface]);$checks[]=['message'=>'ArchPanel '.($theme==='dark'?'escuro':'claro').' · '.$text.' / '.$surface.' · contraste '.round($ratio,2),'passed'=>$ratio>=4.5];}
            foreach(['focus','control-border']as$control)foreach(['bg','surface','elevated','sidebar']as$surface){$ratio=\ArchGTi\MundoM\Core\Config\Contrast::ratio($colors[$control],$colors[$surface]);$checks[]=['message'=>'ArchPanel '.($theme==='dark'?'escuro':'claro').' · '.$control.' / '.$surface.' · contraste '.round($ratio,2),'passed'=>$ratio>=3];}
            $ratio=\ArchGTi\MundoM\Core\Config\Contrast::ratio($colors['on-primary'],$colors['primary']);$checks[]=['message'=>'ArchPanel · texto do botão '.($theme==='dark'?'escuro':'claro').' · contraste '.round($ratio,2),'passed'=>$ratio>=4.5];
        }
        return $checks;
    }
    public static function css(): string {
        $css = '';
        foreach (self::PALETTES as $theme=>$colors) {
            $rules = [];
            foreach ($colors as $name=>$default) {
                $value = function_exists('archgti_mundom') ? archgti_mundom()->config()->get('archpanel.'.$theme.'.'.$name, $default) : $default;
                if (!is_string($value) || !preg_match('/^#[0-9a-f]{6}$/iD', $value)) $value = $default;
                $rules[] = '--ap-'.$name.':'.$value;
            }
            $css .= 'html[data-ap-theme="'.$theme.'"]{'.implode(';', $rules).';color-scheme:'.$theme.'}';
        }
        return $css;
    }
}
