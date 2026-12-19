<?php
/**
 * Definições de automação. O rascunho é editável; publicar cria uma revisão imutável (com os modelos de e-mail
 * copiados), e cada execução fica presa à revisão em que começou. Ativar é um ato separado.
 * Definição: {nodes: [{id, type, x, y, props, next|yes|no}]}.
 */

defined('ABSPATH') || exit;

const AGME_WF_STATUS = ['inactive' => 'Desativado', 'active' => 'Ativo', 'paused' => 'Pausado'];
const AGME_WF_MAX_NODES = 40;
/** evento => [rótulo, finalidade do envio, dados de produto disponíveis] — declarado em components.php */
function agme_wf_events()
{
    return array_map(static function ($e) { return [$e['label'], $e['purpose'], $e['product']]; }, agme_trigger_components());
}

function agme_wf_clean($definition)
{
    $nodes = [];
    foreach (array_slice((array) ($definition['nodes'] ?? []), 0, AGME_WF_MAX_NODES) as $n) {
        $id = (string) ($n['id'] ?? '');
        $type = (string) ($n['type'] ?? '');
        if (!preg_match('/^n[a-z0-9]{1,12}$/D', $id) || !isset(agme_node_components()[$type]) || isset($nodes[$id])) continue;
        $p = (array) ($n['props'] ?? []);
        $text = static function ($k, $max = 150) use ($p) { return mb_substr(sanitize_text_field((string) ($p[$k] ?? '')), 0, $max); };
        $props = [];
        if ('trigger' === $type) {
            $props = ['event' => isset(agme_wf_events()[$p['event'] ?? '']) ? $p['event'] : 'subscribed'];
            if (in_array($props['event'], ['cart_abandoned', 'checkout_abandoned'], true)) $props['minutes'] = max(15, min(10080, (int) ($p['minutes'] ?? 60)));
            if ('scheduled' === $props['event']) $props += ['start' => $text('start', 16), 'end' => $text('end', 16), 'segment' => absint($p['segment'] ?? 0)];
        } elseif ('delay' === $type) {
            $unit = isset(AGME_WF_UNITS[$p['unit'] ?? '']) ? $p['unit'] : 'h';
            $props = ['amount' => max(1, min((int) (90 * 86400 / AGME_WF_UNITS[$unit]), (int) ($p['amount'] ?? 1))), 'unit' => $unit];
        } elseif ('send' === $type) {
            $props = ['template' => absint($p['template'] ?? 0)];
        } elseif ('tag' === $type || 'segment' === $type) {
            $props = ['action' => 'remove' === ($p['action'] ?? '') ? 'remove' : 'add', 'name' => $text('name')];
        } elseif (in_array($type, ['condition', 'branch', 'stop'], true)) {
            $count = 0;
            $props = ['rules' => agme_rules_clean((array) ($p['rules'] ?? []), true, 1, $count, true)];
        }
        $node = ['id' => $id, 'type' => $type, 'x' => max(0, min(6000, (int) ($n['x'] ?? 0))), 'y' => max(0, min(6000, (int) ($n['y'] ?? 0))), 'props' => $props];
        // Textos do operador: documentam o bloco, nunca substituem o tipo nem participam da execução.
        foreach (['title' => 80, 'description' => 300, 'note' => 1000] as $key => $max) {
            $value = mb_substr(sanitize_textarea_field((string) ($n[$key] ?? '')), 0, $max);
            if ('' !== $value) $node[$key] = $value;
        }
        foreach (agme_wf_ports($type) as $port) $node[$port] = preg_match('/^n[a-z0-9]{1,12}$/D', (string) ($n[$port] ?? '')) ? $n[$port] : '';
        $nodes[$id] = $node;
    }
    foreach ($nodes as &$node) {
        foreach (agme_wf_ports($node['type']) as $port) if (!isset($nodes[$node[$port]])) $node[$port] = '';
    }
    unset($node);
    $out = ['nodes' => array_values($nodes)];
    // Anotações ficam fora de "nodes": o motor não as enxerga.
    $notes = [];
    foreach (array_slice((array) ($definition['notes'] ?? []), 0, 20) as $note) {
        $id = (string) ($note['id'] ?? '');
        if (!preg_match('/^a[a-z0-9]{1,12}$/D', $id)) continue;
        $notes[$id] = ['id' => $id, 'x' => max(0, min(6000, (int) ($note['x'] ?? 0))), 'y' => max(0, min(6000, (int) ($note['y'] ?? 0))), 'text' => mb_substr(sanitize_textarea_field((string) ($note['text'] ?? '')), 0, 500)];
    }
    if ($notes) $out['notes'] = array_values($notes);
    $meta = [];
    foreach (['objective', 'instructions', 'outcome'] as $key) {
        $value = mb_substr(sanitize_textarea_field((string) ($definition['meta'][$key] ?? '')), 0, 1000);
        if ('' !== $value) $meta[$key] = $value;
    }
    if ($meta) $out['meta'] = $meta;
    return $out;
}

function agme_wf_index($definition)
{
    return array_column((array) ($definition['nodes'] ?? []), null, 'id');
}

function agme_wf_trigger($definition)
{
    foreach ((array) ($definition['nodes'] ?? []) as $n) if ('trigger' === $n['type']) return $n;
    return null;
}

/** @return array lista de ['node' => id, 'message' => texto]; vazia = pode publicar */
function agme_wf_validate($definition)
{
    $definition = agme_wf_clean($definition);
    $nodes = agme_wf_index($definition);
    $errors = [];
    $add = static function ($node, $message) use (&$errors) { $errors[] = ['node' => $node, 'message' => $message]; };
    $triggers = array_filter($nodes, static function ($n) { return 'trigger' === $n['type']; });
    if (1 !== count($triggers)) { $add('', 'O fluxo precisa de exatamente um gatilho.'); return $errors; }
    $trigger = reset($triggers);
    $event = $trigger['props']['event'];
    [, $purpose, $product] = agme_wf_events()[$event];
    $fields = agme_field_components();
    $incomplete = static function ($group) use (&$incomplete, $fields) {
        foreach ((array) ($group['rules'] ?? []) as $r) {
            if (isset($r['rules'])) { if ($incomplete($r)) return true; continue; }
            if ('none' !== $fields[$r['field']][2] && '' === $r['value']) return true;
            if ('number' === $fields[$r['field']][2] && !is_numeric(str_replace(',', '.', $r['value']))) return true;
        }
        return false;
    };
    if ('scheduled' === $event) {
        $start = date_create_immutable_from_format('Y-m-d\TH:i', $trigger['props']['start'], wp_timezone());
        $end = date_create_immutable_from_format('Y-m-d\TH:i', $trigger['props']['end'], wp_timezone());
        if (!$start || !$end || $end <= $start) $add($trigger['id'], 'Informe início e fim reais da campanha.');
        if (!agme_segment($trigger['props']['segment'])) $add($trigger['id'], 'Escolha o segmento que vai receber.');
    }
    $sends = 0;
    foreach ($nodes as $id => $n) {
        $label = agme_wf_label($n['type']);
        foreach (agme_wf_ports($n['type']) as $port) {
            if ('' === $n[$port]) $add($id, $label . ': falta ligar a saída' . ('next' === $port ? '.' : ('yes' === $port ? ' "sim".' : ' "não".')));
            elseif ('trigger' === ($nodes[$n[$port]]['type'] ?? '')) $add($id, 'Nenhum bloco pode voltar ao gatilho.');
        }
        if (in_array($n['type'], ['condition', 'branch', 'stop'], true)) {
            if (!$n['props']['rules']['rules']) $add($id, $label . ': defina ao menos uma condição.');
            elseif ($incomplete($n['props']['rules'])) $add($id, $label . ': há condição sem valor ou com número inválido.');
        }
        if (in_array($n['type'], ['tag', 'segment'], true) && '' === $n['props']['name']) $add($id, $label . ': informe o nome.');
        if ('send' === $n['type']) {
            $sends++;
            $t = agme_template($n['props']['template']);
            if (!$t || 'email' !== $t['kind']) { $add($id, 'Escolha o modelo de e-mail.'); continue; }
            $json = wp_json_encode($t['doc']);
            if (!$product && (preg_match('/\{\{\s*(produto|link_produto)\b/', $json) || false !== strpos($json, '"source":"context"'))) $add($id, 'O modelo usa dados de produto que este gatilho não fornece.');
            if ('order_delivered' !== $event && preg_match('/\{\{\s*link_(avaliacao|satisfacao)\b/', $json)) $add($id, 'Os endereços de avaliação só existem depois da entrega.');
            $confirm = (bool) preg_match('/\{\{\s*link_confirmacao\b/', $json);
            if ('optin' === $purpose && !$confirm) $add($id, 'O modelo de confirmação precisa do endereço {{link_confirmacao}}.');
            if ('optin' !== $purpose && $confirm) $add($id, 'O endereço de confirmação só existe no pedido de inscrição.');
            $check = agme_validate_doc($t['doc']);
            // Falta momentânea de produtos não impede publicar: no envio, bloco que não pode ser cumprido cancela a mensagem.
            $check['errors'] = array_filter($check['errors'], static function ($m) { return false === strpos($m, 'Nenhum produto deste bloco'); });
            if ($check['errors']) $add($id, 'Modelo com pendência: ' . reset($check['errors']));
        }
    }
    if ('optin' === $purpose && (1 !== $sends || array_diff(array_column($nodes, 'type'), ['trigger', 'delay', 'send', 'end']))) $add($trigger['id'], 'Antes da confirmação só são permitidos o envio do pedido, espera e fim.');
    // Ciclos e blocos soltos: busca em profundidade a partir do gatilho.
    $state = [];
    $walk = static function ($id) use (&$walk, &$state, $nodes, $add) {
        $state[$id] = 1;
        foreach (agme_wf_ports($nodes[$id]['type']) as $port) {
            $to = $nodes[$id][$port];
            if ('' === $to) continue;
            if (1 === ($state[$to] ?? 0)) $add($id, 'O fluxo forma um ciclo.');
            elseif (empty($state[$to])) $walk($to);
        }
        $state[$id] = 2;
    };
    $walk($trigger['id']);
    foreach ($nodes as $id => $n) if (empty($state[$id])) $add($id, agme_wf_label($n['type']) . ': bloco sem ligação com o gatilho.');
    return $errors;
}

function agme_wf($id)
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . agme_table('workflows') . ' WHERE id=%d AND deleted=0', (int) $id), ARRAY_A);
    if (!$row) return null;
    foreach (['id', 'version', 'published_revision', 'live'] as $k) $row[$k] = (int) $row[$k];
    $row['draft'] = agme_wf_clean(json_decode($row['draft'], true));
    return $row;
}

function agme_wf_revision($id)
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . agme_table('workflow_revisions') . ' WHERE id=%d', (int) $id), ARRAY_A);
    if ($row) $row['definition'] = (array) json_decode($row['definition'], true);
    return $row ?: null;
}

function agme_wf_add_revision($id, $number, $definition, $type)
{
    global $wpdb;
    $t = agme_table('workflow_revisions');
    $user = get_current_user_id();
    // Salvamentos automáticos seguidos viram um só ponto; revisões publicadas nunca são alteradas.
    $last = $wpdb->get_row($wpdb->prepare("SELECT id,type,user_id,created_at FROM $t WHERE workflow_id=%d ORDER BY id DESC LIMIT 1", $id), ARRAY_A);
    $data = ['number' => $number, 'definition' => wp_json_encode($definition), 'type' => $type, 'created_at' => current_time('mysql', true)];
    if ('draft' === $type && $last && 'draft' === $last['type'] && (int) $last['user_id'] === $user && strtotime($last['created_at'] . ' UTC') > time() - 300) {
        $wpdb->update($t, ['number' => $number, 'definition' => $data['definition']], ['id' => $last['id']]);
        return (int) $last['id'];
    }
    $wpdb->insert($t, $data + ['workflow_id' => $id, 'user_id' => $user]);
    $revision = (int) $wpdb->insert_id;
    // Só rascunhos antigos são descartados.
    $old = $wpdb->get_col($wpdb->prepare("SELECT id FROM $t WHERE workflow_id=%d AND type='draft' ORDER BY id DESC LIMIT 100 OFFSET 30", $id));
    if ($old) $wpdb->query("DELETE FROM $t WHERE id IN (" . implode(',', array_map('intval', $old)) . ')'); // phpcs:ignore WordPress.DB.PreparedSQL
    return $revision;
}

function agme_wf_create($name, $definition, $slug = '')
{
    global $wpdb;
    $now = current_time('mysql', true);
    $definition = agme_wf_clean($definition);
    $ok = $wpdb->insert(agme_table('workflows'), ['name' => mb_substr(sanitize_text_field($name), 0, 150) ?: 'Automação sem nome', 'slug' => sanitize_key($slug), 'status' => 'inactive', 'draft' => wp_json_encode($definition), 'version' => 1, 'created_at' => $now, 'updated_at' => $now]);
    if (!$ok) return 0;
    $id = (int) $wpdb->insert_id;
    agme_wf_add_revision($id, 1, $definition, 'draft');
    return $id;
}

/** Trava otimista: duas abas não se sobrescrevem. @return int|WP_Error nova versão */
function agme_wf_save($id, $definition, $name, $version)
{
    global $wpdb;
    $definition = agme_wf_clean($definition);
    $set = ['draft' => wp_json_encode($definition), 'version' => (int) $version + 1, 'updated_at' => current_time('mysql', true)];
    if (null !== $name && '' !== trim($name)) $set['name'] = mb_substr(sanitize_text_field($name), 0, 150);
    if (1 !== $wpdb->update(agme_table('workflows'), $set, ['id' => (int) $id, 'version' => (int) $version, 'deleted' => 0])) return new WP_Error('agme_conflict', 'Esta automação mudou em outra janela. Recarregue.', ['status' => 409]);
    agme_wf_add_revision((int) $id, (int) $version + 1, $definition, 'draft');
    return (int) $version + 1;
}

/** @return int|WP_Error id da revisão publicada */
function agme_wf_publish($id)
{
    global $wpdb;
    $wf = agme_wf($id);
    if (!$wf) return new WP_Error('agme_missing', 'Automação não encontrada.', ['status' => 404]);
    if ($errors = agme_wf_validate($wf['draft'])) return new WP_Error('agme_invalid', $errors[0]['message'], ['status' => 400, 'errors' => $errors]);
    $definition = $wf['draft'];
    foreach ($definition['nodes'] as &$node) {
        if ('send' === $node['type']) $node['snapshot'] = agme_campaign_snapshot(agme_template($node['props']['template']), '', '');
    }
    unset($node);
    $revision = agme_wf_add_revision($wf['id'], $wf['version'], $definition, 'published');
    $wpdb->update(agme_table('workflows'), ['published_revision' => $revision, 'updated_at' => current_time('mysql', true)], ['id' => $wf['id']]);
    return $revision;
}

/** Contatos que uma campanha sazonal alcançaria agora (confirmação explícita na ativação). */
function agme_wf_scheduled_count($definition, $mode = null)
{
    $mode = $mode ?? agme_settings()['mode'];
    $segment = agme_segment(agme_wf_trigger($definition)['props']['segment'] ?? 0);
    if (!$segment) return 0;
    $live = 'live' === $mode;
    $n = $after = $seen = 0;
    do {
        $batch = agme_rules_contacts($segment['rules'], $after, 500);
        foreach ($batch as $c) {
            $seen++;
            $after = (int) $c['id'];
            $n += agme_can_market($c['email']) && ($live || in_array($c['email'], agme_test_recipients(), true)) ? 1 : 0;
        }
    } while (500 === count($batch) && $seen < 5000);
    return $seen >= 5000 && agme_rules_contacts($segment['rules'], $after, 1) ? -1 : $n;
}

/** activate | pause | resume | deactivate | delete. @return true|WP_Error */
function agme_wf_action($id, $action, $confirmed = null, $mode = null)
{
    global $wpdb;
    $wf = agme_wf($id);
    $fail = static function ($m) { return new WP_Error('agme_wf', $m, ['status' => 400]); };
    if (!$wf) return $fail('Automação não encontrada.');
    $now = current_time('mysql', true);
    $set = static function ($data) use ($wpdb, $wf, $now) { return 1 === $wpdb->update(agme_table('workflows'), $data + ['updated_at' => $now], ['id' => $wf['id'], 'status' => $wf['status']]); };
    if ('activate' === $action) {
        $mode = $mode ?? agme_settings()['mode'];
        if (is_wp_error($valid = agme_requested_mode($mode))) return $valid;
        $live = (int) ('live' === $mode);
        if ('inactive' !== $wf['status']) return $fail('A automação já está ligada.');
        $revision = agme_wf_revision($wf['published_revision']);
        if (!$revision) return $fail('Publique uma versão antes de ativar.');
        $trigger = agme_wf_trigger($revision['definition']);
        $event = $trigger['props']['event'];
        foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT published_revision FROM ' . agme_table('workflows') . " WHERE status<>'inactive' AND deleted=0 AND event=%s AND id<>%d", $event, $wf['id'])) as $other) {
            if ('optin_requested' === $event && $other) return $fail('Já existe uma confirmação de inscrição ligada.');
        }
        if ('scheduled' === $event) {
            $end = date_create_immutable_from_format('Y-m-d\TH:i', $trigger['props']['end'], wp_timezone());
            if (!$end || $end->getTimestamp() <= time()) return $fail('A campanha sazonal já terminou. Ajuste as datas e publique.');
            $count = agme_wf_scheduled_count($revision['definition'], $mode);
            if ($count < 0) return $fail('O público excede o limite da prévia. Refine o segmento.');
            if (!$count || (int) $confirmed !== $count) return new WP_Error('agme_confirm', $count ? "Confirme o envio para $count contato(s)." : 'Nenhum contato do segmento pode receber agora.', ['status' => 400, 'count' => $count]);
        }
        if (!$set(['status' => 'active', 'live' => $live, 'event' => $event])) return $fail('A automação mudou. Recarregue.');
        if ('scheduled' === $event) agme_wf_schedule_batch($wf['id'], date_create_immutable_from_format('Y-m-d\TH:i', $trigger['props']['start'], wp_timezone())->getTimestamp());
        return true;
    }
    if ('pause' === $action && 'active' === $wf['status']) {
        if (!$set(['status' => 'paused'])) return $fail('A automação mudou. Recarregue.');
        agme_wf_hold_messages($wf['id'], true);
        return true;
    }
    if ('resume' === $action && 'paused' === $wf['status']) {
        if ($wf['live'] && !agme_production_enabled()) return $fail('Envio real desabilitado.');
        if (!$set(['status' => 'active'])) return $fail('A automação mudou. Recarregue.');
        agme_wf_hold_messages($wf['id'], false);
        agme_wf_schedule_runtime();
        return true;
    }
    if ('deactivate' === $action || 'delete' === $action) {
        if (!$set(['status' => 'inactive'] + ('delete' === $action ? ['deleted' => 1] : []))) return $fail('A automação mudou. Recarregue.');
        foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT id FROM ' . agme_table('executions') . " WHERE workflow_id=%d AND status IN ('waiting','running','paused') LIMIT 5000", $wf['id'])) as $e) agme_execution_end((int) $e, 'cancelled', 'automação desativada');
        agme_wf_cancel_messages('wf:' . $wf['id'] . ':%');
        return true;
    }
    return $fail('Ação indisponível nesta situação.');
}

/** Lista para a administração, com contagem de execuções. */
function agme_wf_list()
{
    global $wpdb;
    $out = [];
    $counts = [];
    foreach ((array) $wpdb->get_results('SELECT workflow_id,status,COUNT(*) n FROM ' . agme_table('executions') . ' GROUP BY workflow_id,status', ARRAY_A) as $r) $counts[$r['workflow_id']][$r['status']] = (int) $r['n'];
    foreach ((array) $wpdb->get_results('SELECT id,name,status,live,published_revision,updated_at FROM ' . agme_table('workflows') . ' WHERE deleted=0 ORDER BY id DESC LIMIT 100', ARRAY_A) as $r) {
        $out[] = ['id' => (int) $r['id'], 'name' => $r['name'], 'status' => $r['status'], 'mode' => $r['live'] ? 'live' : 'test', 'published' => (bool) $r['published_revision'], 'counts' => (object) ($counts[$r['id']] ?? [])];
    }
    return $out;
}
