<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/** ArchCore Studio: fachada do motor (registro, schema, renderização, persistência, REST). */
final class Studio {
    public Registry $registry;public Schema $schema;public Renderer $renderer;public Store $store;public Router $router;
    public function __construct(private \ArchGTi\MundoM\Core\Runtime $core){}
    public function boot(): void {
        $this->registry=new Registry();Components::register($this->registry);Commerce::register($this->registry);Storefront::register($this->registry);
        $this->schema=new Schema($this->registry);$this->renderer=new Renderer($this->registry);
        $this->store=new Store($this->schema);$this->store->boot();$this->router=new Router($this);$this->router->boot();
        $this->core->assets()->register('ac-layout',['type'=>'style','src'=>plugins_url('assets/frontend/layout.css',ARCHGTI_MUNDOM_FILE),'dependencies'=>['tokens']]);
        $b=plugins_url('assets/frontend/',ARCHGTI_MUNDOM_FILE);
        $this->core->assets()->register('ac-commerce',['type'=>'style','src'=>$b.'commerce.css','dependencies'=>['ac-layout']]);
        $this->core->assets()->register('ac-commerce-js',['type'=>'script','src'=>$b.'commerce.js']);
        $this->core->assets()->register('ac-flow',['type'=>'style','src'=>$b.'flow.css','dependencies'=>['ac-commerce']]); // carrinho/checkout/pedido recebido
        add_action('wp_head',function(){if(wp_style_is('archgti-mundom-ac-layout','enqueued')||wp_style_is('archgti-mundom-ac-layout','done')||isset($GLOBALS['archcore_shell']))echo '<style id="archcore-design">'.Design::css().'</style>';},8);
        $this->registry->component('section-ref',['label'=>'Seção reutilizável','category'=>'layout','props'=>['layout'=>['type'=>'int','min'=>0,'max_v'=>99999999,'default'=>0]],
            'render'=>function($p,$c,$m){static $depth=0;if(!$p['layout']||$depth>3||get_post_type((int)$p['layout'])!==Store::CPT)return '';
                $d=!empty($m['ctx']['editor'])?($this->store->draft((int)$p['layout'])??$this->store->published((int)$p['layout'])):$this->store->published((int)$p['layout']);
                if(!$d||$d['kind']!=='section')return '';$depth++;$h=$this->renderer->renderNested($d,$m['ctx']);$depth--;return $h;},'assets'=>['ac-layout']]);
        add_action('init',function(){do_action('archgti_mundom/layout/register',$this->registry,$this);},20);
        // Locais de menu usados pelos componentes de cabeçalho/rodapé (o tema pode já ter os mesmos; o registro só soma).
        add_action('after_setup_theme',static function(){register_nav_menus(['primary'=>'Loja: menu principal','footer'=>'Loja: rodapé (ajuda)']);},20);
        add_action('rest_api_init',fn()=>(new Rest($this))->routes());
        Commerce::authHooks();Isolation::boot();
    }
    /** Cabeça do documento de prévia (CSS por URL absoluta + tokens editáveis). */
    public function previewHead(): string {
        $b=plugins_url('assets/frontend/',ARCHGTI_MUNDOM_FILE);
        return '<link rel="stylesheet" href="'.esc_url($b.'layout.css?ver='.ARCHGTI_MUNDOM_VERSION).'"><link rel="stylesheet" href="'.esc_url($b.'commerce.css?ver='.ARCHGTI_MUNDOM_VERSION).'"><style>'.Design::css().'</style>';
    }
    /** Renderização pública: só o publicado; enfileira apenas os assets dos componentes usados. */
    public function renderPublished(int $id,array $ctx=[]): string {
        $doc=$this->store->published($id);if(!$doc)return '';
        return $this->output($doc,$ctx);
    }
    public function output(array $doc,array $ctx=[]): string {
        $ctx+=['mobile'=>wp_is_mobile()];
        $html=$this->renderer->render($doc,$ctx);
        foreach($this->renderer->assets() as $a)$this->core->assets()->enqueue($a);
        return $html;
    }
}
