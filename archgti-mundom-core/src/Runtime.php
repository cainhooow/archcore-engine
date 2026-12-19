<?php
namespace ArchGTi\MundoM\Core;
defined('ABSPATH') || exit;
final class Runtime {
    private static ?self $instance=null;
    private bool $booted=false;
    private Config\Registry $schema;
    private Config\Settings $config;
    private Components\Library $ui;
    private Assets\Manager $assets;
    private Integrations\Registry $integrations;
    private Assets\Compiler $compiler;
    private Layout\Studio $studio;
    public static function instance(): self {return self::$instance??=new self();}
    public function boot(): void {
        if($this->booted)return;$this->booted=true;
        $this->schema=new Config\Registry();Config\Defaults::register($this->schema);
        $repository=new Config\Repository();$repository->boot();
        $this->compiler=new Assets\Compiler($this->schema);
        $this->config=new Config\Settings($this->schema,$repository,$this->compiler);
        $this->ui=new Components\Library();$this->ui->defaults();
        $this->integrations=new Integrations\Registry();
        $this->assets=new Assets\Manager($this->config);$this->assets->boot();
        do_action('archgti_mundom/register',$this);
        add_filter('archgti_mundom/config_checks',function($checks){
            foreach($this->assets->problems() as $message)$checks[]=['message'=>$message,'passed'=>false];
            foreach($this->integrations->all() as $item){
                if(!$item['compatible'])$checks[]=['message'=>'API incompatível: '.$item['label'],'passed'=>false];
                foreach($item['components'] as $id)if(!isset($this->ui->definitions()[$id]))$checks[]=['message'=>'Componente ausente: '.$id,'passed'=>false];
            }
            return $checks;
        });
        $this->studio=new Layout\Studio($this);$this->studio->boot();
        Seasonal\Module::boot();
        Security\Turnstile::boot();
        (new Assets\Invalidator($this->integrations))->boot();
        Theme\Compatibility::boot();
        (new Theme\Manager($this->config,$this->assets))->boot();
        $diagnostics=new Diagnostics\Inspector($this);
        $preview=new Admin\Preview($this);
        (new Admin\Controller($this,$preview,$diagnostics))->boot();
        add_shortcode('archgti_core_showcase',function(){
            $this->assets->enqueue('components');$this->assets->enqueue('ui');
            return '<div class="ag-showcase">'.$this->demo().'</div>';
        });
        add_action('wp_enqueue_scripts',function(){
            $post=get_post();
            if($post && has_shortcode($post->post_content,'archgti_core_showcase')){
                $this->assets->enqueue('components');$this->assets->enqueue('ui');
            }
        },180);
    }
    public function studio(): Layout\Studio {return $this->studio;}
    public function apiVersion(): string {return '1.0.0';}
    public function schema(): Config\Registry {return $this->schema;}
    public function config(): Config\Settings {return $this->config;}
    public function ui(): Components\Library {return $this->ui;}
    public function assets(): Assets\Manager {return $this->assets;}
    public function integrations(): Integrations\Registry {return $this->integrations;}
    public function compiler(): Assets\Compiler {return $this->compiler;}
    public function modules(): array {return ['runtime'=>'1.0.0','configuration'=>'1.0.0','design-tokens'=>'1.0.0','components'=>'1.0.0','assets'=>'1.0.0','themes'=>'1.0.0','administration'=>'1.0.0','diagnostics'=>'1.0.0'];}
    public function demo(): string {
        $u=$this->ui;$h='<header class="ag-demo-heading"><span class="ag-badge">Design System</span><h1>Seu estilo, em cada detalhe.</h1><p>Uma configuração compartilhada para a experiência Mundo Masculino.</p></header>';
        $h.='<div class="ag-demo-grid"><section class="ag-card"><h2>Botões e estados</h2><div class="ag-demo-row">'.$u->render('button',['text'=>'Adicionar ao carrinho','attributes'=>['data-ag-demo-action'=>'1']]).$u->render('button',['text'=>'Ver detalhes','secondary'=>true,'attributes'=>['data-ag-demo-action'=>'1']]).$u->render('button',['text'=>'Indisponível','disabled'=>true]).'</div><p class="ag-demo-feedback" role="status">Experimente os controles da prévia.</p>'.$u->render('quantity').'</section>';
        $h.='<section class="ag-card"><h2>Formulários</h2>'.$u->render('field',['label'=>'Seu nome','placeholder'=>'Como podemos chamar você?']).$u->render('field',['label'=>'E-mail','type'=>'email','placeholder'=>'voce@exemplo.com']).$u->render('select').$u->render('checkbox').'</section>';
        $h.=$u->render('card',['title'=>'Superfícies com identidade','content'=>'<p>Cores, tipografia e espaços vêm dos tokens publicados.</p>']).'<section class="ag-card"><h2>Mensagens e diálogos</h2>'.$u->render('alert').$u->render('alert',['state'=>'warning','text'=>'Confira as informações antes de continuar.']).$u->render('alert',['state'=>'error','text'=>'Revise o campo destacado.']).$u->render('modal').'</section>';
        $h.='<section class="ag-card"><h2>Navegação e informação</h2>'.$u->render('tabs').$u->render('tooltip').$u->render('pagination').'</section><section class="ag-card"><h2>Carregamento e estado vazio</h2>'.$u->render('loading').$u->render('skeleton').$u->render('empty').'</section></div>'.$u->render('table');
        foreach($u->definitions() as $id=>$definition) if($definition['owner']!=='core')$h.='<section class="ag-card ag-demo-extension"><h2>'.esc_html($definition['label']).'</h2>'.$u->preview($id).'</section>';
        return $h;
    }
}
