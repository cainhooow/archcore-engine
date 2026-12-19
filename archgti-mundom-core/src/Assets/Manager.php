<?php
namespace ArchGTi\MundoM\Core\Assets;
use ArchGTi\MundoM\Core\Config\Settings;
defined('ABSPATH') || exit;
final class Manager {
    private array $assets=[];
    private array $requested=[];
    private ?string $inlineTokens=null;
    private bool $inlinePrinted=false;
    public function __construct(private Settings $config) {}
    public function register(string $id,array $definition): void {
        if(!preg_match('/^[a-z][a-z0-9_.-]{0,80}$/D',$id)||isset($this->assets[$id]))throw new \InvalidArgumentException('Asset inválido ou repetido.');
        $this->assets[$id]=$definition+['dependencies'=>[],'version'=>ARCHGTI_MUNDOM_VERSION,'type'=>'style','owner'=>'core'];
    }
    public function boot(): void {
        $base=plugins_url('assets/frontend/',ARCHGTI_MUNDOM_FILE);
        $this->register('components',['type'=>'style','src'=>$base.'components.css','dependencies'=>['tokens']]);
        $this->register('ui',['type'=>'script','src'=>$base.'ui.js']);
        $this->register('auth',['type'=>'style','src'=>$base.'auth.css','dependencies'=>['tokens']]); // Account Manager: login, Google, passkey e Segurança
        add_action('wp_head',[$this,'printTokens'],7);
        add_action('wp_footer',[$this,'printTokens'],1);
        add_filter('css_do_concat',static fn($concat,$handle)=>$handle==='archgti-mundom-tokens'?false:$concat,10,2);
        add_filter('style_loader_tag',static function($tag,$handle){
            if($handle!=='archgti-mundom-tokens')return $tag;
            $processor=new \WP_HTML_Tag_Processor($tag);if($processor->next_tag()){$processor->set_attribute('data-no-optimize','1');$processor->add_class('wp-dark-mode-ignore');}return $processor->get_updated_html();
        },10,2);
        add_action('wp_enqueue_scripts',function(){
            do_action('archgti_mundom/enqueue',$this);
            foreach(array_keys($this->requested) as $id)$this->enqueue($id);
        },200);
    }
    public function enqueue(string $id): bool {
        $this->requested[$id]=true;
        if($id==='tokens'){
            if(wp_style_is('archgti-mundom-tokens','enqueued'))return true;
            $state=$this->config->state();
            if(empty($state['asset']['url']))return false;
            $inline=$state['asset']['inline']??null;
            if(is_string($inline) && strlen($inline)<=8192 && hash_equals($state['asset']['hash'],hash('sha256',$inline))){
                wp_register_style('archgti-mundom-tokens',false,[],$state['asset']['hash']);
                wp_enqueue_style('archgti-mundom-tokens');
                $this->inlineTokens=$inline;return true;
            }
            wp_enqueue_style('archgti-mundom-tokens',$state['asset']['url'],[],$state['asset']['hash']);return true;
        }
        return $this->load($id,[]);
    }
    private function load(string $id,array $chain): bool {
        if(in_array($id,$chain,true)||!isset($this->assets[$id]))return false;
        $chain[]=$id;$a=$this->assets[$id];$deps=[];
        foreach($a['dependencies'] as $dep){if($dep==='tokens'){$this->enqueue('tokens');$deps[]='archgti-mundom-tokens';}else{if(!$this->load($dep,$chain))return false;$deps[]='archgti-mundom-'.$dep;}}
        if($a['type']==='script')wp_enqueue_script('archgti-mundom-'.$id,$a['src'],$deps,$a['version'],['in_footer'=>true,'strategy'=>'defer']);
        else wp_enqueue_style('archgti-mundom-'.$id,$a['src'],$deps,$a['version']);
        return true;
    }
    public function definitions(): array {return $this->assets;}
    public function requested(): array {return array_keys($this->requested);}
    public function printTokens(): void {
        if($this->inlinePrinted||$this->inlineTokens===null||!wp_style_is('archgti-mundom-tokens','enqueued'))return;
        $this->inlinePrinted=true;
        // Generated exclusively from typed, public settings. Keep it out of CSS
        // aggregation/critical-CSS snapshots so publishing cannot reuse old values.
        echo '<style id="archgti-mundom-tokens-inline-css" class="wp-dark-mode-ignore" data-no-optimize="1">'.$this->inlineTokens.'</style>';
    }
    public function problems(): array {
        $problems=[];
        $visit=function($id,$chain=[])use(&$visit,&$problems){
            if($id==='tokens')return;
            if(in_array($id,$chain,true)){$problems[]='Dependência circular de asset: '.implode(' → ',array_merge($chain,[$id]));return;}
            if(!isset($this->assets[$id])){$problems[]='Asset não registrado: '.$id;return;}
            foreach($this->assets[$id]['dependencies'] as $dep)$visit($dep,array_merge($chain,[$id]));
        };
        foreach(array_keys($this->assets) as $id)$visit($id);
        return array_values(array_unique($problems));
    }
}
