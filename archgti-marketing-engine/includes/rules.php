<?php
/**
 * Condições sobre contatos: um só compilador para segmentos, públicos de campanha e nós de automação.
 * Grupo: {match: all|any, rules: [grupo | {field, op, value, days}]}. Toda condição vira SQL indexado sobre `contacts c`;
 * campo desconhecido ou fonte ausente resulta em falso (nunca amplia o público).
 */

defined('ABSPATH') || exit;

const AGME_RULE_MAX = 20;
const AGME_RULE_DEPTH = 3;

/** field => [rótulo, operadores, tipo do valor, ajuda] — declarado em components.php */
function agme_rule_fields()
{
    return agme_field_components();
}

/** Estrutura válida e limitada. $context: false remove campos que só existem dentro de um fluxo. */
function agme_rules_clean($group, $context = true, $depth = 1, &$count = 0, $keep_incomplete = false)
{
    $fields = agme_rule_fields();
    if (!$context) unset($fields['ordered_since_start'], $fields['segment']);
    $out = ['match' => 'any' === ($group['match'] ?? '') ? 'any' : 'all', 'rules' => []];
    foreach ((array) ($group['rules'] ?? []) as $r) {
        if (!is_array($r) || $count >= AGME_RULE_MAX) continue;
        if (isset($r['rules'])) {
            if ($depth >= AGME_RULE_DEPTH) continue;
            $child = agme_rules_clean($r, $context, $depth + 1, $count, $keep_incomplete);
            if ($child['rules']) $out['rules'][] = $child;
            continue;
        }
        $field = (string) ($r['field'] ?? '');
        if (!isset($fields[$field])) continue;
        $op = (string) ($r['op'] ?? '');
        $rule = ['field' => $field, 'op' => isset($fields[$field][1][$op]) ? $op : array_key_first($fields[$field][1]), 'value' => mb_substr(sanitize_text_field((string) ($r['value'] ?? '')), 0, 150)];
        if ('received' === $field) $rule['days'] = max(1, min(730, (int) ($r['days'] ?? 90)));
        // Rascunho de automação guarda a condição incompleta para ser apontada: descartá-la ampliaria o público.
        if ('' === $rule['value'] && 'none' !== $fields[$field][2] && !$keep_incomplete) continue;
        $out['rules'][] = $rule;
        $count++;
    }
    return $out;
}

function agme_table_exists($name)
{
    global $wpdb;
    static $known = [];
    if (empty($known[$name])) $known[$name] = $name === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($name)));
    return $known[$name];
}

/** @return string expressão SQL já preparada, sobre o alias `c` */
function agme_rules_sql($group, array $ctx = [], $depth = 1)
{
    $parts = [];
    foreach ((array) ($group['rules'] ?? []) as $r) {
        $parts[] = isset($r['rules']) ? ($depth < AGME_RULE_DEPTH ? agme_rules_sql($r, $ctx, $depth + 1) : '0=1') : agme_rule_sql($r, $ctx);
    }
    // Grupo vazio não seleciona ninguém: um segmento incompleto nunca vira "todos".
    if (!$parts) return '0=1';
    return '(' . implode('any' === ($group['match'] ?? '') ? ' OR ' : ' AND ', $parts) . ')';
}

/**
 * Origem de uma tabela nas condições. O simulador passa em $ctx['tables'] consultas com linhas sintéticas;
 * sem isso, a tabela real. $ctx['now'] é o relógio (virtual na simulação).
 */
function agme_rule_source(array $ctx, $name, $real)
{
    if (!isset($ctx['tables'])) return $real;
    // Simulação nunca cai na tabela real por esquecimento.
    return $ctx['tables'][$name] ?? '(SELECT 1 FROM DUAL WHERE 0)';
}

function agme_rule_sql($r, array $ctx)
{
    global $wpdb;
    $now = (int) ($ctx['now'] ?? time());
    $field = (string) ($r['field'] ?? '');
    $op = (string) ($r['op'] ?? '');
    $value = (string) ($r['value'] ?? '');
    $not = in_array($op, ['not', 'isnot'], true) ? 'NOT ' : '';
    $type = agme_rule_fields()[$field][2] ?? 'none';
    // Condição sem valor é falsa nos dois sentidos ("não tem ''" selecionaria todos).
    if ('' === $value && 'none' !== $type) return '0=1';
    $src = static function ($name, $real = null) use ($ctx) { return agme_rule_source($ctx, $name, $real ?? agme_table($name)); };
    $consent = '(SELECT s.action FROM ' . $src('consents') . " s WHERE s.contact_id=c.id AND s.purpose='marketing' ORDER BY s.occurred_at DESC, s.id DESC LIMIT 1)";
    $leads = $src('leads', $wpdb->prefix . 'agce_leads');
    $has_leads = isset($ctx['tables']) || agme_table_exists($wpdb->prefix . 'agce_leads');
    $orders = $src('orders');
    switch ($field) {
        case 'consent':
            return $wpdb->prepare("{$not}COALESCE($consent,'unknown')=%s", $value);
        case 'subscription':
            $state = "CASE WHEN COALESCE($consent,'unknown')='granted' THEN IF(c.review_required=1,'review','subscribed') ELSE COALESCE($consent,'unknown') END";
            return $wpdb->prepare("{$not}($state)=%s", $value);
        case 'tag':
        case 'list':
        case 'topic':
            return $wpdb->prepare("{$not}EXISTS (SELECT 1 FROM " . $src('groups') . ' g WHERE g.contact_id=c.id AND g.type=%s AND g.name=%s)', $field, $value);
        case 'brand':
        case 'category':
            if (!$has_leads) return '0=1';
            return $wpdb->prepare("{$not}EXISTS (SELECT 1 FROM $leads l WHERE l.email=c.email AND l.type='prefs' AND l.status='confirmed' AND JSON_CONTAINS(l.data,%s,%s))", (string) absint($value), 'brand' === $field ? '$.brands' : '$.categories');
        case 'product_interest':
        case 'variation_interest':
            if (!$has_leads) return '0=1';
            $column = 'variation_interest' === $field ? 'variation_id' : 'product_id';
            return $wpdb->prepare("{$not}EXISTS (SELECT 1 FROM $leads l WHERE l.email=c.email AND l.status IN ('confirmed','notified') AND l.$column=%d)", absint($value));
        case 'bought_product':
            return $wpdb->prepare("{$not}EXISTS (SELECT 1 FROM $orders o INNER JOIN " . $src('order_items') . ' i ON i.order_id=o.order_id WHERE o.email=c.email AND (i.product_id=%d OR i.variation_id=%d))', absint($value), absint($value));
        case 'bought_category':
            return $wpdb->prepare("{$not}EXISTS (SELECT 1 FROM $orders o INNER JOIN " . $src('order_items') . " i ON i.order_id=o.order_id INNER JOIN " . $src('term_relationships', $wpdb->term_relationships) . " tr ON tr.object_id=i.product_id INNER JOIN " . $src('term_taxonomy', $wpdb->term_taxonomy) . " tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE o.email=c.email AND tt.taxonomy='product_cat' AND tt.term_id=%d)", absint($value));
        case 'orders':
        case 'revenue':
            $sum = 'orders' === $field ? 'COUNT(*)' : 'COALESCE(SUM(o.total),0)';
            return $wpdb->prepare("(SELECT $sum FROM $orders o WHERE o.email=c.email)" . ('lte' === $op ? '<=' : '>=') . '%f', (float) str_replace(',', '.', $value));
        case 'last_purchase':
            // Sem compra confirmada a condição é falsa nos dois sentidos.
            return $wpdb->prepare("(SELECT MAX(o.paid_at) FROM $orders o WHERE o.email=c.email)" . ('older' === $op ? '<' : '>=') . '%s', gmdate('Y-m-d H:i:s', $now - absint($value) * DAY_IN_SECONDS));
        case 'received':
            return $wpdb->prepare("{$not}EXISTS (SELECT 1 FROM " . $src('messages') . " m WHERE m.contact_id=c.id AND m.campaign=%s AND m.status='accepted' AND m.updated_at>=%s)", sanitize_title($value), gmdate('Y-m-d H:i:s', $now - (int) ($r['days'] ?? 90) * DAY_IN_SECONDS));
        case 'segment':
            $segment = function_exists('agme_segment') ? agme_segment((int) $value) : null;
            // Segmento apagado: falso nos dois sentidos.
            return $segment ? $not . agme_rules_sql($segment['rules'], array_intersect_key($ctx, ['tables' => 1, 'now' => 1])) : '0=1';
        case 'ordered_since_start':
            if (!isset($ctx['ordered'])) return '0=1';
            return ((bool) $ctx['ordered'] === ('isnot' !== $op)) ? '1=1' : '0=1';
    }
    return '0=1';
}

function agme_rules_match($contact_id, $group, array $ctx = [])
{
    global $wpdb;
    return (bool) $wpdb->get_var('SELECT 1 FROM ' . agme_rule_source($ctx, 'contacts', agme_table('contacts')) . ' c WHERE c.id=' . (int) $contact_id . ' AND ' . agme_rules_sql($group, $ctx)); // phpcs:ignore WordPress.DB.PreparedSQL
}

/** @return array contatos que atendem às regras, em ordem de id, depois de $after */
function agme_rules_contacts($group, $after = 0, $limit = 100, $offset = 0)
{
    global $wpdb;
    return (array) $wpdb->get_results('SELECT c.* FROM ' . agme_table('contacts') . ' c WHERE c.id>' . (int) $after . ' AND ' . agme_rules_sql($group) . ' ORDER BY c.id LIMIT ' . max(1, min(500, (int) $limit)) . ' OFFSET ' . max(0, (int) $offset), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL
}
