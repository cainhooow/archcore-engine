<?php
/** Sistema, relatórios e dashboard. */
defined('ABSPATH') || exit;

function ap2_plugin_api(): void { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
function ap2_plugin_file(string $id): string|WP_Error {
    ap2_plugin_api();
    foreach (array_keys(get_plugins()) as $file) if (md5($file) === $id) return $file;
    return archpanel2_error('Plugin não encontrado.', 404);
}
/** Desativar estes deixaria o painel ou a loja inacessíveis. */
function ap2_protected_plugin(string $file): bool { return in_array(dirname($file), ['archgti-panel2', 'woocommerce'], true); }

archpanel2_resource([
    'id' => 'plugins', 'label' => 'Plugins', 'singular' => 'Plugin', 'module' => 'Sistema', 'icon' => 'plug', 'order' => 100,
    'help' => 'Instalação e remoção continuam na administração legada.',
    'caps' => ['list' => 'activate_plugins', 'update' => 'activate_plugins'],
    'columns' => [['key' => 'name', 'label' => 'Plugin'], ['key' => 'version', 'label' => 'Versão'], ['key' => 'update', 'label' => 'Atualização'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
    'filters' => [['key' => 'status', 'label' => 'Situação', 'options' => [['value' => 'active', 'label' => 'Ativos'], ['value' => 'inactive', 'label' => 'Inativos']]]],
    'list' => static function (array $q): array {
        ap2_plugin_api();
        $updates = get_site_transient('update_plugins')->response ?? [];
        $rows = [];
        foreach (get_plugins() as $file => $data) {
            $active = is_plugin_active($file);
            if ($q['search'] !== '' && mb_stripos($data['Name'], $q['search']) === false) continue;
            if (($q['filters']['status'] ?? '') && ($q['filters']['status'] === 'active') !== $active) continue;
            $rows[] = ['id' => md5($file), 'name' => $data['Name'], 'version' => $data['Version'], 'update' => isset($updates[$file]) ? 'Nova versão ' . $updates[$file]->new_version : '—', 'status' => $active ? 'Ativo' : 'Inativo'];
        }
        return ['total' => count($rows), 'items' => array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page'])];
    },
    'get' => static function (string $id) {
        $file = ap2_plugin_file($id);
        if (is_wp_error($file)) return $file;
        $data = get_plugins()[$file];
        return ['_title' => $data['Name'], '_active' => is_plugin_active($file), '_protected' => ap2_protected_plugin($file),
            '_panels' => [['type' => 'stats', 'items' => [['label' => 'Versão', 'value' => $data['Version']], ['label' => 'Autor', 'value' => wp_strip_all_tags($data['Author'])], ['label' => 'Situação', 'value' => is_plugin_active($file) ? 'Ativo' : 'Inativo']]], ['type' => 'text', 'title' => 'Descrição', 'text' => wp_strip_all_tags($data['Description'])]],
            '_links' => [['label' => 'Gerenciar na administração legada', 'legacy' => 'plugins.php']]];
    },
    'fields' => [],
    'actions' => [
        'ativar' => ['label' => 'Ativar', 'cap' => 'activate_plugins', 'confirm' => 'Ativar este plugin?', 'visible' => static fn($v) => !$v['_active'],
            'run' => static function (string $id) {
                $file = ap2_plugin_file($id);
                if (is_wp_error($file)) return $file;
                $r = activate_plugin($file);
                return is_wp_error($r) ? archpanel2_error($r->get_error_message()) : true;
            }],
        'desativar' => ['label' => 'Desativar', 'cap' => 'activate_plugins', 'danger' => true, 'confirm' => 'Desativar pode interromper funções da loja.', 'visible' => static fn($v) => $v['_active'] && !$v['_protected'],
            'run' => static function (string $id) {
                $file = ap2_plugin_file($id);
                if (is_wp_error($file)) return $file;
                if (ap2_protected_plugin($file)) return archpanel2_error('Este plugin é essencial ao painel.', 403);
                if (is_multisite() && is_plugin_active_for_network($file) && !current_user_can('manage_network_plugins')) return archpanel2_error('Plugin ativo na rede: só o administrador da rede desativa.', 403);
                deactivate_plugins($file);
                return true;
            }],
    ],
]);

archpanel2_resource([
    'id' => 'temas', 'label' => 'Temas', 'singular' => 'Tema', 'module' => 'Sistema', 'icon' => 'brush', 'order' => 101,
    'caps' => ['list' => 'switch_themes', 'update' => 'switch_themes'],
    'columns' => [['key' => 'name', 'label' => 'Tema'], ['key' => 'version', 'label' => 'Versão'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
    'list' => static function (array $q): array {
        $current = get_stylesheet();
        $rows = [];
        foreach (wp_get_themes(['allowed' => null]) as $slug => $theme) if ($q['search'] === '' || mb_stripos($theme->get('Name'), $q['search']) !== false) $rows[] = ['id' => $slug, 'name' => $theme->get('Name'), 'version' => $theme->get('Version'), 'status' => $slug === $current ? 'Em uso' : 'Instalado'];
        return ['total' => count($rows), 'items' => array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page'])];
    },
    'get' => static function (string $id) {
        $theme = wp_get_theme($id);
        if (!$theme->exists()) return archpanel2_error('Tema não encontrado.', 404);
        return ['_title' => $theme->get('Name'), '_current' => $id === get_stylesheet(), '_panels' => [['type' => 'stats', 'items' => [['label' => 'Versão', 'value' => $theme->get('Version')], ['label' => 'Situação', 'value' => $id === get_stylesheet() ? 'Em uso' : 'Instalado']]], ['type' => 'text', 'title' => 'Descrição', 'text' => wp_strip_all_tags($theme->get('Description'))]]];
    },
    'fields' => [],
    'actions' => ['ativar' => ['label' => 'Usar este tema', 'cap' => 'switch_themes', 'danger' => true, 'confirm' => 'Trocar o tema muda a aparência da loja imediatamente.', 'visible' => static fn($v) => !$v['_current'],
        'run' => static function (string $id) {
            $theme = wp_get_theme($id);
            if (!$theme->exists() || !$theme->is_allowed()) return archpanel2_error('Tema não disponível.', 403);
            switch_theme($id);
            return true;
        }]],
]);

/* ---------- Atualizações: usam os atualizadores nativos do WordPress ---------- */
function ap2_upgrader_ready(): true|WP_Error {
    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/misc.php';
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    require_once ABSPATH . 'wp-admin/includes/theme.php';
    require_once ABSPATH . 'wp-admin/includes/update.php';
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    if (get_filesystem_method() !== 'direct') return archpanel2_error('Este servidor exige credenciais de arquivo para atualizar. Use a administração legada.', 409);
    if (function_exists('set_time_limit')) @set_time_limit(300);
    return true;
}
/** Executa um atualizador sem deixar a saída dele contaminar a resposta e traduz a falha. */
function ap2_upgrade(callable $run): true|WP_Error {
    $skin = new Automatic_Upgrader_Skin();
    ob_start();
    $result = $run($skin);
    ob_end_clean();
    // Os atualizadores em lote devolvem um resultado por item; qualquer falha reprova o conjunto.
    $failure = null;
    foreach (is_array($result) ? $result : [$result] as $one) if (!$one || is_wp_error($one)) { $failure = $one; break; }
    if ($failure === null && !($result === [] || $result === false)) return true;
    $error = is_wp_error($failure) ? $failure : (is_wp_error($skin->result) ? $skin->result : $skin->get_errors());
    return archpanel2_error('A atualização não foi concluída. ' . wp_strip_all_tags($error->get_error_message() ?: 'Verifique o registro de erros.'), 409);
}
function ap2_pending_updates(): array {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $plugins = [];
    $names = get_plugins();
    foreach (get_site_transient('update_plugins')->response ?? [] as $file => $u) if (isset($names[$file])) $plugins[$file] = ['name' => $names[$file]['Name'], 'from' => $names[$file]['Version'], 'to' => $u->new_version, 'package' => !empty($u->package)];
    $themes = [];
    foreach (get_site_transient('update_themes')->response ?? [] as $slug => $u) {
        $theme = wp_get_theme($slug);
        if ($theme->exists()) $themes[$slug] = ['name' => $theme->get('Name'), 'from' => $theme->get('Version'), 'to' => $u['new_version'], 'package' => !empty($u['package'])];
    }
    $core = null;
    foreach (get_site_transient('update_core')->updates ?? [] as $u) if (($u->response ?? '') === 'upgrade') { $core = $u; break; }
    return ['plugins' => $plugins, 'themes' => $themes, 'core' => $core, 'translations' => function_exists('wp_get_translation_updates') ? wp_get_translation_updates() : []];
}
function ap2_update_actions(): array {
    $pending = ap2_pending_updates();
    $backup = ['key' => 'backup', 'label' => 'Tenho um backup recente dos arquivos e do banco', 'type' => 'boolean', 'required' => true];
    $confirmed = static fn(array $d) => !empty($d['backup']) ? ap2_upgrader_ready() : archpanel2_error('Confirme o backup antes de atualizar.', 422, ['backup' => 'Obrigatório.']);
    $actions = ['verificar' => ['label' => 'Verificar agora', 'cap' => 'update_plugins', 'run' => static function () { require_once ABSPATH . 'wp-includes/update.php'; wp_update_plugins(); wp_update_themes(); wp_version_check(); return true; }]];
    foreach (['plugins' => ['atualizar-plugin', 'Atualizar plugin', 'update_plugins', 'O plugin é substituído pela nova versão e continua ativo.'], 'themes' => ['atualizar-tema', 'Atualizar tema', 'update_themes', 'O tema é substituído; alterações feitas direto nos arquivos se perdem.']] as $kind => [$id, $label, $capability, $confirm]) {
        $options = [];
        foreach ($pending[$kind] as $key => $u) if ($u['package']) $options[$key] = $u['name'] . ' → ' . $u['to'];
        if (!$options) continue;
        $actions[$id] = ['label' => $label, 'cap' => $capability, 'danger' => true, 'confirm' => $confirm,
            'fields' => [['key' => 'item', 'label' => 'O que atualizar', 'type' => 'select', 'required' => true, 'options' => archpanel2_options($options)], $backup],
            'run' => static function (array $d) use ($kind, $confirmed) {
                $ok = $confirmed($d);
                if (is_wp_error($ok)) return $ok;
                return ap2_upgrade(static fn($skin) => $kind === 'plugins' ? (new Plugin_Upgrader($skin))->bulk_upgrade([$d['item']]) : (new Theme_Upgrader($skin))->bulk_upgrade([$d['item']]));
            }];
    }
    if ($pending['core']) {
        $core = $pending['core'];
        $actions['atualizar-wordpress'] = ['label' => 'Atualizar WordPress', 'cap' => 'update_core', 'danger' => true, 'confirm' => 'Atualizar o WordPress para ' . $core->current . '? A loja fica em manutenção durante a troca.', 'fields' => [$backup],
            'run' => static function (array $d) use ($confirmed, $core) {
                $ok = $confirmed($d);
                if (is_wp_error($ok)) return $ok;
                return ap2_upgrade(static fn($skin) => (new Core_Upgrader($skin))->upgrade($core));
            }];
    }
    if ($pending['translations']) {
        $actions['atualizar-traducoes'] = ['label' => 'Atualizar traduções', 'cap' => 'update_plugins', 'confirm' => 'Baixar as traduções pendentes?',
            'run' => static function () {
                $ok = ap2_upgrader_ready();
                if (is_wp_error($ok)) return $ok;
                return ap2_upgrade(static fn($skin) => (new Language_Pack_Upgrader($skin))->bulk_upgrade());
            }];
    }
    if ((int) get_option('db_version') !== (int) $GLOBALS['wp_db_version']) {
        $actions['atualizar-banco'] = ['label' => 'Atualizar o banco do WordPress', 'cap' => 'update_core', 'confirm' => 'Aplicar a atualização de banco exigida pela versão instalada?', 'run' => static function () { require_once ABSPATH . 'wp-admin/includes/upgrade.php'; wp_upgrade(); return true; }];
    }
    return $actions;
}
archpanel2_view([
    'id' => 'atualizacoes', 'label' => 'Atualizações', 'module' => 'Sistema', 'icon' => 'refresh', 'order' => 102, 'cap' => 'update_plugins',
    'help' => 'Faça um backup antes. Itens sem pacote de atualização (licença) são atualizados pelo fornecedor.',
    'blocks' => static function (): array {
        $p = ap2_pending_updates();
        $table = static fn(string $title, array $items) => ['type' => 'table', 'title' => $title, 'columns' => ['Nome', 'Instalada', 'Disponível', 'Como aplicar'], 'empty' => 'Nada pendente na última verificação.',
            'rows' => array_values(array_map(static fn($u) => ['cells' => [$u['name'], $u['from'], $u['to'], $u['package'] ? 'Por aqui' : 'Pelo fornecedor']], $items))];
        return [
            ['type' => 'stats', 'items' => [['label' => 'WordPress', 'value' => get_bloginfo('version') . ($p['core'] ? ' → ' . $p['core']->current : '')], ['label' => 'Plugins com atualização', 'value' => (string) count($p['plugins'])], ['label' => 'Temas com atualização', 'value' => (string) count($p['themes'])], ['label' => 'Traduções pendentes', 'value' => (string) count($p['translations'])]]],
            $table('Plugins pendentes', $p['plugins']),
            $table('Temas pendentes', $p['themes']),
        ];
    },
    'actions' => static fn() => ap2_update_actions(),
]);

archpanel2_health('Banco de dados', static function () { global $wpdb; return [(bool) $wpdb->get_var('SELECT 1'), $wpdb->db_version()]; });
archpanel2_health('PHP', static fn() => [version_compare(PHP_VERSION, '8.1', '>='), PHP_VERSION]);
archpanel2_health('HTTPS', static fn() => [is_ssl(), is_ssl() ? 'Conexão segura' : 'Sem HTTPS neste acesso']);
archpanel2_health('Tarefas agendadas', static fn() => [!(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON), defined('DISABLE_WP_CRON') && DISABLE_WP_CRON ? 'WP-Cron desativado (exige cron do servidor)' : 'WP-Cron ativo']);
archpanel2_health('WooCommerce', static fn() => [function_exists('WC'), function_exists('WC') ? WC()->version . ' · pedidos em ' . (\Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'HPOS' : 'CPT') : 'Inativo']);
archpanel2_health('Envio de arquivos', static fn() => [wp_is_writable(wp_upload_dir()['basedir']), size_format(wp_max_upload_size()) . ' por arquivo']);
archpanel2_health('Elementor', static fn() => [true, defined('ELEMENTOR_VERSION') ? 'Edição pela administração legada' : 'Não instalado']);

archpanel2_view([
    'id' => 'diagnostico', 'label' => 'Diagnóstico e manutenção', 'module' => 'Sistema', 'icon' => 'pulse', 'order' => 103, 'cap' => 'manage_options',
    'blocks' => static fn() => [
        ['type' => 'table', 'title' => 'Saúde', 'columns' => ['Item', 'Estado', 'Detalhe'], 'rows' => array_map(static fn($r) => ['cells' => $r], \ArchGTi\Panel2\Registry::healthRows())],
        ['type' => 'stats', 'items' => [['label' => 'Memória do PHP', 'value' => (string) ini_get('memory_limit')], ['label' => 'Tempo máximo', 'value' => ini_get('max_execution_time') . 's'], ['label' => 'ArchPanel', 'value' => ARCHPANEL2_VERSION]]],
    ],
    'actions' => [
        'transientes' => ['label' => 'Limpar dados temporários vencidos', 'cap' => 'manage_options', 'run' => static function () { delete_expired_transients(true); return ['message' => 'Dados temporários vencidos removidos.']; }],
        'cache' => ['label' => 'Limpar cache de objetos e de páginas', 'cap' => 'manage_options', 'confirm' => 'A loja pode ficar mais lenta por alguns minutos.', 'run' => static function () { wp_cache_flush(); do_action('litespeed_purge_all'); return ['message' => 'Cache limpo.']; }],
        'produtos' => ['label' => 'Recalcular dados de produtos', 'cap' => 'manage_woocommerce', 'run' => static function () { if (!function_exists('wc_delete_product_transients')) return archpanel2_error('WooCommerce inativo.'); wc_delete_product_transients(); return ['message' => 'Dados de produtos recalculados.']; }],
    ],
]);

/** Linhas finais do registro do PHP, com caminhos e segredos ocultados. */
function ap2_log_lines(): array {
    $file = is_string(WP_DEBUG_LOG) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
    if (!is_readable($file)) return [];
    $handle = fopen($file, 'r');
    $size = filesize($file);
    fseek($handle, max(0, $size - 60000));
    $lines = preg_split('/\R/', (string) stream_get_contents($handle));
    fclose($handle);
    return array_map(static function (string $line): array {
        $line = str_replace([ABSPATH, WP_CONTENT_DIR], ['', 'wp-content'], $line);
        $line = preg_replace('/\b(Bearer|Basic)\s+[^\s,"\']+/i', '$1 [oculto]', $line);
        $line = preg_replace('/((?:pass|senha|token|secret|key|authorization|nonce)[\w-]*\s*["\']?\s*[:=]\s*)[^\s,&]+/i', '$1[oculto]', $line);
        $line = preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/', '[e-mail]', (string) $line);
        return ['cells' => [mb_substr((string) $line, 0, 400)]];
    }, array_reverse(array_slice(array_filter($lines), -100)));
}
archpanel2_view([
    'id' => 'registros', 'label' => 'Registros e auditoria', 'module' => 'Sistema', 'icon' => 'list', 'order' => 104, 'cap' => 'manage_options',
    'blocks' => static function (array $params): array {
        $audit = \ArchGTi\Panel2\Audit::rows(max(1, (int) ($params['page'] ?? 1)), 50, (string) ($params['search'] ?? ''));
        return [
            ['type' => 'table', 'title' => 'Auditoria do painel (' . $audit['total'] . ')', 'columns' => ['Quando', 'Quem', 'Ação', 'Área', 'Registro', 'Campos'], 'empty' => 'Nenhuma ação registrada.',
                'rows' => array_map(static fn($r) => ['cells' => [get_date_from_gmt($r['created_at'], 'd/m/Y H:i:s'), get_userdata((int) $r['user_id'])->display_name ?? '—', $r['action'], $r['resource'], $r['object_id'], $r['fields']]], $audit['rows'])],
            ['type' => 'table', 'title' => 'Registro de erros do PHP', 'columns' => ['Linha'], 'rows' => ap2_log_lines(), 'empty' => 'Sem registro de erros disponível.', 'note' => 'E-mails, chaves e caminhos são ocultados.'],
        ];
    },
]);

/* ---------- Administração legada e rotas ---------- */
archpanel2_view([
    'id' => 'legado', 'label' => 'Administração legada', 'module' => 'Sistema', 'icon' => 'external', 'order' => 105, 'cap' => 'archpanel_legacy',
    'help' => 'Telas originais do WordPress, WooCommerce e Elementor, para o que ainda não existe no ArchPanel.',
    'blocks' => static fn() => [['type' => 'legacy', 'links' => [
        ['label' => 'Painel do WordPress', 'path' => 'index.php'], ['label' => 'WooCommerce', 'path' => 'admin.php?page=wc-admin'], ['label' => 'Plugins', 'path' => 'plugins.php'],
        ['label' => 'Atualizações', 'path' => 'update-core.php'], ['label' => 'Aparência', 'path' => 'themes.php'], ['label' => 'Saúde do site', 'path' => 'site-health.php'],
    ]]],
]);
archpanel2_settings([
    'id' => 'rotas', 'label' => 'Endereços e acesso', 'module' => 'Sistema', 'icon' => 'lock', 'order' => 106, 'cap' => 'manage_options',
    'help' => 'Ao proteger o wp-admin, só pessoas autorizadas o abrem, a partir do ArchPanel. Recuperação: criar o arquivo wp-content/archpanel2-recovery.',
    'fields' => [
        ['key' => 'base', 'label' => 'Caminho do painel', 'type' => 'text', 'required' => true, 'max' => 31],
        ['key' => 'protect', 'label' => 'Proteger o acesso direto ao /wp-admin', 'type' => 'boolean'],
    ],
    'load' => static fn() => ['base' => \ArchGTi\Panel2\Routing::base(), 'protect' => get_option('archpanel2_routing') === '1'],
    'save' => static function (array $data) {
        // Com alguém já autorizado, só essas pessoas mudam o caminho ou a proteção (inclusive desligar).
        if (!current_user_can('archpanel_legacy')) {
            if (get_users(['meta_key' => 'archpanel2_legacy', 'meta_value' => '1', 'number' => 1])) return archpanel2_error('Somente quem tem acesso ao legado pode mudar endereços e proteção.', 403);
        }
        return \ArchGTi\Panel2\Routing::configure(!empty($data['protect']), $data['base']);
    },
]);

/* ---------- Relatórios (leitura; não recalculam o contrato financeiro) ---------- */
if (function_exists('WC')) {
    archpanel2_view([
        'id' => 'relatorio-vendas', 'label' => 'Pedidos por período', 'module' => 'Relatórios', 'icon' => 'chart', 'order' => 110, 'cap' => 'view_woocommerce_reports',
        'help' => 'Volume operacional de pedidos. Não comprova recebimento nem substitui o relatório financeiro.',
        'blocks' => static function (): array {
            $orders = wc_get_orders(['type' => 'shop_order', 'limit' => 2000, 'date_created' => '>' . (time() - 30 * DAY_IN_SECONDS), 'status' => array_keys(wc_get_order_statuses())]);
            $days = [];
            for ($i = 29; $i >= 0; $i--) $days[wp_date('d/m', time() - $i * DAY_IN_SECONDS)] = 0;
            $statuses = [];
            foreach ($orders as $o) {
                $day = wp_date('d/m', $o->get_date_created()->getTimestamp());
                if (isset($days[$day])) $days[$day]++;
                $name = wc_get_order_status_name($o->get_status());
                $statuses[$name] = ($statuses[$name] ?? 0) + 1;
            }
            return [
                ['type' => 'chart', 'title' => 'Pedidos criados nos últimos 30 dias', 'points' => array_map(static fn($k, $v) => ['label' => (string) $k, 'value' => $v], array_keys($days), $days)],
                ['type' => 'table', 'title' => 'Por situação', 'note' => count($orders) >= 2000 ? 'Mostrando os 2000 pedidos mais recentes do período.' : '', 'columns' => ['Situação', 'Pedidos'], 'rows' => array_map(static fn($k, $v) => ['cells' => [$k, (string) $v]], array_keys($statuses), $statuses), 'empty' => 'Nenhum pedido no período.'],
            ];
        },
    ]);
    archpanel2_view([
        'id' => 'relatorio-estoque', 'label' => 'Estoque', 'module' => 'Relatórios', 'icon' => 'box', 'order' => 111, 'cap' => 'view_woocommerce_reports',
        'blocks' => static function (): array {
            $low = (int) get_option('woocommerce_notify_low_stock_amount', 2);
            // Teto de leitura; quando atingido, a tela avisa.
            $products = wc_get_products(['limit' => 1000, 'status' => 'publish', 'type' => ['simple', 'variation']]);
            $rows = [];
            $out = 0;
            foreach ($products as $p) {
                if (!$p->is_in_stock()) $out++;
                if (!$p->is_in_stock() || ($p->get_manage_stock() && $p->get_stock_quantity() <= $low)) $rows[] = ['cells' => [$p->get_name(), $p->get_manage_stock() ? (string) $p->get_stock_quantity() : '—', $p->is_in_stock() ? 'Baixo' : 'Esgotado'], 'to' => 'produtos/' . ($p->get_parent_id() ?: $p->get_id())];
            }
            return [
                ['type' => 'stats', 'items' => [['label' => 'Itens analisados', 'value' => (string) count($products)], ['label' => 'Esgotados', 'value' => (string) $out], ['label' => 'Baixos ou esgotados', 'value' => (string) count($rows)]]],
                ['type' => 'table', 'title' => 'Atenção', 'note' => count($products) >= 1000 ? 'Relatório limitado aos 1000 primeiros produtos publicados.' : '', 'columns' => ['Produto', 'Quantidade', 'Situação'], 'rows' => array_slice($rows, 0, 100), 'empty' => 'Estoque em ordem.'],
            ];
        },
    ]);
    archpanel2_view([
        'id' => 'relatorio-clientes', 'label' => 'Clientes e alcance', 'module' => 'Relatórios', 'icon' => 'users', 'order' => 112, 'cap' => 'view_woocommerce_reports',
        'blocks' => static function (): array {
            global $wpdb;
            $count = count_users()['avail_roles'] ?? [];
            $items = [['label' => 'Contas de cliente', 'value' => (string) ($count['customer'] ?? 0)], ['label' => 'Contas com papel de assinante', 'value' => (string) ($count['subscriber'] ?? 0)], ['label' => 'Contas compradoras', 'value' => (string) count(ap2_buyer_ids())]];
            if (function_exists('agme_table')) {
                $items[] = ['label' => 'Contatos de marketing', 'value' => (string) $wpdb->get_var('SELECT COUNT(*) FROM ' . agme_table('contacts'))];
                $items[] = ['label' => 'Alcançáveis no modo atual', 'value' => (string) agme_campaign_count(['type' => 'all', 'name' => ''])['eligible']];
            }
            return [['type' => 'stats', 'items' => $items, 'note' => 'Contas, assinantes e compradores são grupos diferentes.']];
        },
    ]);

    /* ---------- Widgets do dashboard ---------- */
    archpanel2_widget(['cap' => 'edit_shop_orders', 'order' => 10, 'render' => static function () {
        $count = static fn(string $s) => (int) wc_orders_count($s);
        $recent = wc_get_orders(['type' => 'shop_order', 'limit' => 6, 'orderby' => 'date', 'order' => 'DESC']);
        return [
            ['type' => 'stats', 'title' => 'Atendimento', 'items' => [['label' => 'Em processamento', 'value' => (string) $count('processing'), 'to' => 'pedidos?status=processing'], ['label' => 'Aguardando', 'value' => (string) $count('on-hold'), 'to' => 'pedidos?status=on-hold'], ['label' => 'Pagamento pendente', 'value' => (string) $count('pending'), 'to' => 'pedidos?status=pending']]],
            ['type' => 'table', 'title' => 'Últimos pedidos', 'columns' => ['Pedido', 'Cliente', 'Situação'], 'empty' => 'Nenhum pedido ainda.', 'rows' => array_map(static function ($o) { $r = ap2_order_row($o); return ['cells' => [$r['number'], $r['customer'], $r['status']], 'to' => 'pedidos/' . $r['id']]; }, $recent)],
        ];
    }]);
    archpanel2_widget(['cap' => 'edit_products', 'order' => 20, 'render' => static function () {
        $out = wc_get_products(['limit' => 1, 'paginate' => true, 'stock_status' => 'outofstock', 'status' => 'publish'])->total;
        $drafts = wc_get_products(['limit' => 1, 'paginate' => true, 'status' => ['draft', 'pending']])->total;
        $alerts = [];
        if ($out) $alerts[] = ['text' => "$out produto(s) esgotado(s)", 'to' => 'produtos?stock=outofstock'];
        if ($drafts) $alerts[] = ['text' => "$drafts produto(s) aguardando publicação", 'to' => 'produtos?status=draft'];
        return [['type' => 'alerts', 'title' => 'Precisa de atenção', 'items' => $alerts, 'empty' => 'Nada pendente no catálogo.']];
    }]);
}
archpanel2_widget(['cap' => 'archpanel_access', 'order' => 90, 'render' => static function () {
    $shortcuts = [];
    foreach (['produtos' => ['edit_products', 'Novo produto', 'produtos/novo'], 'cupons' => ['publish_shop_coupons', 'Novo cupom', 'cupons/novo'], 'posts' => ['edit_posts', 'Novo post', 'posts/novo']] as [$cap, $label, $to]) if (current_user_can($cap)) $shortcuts[] = ['text' => $label, 'to' => $to];
    return [['type' => 'alerts', 'title' => 'Atalhos', 'items' => $shortcuts, 'empty' => '']];
}]);
archpanel2_view([
    'id' => 'inicio', 'label' => 'Visão geral', 'module' => 'Início', 'icon' => 'home', 'order' => 1, 'cap' => 'archpanel_access',
    'blocks' => 'ap2_extension_blocks',
]);

/** Blocos que extensões registram com archpanel2_widget(): aparecem na visão legada "inicio" e no painel inicial. */
function ap2_extension_blocks(): array {
    $blocks = [];
    foreach (\ArchGTi\Panel2\Registry::widgets() as $widget) {
        if (!current_user_can($widget['cap'])) continue;
        try { array_push($blocks, ...(($widget['render'])())); }
        catch (\Throwable $e) { error_log('[archpanel2] widget: ' . $e->getMessage()); $blocks[] = ['type' => 'text', 'title' => 'Indicador indisponível', 'text' => 'Não foi possível carregar este bloco.']; }
    }
    return $blocks;
}
