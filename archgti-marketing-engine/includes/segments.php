<?php
/** Segmentos dinâmicos: só a definição é guardada; os contatos são calculados a cada uso. */

defined('ABSPATH') || exit;

function agme_segment($id)
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . agme_table('segments') . ' WHERE id=%d', (int) $id), ARRAY_A);
    if ($row) $row = ['id' => (int) $row['id'], 'name' => $row['name'], 'rules' => (array) json_decode($row['rules'], true)];
    return $row ?: null;
}

function agme_segments()
{
    global $wpdb;
    return array_map(static function ($r) { return ['id' => (int) $r['id'], 'name' => $r['name']]; }, (array) $wpdb->get_results('SELECT id,name FROM ' . agme_table('segments') . ' ORDER BY name LIMIT 100', ARRAY_A));
}

/** @return int|WP_Error */
function agme_segment_save($name, $rules, $id = 0)
{
    global $wpdb;
    $name = mb_substr(sanitize_text_field((string) $name), 0, 100);
    $rules = agme_rules_clean((array) $rules, false);
    if ('' === $name || !$rules['rules']) return new WP_Error('agme_segment', 'Informe o nome e ao menos uma condição completa.', ['status' => 400]);
    $now = current_time('mysql', true);
    $data = ['name' => $name, 'rules' => wp_json_encode($rules), 'updated_at' => $now];
    if ($id) {
        if (!agme_segment($id)) return new WP_Error('agme_segment', 'Segmento não encontrado.', ['status' => 404]);
        $wpdb->update(agme_table('segments'), $data, ['id' => (int) $id]);
        return (int) $id;
    }
    return $wpdb->insert(agme_table('segments'), $data) ? (int) $wpdb->insert_id : new WP_Error('agme_segment', 'Não foi possível salvar.', ['status' => 500]);
}

function agme_segment_delete($id)
{
    global $wpdb;
    return (bool) $wpdb->delete(agme_table('segments'), ['id' => (int) $id]);
}

/** Total, quantos podem receber promoções agora e uma página de contatos. */
function agme_segment_preview($rules, $page = 1)
{
    global $wpdb;
    $rules = agme_rules_clean((array) $rules, false);
    $total = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . agme_table('contacts') . ' c WHERE ' . agme_rules_sql($rules)); // phpcs:ignore WordPress.DB.PreparedSQL
    $eligible = $after = $seen = 0;
    do {
        $batch = agme_rules_contacts($rules, $after, 500);
        foreach ($batch as $c) {
            $seen++;
            $eligible += agme_can_market($c['email']) ? 1 : 0;
            $after = (int) $c['id'];
        }
    } while (500 === count($batch) && $seen < 5000);
    $items = [];
    foreach (agme_rules_contacts($rules, 0, 25, (max(1, (int) $page) - 1) * 25) as $c) $items[] = ['email' => $c['email'], 'name' => trim($c['first_name'] . ' ' . $c['last_name']), 'eligible' => agme_can_market($c['email'])];
    return ['total' => $total, 'eligible' => $eligible, 'truncated' => $total > $seen, 'page' => max(1, (int) $page), 'items' => $items];
}
