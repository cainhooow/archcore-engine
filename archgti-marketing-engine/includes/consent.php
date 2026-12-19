<?php
/**
 * Consentimento (histórico só de acréscimo), supressão e descadastro.
 * Elegível para marketing = consentimento concedido, revisado e sem supressão. "Desconhecido" nunca é elegível.
 */

defined('ABSPATH') || exit;

const AGME_SUPPRESSION_REASONS = ['unsubscribed', 'bounce', 'complaint', 'manual', 'erasure'];

function agme_hash($email)
{
    return hash_hmac('sha256', agme_email($email), (string) get_option('agme_key'));
}

/** @param string $when data UTC "Y-m-d H:i:s" do ato; vazio = agora. Repetição idêntica não duplica. */
function agme_record_consent($contact_id, $action, $source, $evidence, $when = '', $purpose = 'marketing')
{
    global $wpdb;
    $contact = agme_get_contact((int) $contact_id);
    if (!$contact || !in_array($action, ['granted', 'revoked'], true) || '' === trim((string) $evidence)) return false;
    $t = agme_table('consents');
    $now = current_time('mysql', true);
    $row = ['contact_id' => (int) $contact_id, 'purpose' => sanitize_key($purpose), 'action' => $action,
        'source' => mb_substr(sanitize_text_field($source), 0, 100), 'evidence' => mb_substr(sanitize_textarea_field($evidence), 0, 2000), 'occurred_at' => $when ?: $now];
    if ($wpdb->get_var($wpdb->prepare("SELECT id FROM $t WHERE contact_id=%d AND purpose=%s AND action=%s AND source=%s AND occurred_at=%s", $row['contact_id'], $row['purpose'], $action, $row['source'], $row['occurred_at']))) return true;
    return (bool) $wpdb->insert($t, $row + ['recorded_at' => $now]);
}

/** @return string granted|revoked|unknown */
function agme_consent_state($contact_id, $purpose = 'marketing')
{
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare('SELECT action FROM ' . agme_table('consents') . ' WHERE contact_id=%d AND purpose=%s ORDER BY occurred_at DESC, id DESC LIMIT 1', $contact_id, $purpose)) ?: 'unknown';
}

function agme_suppress($email, $reason, $source)
{
    global $wpdb;
    if (!agme_email($email) || !in_array($reason, AGME_SUPPRESSION_REASONS, true)) return false;
    $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . agme_table('suppressions') . ' (email_hash,reason,source,created_at) VALUES (%s,%s,%s,%s)', agme_hash($email), $reason, sanitize_text_field($source), current_time('mysql', true)));
    if ('unsubscribed' === $reason && ($c = agme_get_contact($email)) && 'revoked' !== agme_consent_state($c['id'])) agme_record_consent($c['id'], 'revoked', $source, 'Pedido de descadastro.');
    do_action('agme_suppressed_email', agme_email($email), $reason);
    return true;
}

/** @return string[] motivos ativos */
function agme_suppressions($email)
{
    global $wpdb;
    return agme_email($email) ? $wpdb->get_col($wpdb->prepare('SELECT reason FROM ' . agme_table('suppressions') . ' WHERE email_hash=%s', agme_hash($email))) : [];
}

/*
 * Nova adesão explícita (feita pelo próprio titular, com prova) desfaz apenas o descadastro anterior.
 * Devolução, reclamação e bloqueio manual não são removidos por formulário.
 */
function agme_subscribe($contact_id, $source, $evidence)
{
    global $wpdb;
    $c = agme_get_contact((int) $contact_id);
    $already = $c && agme_can_market($c['email']);
    if (!$c || !agme_record_consent($c['id'], 'granted', $source, $evidence)) return false;
    $wpdb->query($wpdb->prepare('DELETE FROM ' . agme_table('suppressions') . " WHERE email_hash=%s AND reason IN ('unsubscribed','erasure')", agme_hash($c['email'])));
    $wpdb->update(agme_table('contacts'), ['review_required' => 0], ['id' => $c['id']]);
    // Somente a passagem para "pode receber" é uma inscrição nova.
    if (!$already) do_action('agme_subscribed', $c['id']);
    return true;
}

const AGME_REVIEW_PURPOSE = 'review_request';
const AGME_REVIEW_LABEL = 'Quero receber por e-mail pedidos de avaliação das minhas compras';

/** Só vale o que o próprio titular marcou: nunca é deduzido de compra, adesão promocional ou importação. */
function agme_can_review($email)
{
    $c = agme_get_contact($email);
    return $c && 'granted' === agme_consent_state($c['id'], AGME_REVIEW_PURPOSE) && !array_intersect(agme_suppressions($c['email']), ['bounce', 'complaint', 'manual', 'erasure']);
}

/** Consultar imediatamente antes de cada envio promocional. */
function agme_can_market($email)
{
    $c = agme_get_contact($email);
    $ok = $c && agme_market_eligible((int) $c['review_required'], agme_consent_state($c['id']), agme_suppressions($c['email']));
    // Terceiros só podem restringir, nunca liberar.
    return $ok && (bool) apply_filters('agme_can_market', true, $c);
}

/** Token assinado, válido só para descadastrar este contato. Trocar o sal do contato invalida os links emitidos. */
function agme_unsubscribe_token($contact_id, $email)
{
    $c = agme_get_contact((int) $contact_id);
    return hash_hmac('sha256', 'unsubscribe|' . (int) $contact_id . '|' . agme_email($email) . '|' . ($c['token_salt'] ?? ''), (string) get_option('agme_key'));
}

/** Para links expostos (encaminhados, colados em um chamado). Não altera consentimento nem supressão. */
function agme_rotate_tokens($contact_id)
{
    global $wpdb;
    return 1 === $wpdb->update(agme_table('contacts'), ['token_salt' => wp_generate_password(24, false)], ['id' => (int) $contact_id]);
}

/** $message_id só serve para saber de qual mensagem veio o pedido; não autoriza nada. */
function agme_unsubscribe_url($contact_id, $message_id = 0)
{
    $c = agme_get_contact((int) $contact_id);
    return $c ? add_query_arg(['c' => $c['id'], 't' => agme_unsubscribe_token($c['id'], $c['email'])] + ($message_id ? ['m' => (int) $message_id] : []), rest_url('agme/v1/unsubscribe')) : '';
}

/** Cabeçalhos para mensagens promocionais (RFC 8058: o provedor faz POST sem interação). */
function agme_unsubscribe_headers($contact_id, $message_id = 0, $url = '')
{
    $url = $url ?: agme_unsubscribe_url($contact_id, $message_id);
    return $url ? ['List-Unsubscribe: <' . $url . '>', 'List-Unsubscribe-Post: List-Unsubscribe=One-Click'] : [];
}

/*
 * GET apenas mostra a confirmação (antivírus e pré-carregadores seguem links); POST descadastra.
 * Sem login nem nonce: a autorização é o token assinado do próprio destinatário.
 */
function agme_unsubscribe_request(WP_REST_Request $request)
{
    $c = agme_get_contact(absint($request->get_param('c')));
    $valid = $c && hash_equals(agme_unsubscribe_token($c['id'], $c['email']), (string) $request->get_param('t'));
    $review = 'review' === $request->get_param('p');
    // Link de um pedido de avaliação cancela só essa preferência.
    $done = $valid && 'POST' === $request->get_method() && ($review
        ? agme_record_consent($c['id'], 'revoked', 'link de descadastro', 'Pedido para não receber pedidos de avaliação.', '', AGME_REVIEW_PURPOSE)
        : agme_suppress($c['email'], 'unsubscribed', 'link de descadastro'));
    if ($done && ($m = absint($request->get_param('m')))) {
        global $wpdb;
        $wpdb->query($wpdb->prepare('UPDATE ' . agme_table('messages') . ' SET unsubscribed_at=%s WHERE id=%d AND contact_id=%d AND unsubscribed_at IS NULL', current_time('mysql', true), $m, $c['id']));
    }
    return ['valid' => (bool) $valid, 'done' => (bool) $done, 'review' => $review];
}

/** Página mínima, sem cache e fora de buscadores, para links recebidos por e-mail. $body já vem escapado. */
function agme_public_page($title, $status, $body)
{
    nocache_headers();
    do_action('litespeed_control_set_nocache', 'agme link');
    status_header($status);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Referrer-Policy: no-referrer');
    $b = agme_brand();
    echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="dark"><meta name="robots" content="noindex"><title>' . esc_html($title) . '</title>';
    echo '<style>label{display:block;margin:6px 0;text-align:left}a{color:' . $b['accent'] . '}*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px 16px;background:' . $b['bg'] . ';color:' . $b['text'] . ';font:16px/1.6 ' . $b['font'] . '}'
        . 'main{width:100%;max-width:440px;padding:32px 24px;border:1px solid #ffffff14;border-radius:20px;background:' . $b['surface'] . ';box-shadow:0 12px 40px #0006;text-align:center}h1{margin:20px 0 8px;font-size:1.5rem;line-height:1.3}p{margin:0 0 20px;color:' . $b['muted'] . '}'
        . 'button{min-height:48px;width:100%;' . agme_button_style() . '}.back{display:inline-block;margin-top:16px;padding:10px;color:' . $b['muted'] . ';font-size:.875rem}a:focus-visible,button:focus-visible{outline:3px solid #b8bbff;outline-offset:3px}</style></head>';
    echo '<body><main>' . agme_brand_header() . '<h1>' . esc_html($title) . '</h1>' . $body . '<a class="back" href="' . esc_url(home_url('/')) . '">Voltar para a loja</a>' . ($b['signature'] ? '<p style="margin:12px 0 0;font-size:.75rem">' . agme_signature_html($b, static function ($url, $label) { return '<a href="' . esc_url($url) . '">' . esc_html($label) . '</a>'; }) . '</p>' : '') . '</main></body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    exit;
}

add_action('rest_api_init', static function () {
    register_rest_route('agme/v1', '/unsubscribe', ['methods' => ['GET', 'POST'], 'permission_callback' => '__return_true', 'callback' => static function (WP_REST_Request $request) {
        $r = agme_unsubscribe_request($request);
        $what = $r['review'] ? 'pedidos de avaliação' : 'e-mails promocionais';
        $title = !$r['valid'] ? 'Link inválido' : ($r['done'] ? 'Descadastro concluído' : "Cancelar $what");
        $body = $r['done'] ? "<p>Você não receberá mais $what. Mensagens sobre pedidos continuam sendo enviadas.</p>"
            : ($r['valid'] ? "<form method=\"post\"><p>Confirme para parar de receber $what.</p>" . '<button>Confirmar descadastro</button></form>' : '<p>Use o link mais recente recebido por e-mail ou fale com a loja.</p>');
        agme_public_page($title, $r['valid'] ? 200 : 404, $body);
    }]);
});

/* Os avisos do Conversion Engine passam a respeitar a supressão daqui, além da existente. */
add_filter('agce_suppressed', static function ($suppressed, $email) {
    return $suppressed || (bool) agme_suppressions($email);
}, 20, 2);

/*
 * Decisão do operador sobre contato importado. Liberar exige consentimento já registrado e nenhuma supressão: nunca
 * concede consentimento nem conta como inscrição nova (nenhum fluxo dispara). A auditoria usa a finalidade "review",
 * sem alterar a data do consentimento.
 */
function agme_review_contact($contact_id, $decision)
{
    global $wpdb;
    $c = agme_get_contact((int) $contact_id);
    if (!current_user_can(AGME_CAP) || !$c || !(int) $c['review_required'] || !in_array($decision, ['release', 'block'], true)) return false;
    if ('release' === $decision && ('granted' !== agme_consent_state($c['id']) || agme_suppressions($c['email']))) return false;
    if ('block' === $decision && !agme_suppress($c['email'], 'manual', 'revisão no painel')) return false;
    agme_record_consent($c['id'], 'release' === $decision ? 'granted' : 'revoked', 'revisão no painel', 'Operador #' . get_current_user_id() . ('release' === $decision ? ' conferiu a prova importada e liberou.' : ' bloqueou o contato.'), '', 'review');
    $wpdb->update(agme_table('contacts'), ['review_required' => 0, 'updated_at' => current_time('mysql', true)], ['id' => $c['id']]);
    return true;
}
