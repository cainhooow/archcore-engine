<?php
namespace ArchGTi\MundoM\Core\Admin;
use ArchGTi\MundoM\Core\Runtime;
use ArchGTi\MundoM\Core\Diagnostics\Inspector;
defined('ABSPATH') || exit;
final class Controller {
    public const CAP='manage_archgti_mundom';
    private string $screen='';
    public function __construct(private Runtime $core,private Preview $preview,private Inspector $diagnostics) {}
    public function boot(): void {
        add_action('admin_menu',function(){
            add_menu_page('ArchGTi','ArchGTi',self::CAP,'archgti-mundom',[$this,'page'],'dashicons-admin-customizer',58);
            $this->screen=add_submenu_page('archgti-mundom','MundoM Core','MundoM Core',self::CAP,'archgti-mundom',[$this,'page']);
        });
        add_action('admin_enqueue_scripts',function($hook){if($hook!==$this->screen)return;
            $url=plugins_url('assets/admin/',ARCHGTI_MUNDOM_FILE);
            wp_enqueue_style('archgti-mundom-admin',$url.'admin.css',[],ARCHGTI_MUNDOM_VERSION);
            wp_enqueue_script('archgti-mundom-admin',$url.'admin.js',[],ARCHGTI_MUNDOM_VERSION,['in_footer'=>true,'strategy'=>'defer']);
            wp_add_inline_script('archgti-mundom-admin','window.AGCoreAdmin='.wp_json_encode(['rest'=>rest_url('archgti-mundom/v1/'),'nonce'=>wp_create_nonce('wp_rest')],JSON_HEX_TAG|JSON_HEX_AMP).';','before');
        });
        add_action('rest_api_init',[$this,'routes']);
    }
    public function permission(): bool|\WP_Error {return current_user_can(self::CAP)?true:new \WP_Error('ag_forbidden','Você não tem permissão para gerenciar o MundoM Core.',['status'=>is_user_logged_in()?403:401]);}
    public function routes(): void {
        $definitions=[
            '/state'=>['GET',fn()=> $this->state()],
            '/validate'=>['POST',fn($r)=>$this->core->config()->inspect($r->get_param('config'))],
            '/draft'=>['POST',fn($r)=>$this->core->config()->saveDraft($r->get_param('config'),(int)$r->get_param('base_revision'))],
            '/publish'=>['POST',fn($r)=>$this->core->config()->publish((int)$r->get_param('base_revision'),(string)$r->get_param('draft_version'))],
            '/preview'=>['POST',fn($r)=>$this->previewResponse($r)],
            '/history'=>['GET',fn($r)=>$this->core->config()->repository()->history(max(1,(int)$r->get_param('page')))],
            '/revisions/(?P<id>\d+)'=>['GET',fn($r)=>$this->core->config()->repository()->revision((int)$r['id'])],
            '/restore'=>['POST',fn($r)=>$this->core->config()->restore((int)$r->get_param('revision'),(int)$r->get_param('base_revision'))],
            '/export'=>['GET',fn()=>['format'=>'archgti-mundom-configuration','schema_version'=>1,'api_version'=>'1.0.0','config'=>$this->core->schema()->publicConfig($this->core->config()->all())]],
            '/import'=>['POST',fn($r)=>$this->import($r)],
            '/diagnostics'=>['GET',fn()=> $this->diagnostics->inspect()],
        ];
        foreach($definitions as $path=>[$methods,$callback])register_rest_route('archgti-mundom/v1',$path,['methods'=>$methods,'permission_callback'=>[$this,'permission'],'callback'=>function($request)use($callback){
            if(strlen($request->get_body() ?? "")>131072)return new \WP_Error('ag_too_large','O arquivo excede o limite de 128 KB.',['status'=>413]);
            $result=$callback($request);if(is_wp_error($result))return $result;
            $response=rest_ensure_response($result);$response->header('Cache-Control','private, no-store');return $response;
        }]);
    }
    private function state(): array {
        $fields=$this->core->schema()->fields();
        foreach($fields as &$field)unset($field['serialize'],$field['validate']);unset($field);
        return ['published'=>$this->core->config()->state(),'draft'=>$this->core->config()->draft(),'fields'=>$fields,'groups'=>$this->core->schema()->groups(),'diagnostics'=>$this->diagnostics->inspect()];
    }
    private function previewResponse(\WP_REST_Request $request): array|\WP_Error {
        $checked=$this->core->config()->inspect($request->get_param('config'));
        if(is_wp_error($checked))return $checked;
        return ['html'=>$this->preview->document($checked['config'],(string)$request->get_param('theme'),(string)$request->get_param('state')),'validation'=>$checked];
    }
    private function import(\WP_REST_Request $request): array|\WP_Error {
        $input=$request->get_param('document');
        if(!is_array($input)||($input['format']??'')!=='archgti-mundom-configuration'||($input['schema_version']??null)!==1||!isset($input['config']))return new \WP_Error('ag_import_format','Formato ou versão de importação não suportados.',['status'=>422]);
        $result=$this->core->config()->saveDraft($input['config'],(int)$request->get_param('base_revision'));
        if(!is_wp_error($result))$this->core->config()->repository()->audit('configuration.imported');
        return $result;
    }
    public function page(): void {
        if(!current_user_can(self::CAP))wp_die('Acesso não autorizado.');
        ?>
        <div id="ag-core-admin" class="ag-admin">
            <header class="ag-admin-header"><div><p class="ag-eyebrow">ARCHGTI / MUNDOM</p><h1>MundoM Core</h1><p>Configure, visualize e publique a identidade dos componentes integrados.</p></div><span id="ag-revision" class="ag-status">Carregando…</span></header>
            <div id="ag-live-message" class="ag-live-message" role="status" aria-live="polite"></div>
            <div class="ag-admin-toolbar"><div><strong id="ag-draft-status">Preparando a configuração</strong><span id="ag-scope"><?php echo esc_html(count($this->core->integrations()->all())." integrações registradas · mudanças restritas aos componentes integrados"); ?></span></div><div class="ag-toolbar-actions"><button type="button" class="ag-admin-button secondary" id="ag-reset-local">Desfazer alterações</button><button type="button" class="ag-admin-button secondary" id="ag-save-draft">Salvar rascunho</button><button type="button" class="ag-admin-button" id="ag-review">Validar e publicar</button></div></div>
            <div class="ag-admin-layout"><nav class="ag-admin-nav" aria-label="Seções do MundoM Core">
                <?php foreach(['overview'=>'Visão geral','colors'=>'Temas e cores','typography'=>'Tipografia','components'=>'Componentes','layout'=>'Layouts e responsividade','integrations'=>'Integrações','assets'=>'Performance e assets','history'=>'Histórico e backup','diagnostics'=>'Diagnóstico'] as $id=>$label)echo '<button type="button" data-ag-section="'.esc_attr($id).'">'.esc_html($label).'</button>'; ?>
            </nav><main id="ag-editor" class="ag-editor" aria-live="polite"></main>
            <aside class="ag-preview-panel"><div class="ag-preview-title"><div><span class="ag-eyebrow">PRÉVIA AO VIVO</span><h2>Antes de publicar</h2></div><select id="ag-preview-theme" aria-label="Tema da prévia"><option value="dark">Escuro</option><option value="light">Claro</option></select></div><div class="ag-preview-controls"><div class="ag-device-controls" role="group" aria-label="Largura da prévia"><button type="button" data-ag-width="375">Celular</button><button type="button" data-ag-width="768">Tablet</button><button type="button" data-ag-width="1366">Desktop</button></div><select id="ag-preview-state" aria-label="Estado dos componentes"><option value="normal">Normal</option><option value="hover">Hover</option><option value="focus">Foco</option><option value="disabled">Desabilitado</option><option value="loading">Carregando</option><option value="error">Erro</option></select></div><div id="ag-preview-viewport"><iframe id="ag-preview" title="Prévia interativa dos componentes" sandbox="allow-scripts"></iframe></div><p class="ag-preview-caption">A prévia é isolada. O visitante só recebe configurações publicadas.</p></aside></div>
            <dialog id="ag-publish-dialog" class="ag-admin-dialog"><h2>Revisar publicação</h2><div id="ag-publish-summary"></div><div class="ag-dialog-actions"><button type="button" class="ag-admin-button secondary" data-ag-cancel>Continuar editando</button><button type="button" class="ag-admin-button" id="ag-confirm-publish">Publicar configuração</button></div></dialog>
        </div>
        <?php
    }
}
