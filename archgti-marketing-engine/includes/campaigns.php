<?php
/**
 * Campanhas de e-mail: rascunho → aprovada (agendada) → enviando → concluída; pausada e cancelada.
 * O conteúdo é copiado na aprovação. A autorização de cada destinatário é conferida de novo no envio (fila).
 * O modo é fixado na aprovação; ensaios usam apenas a lista de teste, assunto marcado e cota de teste.
 */

defined('ABSPATH') || exit;

const AGME_CAMPAIGN_STATUS = ['draft' => 'Rascunho', 'approved' => 'Agendada', 'sending' => 'Enviando', 'paused' => 'Pausada', 'done' => 'Concluída', 'cancelled' => 'Cancelada'];
const AGME_CAMPAIGN_BATCH = 100;

function agme_campaign_get($id)
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . agme_table('campaigns') . ' WHERE id=%d', (int) $id), ARRAY_A);
    if ($row) {
        $row['audience'] = (array) json_decode($row['audience'], true) + ['type' => 'all', 'name' => ''];
        $row['audit'] = (array) json_decode($row['audit'], true);
    }
    return $row;
}

function agme_campaign_update($row, $set, $event, $from = [])
{
    global $wpdb;
    $audit = $row['audit'];
    $audit[] = ['when' => current_time('mysql', true), 'user' => get_current_user_id(), 'event' => $event];
    $set += ['audit' => wp_json_encode(array_slice($audit, -50)), 'updated_at' => current_time('mysql', true)];
    $where = ['id' => $row['id']];
    if ($from) $where['status'] = $row['status'];
    // Condicionar ao estado lido impede duas ações simultâneas (ex.: aprovar e cancelar).
    $ok = 1 === $wpdb->update(agme_table('campaigns'), $set, $where);
    // Sinal para quem acompanha a campanha (ex.: central de avisos do painel); só o novo estado, sem dados de contatos.
    if ($ok && isset($set['status']) && $set['status'] !== $row['status']) do_action('agme_campaign_status', (int) $row['id'], (string) $set['status'], (string) ($row['name'] ?? ''));
    return $ok;
}

/** Públicos disponíveis: todos os elegíveis, listas, etiquetas e assuntos escolhidos pelo contato. */
function agme_campaign_audiences()
{
    global $wpdb;
    $out = ['all|' => 'Todos os contatos com consentimento'];
    $labels = ['list' => 'Lista', 'tag' => 'Etiqueta', 'topic' => 'Assunto'];
    foreach ((array) $wpdb->get_results('SELECT DISTINCT type,name FROM ' . agme_table('groups') . ' ORDER BY type,name LIMIT 100', ARRAY_A) as $g) {
        if (isset($labels[$g['type']])) $out[$g['type'] . '|' . $g['name']] = $labels[$g['type']] . ': ' . $g['name'];
    }
    foreach (agme_segments() as $s) $out['segment|' . $s['id']] = 'Segmento: ' . $s['name'];
    return $out;
}

/** @return array contatos do público depois de $after, em ordem de id */
function agme_campaign_contacts($audience, $after = 0, $limit = AGME_CAMPAIGN_BATCH)
{
    global $wpdb;
    $c = agme_table('contacts');
    // Segmento: as regras são copiadas ao salvar a campanha; mudanças posteriores não alteram o público aprovado.
    if ('segment' === $audience['type']) return agme_rules_contacts($audience['rules'] ?? [], $after, $limit);
    if ('all' === $audience['type']) return (array) $wpdb->get_results($wpdb->prepare("SELECT * FROM $c WHERE id>%d ORDER BY id LIMIT %d", $after, $limit), ARRAY_A);
    return (array) $wpdb->get_results($wpdb->prepare("SELECT c.* FROM $c c INNER JOIN " . agme_table('groups') . ' g ON g.contact_id=c.id AND g.type=%s AND g.name=%s WHERE c.id>%d ORDER BY c.id LIMIT %d', $audience['type'], $audience['name'], $after, $limit), ARRAY_A);
}

function agme_campaign_reaches($contact, $live)
{
    return $live ? agme_can_market($contact['email']) : in_array($contact['email'], agme_test_recipients(), true) && !agme_suppressions($contact['email']);
}

/** @return array{total:int,eligible:int,live:bool,truncated:bool} */
function agme_campaign_count($audience, $mode = null)
{
    $mode = $mode ?? agme_settings()['mode'];
    $live = 'live' === $mode;
    $total = $eligible = $after = 0;
    do {
        $batch = agme_campaign_contacts($audience, $after, 500);
        foreach ($batch as $contact) {
            $total++;
            $eligible += agme_campaign_reaches($contact, $live) ? 1 : 0;
            $after = (int) $contact['id'];
        }
    } while (500 === count($batch) && $total < 5000);
    return ['total' => $total, 'eligible' => $eligible, 'live' => $live, 'truncated' => $total >= 5000 && (bool) agme_campaign_contacts($audience, $after, 1)];
}

/** Cópia do modelo com cabeçalho e rodapé reutilizáveis incorporados: mudanças posteriores não afetam a campanha. */
function agme_campaign_snapshot($template, $subject, $preheader)
{
    $doc = $template['doc'];
    if (is_int($doc['header'])) {
        $doc['blocks'] = array_merge(agme_partial_blocks($doc['header']), $doc['blocks']);
        $doc['header'] = 'none';
    }
    if (is_int($doc['footer'])) {
        $doc['blocks'] = array_merge($doc['blocks'], agme_partial_blocks($doc['footer']));
        $doc['footer'] = 'brand';
    }
    if ('' !== $subject) $doc['subject'] = $subject;
    if ('' !== $preheader) $doc['preheader'] = $preheader;
    return agme_clean_doc($doc);
}

/** Pendências que impedem a aprovação. */
function agme_campaign_problems($doc)
{
    $errors = array_values(agme_validate_doc($doc)['errors']);
    $json = wp_json_encode($doc);
    // Dados de um aviso individual só existem em automações.
    if (preg_match('/\{\{\s*(produto|link_produto|link_confirmacao|link_avaliacao|link_satisfacao)\b/', $json) || false !== strpos($json, '"source":"context"')) $errors[] = 'O modelo usa dados de um aviso individual (produto ou confirmação) e só serve para automações.';
    return $errors;
}

/** @return int|WP_Error */
function agme_campaign_save($input, $id = 0)
{
    global $wpdb;
    $name = mb_substr(sanitize_text_field($input['name'] ?? ''), 0, 150);
    $template = agme_template((int) ($input['template_id'] ?? 0));
    if ('' === $name || !$template || 'email' !== $template['kind']) return new WP_Error('agme_campaign', 'Informe o nome e escolha um modelo.');
    [$type, $group] = array_pad(explode('|', (string) ($input['audience'] ?? 'all|'), 2), 2, '');
    if (!isset(agme_campaign_audiences()["$type|$group"])) return new WP_Error('agme_campaign', 'Público inválido.');
    $when = '';
    if (!empty($input['scheduled'])) {
        $date = date_create_immutable_from_format('Y-m-d\TH:i', (string) $input['scheduled'], wp_timezone());
        if (!$date) return new WP_Error('agme_campaign', 'Data de agendamento inválida.');
        $when = gmdate('Y-m-d H:i:s', $date->getTimestamp());
    }
    $data = ['name' => $name, 'template_id' => $template['id'], 'subject' => mb_substr(sanitize_text_field($input['subject'] ?? ''), 0, 190),
        'preheader' => mb_substr(sanitize_text_field($input['preheader'] ?? ''), 0, 150), 'audience' => wp_json_encode(['type' => $type, 'name' => $group] + ('segment' === $type ? ['rules' => agme_segment((int) $group)['rules']] : [])), 'scheduled_at' => $when ?: null];
    if ($id) {
        $row = agme_campaign_get($id);
        if (!$row || 'draft' !== $row['status']) return new WP_Error('agme_campaign', 'Somente rascunhos podem ser alterados.');
        return agme_campaign_update($row, $data, 'editada', true) ? (int) $id : new WP_Error('agme_campaign', 'Não foi possível salvar.');
    }
    $now = current_time('mysql', true);
    $ok = $wpdb->insert(agme_table('campaigns'), $data + ['status' => 'draft', 'doc' => '', 'audit' => wp_json_encode([['when' => $now, 'user' => get_current_user_id(), 'event' => 'criada']]), 'created_at' => $now, 'updated_at' => $now]);
    return $ok ? (int) $wpdb->insert_id : new WP_Error('agme_campaign', 'Não foi possível criar.');
}

/**
 * Aprovação com confirmação explícita: o número confirmado precisa ser o número atual de destinatários.
 * @return true|WP_Error
 */
function agme_campaign_approve($id, $confirmed, $mode = null)
{
    $mode = $mode ?? agme_settings()['mode'];
    if (is_wp_error($valid = agme_requested_mode($mode))) return $valid;
    $row = agme_campaign_get($id);
    if (!$row || 'draft' !== $row['status']) return new WP_Error('agme_campaign', 'A campanha não está em rascunho.');
    $template = agme_template((int) $row['template_id']);
    if (!$template) return new WP_Error('agme_campaign', 'O modelo da campanha não existe mais.');
    $doc = agme_campaign_snapshot($template, $row['subject'], $row['preheader']);
    if ($errors = agme_campaign_problems($doc)) return new WP_Error('agme_campaign', $errors[0]);
    $count = agme_campaign_count($row['audience'], $mode);
    if ($count['truncated']) return new WP_Error('agme_campaign', 'O público excede o limite da prévia. Refine o segmento antes de aprovar.');
    if (!$count['eligible']) return new WP_Error('agme_campaign', 'Nenhum destinatário pode receber esta campanha agora.');
    if ((int) $confirmed !== $count['eligible']) return new WP_Error('agme_campaign', 'O número de destinatários mudou ou não foi confirmado. Confira e confirme de novo.');
    $doc['campaign'] = $doc['campaign'] ?: (sanitize_title($row['name']) ?: 'campanha-' . $id);
    $when = $row['scheduled_at'] && strtotime($row['scheduled_at'] . ' UTC') > time() ? $row['scheduled_at'] : current_time('mysql', true);
    if (!agme_campaign_update($row, ['status' => 'approved', 'doc' => wp_json_encode($doc), 'scheduled_at' => $when, 'cursor_id' => 0, 'live' => (int) $count['live']], 'aprovada para ' . $count['eligible'] . ($count['live'] ? ' destinatário(s)' : ' destinatário(s) de teste'), true)) return new WP_Error('agme_campaign', 'A campanha mudou. Recarregue.');
    agme_campaign_schedule($id, strtotime($when . ' UTC'));
    return true;
}

function agme_campaign_schedule($id, $at = 0)
{
    if (function_exists('as_schedule_single_action') && did_action('action_scheduler_init')) as_schedule_single_action(max(time(), $at), 'agme_campaign_tick', [(int) $id], 'agme');
}

/** Coloca o próximo lote na fila. A chave por contato impede segunda mensagem em qualquer repetição. */
function agme_campaign_tick($id)
{
    $row = agme_campaign_get($id);
    if (!$row || !in_array($row['status'], ['approved', 'sending'], true) || strtotime($row['scheduled_at'] . ' UTC') > time()) return 0;
    $live = (bool) $row['live'];
    if ($live && !agme_production_enabled()) return 0;
    $doc = (array) json_decode($row['doc'], true);
    $batch = agme_campaign_contacts($row['audience'], (int) $row['cursor_id']);
    $n = 0;
    $after = (int) $row['cursor_id'];
    foreach ($batch as $contact) {
        $after = (int) $contact['id'];
        if (!agme_campaign_reaches($contact, $live)) continue;
        $content = $doc;
        if (!$live) $content['subject'] = apply_filters('agme_test_subject_prefix', '[ARCHGTI TEST]') . ' ' . $content['subject'];
        $content['vars'] = ['link_carrinho' => function_exists('wc_get_cart_url') ? wc_get_cart_url() : home_url('/')];
        $n += agme_enqueue($after, 'camp:' . $row['id'] . ':' . $after, $content, $live ? 'marketing' : 'test') ? 1 : 0;
    }
    $more = AGME_CAMPAIGN_BATCH === count($batch);
    agme_campaign_update($row, ['status' => 'sending', 'cursor_id' => $after], $n . ' mensagem(ns) na fila', true);
    if ($more) agme_campaign_schedule($row['id'], time() + 60);
    else agme_campaign_refresh(agme_campaign_get($row['id']));
    return $n;
}
add_action('agme_campaign_tick', 'agme_campaign_tick');

/** @return array situação => quantidade */
function agme_campaign_progress($id)
{
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare('SELECT status, COUNT(*) n FROM ' . agme_table('messages') . ' WHERE idempotency_key LIKE %s GROUP BY status', 'camp:' . (int) $id . ':%'), ARRAY_A);
    return array_map('intval', array_column((array) $rows, 'n', 'status'));
}

/** Conclui quando todo o público foi percorrido e nada resta na fila. */
function agme_campaign_refresh($row)
{
    if ('sending' !== $row['status'] || agme_campaign_contacts($row['audience'], (int) $row['cursor_id'], 1)) return $row;
    $p = agme_campaign_progress($row['id']);
    if (array_intersect_key($p, array_flip(['queued', 'retry', 'sending']))) return $row;
    agme_campaign_update($row, ['status' => 'done'], 'concluída', true);
    return agme_campaign_get($row['id']);
}
add_action('agme_message_status', static function ($id) {
    $message = agme_get_message($id);
    if (!$message || !preg_match('/^camp:([0-9]+):/', $message['idempotency_key'], $m)) return;
    $campaign = agme_campaign_get((int) $m[1]);
    if ($campaign) agme_campaign_refresh($campaign);
});

/** Envia o conteúdo desta campanha a um endereço da lista de teste. Não conta nos indicadores nem muda a campanha. */
function agme_campaign_test($id, $email)
{
    $row = agme_campaign_get($id);
    $email = agme_email($email);
    if (!$row) return new WP_Error('agme_campaign', 'Campanha não encontrada.');
    if (!$email || !in_array($email, agme_test_recipients(), true)) return new WP_Error('agme_test', 'Endereço fora da lista de teste.');
    $template = agme_template((int) $row['template_id']);
    $doc = $row['doc'] ? (array) json_decode($row['doc'], true) : ($template ? agme_campaign_snapshot($template, $row['subject'], $row['preheader']) : null);
    if (!$doc) return new WP_Error('agme_campaign', 'O modelo da campanha não existe mais.');
    if ($errors = agme_campaign_problems($doc)) return new WP_Error('agme_campaign', $errors[0]);
    $contact = agme_upsert_contact($email, ['source' => 'teste']);
    $ok = agme_enqueue($contact, 'camptest:' . (int) $id . ':' . wp_generate_password(12, false), ['subject' => apply_filters('agme_test_subject_prefix', '[ARCHGTI TEST]') . ' ' . $doc['subject']] + $doc, 'test');
    return $ok ? true : new WP_Error('agme_test', 'Não foi possível colocar o teste na fila.');
}

/** pause | resume | cancel | duplicate. @return true|int|WP_Error */
function agme_campaign_action($id, $action)
{
    global $wpdb;
    $row = agme_campaign_get($id);
    if (!$row) return new WP_Error('agme_campaign', 'Campanha não encontrada.');
    $t = agme_table('messages');
    $like = 'camp:' . (int) $id . ':%';
    $held = 'campanha pausada';
    if ('pause' === $action && in_array($row['status'], ['approved', 'sending'], true)) {
        if (!agme_campaign_update($row, ['status' => 'paused'], 'pausada', true)) return new WP_Error('agme_campaign', 'A campanha mudou. Recarregue.');
        $wpdb->query($wpdb->prepare("UPDATE $t SET status='held', detail=%s WHERE idempotency_key LIKE %s AND status IN ('queued','retry')", $held, $like));
        return true;
    }
    if ('resume' === $action && 'paused' === $row['status']) {
        if ($row['live'] && !agme_production_enabled()) return new WP_Error('agme_campaign', 'Envio real desabilitado.');
        if (!agme_campaign_update($row, ['status' => 'sending'], 'retomada', true)) return new WP_Error('agme_campaign', 'A campanha mudou. Recarregue.');
        $wpdb->query($wpdb->prepare("UPDATE $t SET status='queued', next_attempt_at=%s WHERE idempotency_key LIKE %s AND status='held' AND detail=%s", current_time('mysql', true), $like, $held));
        agme_campaign_schedule($id, strtotime($row['scheduled_at'] . ' UTC'));
        agme_schedule_queue();
        return true;
    }
    if ('cancel' === $action && !in_array($row['status'], ['done', 'cancelled'], true)) {
        if (!agme_campaign_update($row, ['status' => 'cancelled'], 'cancelada', true)) return new WP_Error('agme_campaign', 'A campanha mudou. Recarregue.');
        $wpdb->query($wpdb->prepare("UPDATE $t SET status='cancelled' WHERE idempotency_key LIKE %s AND status IN ('queued','retry','held')", $like));
        return true;
    }
    if ('duplicate' === $action) {
        return agme_campaign_save(['name' => $row['name'] . ' (cópia)', 'template_id' => $row['template_id'], 'subject' => $row['subject'], 'preheader' => $row['preheader'], 'audience' => $row['audience']['type'] . '|' . $row['audience']['name']]);
    }
    return new WP_Error('agme_campaign', 'Ação indisponível nesta situação.');
}

/* ---------- tela ---------- */

function agme_view_campaigns()
{
    global $wpdb;
    $id = absint($_GET['id'] ?? 0);
    $row = $id ? agme_campaign_get($id) : null;
    if ($row) $row = agme_campaign_refresh($row);
    $audiences = agme_campaign_audiences();
    if ('live' !== agme_settings()['mode']) echo '<p><strong>Modo de ensaio:</strong> as campanhas alcançam somente a lista de teste. Clientes não recebem nada.</p>';
    if (!$row || 'draft' === $row['status']) {
        $templates = '';
        foreach (agme_templates('email') as $t) $templates .= '<option value="' . (int) $t['id'] . '"' . selected($row['template_id'] ?? 0, $t['id'], false) . '>' . esc_html($t['name']) . '</option>';
        $options = '';
        $current = $row ? $row['audience']['type'] . '|' . $row['audience']['name'] : 'all|';
        foreach ($audiences as $key => $label) $options .= '<option value="' . esc_attr($key) . '"' . selected($current, $key, false) . '>' . esc_html($label) . '</option>';
        $when = !empty($row['scheduled_at']) ? get_date_from_gmt($row['scheduled_at'], 'Y-m-d\TH:i') : '';
        $field = static function ($name, $label, $value, $type = 'text') { return '<label>' . esc_html($label) . '<input type="' . $type . '" name="' . $name . '" value="' . esc_attr($value) . '"></label>'; };
        $form = '<input type="hidden" name="id" value="' . ($row ? (int) $row['id'] : 0) . '">' . $field('name', 'Nome da campanha', $row['name'] ?? '') . '<label>Modelo<select name="template_id">' . $templates . '</select></label>'
            . $field('subject', 'Assunto (vazio usa o do modelo)', $row['subject'] ?? '') . $field('preheader', 'Texto de pré-visualização (opcional)', $row['preheader'] ?? '')
            . '<label>Destinatários<select name="audience">' . $options . '</select></label>' . $field('scheduled', 'Enviar a partir de (vazio: ao aprovar)', $when, 'datetime-local') . '<button class="button button-primary">Salvar rascunho</button>';
        echo '<h2>' . ($row ? 'Rascunho' : 'Nova campanha') . '</h2>';
        echo $templates ? '<div class="agme-fields">' . agme_form('campaign_save', $form) . '</div>' : '<p><a href="' . esc_url(agme_panel_url('templates')) . '">Crie um modelo de e-mail</a> antes de criar a campanha.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    if ($row) agme_campaign_detail($row, $audiences);
    $rows = (array) $wpdb->get_results('SELECT id,name,status,scheduled_at FROM ' . agme_table('campaigns') . ' ORDER BY id DESC LIMIT 50', ARRAY_A);
    echo '<h2>Campanhas</h2>';
    if (!$rows) { echo '<p>Nenhuma campanha ainda.</p>'; return; }
    echo '<div class="agme-scroll" tabindex="0"><table><thead><tr><th>Campanha</th><th>Situação</th><th>Quando</th></tr></thead><tbody>';
    foreach ($rows as $c) echo '<tr><td><a href="' . esc_url(agme_panel_url('campaigns', ['id' => $c['id']])) . '">' . esc_html($c['name']) . '</a></td><td>' . esc_html(AGME_CAMPAIGN_STATUS[$c['status']] ?? $c['status']) . '</td><td>' . esc_html($c['scheduled_at'] ? get_date_from_gmt($c['scheduled_at'], 'd/m/Y H:i') : '—') . '</td></tr>';
    echo '</tbody></table></div>';
}

function agme_campaign_detail($row, $audiences)
{
    $id = '<input type="hidden" name="id" value="' . (int) $row['id'] . '">';
    $template = agme_template((int) $row['template_id']);
    $doc = $row['doc'] ? (array) json_decode($row['doc'], true) : ($template ? agme_campaign_snapshot($template, $row['subject'], $row['preheader']) : null);
    echo '<h2>' . esc_html($row['name']) . ' — ' . esc_html(AGME_CAMPAIGN_STATUS[$row['status']] ?? $row['status']) . '</h2>';
    echo '<p>Destinatários: ' . esc_html($audiences[$row['audience']['type'] . '|' . $row['audience']['name']] ?? $row['audience']['name']) . '</p>';
    if ('draft' === $row['status'] && $doc) {
        $count = agme_campaign_count($row['audience']);
        echo '<p>' . (int) $count['total'] . ' contato(s) no público; <strong>' . (int) $count['eligible'] . ' podem receber agora</strong>' . ($count['live'] ? '' : ' (ensaio)') . '.</p>';
        $problems = agme_campaign_problems($doc);
        if ($problems) {
            echo '<ul>';
            foreach ($problems as $p) echo '<li>' . esc_html($p) . '</li>';
            echo '</ul>';
        } elseif ($count['eligible']) {
            echo agme_form('campaign_approve', $id . '<label><input type="checkbox" name="confirm" value="' . (int) $count['eligible'] . '" required> Revisei a prévia e confirmo o envio para ' . (int) $count['eligible'] . ' destinatário(s).</label> <button class="button button-primary">Aprovar e agendar</button>'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        echo '<p><a href="' . esc_url(agme_panel_url('editor', ['id' => (int) $row['template_id']])) . '">Editar o modelo</a></p>';
    } else {
        $p = agme_campaign_progress($row['id']);
        echo '<ul>';
        foreach ($p as $status => $n) echo '<li>' . esc_html(AGME_STATUS_LABELS[$status] ?? $status) . ': ' . (int) $n . '</li>';
        echo $p ? '</ul>' : '<li>Nenhuma mensagem na fila ainda.</li></ul>';
        global $wpdb;
        agme_campaign_indicators_view($row);
        $list = (array) $wpdb->get_results($wpdb->prepare('SELECT c.email,m.status,m.feedback FROM ' . agme_table('messages') . ' m LEFT JOIN ' . agme_table('contacts') . ' c ON c.id=m.contact_id WHERE m.idempotency_key LIKE %s ORDER BY m.id LIMIT 100', 'camp:' . (int) $row['id'] . ':%'), ARRAY_A);
        if ($list) {
            echo '<details><summary>Situação por destinatário</summary><div class="agme-scroll"><table><tbody>';
            foreach ($list as $m) echo '<tr><td>' . esc_html($m['email'] ?: 'removido') . '</td><td>' . esc_html((AGME_STATUS_LABELS[$m['status']] ?? $m['status']) . (isset(AGME_FEEDBACK_LABELS[$m['feedback']]) ? ' · ' . AGME_FEEDBACK_LABELS[$m['feedback']] : '')) . '</td></tr>';
            echo '</tbody></table></div></details>';
        }
    }
    if ($doc) {
        $html = agme_compile($doc, ['vars' => agme_sample_vars(), 'unsubscribe' => home_url('/#descadastro'), 'preferences' => home_url('/#preferencias'), 'reason' => agme_reason_line('marketing'), 'sample' => true])['html'];
        echo '<details><summary>Prévia (computador e celular)</summary><div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:8px">';
        foreach (['Computador' => 640, 'Celular' => 375] as $label => $width) echo '<iframe sandbox title="Prévia: ' . esc_attr($label) . '" style="width:' . (int) $width . 'px;max-width:100%;height:560px;border:1px solid #8884" srcdoc="' . esc_attr($html) . '"></iframe>';
        echo '</div></details>';
    }
    $actions = '';
    if (in_array($row['status'], ['approved', 'sending'], true)) $actions .= agme_form('campaign_pause', $id . '<button class="button">Pausar</button>') . ' ';
    if ('paused' === $row['status']) $actions .= agme_form('campaign_resume', $id . '<button class="button">Retomar</button>') . ' ';
    if (!in_array($row['status'], ['done', 'cancelled'], true)) $actions .= agme_form('campaign_cancel', $id . '<button class="button" onclick="return confirm(\'Cancelar esta campanha?\')">Cancelar campanha</button>') . ' ';
    $actions .= agme_form('campaign_duplicate', $id . '<button class="button">Duplicar</button>');
    if ($to = agme_test_recipients()) {
        $list = '';
        foreach ($to as $email) $list .= '<option>' . esc_html($email) . '</option>';
        $actions .= ' ' . agme_form('campaign_test', $id . '<label>Testar com <select name="email">' . $list . '</select></label> <button class="button">Enviar teste desta campanha</button>');
    }
    echo '<p>' . $actions . '</p><details><summary>Histórico</summary><ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    foreach (array_reverse($row['audit']) as $a) {
        $user = get_userdata((int) $a['user']);
        echo '<li>' . esc_html(get_date_from_gmt($a['when'], 'd/m/Y H:i') . ' · ' . $a['event'] . ($user ? ' · ' . $user->display_name : '')) . '</li>';
    }
    echo '</ul></details>';
}

/** Ações dos formulários da tela. @return array{0:string,1:int} mensagem e campanha a exibir */
function agme_campaign_panel($do, $input)
{
    $id = absint($input['id'] ?? 0);
    $action = substr($do, 9);
    if ('save' === $action) {
        $r = agme_campaign_save($input, $id);
        return is_wp_error($r) ? [$r->get_error_message(), $id] : ['Rascunho salvo.', $r];
    }
    if ('test' === $action) {
        $r = agme_campaign_test($id, sanitize_email($input['email'] ?? ''));
        return [is_wp_error($r) ? $r->get_error_message() : 'Teste colocado na fila.', $id];
    }
    $r = 'approve' === $action ? agme_campaign_approve($id, $input['confirm'] ?? 0) : agme_campaign_action($id, $action);
    if (is_wp_error($r)) return [$r->get_error_message(), $id];
    $done = ['approve' => 'Campanha aprovada.', 'pause' => 'Campanha pausada.', 'resume' => 'Campanha retomada.', 'cancel' => 'Campanha cancelada.', 'duplicate' => 'Cópia criada como rascunho.'];
    return [$done[$action] ?? 'Feito.', 'duplicate' === $action ? (int) $r : $id];
}
