<?php
/** MUNDO-236: painel de risco comercial. Sinais para revisão humana; nada é rotulado como fraude. */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Risk;

function ap2_risk_flags(string $f): string { return implode(', ', array_map(static fn($x) => Risk::FLAGS[$x] ?? $x, array_filter(explode(',', $f)))) ?: '—'; }
function ap2_risk_row(int $id): ?array { global $wpdb; Risk::install(); return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . Risk::events() . ' WHERE id=%d', $id), ARRAY_A) ?: null; }
const AP2_RISK_KINDS = ['attempt' => 'Tentativa', 'declined' => 'Recusado', 'approved' => 'Aprovado', 'denied' => 'Barrado'];

archpanel2_resource(['id' => 'risco', 'label' => 'Risco comercial', 'singular' => 'Registro', 'module' => 'Sistema', 'icon' => 'shield', 'order' => 72, 'caps' => ['list' => 'manage_woocommerce', 'update' => 'manage_woocommerce'],
    'help' => 'Tentativas de pagamento com sinais de atenção. Recusa não é fraude: revise antes de agir. Guardamos apenas impressões anônimas, nunca dados de cartão.',
    'columns' => [['key' => 'when', 'label' => 'Quando'], ['key' => 'kind', 'label' => 'O que'], ['key' => 'order', 'label' => 'Pedido'], ['key' => 'amount', 'label' => 'Valor'], ['key' => 'flags', 'label' => 'Sinais'], ['key' => 'review', 'label' => 'Revisão']],
    'filters' => static fn() => [['key' => 'view', 'label' => 'Mostrar', 'options' => archpanel2_options(['flagged' => 'Só com sinais', 'all' => 'Tudo', 'declined' => 'Recusados'])]],
    'summary' => static function (array $q): array {
        global $wpdb; Risk::install(); $t = Risk::events(); $since = time() - 30 * DAY_IN_SECONDS;
        $flagged = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE kind='attempt' AND flags<>'' AND ts>=%d", $since));
        $good = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(DISTINCT a.id) FROM $t a JOIN $t b ON b.order_id=a.order_id AND b.kind='approved' WHERE a.kind='attempt' AND a.flags<>'' AND a.order_id>0 AND a.ts>=%d", $since));
        $ms = (float) $wpdb->get_var($wpdb->prepare("SELECT AVG(ms) FROM $t WHERE kind='attempt' AND ts>=%d", $since));
        $blocks = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . Risk::blocks() . ' WHERE lifted_by=0 AND until_ts>%d', time()));
        return [['label' => 'Com sinais (30 dias)', 'value' => (string) $flagged, 'note' => '', 'set' => ['view' => 'flagged']],
            ['label' => 'Sinalizados que pagaram', 'value' => $flagged ? round($good * 100 / $flagged) . '%' : 'sem dados', 'note' => 'indício de alarme falso', 'set' => []],
            ['label' => 'Restrições ativas', 'value' => (string) $blocks, 'note' => '', 'set' => []],
            ['label' => 'Custo por verificação', 'value' => round($ms) . ' ms', 'note' => Risk::policy()['enforce'] ? 'bloqueio automático LIGADO' : 'somente observação', 'set' => []]];
    },
    'list' => static function (array $q): array {
        global $wpdb; Risk::install(); $t = Risk::events(); $v = $q['filters']['view'] ?? 'flagged';
        $where = $v === 'all' ? '1=1' : ($v === 'declined' ? "kind='declined'" : "(flags<>'' OR kind='denied')");
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $t WHERE $where");
        $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM $t WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", $q['per_page'], ($q['page'] - 1) * $q['per_page']), ARRAY_A);
        return ['total' => $total, 'items' => array_map(static fn($r) => ['id' => $r['id'], 'when' => wp_date('d/m H:i', (int) $r['ts']), 'kind' => AP2_RISK_KINDS[$r['kind']] ?? $r['kind'], 'order' => $r['order_id'] ? '#' . $r['order_id'] : '—',
            'amount' => html_entity_decode(wp_strip_all_tags(wc_price((float) $r['amount'])), ENT_QUOTES, 'UTF-8'), 'flags' => ap2_risk_flags($r['flags']), 'review' => ['legit' => 'Legítimo', 'suspect' => 'Suspeito'][$r['review']] ?? '—'], $rows)];
    },
    'fields' => [],
    'get' => static function (string $id): array|WP_Error {
        $r = ap2_risk_row((int) $id); if (!$r) return archpanel2_error('Registro não encontrado.', 404);
        $blocked = Risk::restricted([$r['k_ip'], $r['k_mail']]);
        return ['_title' => (AP2_RISK_KINDS[$r['kind']] ?? $r['kind']) . ' · ' . wp_date('d/m H:i', (int) $r['ts']), '_blocked' => (bool) $blocked,
            '_links' => $r['order_id'] ? [['label' => 'Abrir pedido', 'screen' => 'pedidos', 'id' => (string) $r['order_id']]] : [],
            '_panels' => [['type' => 'stats', 'items' => [['label' => 'Sinais', 'value' => ap2_risk_flags($r['flags'])], ['label' => 'Rede', 'value' => $r['net'] ?: '—'], ['label' => 'Restrição', 'value' => $blocked ? 'até ' . wp_date('d/m H:i', (int) $blocked->until_ts) . ' · ' . $blocked->reason : 'nenhuma']]]]];
    },
    'actions' => (static function () {
        $mark = static fn(string $v, string $label) => ['label' => $label, 'run' => static function (string $id) use ($v) { global $wpdb; if (!ap2_risk_row((int) $id)) return archpanel2_error('Registro não encontrado.', 404); $wpdb->update(Risk::events(), ['review' => $v], ['id' => (int) $id]); archpanel2_audit('review', 'risco', (string) (int) $id, ['review']); return true; }];
        return ['legitimo' => $mark('legit', 'Marcar como legítimo'), 'suspeito' => $mark('suspect', 'Marcar como suspeito'),
            'restringir' => ['label' => 'Restringir por um tempo', 'danger' => true, 'visible' => static fn($v) => empty($v['_blocked']),
                'fields' => static fn() => [['key' => 'minutes', 'label' => 'Por quanto tempo', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(['60' => '1 hora', '1440' => '1 dia', '10080' => '7 dias'])], ['key' => 'target', 'label' => 'O que restringir', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(['k_mail' => 'Este e-mail', 'k_ip' => 'Esta conexão'])], ['key' => 'reason', 'label' => 'Motivo', 'type' => 'text', 'required' => true, 'max' => 200]],
                'run' => static function (string $id, array $d) { $r = ap2_risk_row((int) $id); if (!$r) return archpanel2_error('Registro não encontrado.', 404); $x = Risk::restrict((string) $r[$d['target'] === 'k_ip' ? 'k_ip' : 'k_mail'], (int) $d['minutes'], (string) $d['reason'], get_current_user_id()); return is_wp_error($x) ? archpanel2_error($x->get_error_message(), 422) : true; }],
            'liberar' => ['label' => 'Retirar restrição', 'visible' => static fn($v) => !empty($v['_blocked']), 'run' => static function (string $id) { $r = ap2_risk_row((int) $id); if (!$r) return archpanel2_error('Registro não encontrado.', 404); Risk::lift($r['k_ip'], get_current_user_id()); Risk::lift($r['k_mail'], get_current_user_id()); return true; }]];
    })(),
]);

archpanel2_settings(['id' => 'config-risco', 'label' => 'Regras de risco comercial', 'module' => 'Sistema', 'icon' => 'shield', 'order' => 73, 'cap' => 'manage_options',
    'help' => 'Por padrão só observa. Ligue o bloqueio automático apenas depois de acompanhar os sinais por alguns dias e conferir os alarmes falsos.',
    'fields' => static fn() => [
        ['key' => 'attempts', 'label' => 'Tentativas que acendem o sinal', 'type' => 'select', 'options' => archpanel2_options(['3' => '3', '5' => '5', '8' => '8', '12' => '12'])],
        ['key' => 'window', 'label' => 'Dentro de', 'type' => 'select', 'options' => archpanel2_options(['10' => '10 minutos', '15' => '15 minutos', '60' => '1 hora'])],
        ['key' => 'failed', 'label' => 'Recusas seguidas em 1 hora', 'type' => 'select', 'options' => archpanel2_options(['2' => '2', '3' => '3', '5' => '5'])],
        ['key' => 'high', 'label' => 'Valor alto a partir de (R$)', 'type' => 'integer', 'min' => 0],
        ['key' => 'retention', 'label' => 'Guardar registros por', 'type' => 'select', 'options' => archpanel2_options(['30' => '30 dias', '90' => '90 dias', '180' => '180 dias'])],
        ['key' => 'cooldown', 'label' => 'Espera quando bloqueado', 'type' => 'select', 'options' => archpanel2_options(['15' => '15 minutos', '30' => '30 minutos', '60' => '1 hora'])],
        ['key' => 'challenge', 'label' => 'Pedir a verificação anti-robô só a quem tiver sinais', 'type' => 'boolean'],
        ['key' => 'enforce', 'label' => 'Bloquear automaticamente', 'type' => 'boolean'],
    ],
    'load' => static function (): array { $p = Risk::policy(); return ['attempts' => (string) $p['attempts'], 'window' => (string) $p['window'], 'failed' => (string) $p['failed'], 'high' => (int) $p['high'], 'retention' => (string) $p['retention'], 'cooldown' => (string) $p['cooldown'], 'challenge' => !empty($p['challenge']), 'enforce' => !empty($p['enforce'])]; },
    'save' => static function (array $d) {
        $n = static fn(string $k, int $min, int $max, int $def) => max($min, min($max, (int) ($d[$k] ?? $def)));
        update_option(Risk::OPT, ['attempts' => $n('attempts', 2, 50, 5), 'window' => $n('window', 5, 120, 15), 'failed' => $n('failed', 2, 20, 3), 'high' => $n('high', 0, 1000000, 3000), 'retention' => $n('retention', 7, 365, 90), 'cooldown' => $n('cooldown', 5, 240, 30), 'challenge' => !empty($d['challenge']), 'enforce' => !empty($d['enforce'])], true);
        return true;
    },
]);
