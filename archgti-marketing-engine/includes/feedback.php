<?php
/**
 * Devoluções e reclamações. O SMTP da hospedagem não avisa o site: o retorno chega à caixa do remetente. O operador cola
 * o código-fonte do aviso (DSN, RFC 3464; ou ARF, RFC 5965) no painel ou usa `wp agme feedback <arquivo>`. Um provedor
 * com webhook entra por um adaptador autenticado que dispare `do_action('agme_delivery_feedback', $tipo, $ref, $origem)`.
 * Não há rota pública. Só restringe envios: nunca concede consentimento nem remove supressão.
 */

defined('ABSPATH') || exit;

const AGME_FEEDBACK_LABELS = ['bounce' => 'Devolvida', 'soft_bounce' => 'Devolução temporária', 'complaint' => 'Reclamação'];
/** Devoluções temporárias em 30 dias que passam a suprimir o endereço. */
const AGME_SOFT_LIMIT = 3;

/** @return array{type:string,email:string,message_id:string}|null null quando o texto não prova devolução nem reclamação */
function agme_parse_feedback($raw)
{
    $raw = substr((string) $raw, 0, 200000);
    $raw = preg_replace('/\r\n?/', "\n", $raw);
    $address = static function ($field) use ($raw) {
        return preg_match('/^' . $field . ':\s*(?:rfc822\s*;)?\s*<?([^\s<>;,]+@[^\s<>;,]+?)>?\s*$/mi', $raw, $m) ? agme_email($m[1]) : '';
    };
    $type = '';
    $email = '';
    if (preg_match('/^Feedback-Type:\s*(abuse|fraud|virus|other)\b/mi', $raw)) {
        $type = 'complaint';
        $email = $address('Original-Rcpt-To') ?: $address('Removal-Recipient');
    } elseif (preg_match('/^Action:\s*failed\b/mi', $raw) && preg_match('/^Status:\s*([45])\.(\d{1,3})\.(\d{1,3})/mi', $raw, $s)) {
        // Caixa cheia (x.2.2) e recusa por política/spam (x.7.x) não provam que o endereço não existe.
        $type = '5' === $s[1] && !('2' === $s[2] && '2' === $s[3]) && '7' !== $s[2] ? 'bounce' : 'soft_bounce';
        $email = $address('Final-Recipient') ?: $address('Original-Recipient');
    }
    if (!$type) return null;
    $id = preg_match('/<agme\.\d+\.[a-f0-9]{16}@[^>\s]+>/', $raw, $m) ? $m[0] : '';
    return $email || $id ? ['type' => $type, 'email' => $email, 'message_id' => $id] : null;
}

/**
 * @param array $ref message_id (o identificador que este plugin gerou) e/ou email
 * @return array{ok:bool,message:string}
 */
function agme_report_feedback($type, array $ref, $source)
{
    global $wpdb;
    $r = static function ($ok, $message) { return ['ok' => $ok, 'message' => $message]; };
    if (!isset(AGME_FEEDBACK_LABELS[$type])) return $r(false, 'Tipo de retorno inválido.');
    $t = agme_table('messages');
    $email = agme_email($ref['email'] ?? '');
    $message = !empty($ref['message_id']) ? $wpdb->get_row($wpdb->prepare("SELECT id,contact_id,feedback FROM $t WHERE provider_id=%s LIMIT 1", $ref['message_id']), ARRAY_A) : null;
    $contact = $message ? agme_get_contact((int) $message['contact_id']) : ($email ? agme_get_contact($email) : null);
    if (!$contact) return $r(false, 'Nenhuma mensagem ou contato correspondente; nada foi alterado.');
    // Aviso que cita outro endereço não pode bloquear o destinatário da mensagem.
    if ($email && $email !== $contact['email']) return $r(false, 'O endereço do aviso não é o destinatário da mensagem; nada foi alterado.');
    if ($message) {
        // Reclamação prevalece sobre devolução, e devolução definitiva sobre temporária.
        $rank = ['' => 0, 'soft_bounce' => 1, 'bounce' => 2, 'complaint' => 3];
        if ($rank[$type] > ($rank[$message['feedback']] ?? 0)) $wpdb->update($t, ['feedback' => $type, 'feedback_at' => current_time('mysql', true)], ['id' => $message['id']]);
    }
    $reason = 'soft_bounce' === $type ? '' : $type;
    if ('soft_bounce' === $type && (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE contact_id=%d AND feedback='soft_bounce' AND feedback_at>=%s", $contact['id'], gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS))) >= AGME_SOFT_LIMIT) $reason = 'bounce';
    if ($reason) agme_suppress($contact['email'], $reason, $source);
    return $r(true, AGME_FEEDBACK_LABELS[$type] . ($message ? ' registrada na mensagem' : ' registrada sem mensagem correspondente') . ($reason ? '; endereço suprimido.' : '; endereço não suprimido.'));
}

/** @return array{ok:bool,message:string} */
function agme_ingest_feedback($raw, $source)
{
    $f = agme_parse_feedback($raw);
    return $f ? agme_report_feedback($f['type'], $f, $source) : ['ok' => false, 'message' => 'O texto não é um aviso reconhecido de devolução ou reclamação; nada foi alterado.'];
}

add_action('agme_delivery_feedback', static function ($type, $ref, $source = 'adaptador') {
    agme_report_feedback((string) $type, (array) $ref, (string) $source);
}, 10, 3);

if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
    WP_CLI::add_command('agme feedback', static function ($args) {
        if (empty($args[0]) || !is_readable($args[0])) WP_CLI::error('Informe o arquivo do aviso.');
        $r = agme_ingest_feedback(file_get_contents($args[0], false, null, 0, 200000), 'aviso importado por WP-CLI');
        $r['ok'] ? WP_CLI::success($r['message']) : WP_CLI::error($r['message']);
    });
}
