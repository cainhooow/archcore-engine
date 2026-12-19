<?php
/** API da tela de automações e segmentos (mesma capacidade e nonce do editor de modelos). */

defined('ABSPATH') || exit;

function agme_wf_view_data($id)
{
    global $wpdb;
    $wf = agme_wf($id);
    if (!$wf) return new WP_Error('agme_missing', 'Automação não encontrada.', ['status' => 404]);
    $published = $wf['published_revision'] ? agme_wf_revision($wf['published_revision']) : null;
    $clean = $published ? agme_wf_clean($published['definition']) : null;
    $revisions = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT id,number,type,created_at FROM ' . agme_table('workflow_revisions') . ' WHERE workflow_id=%d ORDER BY id DESC LIMIT 40', $wf['id']), ARRAY_A) as $r) {
        $revisions[] = ['id' => (int) $r['id'], 'type' => $r['type'], 'when' => get_date_from_gmt($r['created_at'], 'd/m/Y H:i'), 'current' => (int) $r['id'] === $wf['published_revision']];
    }
    return ['id' => $wf['id'], 'name' => $wf['name'], 'status' => $wf['status'], 'mode' => $wf['live'] ? 'live' : 'test', 'version' => $wf['version'], 'definition' => $wf['draft'],
        'published' => (bool) $published, 'dirty' => !$published || $clean !== $wf['draft'], 'revisions' => $revisions, 'errors' => agme_wf_validate($wf['draft']), 'summaries' => (object) agme_wf_summaries($wf['draft'])];
}

function agme_wf_executions($workflow_id, $page = 1)
{
    global $wpdb;
    $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT e.id,e.status,e.detail,e.run_at,e.created_at,c.email FROM ' . agme_table('executions') . ' e LEFT JOIN ' . agme_table('contacts') . ' c ON c.id=e.contact_id WHERE e.workflow_id=%d ORDER BY e.id DESC LIMIT 26 OFFSET %d', $workflow_id, (max(1, $page) - 1) * 25), ARRAY_A);
    $items = [];
    foreach (array_slice($rows, 0, 25) as $r) {
        $items[] = ['id' => (int) $r['id'], 'email' => $r['email'] ?: 'removido', 'status' => $r['status'], 'label' => AGME_EXEC_STATUS[$r['status']] ?? $r['status'], 'detail' => $r['detail'],
            'started' => get_date_from_gmt($r['created_at'], 'd/m H:i'), 'next' => 'waiting' === $r['status'] ? get_date_from_gmt($r['run_at'], 'd/m H:i') : ''];
    }
    return ['items' => $items, 'more' => count($rows) > 25];
}

function agme_execution_history($id)
{
    global $wpdb;
    $out = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT type,result,created_at FROM ' . agme_table('execution_log') . ' WHERE execution_id=%d ORDER BY id LIMIT 100', $id), ARRAY_A) as $r) {
        $out[] = ['when' => get_date_from_gmt($r['created_at'], 'd/m H:i'), 'step' => agme_node_components()[$r['type']]['label'] ?? (AGME_EXEC_STATUS[$r['type']] ?? 'Erro'), 'result' => $r['result']];
    }
    return $out;
}

/** Opções dos campos de condição e dos blocos. */
function agme_automation_options()
{
    global $wpdb;
    $pairs = static function ($list) { return array_map(static function ($k, $v) { return [(string) $k, $v]; }, array_keys($list), $list); };
    $groups = static function ($type) use ($wpdb) { return array_map(static function ($n) { return [$n, $n]; }, (array) $wpdb->get_col($wpdb->prepare('SELECT DISTINCT name FROM ' . agme_table('groups') . ' WHERE type=%s ORDER BY name LIMIT 100', $type))); };
    $terms = static function ($taxonomy) {
        $list = taxonomy_exists($taxonomy) ? get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 200, 'orderby' => 'name']) : [];
        return is_wp_error($list) ? [] : array_map(static function ($t) { return [(string) $t->term_id, html_entity_decode($t->name, ENT_QUOTES, 'UTF-8')]; }, $list);
    };
    $fields = [];
    foreach (agme_rule_fields() as $key => [$label, $ops, $type, $help]) $fields[$key] = ['label' => $label, 'ops' => $ops, 'type' => $type, 'help' => $help];
    $templates = array_map(static function ($t) { return [(string) $t['id'], $t['name']]; }, agme_templates('email'));
    $events = [];
    foreach (agme_wf_events() as $key => $e) $events[$key] = $e[0];
    $recipes = [];
    foreach (agme_wf_recipes() as $key => $r) $recipes[] = [$key, $r[0]];
    return ['fields' => $fields, 'values' => [
        'subscription' => [['subscribed', 'inscrito'], ['review', 'em revisão'], ['revoked', 'cancelada'], ['unknown', 'sem registro']],
        'consent' => [['granted', 'concedido'], ['revoked', 'revogado'], ['unknown', 'desconhecido']],
        'topic' => $pairs(defined('AGCE_PREFERENCES') ? AGCE_PREFERENCES : []) ?: $groups('topic'),
        'tag' => $groups('tag'), 'list' => $groups('list'), 'brand' => $terms('product_brand'), 'category' => $terms('product_cat'),
        'campaign' => array_map(static function ($c) { return [$c, $c]; }, (array) $wpdb->get_col('SELECT DISTINCT campaign FROM ' . agme_table('messages') . " WHERE campaign<>'' LIMIT 100")),
        'segment' => array_map(static function ($s) { return [(string) $s['id'], $s['name']]; }, agme_segments()),
    ], 'templates' => $templates, 'events' => $events, 'recipes' => $recipes, 'nodes' => array_map(static function ($c) { return $c['label']; }, agme_node_components()),
        'ports' => array_map(static function ($c) { return $c['ports']; }, agme_node_components()), 'statuses' => AGME_WF_STATUS,
        'components' => agme_node_components(), 'triggers' => agme_trigger_components(), 'categories' => AGME_CATEGORIES, 'shortcuts' => agme_node_shortcuts(),
        'test' => 'live' !== agme_settings()['mode'], 'production_enabled' => agme_production_enabled()];
}

add_action('rest_api_init', static function () {
    $can = static function () { return current_user_can(AGME_CAP); };
    $route = static function ($path, $methods, $callback) use ($can) { register_rest_route('agme/v1', $path, ['methods' => $methods, 'permission_callback' => $can, 'callback' => $callback]); };
    $body = static function (WP_REST_Request $r) { return (array) $r->get_json_params(); };
    $id = '/(?P<id>\d+)';

    $route('/operations/readiness', 'GET', static function () {
        global $wpdb;
        $t = agme_table('messages');
        return ['production_enabled' => agme_production_enabled(), 'legacy_mode' => agme_settings()['mode'],
            'campaign_audience' => agme_campaign_count(['type' => 'all', 'name' => ''], 'live'),
            'queue' => agme_queue_health(),
            'active_test_workflows' => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . agme_table('workflows') . " WHERE status='active' AND live=0 AND deleted=0"),
            'active_live_workflows' => (int) $wpdb->get_var("SELECT COUNT(*) FROM " . agme_table('workflows') . " WHERE status='active' AND live=1 AND deleted=0"),
            'pending_non_test_messages' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE purpose<>'test' AND status IN ('queued','retry','sending')"),
        ];
    });
    $route('/operations/production', 'POST', static function ($r) use ($body) {
        global $wpdb;
        $b = $body($r);
        if (!isset($b['enabled']) || !is_bool($b['enabled'])) return new WP_Error('agme_mode', 'Informe enabled como booleano.', ['status' => 400]);
        if ($b['enabled'] && ($b['confirm'] ?? '') !== 'HABILITAR ENVIO REAL') return new WP_Error('agme_confirm', 'Confirme a habilitação do envio real.', ['status' => 400]);
        if (!$b['enabled']) {
            $active = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . agme_table('workflows') . " WHERE status IN ('active','paused') AND live=1 AND deleted=0");
            $campaigns = (int) $wpdb->get_var("SELECT COUNT(*) FROM " . agme_table('campaigns') . " WHERE status IN ('approved','sending','paused') AND live=1");
            if ($active || $campaigns) return new WP_Error('agme_mode', 'Pause ou encerre as operações reais antes de desabilitar.', ['status' => 409]);
        }
        $settings = (array) get_option('agme_settings', []);
        $settings['production_enabled'] = $b['enabled'] ? 1 : 0;
        update_option('agme_settings', $settings, false);
        return ['production_enabled' => agme_production_enabled()];
    });
    $route('/campaigns' . $id . '/preview', 'GET', static function ($r) {
        $campaign = agme_campaign_get((int) $r['id']);
        if (!$campaign) return new WP_Error('agme_missing', 'Campanha não encontrada.', ['status' => 404]);
        return ['id' => (int) $campaign['id'], 'status' => $campaign['status'], 'mode' => $campaign['live'] ? 'live' : 'test',
            'test' => agme_campaign_count($campaign['audience'], 'test'), 'live' => agme_campaign_count($campaign['audience'], 'live'),
            'progress' => agme_campaign_progress($campaign['id'])];
    });
    $route('/campaigns' . $id . '/recipients', 'GET', static function ($r) {
        $campaign = agme_campaign_get((int) $r['id']);
        if (!$campaign) return new WP_Error('agme_missing', 'Campanha não encontrada.', ['status' => 404]);
        $mode = sanitize_key((string) ($r->get_param('mode') ?: 'test'));
        if (!in_array($mode, ['test', 'live'], true)) return new WP_Error('agme_mode', 'Modo inválido.', ['status' => 400]);
        $after = max(0, (int) $r->get_param('after'));
        $limit = max(1, min(50, (int) ($r->get_param('limit') ?: 25)));
        $items = [];
        $cursor = $after;
        $scanned = 0;
        do {
            $batch = agme_campaign_contacts($campaign['audience'], $cursor, 200);
            foreach ($batch as $contact) {
                $cursor = (int) $contact['id'];
                $scanned++;
                if (agme_campaign_reaches($contact, 'live' === $mode)) $items[] = ['id' => $cursor, 'email' => $contact['email']];
                if (count($items) > $limit) break 2;
            }
        } while (200 === count($batch) && $scanned < 5000);
        $more = count($items) > $limit;
        $items = array_slice($items, 0, $limit);
        return ['mode' => $mode, 'items' => $items, 'next_after' => $items ? end($items)['id'] : $after,
            'more' => $more, 'truncated' => $scanned >= 5000 && !$more];
    });
    $route('/campaigns' . $id . '/deliveries', 'GET', static function ($r) {
        global $wpdb;
        $campaign = agme_campaign_get((int) $r['id']);
        if (!$campaign) return new WP_Error('agme_missing', 'Campanha não encontrada.', ['status' => 404]);
        $page = max(1, (int) $r->get_param('page'));
        $m = agme_table('messages');
        $c = agme_table('contacts');
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT m.id,m.status,m.purpose,m.attempts,m.transport,m.provider_id,m.detail,m.feedback,m.attempted_at,c.email FROM $m m LEFT JOIN $c c ON c.id=m.contact_id WHERE m.idempotency_key LIKE %s ORDER BY m.id LIMIT 26 OFFSET %d", 'camp:' . (int) $campaign['id'] . ':%', ($page - 1) * 25), ARRAY_A);
        return ['items' => array_slice($rows, 0, 25), 'more' => count($rows) > 25, 'page' => $page,
            'note' => 'accepted significa aceite pelo transporte, não entrega comprovada'];
    });
    $route('/campaigns' . $id . '/approve', 'POST', static function ($r) use ($body) {
        $b = $body($r);
        if (!isset($b['mode']) || !isset($b['confirmed']) || !is_int($b['confirmed']) || $b['confirmed'] < 0) return new WP_Error('agme_confirm', 'Confirme modo e número inteiro de destinatários.', ['status' => 400]);
        $result = agme_campaign_approve((int) $r['id'], (int) $b['confirmed'], sanitize_key($b['mode']));
        return is_wp_error($result) ? $result : ['ok' => true];
    });
    $route('/campaigns' . $id . '/status', 'POST', static function ($r) use ($body) {
        $result = agme_campaign_action((int) $r['id'], sanitize_key($body($r)['action'] ?? ''));
        return is_wp_error($result) ? $result : ['ok' => true];
    });

    $route('/automation/options', 'GET', static function () { agme_seed_templates(); return agme_automation_options(); });
    $route('/workflows', 'GET', static function () { return agme_wf_list(); });
    $route('/workflows', 'POST', static function ($r) use ($body) {
        $new = agme_wf_from_recipe(sanitize_key($body($r)['recipe'] ?? ''));
        return $new ? ['id' => $new] : new WP_Error('agme_wf', 'Não foi possível criar.', ['status' => 500]);
    });
    $route('/workflows' . $id, 'GET', static function ($r) { return agme_wf_view_data((int) $r['id']); });
    $route('/workflows' . $id, 'PUT', static function ($r) use ($body) {
        $b = $body($r);
        $v = agme_wf_save((int) $r['id'], (array) ($b['definition'] ?? []), isset($b['name']) ? (string) $b['name'] : null, (int) ($b['version'] ?? 0));
        return is_wp_error($v) ? $v : ['version' => $v, 'errors' => agme_wf_validate((array) $b['definition']), 'summaries' => (object) agme_wf_summaries(agme_wf_clean((array) $b['definition']))];
    });
    $route('/workflows' . $id . '/publish', 'POST', static function ($r) {
        $v = agme_wf_publish((int) $r['id']);
        return is_wp_error($v) ? $v : agme_wf_view_data((int) $r['id']);
    });
    $route('/workflows' . $id . '/status', 'POST', static function ($r) use ($body) {
        $b = $body($r);
        $v = agme_wf_action((int) $r['id'], sanitize_key($b['action'] ?? ''), $b['confirmed'] ?? null, sanitize_key($b['mode'] ?? 'test'));
        return is_wp_error($v) ? $v : ['ok' => true];
    });
    $route('/workflows' . $id . '/restore', 'POST', static function ($r) use ($body) {
        $b = $body($r);
        $revision = agme_wf_revision((int) ($b['revision'] ?? 0));
        if (!$revision || (int) $revision['workflow_id'] !== (int) $r['id']) return new WP_Error('agme_missing', 'Versão não encontrada.', ['status' => 404]);
        $v = agme_wf_save((int) $r['id'], $revision['definition'], null, (int) ($b['version'] ?? 0));
        return is_wp_error($v) ? $v : agme_wf_view_data((int) $r['id']);
    });
    $route('/workflows' . $id . '/executions', 'GET', static function ($r) { return agme_wf_executions((int) $r['id'], (int) $r->get_param('page')); });
    $route('/executions' . $id, 'GET', static function ($r) { return agme_execution_history((int) $r['id']); });
    $route('/executions' . $id, 'POST', static function ($r) use ($body) {
        return agme_execution_action((int) $r['id'], sanitize_key($body($r)['action'] ?? '')) ? ['ok' => true] : new WP_Error('agme_exec', 'Ação indisponível para esta execução.', ['status' => 400]);
    });

    $route('/segments', 'GET', static function () { return agme_segments(); });
    $route('/segments', 'POST', static function ($r) use ($body) {
        $b = $body($r);
        $v = agme_segment_save($b['name'] ?? '', $b['rules'] ?? [], (int) ($b['id'] ?? 0));
        return is_wp_error($v) ? $v : ['id' => $v];
    });
    $route('/segments/preview', 'POST', static function ($r) use ($body) { $b = $body($r); return agme_segment_preview($b['rules'] ?? [], (int) ($b['page'] ?? 1)); });
    $route('/segments' . $id, 'GET', static function ($r) { return agme_segment((int) $r['id']) ?: new WP_Error('agme_missing', 'Segmento não encontrado.', ['status' => 404]); });
    $route('/segments' . $id, 'DELETE', static function ($r) { return ['ok' => agme_segment_delete((int) $r['id'])]; });
});
