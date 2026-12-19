<?php
/**
 * Fila persistente. Estados: queued → sending → accepted | retry | failed | ambiguous;
 * além de suppressed (sem autorização no momento do envio), held (modo de teste) e cancelled.
 * "accepted" é aceite do provedor, não entrega. Devolução e reclamação ficam na coluna `feedback` (feedback.php).
 */

defined('ABSPATH') || exit;

const AGME_PURPOSES = ['marketing', 'optin', 'test', 'alert', 'internal', 'review'];

/* Teto de e-mails em modo de teste por execução (janela de 24 h), acima de qualquer configuração. */
defined('AGME_TEST_CAP') || define('AGME_TEST_CAP', 10);
const AGME_RETRY_DELAYS = [300, 1800, 7200, 43200];
const AGME_STATUS_LABELS = ['queued' => 'Na fila', 'sending' => 'Enviando', 'accepted' => 'Enviada', 'retry' => 'Nova tentativa agendada', 'failed' => 'Falhou', 'ambiguous' => 'Envio não confirmado', 'suppressed' => 'Não enviada: sem autorização', 'held' => 'Retida pelo modo de teste', 'cancelled' => 'Cancelada'];

/**
 * @param string $key chave de idempotência: a mesma chave nunca gera segunda mensagem
 * @return int id da mensagem (existente ou nova); 0 se inválida
 */
function agme_enqueue($contact_id, $key, $content, $purpose = 'marketing', $when = 0)
{
    global $wpdb;
    if (agme_sim_active()) return agme_sim_violation('fila de envio');
    $key = substr((string) $key, 0, 120);
    if (!$key || !in_array($purpose, AGME_PURPOSES, true) || empty($content['subject']) || !agme_get_contact((int) $contact_id)) return 0;
    $t = agme_table('messages');
    $now = current_time('mysql', true);
    $due = gmdate('Y-m-d H:i:s', max(time(), (int) $when));
    $wpdb->query($wpdb->prepare("INSERT IGNORE INTO $t (idempotency_key,contact_id,campaign,purpose,subject,content,status,next_attempt_at,created_at,updated_at) VALUES (%s,%d,%s,%s,%s,%s,'queued',%s,%s,%s)",
        $key, $contact_id, sanitize_title($content['campaign'] ?? ''), $purpose, mb_substr(sanitize_text_field($content['subject']), 0, 190), wp_json_encode($content), $due, $now, $now));
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE idempotency_key=%s", $key));
    agme_schedule_queue();
    return $id;
}

function agme_get_message($id)
{
    global $wpdb;
    return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . agme_table('messages') . ' WHERE id=%d', $id), ARRAY_A);
}

function agme_set_status($id, $status, $detail = '', $extra = [])
{
    global $wpdb;
    $wpdb->update(agme_table('messages'), ['status' => $status, 'detail' => mb_substr((string) $detail, 0, 250), 'updated_at' => current_time('mysql', true)] + $extra, ['id' => $id]);
}

/** Uma única ação agendada para o próximo vencimento: nada roda quando a fila está vazia. */
function agme_schedule_queue()
{
    global $wpdb;
    if (!function_exists('as_schedule_single_action') || !did_action('action_scheduler_init')) return;
    $next = $wpdb->get_var('SELECT MIN(next_attempt_at) FROM ' . agme_table('messages') . " WHERE status IN ('queued','retry')");
    if (!$next) return;
    $at = max(time(), strtotime($next . ' UTC'));
    $planned = as_next_scheduled_action('agme_process_queue', [], 'agme');
    if (true === $planned) $planned = false; // em execução: agenda a próxima
    if (false !== $planned && $planned <= $at) return;
    if (false !== $planned) as_unschedule_all_actions('agme_process_queue', [], 'agme');
    as_schedule_single_action($at, 'agme_process_queue', [], 'agme');
}

function agme_test_recipients()
{
    return array_filter(array_map('agme_email', preg_split('/[\s,;]+/', (string) agme_settings()['test_recipients'])));
}

function agme_dispatch_block($contact, $purpose)
{
    return agme_dispatch_reason($purpose, agme_suppressions($contact['email']), 'marketing' === $purpose && agme_can_market($contact['email']), 'review' === $purpose && agme_can_review($contact['email']));
}

function agme_sent_since($seconds, $skip_optin = false)
{
    global $wpdb;
    return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . agme_table('messages') . " WHERE attempted_at>%s AND status IN ('accepted','ambiguous','sending')" . ($skip_optin ? " AND purpose<>'optin'" : ''), gmdate('Y-m-d H:i:s', time() - $seconds)));
}

/** Modo congelado pelo dono da mensagem; filas sem dono seguem a chave global legada. */
function agme_message_mode($row)
{
    $key = (string) $row['idempotency_key'];
    if (preg_match('/^camp:([0-9]+):/', $key, $m)) {
        $campaign = agme_campaign_get((int) $m[1]);
        if (!$campaign || !in_array($campaign['status'], ['approved', 'sending'], true)) return null;
        $mode = $campaign['live'] ? 'live' : 'test';
        return ($row['purpose'] === ($campaign['live'] ? 'marketing' : 'test')) ? $mode : null;
    }
    if (preg_match('/^wf:([0-9]+):([0-9]+):/', $key, $m)) {
        $wf = agme_wf((int) $m[1]);
        $execution = agme_execution((int) $m[2]);
        if (!$wf || !$execution || (int) $execution['workflow_id'] !== (int) $wf['id'] ||
            !in_array($wf['status'], ['active', 'paused'], true) || 'cancelled' === $execution['status']) return null;
        $mode = $wf['live'] ? 'live' : 'test';
        if (($mode === 'test') !== ($row['purpose'] === 'test')) return null;
        return 'paused' === $wf['status'] ? null : $mode;
    }
    return 'test' === $row['purpose'] ? 'test' : agme_settings()['mode'];
}

/** Por que a pessoa está recebendo: transparência para o destinatário e para filtros de spam. */
function agme_reason_line($purpose)
{
    $store = html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8');
    if ('optin' === $purpose) return "Você recebeu esta mensagem porque alguém pediu a inscrição deste endereço em $store.";
    if ('internal' === $purpose) return "Aviso interno de atendimento de $store.";
    if ('review' === $purpose) return "Você recebe este e-mail porque autorizou pedidos de avaliação das suas compras em $store.";
    if ('alert' === $purpose) return "Você recebe este e-mail porque pediu para ser avisado sobre um produto em $store.";
    return "Você recebe este e-mail porque aceitou receber ofertas e novidades de $store.";
}

function agme_dispatch($id)
{
    global $wpdb;
    if (agme_sim_active()) return null;
    $t = agme_table('messages');
    $now = current_time('mysql', true);
    // Reserva atômica: duas execuções simultâneas não enviam a mesma mensagem.
    if (1 !== $wpdb->query($wpdb->prepare("UPDATE $t SET status='sending', attempts=attempts+1, attempted_at=%s, updated_at=%s WHERE id=%d AND status IN ('queued','retry') AND next_attempt_at<=%s", $now, $now, $id, $now))) return null;
    $row = agme_get_message($id);
    $contact = agme_get_contact((int) $row['contact_id']);
    $s = agme_settings();
    if (!$contact) return agme_finish($id, 'cancelled', 'contato removido');
    if (preg_match('/^camp:([0-9]+):/', $row['idempotency_key'], $owner)) {
        $campaign = agme_campaign_get((int) $owner[1]);
        if ($campaign && 'paused' === $campaign['status']) return agme_finish($id, 'held', 'campanha pausada');
        if (!$campaign || 'cancelled' === $campaign['status']) return agme_finish($id, 'cancelled', 'campanha cancelada');
    }
    if (preg_match('/^wf:([0-9]+):/', $row['idempotency_key'], $owner)) {
        $wf = agme_wf((int) $owner[1]);
        if ($wf && 'paused' === $wf['status']) return agme_finish($id, 'held', 'automação pausada');
        if (!$wf || 'inactive' === $wf['status']) return agme_finish($id, 'cancelled', 'automação desativada');
    }
    $mode = agme_message_mode($row);
    if (!$mode) return agme_finish($id, 'held', 'campanha ou automação não ativa, ou modo incompatível');
    if ('live' === $mode && !agme_production_enabled()) return agme_finish($id, 'held', 'envio real desabilitado');
    if ($block = agme_dispatch_block($contact, $row['purpose'])) return agme_finish($id, 'suppressed', $block);
    // Quem criou a mensagem pode revogá-la até o último momento (compra detectada, execução cancelada).
    if ($veto = (string) apply_filters('agme_dispatch_veto', '', $row, $contact)) return agme_finish($id, 'suppressed', $veto);
    if ('test' === $mode && !in_array($contact['email'], agme_test_recipients(), true) && !('optin' === $row['purpose'] && agme_signup_open()) && !('internal' === $row['purpose'] && $contact['email'] === agme_alert_recipient())) return agme_finish($id, 'held', 'destinatário fora da lista de teste');
    $personal = !in_array($row['purpose'], ['optin', 'internal'], true);
    $unsubscribe = !$personal ? '' : agme_unsubscribe_url($contact['id'], $id);
    if ('review' === $row['purpose'] && $unsubscribe) $unsubscribe = add_query_arg('p', 'review', $unsubscribe);
    $content = (array) json_decode($row['content'], true);
    $rendered = agme_render($content, ['nome' => $contact['first_name'], 'sobrenome' => $contact['last_name'], 'loja' => get_bloginfo('name')], $unsubscribe, agme_reason_line($row['purpose']), !$personal ? '' : agme_preferences_url($contact['id']));
    if (is_wp_error($rendered)) return agme_finish($id, 'cancelled', $rendered->get_error_message());
    $headers = $unsubscribe ? agme_unsubscribe_headers($contact['id'], $id, $unsubscribe) : [];
    if ($s['from_email']) $headers[] = 'From: ' . ($s['from_name'] ?: get_bloginfo('name')) . ' <' . $s['from_email'] . '>';
    if ($s['reply_to']) $headers[] = 'Reply-To: ' . $s['reply_to'];
    $transports = agme_transports();
    if (!isset($transports[$s['transport']])) return agme_finish($id, 'failed', 'transporte não configurado');
    $host = wp_parse_url(home_url(), PHP_URL_HOST) ?: 'localhost';
    $result = call_user_func($transports[$s['transport']]['send'], [
        'to' => $contact['email'], 'subject' => $rendered['subject'], 'html' => $rendered['html'], 'text' => $rendered['text'], 'headers' => $headers,
        'message_id' => '<agme.' . $id . '.' . substr(hash('sha256', $row['idempotency_key']), 0, 16) . '@' . $host . '>',
    ]);
    $detail = preg_replace('/[^\s<>@]+@[^\s<>@]+/', '[e-mail]', (string) ($result['detail'] ?? ''));
    $extra = ['transport' => $s['transport'], 'provider_id' => (string) ($result['id'] ?? '')];
    switch ($result['status'] ?? 'ambiguous') {
        case 'accepted':
            return agme_finish($id, 'accepted', $detail, $extra);
        case 'temporary':
            $n = (int) $row['attempts'];
            if ($n > count(AGME_RETRY_DELAYS)) return agme_finish($id, 'failed', $detail, $extra);
            return agme_finish($id, 'retry', $detail, $extra + ['next_attempt_at' => gmdate('Y-m-d H:i:s', time() + AGME_RETRY_DELAYS[$n - 1])]);
        case 'permanent':
            // Só o código de destinatário inexistente prova devolução; recusa do remetente ou por política não bloqueia ninguém.
            if (preg_match('/(?<![\d.])5\.1\.[123](?![\d.])/', (string) ($result['detail'] ?? ''))) {
                agme_suppress($contact['email'], 'bounce', 'recusa do servidor no envio');
                $extra += ['feedback' => 'bounce', 'feedback_at' => current_time('mysql', true)];
            }
            return agme_finish($id, 'failed', $detail, $extra);
        default:
            return agme_finish($id, 'ambiguous', $detail, $extra);
    }
}

function agme_finish($id, $status, $detail = '', $extra = [])
{
    agme_set_status($id, $status, $detail, $extra);
    do_action('agme_message_status', $id, $status);
    return $status;
}

/**
 * Lote limitado por tamanho, por hora e, em modo de teste, por dia. Com a inscrição pública aberta, o pedido de
 * confirmação não disputa o teto diário de testes (continua sob o limite por hora e o do formulário).
 */
function agme_process_queue()
{
    global $wpdb;
    $t = agme_table('messages');
    $lock = 'agmeq_' . substr(md5(DB_NAME . $wpdb->prefix), 0, 32);
    if ('1' !== (string) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)', $lock))) return [];
    try {
    $s = agme_settings();
    // Execução interrompida no meio de um envio: não há como saber se saiu.
    $wpdb->query($wpdb->prepare("UPDATE $t SET status='ambiguous', detail='execução interrompida durante o envio' WHERE status='sending' AND updated_at<%s", gmdate('Y-m-d H:i:s', time() - 900)));
    $apart = agme_signup_open();
    $room = max(0, min((int) $s['batch'], (int) $s['hourly'] - agme_sent_since(HOUR_IN_SECONDS)));
    $now = current_time('mysql', true);
    $due = "status IN ('queued','retry') AND next_attempt_at<=%s";
    $pick = static function ($where, $limit) use ($wpdb, $t, $due, $now) {
        return $limit > 0 ? $wpdb->get_col($wpdb->prepare("SELECT id FROM $t WHERE $due $where ORDER BY next_attempt_at,id LIMIT %d", $now, $limit)) : [];
    };
    $postpone = static function ($where, $seconds) use ($wpdb, $t, $due, $now) {
        $wpdb->query($wpdb->prepare("UPDATE $t SET next_attempt_at=%s WHERE $due $where", gmdate('Y-m-d H:i:s', time() + $seconds), $now));
    };
    $ids = $apart ? $pick("AND purpose='optin'", $room) : [];
    $legacy_test = 'live' !== $s['mode'] ? " OR (idempotency_key NOT LIKE 'camp:%' AND idempotency_key NOT LIKE 'wf:%'" . ($apart ? " AND purpose<>'optin'" : '') . ')' : '';
    $daily = min((int) $s['test_daily'], AGME_TEST_CAP) - (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE (purpose='test'$legacy_test) AND attempted_at>%s AND status IN ('accepted','ambiguous','sending')", gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)));
    if ($daily <= 0) $postpone("AND (purpose='test'" . ('live' !== $s['mode'] ? " OR (idempotency_key NOT LIKE 'camp:%' AND idempotency_key NOT LIKE 'wf:%'" . ($apart ? " AND purpose<>'optin'" : '') . ')' : '') . ')', HOUR_IN_SECONDS);
    if ($room <= 0) $postpone('', HOUR_IN_SECONDS / 4);
    $ids = array_merge($ids, $pick("AND purpose<>'test'" . ($apart ? " AND purpose<>'optin'" : ''), max(0, $room - count($ids))));
    $ids = array_merge($ids, $pick("AND purpose='test'", max(0, min($room - count($ids), $daily))));
    $done = [];
    foreach ($ids as $id) {
        $row = agme_get_message((int) $id);
        $mode = $row ? agme_message_mode($row) : null;
        $exempt = $row && $apart && 'optin' === $row['purpose'];
        if ('test' === $mode && !$exempt && $daily <= 0) {
            $wpdb->update($t, ['next_attempt_at' => gmdate('Y-m-d H:i:s', time() + HOUR_IN_SECONDS)], ['id' => (int) $id, 'status' => $row['status']]);
            continue;
        }
        if ($status = agme_dispatch((int) $id)) {
            $done[$id] = $status;
            if ('test' === $mode && !$exempt && in_array($status, ['accepted', 'ambiguous'], true)) $daily--;
        }
    }
    agme_schedule_queue();
    return $done;
    } finally {
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
    }
}
add_action('agme_process_queue', 'agme_process_queue');

function agme_cancel($id)
{
    global $wpdb;
    return 1 === $wpdb->query($wpdb->prepare('UPDATE ' . agme_table('messages') . " SET status='cancelled' WHERE id=%d AND status IN ('queued','retry','held')", $id));
}

/** Novo envio de mensagem falha ou incerta é sempre uma decisão humana. */
function agme_requeue($id)
{
    global $wpdb;
    $n = $wpdb->query($wpdb->prepare('UPDATE ' . agme_table('messages') . " SET status='queued', attempts=0, next_attempt_at=%s WHERE id=%d AND status IN ('failed','ambiguous','held')", current_time('mysql', true), $id));
    if (1 === $n) agme_schedule_queue();
    return 1 === $n;
}

function agme_queue_health()
{
    global $wpdb;
    $t = agme_table('messages');
    $counts = array_column((array) $wpdb->get_results("SELECT status, COUNT(*) n FROM $t GROUP BY status", ARRAY_A), 'n', 'status');
    return [
        'counts' => array_map('intval', $counts),
        'late' => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE status IN ('queued','retry') AND next_attempt_at<%s", gmdate('Y-m-d H:i:s', time() - 900))),
        'last_accepted' => $wpdb->get_var("SELECT MAX(updated_at) FROM $t WHERE status='accepted'"),
    ];
}

/**
 * SPF, DKIM e DMARC do domínio do remetente (somente leitura de DNS, sob demanda).
 * $selector é o campo s= do cabeçalho DKIM-Signature de uma mensagem realmente enviada: procurar seletores
 * "prováveis" deu falso positivo (havia hostingermail-a publicado enquanto o envio assinava com hostingermail1).
 */
function agme_dns_health($domain, $selector = '')
{
    $txt = static function ($host) {
        $out = [];
        foreach ((array) @dns_get_record($host, DNS_TXT) as $r) $out[] = (string) ($r['txt'] ?? '');
        return $out;
    };
    $find = static function ($records, $prefix) {
        foreach ($records as $r) if (0 === stripos($r, $prefix)) return $r;
        return '';
    };
    $dkim = 'unknown';
    if ($selector) {
        $record = $find($txt("$selector._domainkey.$domain"), 'v=DKIM1');
        $dkim = $record && !preg_match('/p=\s*(;|$)/', $record) ? 'ok' : 'missing';
    }
    return ['domain' => $domain, 'spf' => $find($txt($domain), 'v=spf1'), 'dkim' => $dkim, 'dmarc' => $find($txt("_dmarc.$domain"), 'v=DMARC1')];
}
