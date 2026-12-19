<?php
namespace ArchGTi\MundoM\Core\Theme;
use ArchGTi\MundoM\Core\Config\Settings;
use ArchGTi\MundoM\Core\Assets\Manager as Assets;
defined('ABSPATH') || exit;
final class Manager {
    public function __construct(private Settings $config,private Assets $assets) {}
    private function native(): bool {return $this->config->get('theme.engine')==='native'&&!$this->config->darkModeActive();}
    public function boot(): void {
        add_filter('language_attributes',function($attributes){if(!$this->native()||is_admin())return $attributes;return $attributes.' data-ag-theme="'.($this->config->get('theme.default')==='light'?'light':'dark').'"';});
        add_filter('body_class',function($classes){if($this->native())$classes[]='ag-native-theme';return $classes;});
        add_action('wp_head',function(){
            if(!$this->native()||is_admin())return;
            $default=$this->config->get('theme.default');$remember=$this->config->get('theme.remember');
            echo '<script data-no-optimize="1" data-no-defer="1">(function(){var t='.wp_json_encode($default).';try{var s='.($remember?'localStorage.getItem("ag-mundom-theme")':'null').';if(["dark","light","system"].includes(s))t=s}catch(e){}if(t==="system")t=matchMedia("(prefers-color-scheme:dark)").matches?"dark":"light";document.documentElement.dataset.agTheme=t;})();</script>';
        },0);
        add_action('archgti_mundom/enqueue',function($assets){if($this->native()){$assets->enqueue('components');$assets->enqueue('ui');}});
        add_shortcode('archgti_theme_switcher',function(){if(!$this->native())return '';return '<button class="ag-button ag-theme-switch" type="button" data-ag-theme-toggle aria-label="Alternar tema escuro e claro">Alternar tema</button>';});
        add_action('wp_footer',function(){if(!$this->native())return;echo '<script type="application/json" id="ag-theme-config">'.wp_json_encode(['remember'=>(bool)$this->config->get('theme.remember'),'default'=>$this->config->get('theme.default')],JSON_HEX_TAG|JSON_HEX_AMP).'</script>';});
    }
}
