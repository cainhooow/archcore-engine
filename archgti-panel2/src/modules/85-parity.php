<?php
/** Complementos nativos sobre contratos públicos dos respectivos proprietários. */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

$endpoints = ['checkout_pay'=>'Pagar pedido','checkout_order_received'=>'Pedido recebido','myaccount_add_payment_method'=>'Adicionar pagamento','myaccount_delete_payment_method'=>'Excluir pagamento','myaccount_set_default_payment_method'=>'Pagamento padrão','myaccount_orders'=>'Pedidos','myaccount_view_order'=>'Ver pedido','myaccount_downloads'=>'Downloads','myaccount_edit_account'=>'Editar conta','myaccount_edit_address'=>'Editar endereço','myaccount_payment_methods'=>'Meios de pagamento','myaccount_lost_password'=>'Recuperar senha','logout'=>'Sair'];
archpanel2_settings([
    'id'=>'config-endpoints','label'=>'Endereços da conta e checkout','module'=>'Configurações','icon'=>'link','order'=>66,'cap'=>'manage_woocommerce',
    'help'=>'Use identificadores únicos, sem barras. Alterar estes endereços afeta links existentes; confira a conta e o checkout depois.',
    'fields'=>array_map(static fn($k,$v)=>['key'=>$k,'label'=>$v,'type'=>'text','max'=>80],array_keys($endpoints),$endpoints),
    'load'=>static function() use($endpoints){$r=[];foreach($endpoints as $k=>$v)$r[$k]=(string)get_option('woocommerce_'.$k.'_endpoint','');return $r;},
    'save'=>static function(array $d) use($endpoints){
        $used=[];foreach($endpoints as $k=>$v){$s=$d[$k];if($s!==''&&(!preg_match('/^[a-z0-9_-]+$/D',$s)||isset($used[$s])))return archpanel2_error('Use endereços únicos com letras minúsculas, números, hífen e sublinhado.',422,[$k=>'Endereço inválido ou repetido.']);if($s!=='')$used[$s]=true;}
        foreach($endpoints as $k=>$v)update_option('woocommerce_'.$k.'_endpoint',$d[$k]);
        WC()->query->init_query_vars();WC()->query->add_endpoints();flush_rewrite_rules(false);return true;
    },
]);

archpanel2_view([
    'id'=>'status-woocommerce','label'=>'Relatório do sistema WooCommerce','module'=>'Sistema','icon'=>'pulse','order'=>108,'cap'=>'manage_woocommerce',
    'blocks'=>static function(){
        $response=rest_do_request(new WP_REST_Request('GET','/wc/v3/system_status'));
        if($response->is_error())return [['type'=>'text','text'=>'O WooCommerce não disponibilizou o relatório do sistema.']];
        $rows=[];$flatten=static function($data,$prefix='')use(&$flatten,&$rows){foreach((array)$data as $k=>$v){$key=$prefix===''?(string)$k:$prefix.'.'.$k;if(preg_match('/(password|secret|token|api_key|license|email)/i',$key))continue;if(is_array($v)||is_object($v))$flatten($v,$key);else $rows[]=['cells'=>[$key,is_bool($v)?($v?'Sim':'Não'):(string)$v]];}};
        $flatten($response->get_data());return [['type'=>'table','title'=>'Relatório exportável','columns'=>['Item','Valor'],'rows'=>$rows,'export'=>true]];
    },
]);
archpanel2_view([
    'id'=>'ferramentas-woocommerce','label'=>'Ferramentas WooCommerce','module'=>'Sistema','icon'=>'gear','order'=>109,'cap'=>'manage_woocommerce',
    'help'=>'Executa somente a ferramenta escolhida, com a validação do WooCommerce. Não apaga pedidos, clientes, impostos ou sessões.',
    'blocks'=>static function(){return [['type'=>'text','text'=>'Limpeza de transientes, contagem de termos, permissões e recriação de páginas. Operações ficam registradas na auditoria.']];},
    'actions'=>array_combine(['clear_transients','expired_transients','recount_terms','reset_roles','install_pages'],array_map(static fn($id,$label)=>[
        'label'=>$label,'cap'=>'manage_woocommerce','confirm'=>'Executar esta ferramenta na loja? Confira backup e impacto antes de continuar.',
        'run'=>static function()use($id){$req=new WP_REST_Request('PUT','/wc/v3/system_status/tools/'.$id);$req->set_param('confirm',true);$r=rest_do_request($req);if($r->is_error())return archpanel2_error($r->get_data()['message']??'Ferramenta indisponível.',422);$d=$r->get_data();return empty($d['success'])?archpanel2_error(wp_strip_all_tags($d['message']??'A ferramenta não foi concluída.'),422):['message'=>wp_strip_all_tags($d['message']??'Concluído.')];}
    ],['clear_transients','expired_transients','recount_terms','reset_roles','install_pages'],['Limpar transientes do WooCommerce','Limpar transientes vencidos','Recontar termos','Restaurar permissões do WooCommerce','Criar páginas ausentes'])),
]);

archpanel2_view([
    'id'=>'saude-wordpress','label'=>'Saúde do WordPress','module'=>'Sistema','icon'=>'pulse','order'=>110,'cap'=>'view_site_health_checks',
    'help'=>'Testes locais do WordPress. Testes externos de loopback, HTTPS e serviços são executados individualmente sob demanda.',
    'blocks'=>static function(){require_once ABSPATH.'wp-admin/includes/admin.php';require_once ABSPATH.'wp-admin/includes/class-wp-site-health.php';$health=WP_Site_Health::get_instance();$tests=WP_Site_Health::get_tests();$rows=[];foreach($tests['direct'] as $id=>$test){$fn=$test['test'];$method=is_string($fn)?'get_test_'.$fn:'';if($method&&is_callable([$health,$method])){$r=$health->$method();$rows[]=['cells'=>[wp_strip_all_tags($r['label']??$id),['good'=>'Bom','recommended'=>'Recomendado','critical'=>'Crítico'][$r['status']??'']??'Não informado',wp_strip_all_tags($r['description']??'')]];}}return [['type'=>'table','title'=>'Testes diretos do WordPress','columns'=>['Teste','Estado','Resultado'],'rows'=>$rows,'export'=>true]];},
]);

if(function_exists('agce_report'))archpanel2_view([
    'id'=>'resultados-conversao','label'=>'Resultados de campanhas da loja','module'=>'Marketing','icon'=>'chart','order'=>47,'cap'=>'manage_woocommerce',
    'blocks'=>static function(){ $r=agce_report();return [
        ['type'=>'table','title'=>'Campanhas na loja (acumulado)','columns'=>['Campanha','Situação','Exibições','Cliques','Cupons','Pedidos','Receita atribuída','Desconto'],'export'=>true,'rows'=>array_map(static fn($c)=>['cells'=>[$c['title'],$c['state'],(string)$c['impression'],(string)$c['click'],(string)$c['coupon'],(string)$c['orders'],ap2_money($c['revenue']),ap2_money($c['discount'])]],$r['campaigns'])],
        ['type'=>'table','title'=>'Interesses confirmados e pendentes','columns'=>['Tipo','Situação','Registros','Pessoas'],'export'=>true,'rows'=>array_map(static fn($l)=>['cells'=>[$l['type'],$l['status'],(string)$l['n'],(string)$l['people']]],$r['leads'])],
        ['type'=>'text','text'=>'Atribuição respeita o consentimento e as regras do Conversion Engine. Não representa conciliação bancária.'],
    ];},
]);

archpanel2_view([
    'id'=>'downloads-relatorio','label'=>'Downloads de produtos','module'=>'Análises','icon'=>'chart','order'=>59,'cap'=>'view_woocommerce_reports',
    'blocks'=>static function(){global $wpdb;$rows=$wpdb->get_results("SELECT p.product_id,COUNT(*) downloads,MAX(l.timestamp) last_download FROM {$wpdb->prefix}wc_download_log l INNER JOIN {$wpdb->prefix}woocommerce_downloadable_product_permissions p ON p.permission_id=l.permission_id GROUP BY p.product_id ORDER BY downloads DESC LIMIT 100",ARRAY_A);return [['type'=>'table','title'=>'Downloads por produto (até 100)','columns'=>['Produto','Downloads','Último download'],'export'=>true,'rows'=>array_map(static fn($r)=>['cells'=>[get_the_title($r['product_id'])?:'#'.$r['product_id'],(string)$r['downloads'],$r['last_download']]],$rows?:[]),'empty'=>'Nenhum download registrado.']];},
]);

archpanel2_view([
    'id'=>'recursos-woocommerce','label'=>'Recursos do WooCommerce','module'=>'Sistema','icon'=>'gear','order'=>111,'cap'=>'manage_woocommerce',
    'help'=>'Recursos estáveis e experimentais registrados pelo WooCommerce. Migração de pedidos e alterações de armazenamento continuam protegidas pelo procedimento de qualificação financeira já encerrado.',
    'blocks'=>static function(){ $controller=wc_get_container()->get(\Automattic\WooCommerce\Internal\Features\FeaturesController::class);$rows=[];foreach($controller->get_features(true,true)as$id=>$f)$rows[]=['cells'=>[$id,wp_strip_all_tags($f['name']??$id),$controller->feature_is_enabled($id)?'Ativo':'Desativado',!empty($f['is_experimental'])?'Experimental':'Estável']];return [['type'=>'table','title'=>'Recursos registrados','columns'=>['Código','Recurso','Situação','Estágio'],'rows'=>$rows,'export'=>true]];},
    'actions'=>['alterar'=>['label'=>'Alterar recurso de interface','cap'=>'manage_woocommerce','confirm'=>'Este recurso muda o comportamento administrativo. Confira as dependências e o backup. Continuar?',
        'fields'=>[['key'=>'feature','label'=>'Código do recurso','type'=>'select','options'=>archpanel2_options(['analytics'=>'Análises','order_attribution'=>'Atribuição de pedidos','product_block_editor'=>'Editor de produtos em blocos','email_improvements'=>'Melhorias de e-mail'])],['key'=>'enabled','label'=>'Ativar','type'=>'boolean']],
        'run'=>static function($d){$c=wc_get_container()->get(\Automattic\WooCommerce\Internal\Features\FeaturesController::class);$f=$c->get_feature_definition($d['feature']);if(!$f)return archpanel2_error('Recurso indisponível nesta versão.',422);$disabled=$f['disabled']??false;if(is_callable($disabled))$disabled=$disabled();if($disabled)return archpanel2_error('O WooCommerce bloqueou este recurso por dependência.',409);$c->change_feature_enable($d['feature'],$d['enabled']);return $c->feature_is_enabled($d['feature'])===$d['enabled']?true:archpanel2_error('O WooCommerce não confirmou a alteração.',409);}
    ]],
]);

archpanel2_view(['id'=>'saude-testes-remotos','label'=>'Saúde: testes externos','module'=>'Sistema','icon'=>'pulse','order'=>110,'cap'=>'view_site_health_checks',
    'blocks'=>static fn()=>[['type'=>'text','text'=>'Execute apenas o teste desejado. Estes testes do WordPress consultam o próprio site ou serviços externos e podem levar alguns segundos. Não efetuam pagamentos nem enviam campanhas.']],
    'actions'=>array_combine(['loopback_requests','https_status','background_updates','dotorg_communication','page_cache'],array_map(static fn($test,$label)=>['label'=>$label,'cap'=>'view_site_health_checks','run'=>static function()use($test){require_once ABSPATH.'wp-admin/includes/admin.php';require_once ABSPATH.'wp-admin/includes/class-wp-site-health.php';$health=WP_Site_Health::get_instance();$method='get_test_'.$test;if(!is_callable([$health,$method]))return archpanel2_error('Teste indisponível nesta versão.',422);$r=$health->$method();return ['message'=>wp_strip_all_tags(($r['label']??'Concluído').': '.($r['description']??''))];}],['loopback_requests','https_status','background_updates','dotorg_communication','page_cache'],['Testar loopback','Testar HTTPS','Testar atualizações em segundo plano','Testar WordPress.org','Testar cache de página'])),
]);
