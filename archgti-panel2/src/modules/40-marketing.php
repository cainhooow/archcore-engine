<?php
/**
 * Marketing: somente consome os serviços do Marketing Engine. Elegibilidade, consentimento, modo de envio e
 * confirmações continuam decididos lá. Daqui não se concede consentimento nem se muda o modo de envio.
 */
defined('ABSPATH') || exit;
if (!function_exists('agme_campaign_save') || !defined('AGME_CAP')) return;

$cap = AGME_CAP;
$when = static fn($utc) => $utc ? get_date_from_gmt($utc, 'd/m/Y H:i') : '';
$all = ['list' => $cap, 'create' => $cap, 'update' => $cap, 'delete' => $cap];
$consent = ['granted' => 'Consentiu', 'revoked' => 'Revogado', 'unknown' => 'Sem registro'];

/* ---------- Contatos ---------- */
$contact = static function (string $id) {
    $row = agme_get_contact((int) $id);
    return $row ?: archpanel2_error('Contato não encontrado.', 404);
};
archpanel2_resource([
    'id' => 'contatos', 'label' => 'Contatos', 'singular' => 'Contato', 'module' => 'Marketing', 'icon' => 'mail', 'order' => 40,
    'help' => 'Só recebe campanha quem consentiu e não está na lista de bloqueio.',
    'caps' => ['list' => $cap, 'create' => $cap, 'update' => $cap],
    'columns' => [['key' => 'email', 'label' => 'E-mail'], ['key' => 'name', 'label' => 'Nome'], ['key' => 'consent', 'label' => 'Consentimento', 'type' => 'status'], ['key' => 'source', 'label' => 'Origem']],
    'list' => static function (array $q) use ($consent): array {
        $result = agme_search_contacts($q['search'], $q['page'], $q['per_page']);
        return ['total' => $result['total'], 'items' => array_map(static fn($c) => ['id' => (string) $c['id'], 'email' => $c['email'], 'name' => trim($c['first_name'] . ' ' . $c['last_name']), 'consent' => $consent[agme_consent_state($c['id'])] ?? '', 'source' => $c['source']], $result['items'])];
    },
    'fields' => static fn(?string $id) => [
        ['key' => 'email', 'label' => 'E-mail', 'type' => $id ? 'readonly' : 'email', 'required' => !$id],
        ['key' => 'first_name', 'label' => 'Nome', 'type' => 'text', 'max' => 100],
        ['key' => 'last_name', 'label' => 'Sobrenome', 'type' => 'text', 'max' => 100],
    ],
    'get' => static function (string $id) use ($contact, $consent, $when) {
        global $wpdb;
        $c = $contact($id);
        if (is_wp_error($c)) return $c;
        $groups = (array) $wpdb->get_results($wpdb->prepare('SELECT type,name FROM ' . agme_table('groups') . ' WHERE contact_id=%d ORDER BY type,name', $c['id']), ARRAY_A);
        $history = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . agme_table('consents') . ' WHERE contact_id=%d ORDER BY occurred_at DESC LIMIT 20', $c['id']), ARRAY_A);
        $blocked = (array) agme_suppressions($c['email']);
        return ['email' => $c['email'], 'first_name' => $c['first_name'], 'last_name' => $c['last_name'], '_title' => $c['email'],
            '_panels' => [
                ['type' => 'stats', 'items' => [['label' => 'Consentimento', 'value' => $consent[agme_consent_state($c['id'])] ?? ''], ['label' => 'Pode receber campanha', 'value' => agme_can_market($c['email']) ? 'Sim' : 'Não'], ['label' => 'Bloqueios', 'value' => (string) count($blocked)]]],
                ['type' => 'table', 'title' => 'Listas e etiquetas', 'columns' => ['Tipo', 'Nome'], 'rows' => array_map(static fn($g) => ['cells' => [$g['type'] === 'tag' ? 'Etiqueta' : 'Lista', $g['name']]], $groups), 'empty' => 'Nenhuma.'],
                ['type' => 'table', 'title' => 'Histórico de consentimento', 'columns' => ['Quando', 'Ação', 'Origem'], 'rows' => array_map(static fn($h) => ['cells' => [$when($h['occurred_at']), $h['action'] === 'granted' ? 'Concedido' : 'Revogado', $h['source']]], $history), 'empty' => 'Sem registros.'],
            ]];
    },
    'create' => static function (array $data) {
        $id = agme_upsert_contact($data['email'], $data + ['source' => 'archpanel']);
        return $id ?: archpanel2_error('E-mail inválido.', 422, ['email' => 'Inválido.']);
    },
    'update' => static function (string $id, array $data) use ($contact) {
        global $wpdb;
        $c = $contact($id);
        if (is_wp_error($c)) return $c;
        $set = array_intersect_key($data, array_flip(['first_name', 'last_name']));
        if ($set) $wpdb->update(agme_table('contacts'), $set + ['updated_at' => current_time('mysql', true)], ['id' => $c['id']]);
        return true;
    },
    'actions' => [
        'revogar' => ['label' => 'Revogar consentimento', 'danger' => true, 'confirm' => 'O contato deixa de receber campanhas.', 'fields' => [['key' => 'evidence', 'label' => 'Como a pessoa pediu?', 'type' => 'textarea', 'required' => true]],
            'run' => static fn(string $id, array $d) => agme_record_consent((int) $id, 'revoked', 'archpanel', $d['evidence']) ? true : archpanel2_error('Não foi possível registrar.')],
        'bloquear' => ['label' => 'Bloquear envios', 'danger' => true, 'confirm' => 'Adicionar à lista de bloqueio?', 'run' => static function (string $id) use ($contact) {
            $c = $contact($id);
            return is_wp_error($c) ? $c : (agme_suppress($c['email'], 'unsubscribed', 'archpanel') ? true : archpanel2_error('Não foi possível bloquear.'));
        }],
        'etiquetar' => ['label' => 'Adicionar etiqueta ou lista', 'fields' => [['key' => 'type', 'label' => 'Tipo', 'type' => 'select', 'required' => true, 'options' => [['value' => 'tag', 'label' => 'Etiqueta'], ['value' => 'list', 'label' => 'Lista']]], ['key' => 'name', 'label' => 'Nome', 'type' => 'text', 'required' => true, 'max' => 100]],
            'run' => static function (string $id, array $d) { agme_add_group((int) $id, $d['type'], $d['name']); return true; }],
    ],
]);

/* ---------- Condições (segmentos e fluxos) ---------- */
function ap2_rule_options(bool $context): array {
    $options = agme_automation_options();
    $fields = $options['fields'];
    if (!$context) unset($fields['ordered_since_start'], $fields['segment']);
    return ['fields' => $fields, 'values' => (object) array_map('array_values', $options['values'])];
}

/* ---------- Segmentos ---------- */
$segmentRules = static function ($stored): array {
    $rules = is_string($stored) ? json_decode($stored, true) : $stored;
    return ['match' => $rules['match'] ?? 'all', 'rules' => array_values($rules['rules'] ?? [])];
};
archpanel2_resource([
    'id' => 'segmentos', 'label' => 'Segmentos', 'singular' => 'Segmento', 'module' => 'Marketing', 'icon' => 'filter', 'order' => 41, 'caps' => $all,
    'columns' => [['key' => 'name', 'label' => 'Nome'], ['key' => 'updated', 'label' => 'Atualizado']],
    'list' => static function (array $q) use ($when): array {
        $rows = array_values(array_filter((array) agme_segments(), static fn($s) => $q['search'] === '' || mb_stripos($s['name'], $q['search']) !== false));
        return ['total' => count($rows), 'items' => array_map(static fn($s) => ['id' => (string) $s['id'], 'name' => $s['name'], 'updated' => $when($s['updated_at'] ?? '')], array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
    },
    'fields' => static fn() => [
        ['key' => 'name', 'label' => 'Nome do segmento', 'type' => 'text', 'required' => true, 'max' => 100],
        ['key' => 'rules', 'label' => 'Condições', 'type' => 'rules', 'required' => true, 'rule' => ap2_rule_options(false)],
    ],
    'get' => static function (string $id) use ($segmentRules) {
        $s = agme_segment((int) $id);
        if (!$s) return archpanel2_error('Segmento não encontrado.', 404);
        $rules = $segmentRules($s['rules']);
        $preview = agme_segment_preview($rules, 1);
        $values = ['name' => $s['name'], 'rules' => $rules, '_title' => $s['name'], '_panels' => []];
        if (is_array($preview) && isset($preview['total'])) $values['_panels'][] = ['type' => 'stats', 'items' => [['label' => 'Contatos que atendem hoje', 'value' => (string) $preview['total']]]];
        return $values;
    },
    'create' => static function (array $d) { $r = agme_segment_save($d['name'], $d['rules'], 0); return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 422, ['rules' => $r->get_error_message()]) : (int) $r; },
    'update' => static function (string $id, array $d) use ($segmentRules) {
        $s = agme_segment((int) $id);
        if (!$s) return archpanel2_error('Segmento não encontrado.', 404);
        $r = agme_segment_save($d['name'] ?? $s['name'], $d['rules'] ?? $segmentRules($s['rules']), (int) $id);
        return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 422, ['rules' => $r->get_error_message()]) : true;
    },
    'delete' => static fn(string $id) => agme_segment_delete((int) $id) ? true : archpanel2_error('Não foi possível excluir.'),
]);

/* ---------- Modelos: cada tipo de bloco expõe as propriedades declaradas pelo motor ---------- */
function ap2_block_choices(string $kind, array $current = []): array {
    static $cache = [];
    if (!isset($cache[$kind])) {
        $list = ['' => $kind === 'coupon' ? 'Nenhum cupom' : 'Nenhuma campanha'];
        $posts = get_posts(['post_type' => $kind === 'coupon' ? 'shop_coupon' : 'agce_campaign', 'post_status' => ['publish', 'draft'], 'numberposts' => 200]);
        foreach ($posts as $p) $list[$kind === 'coupon' ? wc_format_coupon_code($p->post_title) : (string) $p->ID] = $p->post_title;
        $cache[$kind] = $list;
    }
    return $cache[$kind];
}
/** @return array campos de um bloco; a chave é "tipo__propriedade" e as opções comuns usam "box__". */
/** Cupons e campanhas já usados no documento, mesmo antigos ou na lixeira. */
function ap2_block_used(array $blocks, array &$used): void {
    foreach ($blocks as $b) {
        if (($b['type'] ?? '') === 'coupon' && !empty($b['props']['value'])) $used['coupon'][(string) $b['props']['value']] = (string) $b['props']['value'];
        if (!empty($b['props']['campaign_id'])) $used['campaign'][(string) $b['props']['campaign_id']] = 'Campanha #' . $b['props']['campaign_id'];
        foreach ($b['cols'] ?? [] as $column) ap2_block_used((array) $column, $used);
    }
}
function ap2_block_fields(bool $columns, array $used = []): array {
    $types = agme_block_types();
    if (!$columns) unset($types['columns']);
    $labels = array_map(static fn($t) => $t['label'], $types);
    $fields = [
        ['key' => 'ref', 'label' => 'Origem', 'type' => 'integer', 'hidden' => true],
        ['key' => 'type', 'label' => 'Bloco', 'type' => 'select', 'required' => true, 'options' => archpanel2_options($labels), 'default' => 'text'],
    ];
    $box = [];
    foreach ($types as $type => $def) {
        foreach ($def['fields'] as $prop => $f) {
            $shared = in_array($prop, ['bg', 'pad_y', 'pad_x', 'hide_mobile'], true);
            $key = ($shared ? 'box' : $type) . '__' . $prop;
            [$kind, $label, $default] = $f;
            $field = ['key' => $key, 'label' => $label];
            if (!$shared) $field['showIf'] = ['type' => $type];
            $field += match ($kind) {
                'textarea' => ['type' => 'textarea'],
                'rich', 'code' => ['type' => 'html', 'help' => 'HTML. Marcações perigosas são removidas.'],
                'color' => ['type' => 'text', 'max' => 7, 'help' => 'Formato #rrggbb. Vazio usa a identidade da loja.'],
                'number' => ['type' => 'integer', 'help' => "De {$f[3][0]} a {$f[3][1]}.", 'default' => (string) $default],
                'check' => ['type' => 'boolean', 'default' => (bool) $default],
                'select' => ['type' => 'select', 'options' => archpanel2_options($f[3]), 'default' => (string) $default],
                'image' => ['type' => 'media'],
                'products' => ['type' => 'lookup', 'source' => 'products', 'multiple' => true],
                'coupon' => ['type' => 'select', 'options' => archpanel2_options(ap2_block_choices('coupon') + ($used['coupon'] ?? [])), 'default' => ''],
                'campaign' => ['type' => 'select', 'options' => archpanel2_options(ap2_block_choices('campaign') + ($used['campaign'] ?? [])), 'default' => ''],
                default => ['type' => 'text', 'max' => 500],
            };
            if ($shared) $box[$key] = $field; else $fields[] = $field;
        }
    }
    $fields = array_merge($fields, array_values($box));
    if ($columns) {
        $inner = ap2_block_fields(false, $used);
        foreach ([0, 1, 2] as $i) $fields[] = ['key' => "cols$i", 'label' => 'Coluna ' . ($i + 1), 'type' => 'repeater', 'sortable' => true, 'fields' => $inner,
            'showIf' => ['type' => 'columns'] + ($i === 2 ? ['columns__count' => '3'] : [])];
    }
    return $fields;
}
function ap2_block_rows(array $blocks): array {
    $types = agme_block_types();
    $rows = [];
    foreach ($blocks as $i => $b) {
        $row = ['ref' => (string) $i, 'type' => $b['type']];
        foreach ($types[$b['type']]['fields'] ?? [] as $prop => $f) {
            $key = (in_array($prop, ['bg', 'pad_y', 'pad_x', 'hide_mobile'], true) ? 'box' : $b['type']) . '__' . $prop;
            $v = $b['props'][$prop] ?? $f[2];
            $row[$key] = match ($f[0]) {
                'check' => (bool) $v,
                'image' => $v ? (int) attachment_url_to_postid((string) $v) : 0,
                'products' => array_map('intval', (array) $v),
                'campaign' => $v ? (string) $v : '',
                default => (string) $v,
            };
        }
        if ($b['type'] === 'columns') foreach ([0, 1, 2] as $c) $row["cols$c"] = ap2_block_rows($b['cols'][$c] ?? []);
        $rows[] = $row;
    }
    return $rows;
}
function ap2_block_save(array $rows, array $old): array {
    $types = agme_block_types();
    $out = [];
    foreach ($rows as $row) {
        $ref = $row['ref'] ?? '';
        $before = $ref !== '' ? ($old[(int) $ref] ?? null) : null;
        $type = (string) $row['type'];
        $block = $before && $before['type'] === $type ? $before : ['type' => $type, 'props' => []];
        foreach ($types[$type]['fields'] ?? [] as $prop => $f) {
            $key = (in_array($prop, ['bg', 'pad_y', 'pad_x', 'hide_mobile'], true) ? 'box' : $type) . '__' . $prop;
            if (!array_key_exists($key, $row)) continue;
            $v = $row[$key];
            $had = array_key_exists($prop, $block['props']);
            if ($f[0] === 'image') {
                // Imagem externa (sem registro na biblioteca) é mantida até que outra seja escolhida.
                if ((int) $v > 0) $block['props'][$prop] = (string) wp_get_attachment_image_url((int) $v, 'full');
                elseif ($had && attachment_url_to_postid((string) $block['props'][$prop])) $block['props'][$prop] = '';
            } elseif ($f[0] === 'check') $block['props'][$prop] = $v ? 1 : 0;
            elseif ($v !== '' || $had) $block['props'][$prop] = $v;
        }
        if ($type === 'columns') {
            $count = (int) ($block['props']['count'] ?? 2);
            for ($c = 0; $c < $count; $c++) if (array_key_exists("cols$c", $row)) $block['cols'][$c] = ap2_block_save((array) $row["cols$c"], $before['cols'][$c] ?? []);
        }
        $out[] = $block;
    }
    return $out;
}
$templateColors = ['bg' => 'Fundo da mensagem', 'surface' => 'Fundo do conteúdo', 'text' => 'Texto', 'muted' => 'Texto secundário', 'accent' => 'Destaque', 'on_accent' => 'Texto sobre o destaque'];
$templateFields = static function (?string $id) use ($templateColors): array {
    $fields = [['key' => 'name', 'label' => 'Nome do modelo', 'type' => 'text', 'required' => true, 'max' => 150]];
    if (!$id) return $fields;
    $used = [];
    ap2_block_used((array) (((array) (agme_template((int) $id)['doc'] ?? []))['blocks'] ?? []), $used);
    $fields = array_merge($fields, [
        ['key' => 'subject', 'label' => 'Assunto', 'type' => 'text', 'max' => 190],
        ['key' => 'preheader', 'label' => 'Texto de prévia', 'type' => 'text', 'max' => 150],
        ['key' => 'blocks', 'label' => 'Conteúdo', 'type' => 'repeater', 'sortable' => true, 'fields' => ap2_block_fields(true, $used), 'section' => 'Conteúdo'],
        ['key' => 'header', 'label' => 'Cabeçalho', 'type' => 'select', 'section' => 'Aparência', 'options' => archpanel2_options(['brand' => 'Identidade da loja', 'none' => 'Sem cabeçalho'])],
        ['key' => 'font', 'label' => 'Fonte', 'type' => 'select', 'section' => 'Aparência', 'options' => archpanel2_options(['' => 'Da identidade', 'arial' => 'Arial', 'verdana' => 'Verdana', 'trebuchet' => 'Trebuchet', 'georgia' => 'Georgia'])],
    ]);
    foreach ($templateColors as $key => $label) $fields[] = ['key' => "color_$key", 'label' => $label, 'type' => 'text', 'max' => 7, 'section' => 'Aparência', 'help' => '#rrggbb ou vazio.'];
    return $fields;
};
archpanel2_resource([
    'id' => 'modelos', 'href' => \ArchGTi\Panel2\Studio::url('modelos'), 'label' => 'Modelos de e-mail', 'singular' => 'Modelo', 'module' => 'Marketing', 'icon' => 'layout', 'order' => 42, 'caps' => $all,
    'columns' => [['key' => 'name', 'label' => 'Nome'], ['key' => 'subject', 'label' => 'Assunto'], ['key' => 'updated', 'label' => 'Atualizado']],
    'list' => static function (array $q) use ($when): array {
        agme_seed_templates();
        $rows = array_values(array_filter((array) agme_templates('email'), static fn($t) => $q['search'] === '' || mb_stripos($t['name'], $q['search']) !== false));
        return ['total' => count($rows), 'items' => array_map(static function ($t) use ($when) {
            $full = agme_template((int) $t['id']);
            return ['id' => (string) $t['id'], 'name' => $t['name'], 'subject' => $full['doc']['subject'] ?? '', 'updated' => $when($full['updated_at'] ?? '')];
        }, array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
    },
    'fields' => $templateFields,
    'get' => static function (string $id) use ($templateColors) {
        $t = agme_template((int) $id);
        if (!$t) return archpanel2_error('Modelo não encontrado.', 404);
        $doc = (array) $t['doc'];
        $settings = (array) ($doc['settings'] ?? []);
        $values = ['name' => $t['name'], 'subject' => $doc['subject'] ?? '', 'preheader' => $doc['preheader'] ?? '', 'blocks' => ap2_block_rows((array) ($doc['blocks'] ?? [])),
            'header' => (string) ($doc['header'] ?? 'brand') === 'none' ? 'none' : 'brand', 'font' => (string) ($settings['font'] ?? ''), '_title' => $t['name']];
        foreach ($templateColors as $key => $label) $values["color_$key"] = (string) ($settings[$key] ?? '');
        return $values;
    },
    'create' => static function (array $d) {
        $id = agme_create_template($d['name'], ['subject' => '', 'blocks' => []], 'email');
        return is_wp_error($id) || !$id ? archpanel2_error('Não foi possível criar.') : (int) $id;
    },
    'update' => static function (string $id, array $d) use ($templateColors) {
        $t = agme_template((int) $id);
        $doc = (array) $t['doc'];
        foreach (['subject', 'preheader', 'header'] as $key) if (isset($d[$key])) $doc[$key] = $d[$key];
        $settings = (array) ($doc['settings'] ?? []);
        if (isset($d['font'])) $settings['font'] = $d['font'];
        foreach ($templateColors as $key => $label) if (isset($d["color_$key"])) $settings[$key] = $d["color_$key"];
        $doc['settings'] = $settings;
        if (isset($d['blocks'])) $doc['blocks'] = ap2_block_save($d['blocks'], (array) ($doc['blocks'] ?? []));
        $result = agme_save_template((int) $id, $doc, $d['name'] ?? null, (int) $t['version'], 'save');
        return is_wp_error($result) ? archpanel2_error($result->get_error_message(), 409) : true;
    },
    'delete' => static fn(string $id) => agme_delete_template((int) $id) ? true : archpanel2_error('Este modelo não pode ser excluído.'),
]);

/* ---------- Campanhas ---------- */
$campaignStatus = ['draft' => 'Rascunho', 'approved' => 'Aprovada', 'sending' => 'Enviando', 'paused' => 'Pausada', 'done' => 'Concluída', 'cancelled' => 'Cancelada'];
$campaign = static function (string $id) {
    $row = agme_campaign_get((int) $id);
    return $row ?: archpanel2_error('Campanha não encontrada.', 404);
};
$campaignFields = static function (?string $id): array {
    $templates = [];
    agme_seed_templates();
    foreach ((array) agme_templates('email') as $t) $templates[$t['id']] = $t['name'];
    return [
        ['key' => 'name', 'label' => 'Nome da campanha', 'type' => 'text', 'required' => true, 'max' => 150],
        ['key' => 'template_id', 'label' => 'Modelo', 'type' => 'select', 'required' => true, 'options' => archpanel2_options($templates)],
        ['key' => 'audience', 'label' => 'Público', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(agme_campaign_audiences())],
        ['key' => 'subject', 'label' => 'Assunto', 'type' => 'text', 'max' => 190],
        ['key' => 'preheader', 'label' => 'Texto de prévia', 'type' => 'text', 'max' => 150],
        ['key' => 'scheduled', 'label' => 'Agendar para (opcional)', 'type' => 'datetime'],
    ];
};
$campaignValues = static function (array $row): array {
    $scheduled = !empty($row['scheduled_at']) && !str_starts_with($row['scheduled_at'], '0000') ? get_date_from_gmt($row['scheduled_at'], 'Y-m-d\TH:i') : '';
    return ['name' => $row['name'], 'template_id' => (string) $row['template_id'], 'audience' => $row['audience']['type'] . '|' . ($row['audience']['name'] ?? ''), 'subject' => $row['subject'], 'preheader' => $row['preheader'], 'scheduled' => $scheduled];
};
$lifecycle = static function (string $action, string $label, array $from, array $extra = []) {
    return ['label' => $label, 'visible' => static fn($v) => in_array($v['_status'], $from, true),
        'run' => static function (string $id) use ($action) { $r = agme_campaign_action((int) $id, $action); return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 409) : true; }] + $extra;
};
archpanel2_resource([
    'id' => 'campanhas', 'label' => 'Campanhas', 'singular' => 'Campanha', 'module' => 'Marketing', 'icon' => 'send', 'order' => 43,
    'help' => 'Nada é enviado sem aprovação com o número de destinatários confirmado.',
    'caps' => ['list' => $cap, 'create' => $cap, 'update' => $cap],
    'columns' => [['key' => 'name', 'label' => 'Campanha'], ['key' => 'audience', 'label' => 'Público'], ['key' => 'scheduled', 'label' => 'Agendada'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
    'list' => static function (array $q) use ($campaignStatus, $when): array {
        global $wpdb;
        $t = agme_table('campaigns');
        $like = '%' . $wpdb->esc_like($q['search']) . '%';
        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE name LIKE %s", $like));
        $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $t WHERE name LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d", $like, $q['per_page'], ($q['page'] - 1) * $q['per_page']));
        $audiences = agme_campaign_audiences();
        return ['total' => $total, 'items' => array_map(static function ($id) use ($campaignStatus, $audiences, $when) {
            $r = agme_campaign_get($id);
            return ['id' => (string) $id, 'name' => $r['name'], 'audience' => $audiences[$r['audience']['type'] . '|' . ($r['audience']['name'] ?? '')] ?? $r['audience']['type'], 'scheduled' => $when($r['scheduled_at'] ?? ''), 'status' => $campaignStatus[$r['status']] ?? $r['status']];
        }, $ids)];
    },
    'fields' => $campaignFields, 'defaults' => ['audience' => 'all|'],
    'get' => static function (string $id) use ($campaign, $campaignValues, $campaignStatus) {
        $row = $campaign($id);
        if (is_wp_error($row)) return $row;
        $recipients = (int) agme_campaign_count($row['audience'])['eligible'];
        return $campaignValues($row) + ['_title' => $row['name'], '_status' => $row['status'], '_recipients' => $recipients,
            '_panels' => [['type' => 'stats', 'items' => [['label' => 'Situação', 'value' => $campaignStatus[$row['status']] ?? $row['status']], ['label' => 'Receberiam agora (em teste, só endereços de teste)', 'value' => (string) $recipients], ['label' => 'Modo de envio', 'value' => agme_settings()['mode'] === 'live' ? 'Real' : 'Teste']]]]];
    },
    'create' => static function (array $d) { $r = agme_campaign_save($d); return is_wp_error($r) ? archpanel2_error($r->get_error_message()) : (int) $r; },
    'update' => static function (string $id, array $d) use ($campaign, $campaignValues) {
        $row = $campaign($id);
        if (is_wp_error($row)) return $row;
        $r = agme_campaign_save($d + $campaignValues($row), (int) $id);
        return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 409) : true;
    },
    'actions' => [
        'testar' => ['label' => 'Enviar teste', 'fields' => static fn() => [['key' => 'email', 'label' => 'Endereço de teste autorizado', 'type' => 'select', 'required' => true, 'options' => array_map(static fn($e) => ['value' => $e, 'label' => $e], array_values(agme_test_recipients()))]],
            'run' => static function (string $id, array $d) { $r = agme_campaign_test((int) $id, $d['email']); return is_wp_error($r) ? archpanel2_error($r->get_error_message()) : ['message' => 'Teste encaminhado.']; }],
        'aprovar' => ['label' => 'Aprovar envio', 'confirm' => 'A campanha será enviada aos destinatários elegíveis na data agendada.', 'visible' => static fn($v) => $v['_status'] === 'draft',
            'fields' => static fn(?array $v) => [['key' => 'confirmed', 'label' => 'Digite o número de destinatários' . ($v ? ' (' . $v['_recipients'] . ')' : ''), 'type' => 'integer', 'required' => true, 'min' => 0]],
            'run' => static function (string $id, array $d) { $r = agme_campaign_approve((int) $id, (int) $d['confirmed']); return is_wp_error($r) ? archpanel2_error($r->get_error_message()) : true; }],
        'pausar' => $lifecycle('pause', 'Pausar', ['approved', 'sending']),
        'retomar' => $lifecycle('resume', 'Retomar', ['paused']),
        'cancelar' => $lifecycle('cancel', 'Cancelar campanha', ['draft', 'approved', 'sending', 'paused'], ['danger' => true, 'confirm' => 'Cancelar a campanha?']),
    ],
]);

/* ---------- Automações: desenho, publicação, ativação, versões e execuções ---------- */
// Avisos de reposição ficam fora das opções: a loja não repõe produto esgotado.
const AP2_HIDDEN_EVENTS = ['restock', 'variation_restock'];
function ap2_flow_options(array $draft): array {
    $options = agme_automation_options();
    $current = agme_wf_trigger($draft)['props']['event'] ?? '';
    $events = array_filter($options['events'], static fn($k) => !in_array($k, AP2_HIDDEN_EVENTS, true) || $k === $current, ARRAY_FILTER_USE_KEY);
    return ap2_rule_options(true) + [
        'events' => $events, 'templates' => array_values($options['templates']), 'segments' => array_values($options['values']['segment']),
        'components' => array_map(static fn($c) => ['label' => $c['label'], 'short' => $c['short'], 'ports' => $c['ports']], $options['components']),
    ];
}
function ap2_workflow(string $id): array|WP_Error {
    $wf = agme_wf((int) $id);
    return $wf ?: archpanel2_error('Automação não encontrada.', 404);
}
$wfRun = static fn(string $action) => static function (string $id) use ($action) { $r = agme_wf_action((int) $id, $action); return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 409) : true; };
archpanel2_resource([
    'id' => 'automacoes', 'href' => \ArchGTi\Panel2\Studio::url('automacoes'), 'label' => 'Automações', 'singular' => 'Automação', 'module' => 'Marketing', 'icon' => 'flow', 'order' => 44,
    'help' => 'Desenhe, publique e só então ligue. Publicar não envia nada.',
    'caps' => ['list' => $cap, 'create' => $cap, 'update' => $cap, 'delete' => $cap], 'panels_last' => true,
    'columns' => [['key' => 'name', 'label' => 'Automação'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status'], ['key' => 'updated', 'label' => 'Atualizada']],
    'list' => static function (array $q) use ($when): array {
        global $wpdb;
        $rows = (array) $wpdb->get_results('SELECT id,name,status,updated_at FROM ' . agme_table('workflows') . ' WHERE deleted=0 ORDER BY id DESC LIMIT 200', ARRAY_A);
        if ($q['search'] !== '') $rows = array_values(array_filter($rows, static fn($w) => mb_stripos($w['name'], $q['search']) !== false));
        return ['total' => count($rows), 'items' => array_map(static fn($w) => ['id' => (string) $w['id'], 'name' => $w['name'], 'status' => AGME_WF_STATUS[$w['status']] ?? $w['status'], 'updated' => $when($w['updated_at'])], array_slice($rows, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
    },
    'fields' => static function (?string $id): array {
        if (!$id) {
            $recipes = ['blank' => 'Fluxo em branco'];
            foreach (agme_wf_recipes() as $key => $r) if (!in_array($r[1]['event'], AP2_HIDDEN_EVENTS, true)) $recipes[$key] = $r[0];
            return [['key' => 'recipe', 'label' => 'Começar a partir de', 'type' => 'select', 'required' => true, 'options' => archpanel2_options($recipes)]];
        }
        $wf = agme_wf((int) $id);
        return [
            ['key' => 'name', 'label' => 'Nome da automação', 'type' => 'text', 'required' => true, 'max' => 150],
            ['key' => 'flow', 'label' => 'Desenho do fluxo', 'type' => 'flow', 'required' => true, 'flow' => ap2_flow_options($wf['draft'] ?? ['nodes' => []])],
        ];
    },
    'get' => static function (string $id) use ($when) {
        $wf = ap2_workflow($id);
        if (is_wp_error($wf)) return $wf;
        $view = agme_wf_view_data($wf['id']);
        $errors = array_map(static fn($e) => ['cells' => [(string) $e['node'], (string) $e['message']]], $view['errors']);
        $executions = array_map(static fn($e) => ['cells' => ['#' . $e['id'], $e['label'], $e['started'], $e['next'] ?: '—', (string) $e['detail']]], agme_wf_executions($wf['id'])['items']);
        return ['name' => $wf['name'], 'flow' => $wf['draft'], '_id' => $wf['id'], '_title' => $wf['name'], '_status' => $wf['status'],
            '_panels' => [
                ['type' => 'stats', 'items' => [['label' => 'Situação', 'value' => AGME_WF_STATUS[$wf['status']] ?? $wf['status']], ['label' => 'Rascunho', 'value' => $view['published'] ? ($view['dirty'] ? 'Há mudanças não publicadas' : 'Igual ao publicado') : 'Nunca publicado'], ['label' => 'Atualizada', 'value' => $when($wf['updated_at'])]]],
                ['type' => 'table', 'title' => 'Pendências para publicar', 'columns' => ['Bloco', 'O que falta'], 'rows' => $errors, 'empty' => 'Nenhuma pendência.'],
                ['type' => 'table', 'title' => 'Execuções', 'columns' => ['Execução', 'Situação', 'Início', 'Próximo passo', 'Detalhe'], 'rows' => $executions, 'empty' => 'Ainda não executou.'],
                ['type' => 'table', 'title' => 'Versões', 'columns' => ['Quando', 'Tipo'], 'rows' => array_map(static fn($r) => ['cells' => [$r['when'], ($r['type'] === 'published' ? 'Publicação' : 'Rascunho') . ($r['current'] ? ' em uso' : '')]], array_slice($view['revisions'], 0, 10)), 'empty' => 'Sem versões.'],
            ]];
    },
    // Criada sempre desligada e em rascunho.
    'create' => static function (array $d) {
        $id = $d['recipe'] === 'blank'
            ? agme_wf_create('Automação sem nome', ['nodes' => [['id' => 'n1', 'type' => 'trigger', 'x' => 24, 'y' => 24, 'props' => ['event' => 'subscribed'], 'next' => 'n2'], ['id' => 'n2', 'type' => 'end', 'x' => 324, 'y' => 24, 'props' => []]]])
            : agme_wf_from_recipe($d['recipe']);
        return $id ?: archpanel2_error('Não foi possível criar a automação.');
    },
    'update' => static function (string $id, array $d) {
        $wf = ap2_workflow($id);
        if (is_wp_error($wf)) return $wf;
        $r = agme_wf_save($wf['id'], $d['flow'] ?? $wf['draft'], $d['name'] ?? null, $wf['version']);
        return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 409) : true;
    },
    'delete' => $wfRun('delete'),
    'actions' => [
        'publicar' => ['label' => 'Publicar rascunho', 'confirm' => 'Publicar a versão salva do fluxo? Execuções em andamento continuam na versão em que começaram.', 'run' => static function (string $id) { $r = agme_wf_publish((int) $id); return is_wp_error($r) ? archpanel2_error($r->get_error_message()) : true; }],
        'ligar' => ['label' => 'Ligar', 'confirm' => 'Automações ligadas enviam mensagens a quem entrar no fluxo.', 'visible' => static fn($v) => $v['_status'] === 'inactive',
            'fields' => [['key' => 'confirmed', 'label' => 'Contatos já elegíveis (só campanha sazonal)', 'type' => 'integer', 'min' => 0]],
            'run' => static function (string $id, array $d) { $r = agme_wf_action((int) $id, 'activate', ($d['confirmed'] ?? '') === '' ? null : (int) $d['confirmed']); return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 409) : true; }],
        'pausar' => ['label' => 'Pausar', 'visible' => static fn($v) => $v['_status'] === 'active', 'run' => $wfRun('pause')],
        'retomar' => ['label' => 'Retomar', 'confirm' => 'Retomar os envios deste fluxo?', 'visible' => static fn($v) => $v['_status'] === 'paused', 'run' => $wfRun('resume')],
        'desligar' => ['label' => 'Desligar', 'danger' => true, 'confirm' => 'Desligar cancela as execuções e mensagens pendentes deste fluxo.', 'visible' => static fn($v) => $v['_status'] !== 'inactive', 'run' => $wfRun('deactivate')],
        'restaurar-versao' => ['label' => 'Restaurar versão', 'confirm' => 'O rascunho atual será substituído pela versão escolhida.',
            'fields' => static function (?array $v = null): array {
                $id = (int) ($v['_id'] ?? 0);
                return [['key' => 'revision', 'label' => 'Versão', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(ap2_revisions($id))]];
            },
            'run' => static function (string $id, array $d) {
                $wf = ap2_workflow($id);
                $revision = agme_wf_revision((int) $d['revision']);
                if (is_wp_error($wf) || !$revision || (int) $revision['workflow_id'] !== (int) $id) return archpanel2_error('Versão não encontrada.', 404);
                $r = agme_wf_save($wf['id'], $revision['definition'], null, $wf['version']);
                return is_wp_error($r) ? archpanel2_error($r->get_error_message(), 409) : true;
            }],
        'execucao' => ['label' => 'Controlar execução', 'confirm' => 'Aplicar à execução informada?',
            'fields' => [['key' => 'execution', 'label' => 'Número da execução', 'type' => 'integer', 'required' => true],
                ['key' => 'operation', 'label' => 'O que fazer', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(['pause' => 'Pausar', 'resume' => 'Retomar', 'cancel' => 'Cancelar'])]],
            'run' => static function (string $id, array $d) {
                $e = agme_execution((int) $d['execution']);
                if (!$e || (int) $e['workflow_id'] !== (int) $id) return archpanel2_error('Execução não encontrada nesta automação.', 404);
                return agme_execution_action((int) $d['execution'], $d['operation']) ? true : archpanel2_error('Ação indisponível para esta execução.', 409);
            }],
    ],
]);
function ap2_revisions(int $id): array {
    $view = $id ? agme_wf_view_data($id) : null;
    $out = [];
    foreach (is_array($view) ? $view['revisions'] : [] as $r) $out[$r['id']] = $r['when'] . ' · ' . ($r['type'] === 'published' ? 'publicação' : 'rascunho');
    return $out;
}

/* ---------- Bloqueios, fila e desempenho ---------- */
/** Estado de uma mensagem da fila em linguagem da loja. */
function ap2_msg_state(string $state): string {
    return ['queued' => 'na fila', 'sending' => 'enviando', 'sent' => 'enviadas', 'failed' => 'com falha', 'cancelled' => 'canceladas', 'held' => 'retidas', 'suppressed' => 'bloqueadas'][$state] ?? $state;
}
archpanel2_view([
    'id' => 'entregas', 'label' => 'Entregas e bloqueios', 'module' => 'Marketing', 'icon' => 'shield', 'order' => 45, 'cap' => $cap,
    'blocks' => static function () use ($when): array {
        global $wpdb;
        $states = (array) $wpdb->get_results('SELECT status,COUNT(*) n FROM ' . agme_table('messages') . ' GROUP BY status', ARRAY_A);
        $messages = (array) $wpdb->get_results('SELECT * FROM ' . agme_table('messages') . ' ORDER BY id DESC LIMIT 50', ARRAY_A);
        $suppressions = (array) $wpdb->get_results('SELECT reason,source,created_at FROM ' . agme_table('suppressions') . ' ORDER BY created_at DESC LIMIT 50', ARRAY_A);
        return [
            ['type' => 'stats', 'items' => array_map(static fn($s) => ['label' => 'Mensagens ' . ap2_msg_state((string) $s['status']), 'value' => (string) $s['n']], $states) ?: [['label' => 'Mensagens na fila', 'value' => '0']]],
            ['type' => 'table', 'title' => 'Fila e retornos recentes', 'columns' => ['Criada', 'Situação', 'Detalhe'], 'rows' => array_map(static fn($m) => ['cells' => [$when($m['created_at'] ?? ''), ap2_msg_state((string) $m['status']), (string) ($m['detail'] ?? '')]], $messages), 'empty' => 'Fila vazia.'],
            ['type' => 'table', 'title' => 'Lista de bloqueio', 'columns' => ['Quando', 'Motivo', 'Origem'], 'rows' => array_map(static fn($s) => ['cells' => [$when($s['created_at']), ['unsubscribed' => 'Pediu para sair', 'bounce' => 'E-mail devolvido', 'complaint' => 'Marcou como spam', 'erasure' => 'Pediu apagar os dados', 'manual' => 'Bloqueado pela equipe'][$s['reason']] ?? $s['reason'], $s['source']]], $suppressions), 'empty' => 'Nenhum bloqueio.', 'note' => 'Endereços são guardados apenas como código; consulte pelo cadastro do contato.'],
        ];
    },
    'actions' => ['bloquear' => ['label' => 'Bloquear um endereço', 'cap' => $cap, 'confirm' => 'Este endereço não receberá campanhas.', 'fields' => [['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true]],
        'run' => static fn(array $d) => agme_suppress($d['email'], 'unsubscribed', 'archpanel') ? true : archpanel2_error('Não foi possível bloquear.')]],
]);
archpanel2_view([
    'id' => 'desempenho-marketing', 'label' => 'Desempenho do marketing', 'module' => 'Marketing', 'icon' => 'chart', 'order' => 46, 'cap' => $cap,
    'blocks' => static function (): array {
        global $wpdb;
        $contacts = (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . agme_table('contacts'));
        $rows = [];
        foreach ((array) $wpdb->get_col('SELECT id FROM ' . agme_table('campaigns') . ' ORDER BY id DESC LIMIT 20') as $id) {
            $r = agme_campaign_get($id);
            $counts = (array) $wpdb->get_results($wpdb->prepare('SELECT status,COUNT(*) n FROM ' . agme_table('messages') . ' WHERE idempotency_key LIKE %s GROUP BY status', 'camp:' . (int) $id . ':%'), ARRAY_A);
            $rows[] = ['cells' => [$r['name'], ['draft' => 'Rascunho', 'approved' => 'Aprovada', 'sending' => 'Enviando', 'done' => 'Concluída', 'paused' => 'Pausada', 'cancelled' => 'Cancelada'][$r['status']] ?? $r['status'], implode(', ', array_map(static fn($c) => ap2_msg_state((string) $c['status']) . ': ' . $c['n'], $counts)) ?: '—'], 'to' => 'campanhas/' . $id];
        }
        return [
            ['type' => 'stats', 'items' => [['label' => 'Contatos', 'value' => (string) $contacts], ['label' => 'Alcançáveis no modo atual', 'value' => (string) agme_campaign_count(['type' => 'all', 'name' => ''])['eligible']]]],
            ['type' => 'table', 'title' => 'Campanhas recentes', 'columns' => ['Campanha', 'Situação', 'Mensagens'], 'rows' => $rows, 'empty' => 'Nenhuma campanha.'],
        ];
    },
]);

archpanel2_health('Marketing Engine', static fn() => [true, 'Modo de envio: ' . (agme_settings()['mode'] === 'live' ? 'real' : 'teste')]);
