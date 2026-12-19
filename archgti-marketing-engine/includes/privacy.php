<?php
/** Exportação e eliminação de dados pelas ferramentas de privacidade do WordPress. */

defined('ABSPATH') || exit;

add_filter('wp_privacy_personal_data_exporters', static function ($exporters) {
    $exporters['archgti-marketing'] = ['exporter_friendly_name' => 'ArchGTi Marketing', 'callback' => 'agme_privacy_export'];
    return $exporters;
});
add_filter('wp_privacy_personal_data_erasers', static function ($erasers) {
    $erasers['archgti-marketing'] = ['eraser_friendly_name' => 'ArchGTi Marketing', 'callback' => 'agme_privacy_erase'];
    return $erasers;
});

function agme_timeline($contact_id)
{
    global $wpdb;
    return $wpdb->get_results($wpdb->prepare('SELECT purpose,action,source,evidence,occurred_at FROM ' . agme_table('consents') . ' WHERE contact_id=%d ORDER BY occurred_at,id', $contact_id), ARRAY_A);
}

function agme_privacy_export($email)
{
    global $wpdb;
    $data = [];
    if ($c = agme_get_contact($email)) {
        $fields = [['name' => 'E-mail', 'value' => $c['email']], ['name' => 'Nome', 'value' => trim($c['first_name'] . ' ' . $c['last_name'])], ['name' => 'Origem', 'value' => $c['source']]];
        foreach (agme_timeline($c['id']) as $row) $fields[] = ['name' => 'Consentimento', 'value' => "{$row['occurred_at']} UTC: {$row['action']} ({$row['source']})"];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT type,name FROM ' . agme_table('groups') . ' WHERE contact_id=%d', $c['id']), ARRAY_A) as $g) $fields[] = ['name' => 'list' === $g['type'] ? 'Lista' : 'Etiqueta', 'value' => $g['name']];
        foreach ($wpdb->get_results($wpdb->prepare('SELECT source_table,data FROM ' . agme_table('archive') . ' WHERE contact_id=%d ORDER BY id', $c['id']), ARRAY_A) as $row) $fields[] = ['name' => 'Histórico Mail Mint (' . $row['source_table'] . ')', 'value' => $row['data']];
        $data[] = ['group_id' => 'agme', 'group_label' => 'Marketing', 'item_id' => 'agme-' . $c['id'], 'data' => $fields];
    }
    return ['data' => $data, 'done' => true];
}

/* Apaga os dados e mantém somente o hash na supressão, para não voltar a enviar após uma reimportação. */
function agme_privacy_erase($email)
{
    global $wpdb;
    $c = agme_get_contact($email);
    if ($c) {
        agme_suppress($c['email'], 'erasure', 'pedido de privacidade');
        $executions = $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . agme_table('executions') . ' WHERE contact_id=%d', $c['id']));
        foreach ($executions as $e) $wpdb->delete(agme_table('execution_log'), ['execution_id' => $e]);
        $wpdb->query($wpdb->prepare('DELETE i FROM ' . agme_table('order_items') . ' i INNER JOIN ' . agme_table('orders') . ' o ON o.order_id=i.order_id WHERE o.email=%s', $c['email']));
        $wpdb->delete(agme_table('orders'), ['email' => $c['email']]);
        foreach (['consents', 'groups', 'messages', 'executions', 'archive'] as $t) $wpdb->delete(agme_table($t), ['contact_id' => $c['id']]);
        $wpdb->delete(agme_table('contacts'), ['id' => $c['id']]);
    }
    return ['items_removed' => (bool) $c, 'items_retained' => (bool) $c, 'messages' => $c ? ['Mantido apenas um código irreversível para não enviar novamente.'] : [], 'done' => true];
}
