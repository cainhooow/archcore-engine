<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

final class Hubs {
    public function boot():void {
        add_action('rest_api_init',static function():void{
            register_rest_route('archpanel/v1','/diagnostics',['methods'=>'GET','permission_callback'=>Rest::permission('manage_options'),'callback'=>static fn()=>self::diagnostics()]);
        });
    }
    private static function add(array &$groups,string $group,string $label,string $url,string $capability,string $description=''):void {
        if(!current_user_can($capability))return;
        $groups[$group][$url]=['label'=>$label,'url'=>$url,'description'=>$description];
    }
    public static function reportGroups():array {
        $labels=[
            '/analytics/overview'=>'Visão geral das análises',
            '/analytics/products'=>'Produtos',
            '/analytics/revenue'=>'Receita',
            '/analytics/orders'=>'Pedidos',
            '/analytics/variations'=>'Variações',
            '/analytics/categories'=>'Categorias',
            '/analytics/coupons'=>'Cupons',
            '/analytics/taxes'=>'Impostos',
            '/analytics/downloads'=>'Downloads',
            '/analytics/stock'=>'Estoque',
            '/customers'=>'Clientes',
            '/analytics/settings'=>'Configurações das análises',
        ];
        $analytics=[];
        $classic=[];
        foreach(archpanel()->navigation()->native() as $menu){
            foreach(array_merge([$menu],$menu['children']) as $item){
                parse_str((string)wp_parse_url($item['url'],PHP_URL_QUERY),$query);
                $page=$query['page']??'';
                $path=$query['path']??'';
                if($page==='wc-reports'){
                    self::add($classic,'Relatórios adicionais','Relatórios clássicos do WooCommerce',$item['url'],$item['capability']);
                }elseif($page==='wc-admin'&&is_string($path)&&($path==='/customers'||str_starts_with($path,'/analytics/'))){
                    self::add($analytics,'WooCommerce Analytics',$labels[$path]??$item['label'],$item['url'],$item['capability']);
                }
            }
        }
        $group='WooCommerce Analytics';
        if(isset($analytics[$group])){
            $order=array_flip(array_keys($labels));
            uksort($analytics[$group],static function(string $a,string $b)use($order):int{
                parse_str((string)wp_parse_url($a,PHP_URL_QUERY),$first);
                parse_str((string)wp_parse_url($b,PHP_URL_QUERY),$second);
                return ($order[$first['path']]??PHP_INT_MAX)<=>($order[$second['path']]??PHP_INT_MAX);
            });
        }
        return $analytics+$classic;
    }
    public static function page(string $kind):void {
        $titles=['tools'=>['Ferramentas','Encontre os recursos de operação e manutenção.'],'settings'=>['Configurações','Organize a loja, as integrações e suas preferências.'],'reports'=>['Relatórios','Consulte os relatórios oficiais da loja.'],'media'=>['Mídia','Gerencie os arquivos e imagens da loja.']];
        [$title,$description]=$titles[$kind];$groups=[];
        if($kind==='settings'){
            self::add($groups,'Loja','Informações do negócio',Registry::url('business-info'),'manage_woocommerce','Unidades, identificação, contatos e horários compartilhados.');
            self::add($groups,'Sua conta','Preferências e tema',Registry::url('preferences'),'read','Aparência e atalhos pessoais.');
            self::add($groups,'Sua conta','Meu perfil',get_edit_profile_url(),'read');
            if(function_exists('WC'))foreach(['general'=>'Dados da loja','products'=>'Produtos e estoque','shipping'=>'Entrega','checkout'=>'Pagamentos','tax'=>'Impostos','account'=>'Contas e privacidade','email'=>'E-mails','advanced'=>'Configurações avançadas']as$tab=>$label){
                $url=admin_url('admin.php?page=wc-settings&tab='.$tab);
                if($tab==='tax'&&!wc_tax_enabled())$url=admin_url('admin.php?page=wc-settings&tab=general#woocommerce_calc_taxes');
                self::add($groups,'Loja',$label,$url,'manage_woocommerce');
            }
            self::add($groups,'WordPress','Configurações gerais',admin_url('options-general.php'),'manage_options');
            self::add($groups,'WordPress','Usuários e permissões',admin_url('users.php'),'list_users');
            self::add($groups,'WordPress','Plugins',admin_url('plugins.php'),'activate_plugins');
            self::add($groups,'WordPress','Atualizações',admin_url('update-core.php'),'update_core');
            self::add($groups,'ArchPanel','Diagnóstico e recuperação',Registry::url('diagnostics'),'manage_options');
            foreach (archpanel()->registry()->settings() as $setting) {
                self::add($groups,$setting['group'],$setting['label'],$setting['url'],$setting['capability'],$setting['description']);
            }
        }elseif($kind==='reports'){
            $groups=self::reportGroups();
        }elseif($kind==='media'){
            self::add($groups,'Biblioteca','Biblioteca de mídia',admin_url('upload.php'),'upload_files','Pesquise, selecione e edite os arquivos existentes.');
            self::add($groups,'Biblioteca','Enviar arquivos',admin_url('media-new.php'),'upload_files','Envio e processamento originais do WordPress.');
        }else{
            self::add($groups,'Operação','Biblioteca de mídia',admin_url('upload.php'),'upload_files');
            self::add($groups,'Operação','Enviar arquivos',admin_url('media-new.php'),'upload_files');
            self::add($groups,'Operação','Ajustar estoque',Registry::url('inventory'),'edit_products');
            self::add($groups,'Sistema','Saúde do site',admin_url('site-health.php'),'view_site_health_checks');
            self::add($groups,'Sistema','Exportar conteúdo',admin_url('export.php'),'export');
            self::add($groups,'Sistema','Importar conteúdo',admin_url('import.php'),'import');
            self::add($groups,'ArchPanel','Diagnóstico e recuperação',Registry::url('diagnostics'),'manage_options');
            foreach(archpanel()->registry()->tools()as$tool)self::add($groups,$tool['group'],$tool['label'],$tool['url'],$tool['capability'],$tool['description']);
        }
        if(in_array($kind,['tools','settings','media'],true))foreach(archpanel()->navigation()->native()as$group){
            if($group['slug']==='archgti-panel')continue;
            $wanted=$kind==='media'?preg_match('/upload|media|video/',$group['slug']):($kind==='tools'?in_array($group['section'],['FERRAMENTAS','INTEGRAÇÕES'],true):in_array($group['section'],['INTEGRAÇÕES','SISTEMA'],true)||str_contains($group['slug'],'archgti'));
            if(!$wanted)continue;
            foreach(array_merge([['label'=>$group['label'],'url'=>$group['url'],'capability'=>$group['capability']]],$group['children'])as$item)self::add($groups,$group['label'],$item['label'],$item['url'],$item['capability']);
        }
        $pt=['Available Tools'=>'Ferramentas disponíveis','Import'=>'Importar','Export'=>'Exportar','Site Health'=>'Saúde do site','Export Personal Data'=>'Exportar dados pessoais','Erase Personal Data'=>'Apagar dados pessoais','Scheduled Actions'=>'Tarefas agendadas','Tools'=>'Ferramentas do WordPress','Settings'=>'Ajustes','General'=>'Geral','Writing'=>'Escrita','Reading'=>'Leitura','Discussion'=>'Comentários','Media'=>'Mídia','Permalinks'=>'Endereços das páginas','Privacy'=>'Privacidade'];
        $about=['Loja'=>'Dados que o cliente vê e regras de venda.','Sua conta'=>'Só afeta o seu acesso.','WordPress'=>'Ajustes do sistema. Mude apenas com orientação técnica.','Operação'=>'Tarefas do dia a dia com arquivos e estoque.','Sistema'=>'Manutenção do site, para o suporte técnico.','WooCommerce Analytics'=>'Números oficiais de vendas, produtos e clientes.','Relatórios adicionais'=>'Visões clássicas do WooCommerce.'];
        $main=['settings'=>['Loja','Sua conta'],'tools'=>['Operação'],'reports'=>['WooCommerce Analytics','Relatórios adicionais'],'media'=>['Biblioteca']][$kind];
        uksort($groups,static fn($a,$b)=>(in_array($a,$main,true)?0:1)<=>(in_array($b,$main,true)?0:1));
        echo '<div class="ap-page-heading"><div><h1>'.esc_html($title).'</h1><p>'.esc_html($description).'</p></div></div><label class="ap-hub-search"><span>Buscar em '.esc_html(strtolower($title)).'</span><input type="search" data-ap-hub-search placeholder="Digite o nome do recurso…" autocomplete="off"></label><div class="ap-hub-grid" data-ap-hub>';
        foreach($groups as$label=>$items){
            $primary=in_array($label,$main,true);
            echo '<section class="ap-card ap-hub-group'.($primary?' ap-hub-primary':'').'"><h2>'.esc_html($pt[$label]??$label).'</h2>'.(isset($about[$label])?'<p class="ap-hub-about">'.esc_html($about[$label]).'</p>':'').($primary?'':'<details><summary>Mostrar '.count($items).' opção(ões) avançada(s)</summary>').'<div class="ap-hub-items">';
            foreach($items as$item)echo '<a class="ap-hub-item" href="'.esc_url($item['url']).'">'.Icons::get('arrow').'<span><strong>'.esc_html($pt[$item['label']]??$item['label']).'</strong>'.($item['description']!==''?'<small>'.esc_html($item['description']).'</small>':'').'</span></a>';
            echo '</div>'.($primary?'':'</details>').'</section>';
        }
        echo '</div><p class="ap-muted" data-ap-hub-empty '.($groups?'hidden':'').'>Nenhum recurso disponível para os filtros e permissões atuais.</p><p class="screen-reader-text" data-ap-hub-status role="status" aria-live="polite"></p>';
    }
    public static function diagnostics():array {
        $assets=[];foreach(glob(ARCHPANEL_DIR.'assets/*')as$file)if(is_file($file))$assets[basename($file)]=filesize($file);
        $compatibility=null;
        if(function_exists('wc_get_container')&&class_exists('Automattic\\WooCommerce\\Internal\\Features\\FeaturesController')){
            try{
                $controller=wc_get_container()->get(\Automattic\WooCommerce\Internal\Features\FeaturesController::class);
                if(method_exists($controller,'get_compatible_plugins_for_feature'))$compatibility=$controller->get_compatible_plugins_for_feature('custom_order_tables',true,false);
            }catch(\Throwable $e){/* An unavailable diagnostic must not block recovery. */}
        }
        return ['archpanel'=>ARCHPANEL_VERSION,'wordpress'=>get_bloginfo('version'),'woocommerce'=>defined('WC_VERSION')?WC_VERSION:null,'core_api'=>function_exists('archgti_mundom')?archgti_mundom()->apiVersion():null,'php'=>PHP_VERSION,'hpos'=>Navigation::hpos(),'hpos_compatibility'=>$compatibility,'timezone'=>wp_timezone_string(),'currency'=>function_exists('get_woocommerce_currency')?get_woocommerce_currency():null,'registered_routes'=>array_keys(archpanel()->registry()->routes()),'assets_bytes'=>$assets,'recovery'=>['query'=>'archpanel_native=1','constant'=>'ARCHPANEL_DISABLED','deactivation'=>true],'generated_at'=>current_datetime()->format(DATE_ATOM)];
    }
    public static function diagnosticsPage():void {
        $data=self::diagnostics();
        echo '<script type="application/json" id="ap-runtime-routes">'.wp_json_encode(archpanel()->navigation()->native(),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT).'</script>';
        echo '<div class="ap-page-heading"><div><h1>Diagnóstico</h1><p>Informações da administração e acesso de recuperação.</p></div><button type="button" class="ap-button ap-secondary" data-ap-export-diagnostics>Exportar diagnóstico</button></div><section class="ap-card ap-form-card"><h2>Ambiente</h2><dl class="ap-diagnostic-list">';
        foreach(['ArchPanel'=>$data['archpanel'],'WordPress'=>$data['wordpress'],'WooCommerce'=>$data['woocommerce']??'Não ativo','API do Core'=>$data['core_api']??'Fallback independente','PHP'=>$data['php'],'Pedidos'=>$data['hpos']?'HPOS':'Armazenamento clássico','Fuso horário'=>$data['timezone']]as$label=>$value)echo '<div><dt>'.esc_html($label).'</dt><dd>'.esc_html($value).'</dd></div>';
        echo '</dl></section><section class="ap-card"><h2>Conferir a operação</h2><p>Se uma tela falhar, comece pelo recurso afetado. Exporte o diagnóstico para compartilhar as versões com o suporte.</p><div class="ap-shortcut-links"><a class="ap-button ap-secondary" href="'.esc_url(admin_url('admin.php?page=wc-status')).'">Status do WooCommerce</a><a class="ap-button ap-secondary" href="'.esc_url(admin_url('site-health.php')).'">Saúde do site</a><a class="ap-button ap-secondary" href="'.esc_url(admin_url('admin.php?page=wc-status&tab=logs')).'">Registros de erro</a></div><h3>Compatibilidade com HPOS</h3>';
        $compatibility=$data['hpos_compatibility'];
        if($compatibility===null)echo '<p>Não foi possível consultar as declarações. Confira os recursos no WooCommerce.</p>';
        else{
            $issues=array_merge($compatibility['incompatible']??[],$compatibility['uncertain']??[]);
            echo '<p>'.($issues?'Há extensões que precisam de verificação. A ausência de declaração não comprova defeito funcional.':'As extensões consultadas não apresentam pendências de declaração.').'</p>';
            if($issues){echo '<ul>';foreach($issues as $plugin)echo '<li><code>'.esc_html($plugin).'</code> — '.(in_array($plugin,$compatibility['incompatible']??[],true)?'declara incompatibilidade':'sem declaração de compatibilidade').'</li>';echo '</ul>';}
        }
        echo '<a href="'.esc_url(admin_url('admin.php?page=wc-settings&tab=advanced&section=features')).'">Analisar os recursos e avisos do WooCommerce →</a></section><details class="ap-card ap-disclosure"><summary>Recuperação técnica</summary><div><p>Um administrador com acesso ao servidor pode definir <code>ARCHPANEL_DISABLED</code> no wp-config.php ou desativar somente <code>archgti-panel</code> por WP-CLI. Os dados da loja permanecem no WordPress e WooCommerce.</p></div></details><div class="ap-feedback" role="status" aria-live="polite"></div>';
    }
}
