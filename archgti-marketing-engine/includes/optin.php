<?php
/** Inscrição com confirmação (dupla adesão) e integração com as preferências do Conversion Engine. */

defined('ABSPATH') || exit;

const AGME_CONFIRM_TTL = 7 * DAY_IN_SECONDS;

function agme_confirm_token($contact, $issued)
{
    return hash_hmac('sha256', 'confirm|' . $contact['id'] . '|' . $contact['email'] . '|' . (int) $issued . '|' . ($contact['token_salt'] ?? ''), (string) get_option('agme_key'));
}

function agme_confirm_url($contact, $issued = 0)
{
    $issued = $issued ?: time();
    return add_query_arg(['c' => $contact['id'], 'i' => $issued, 't' => agme_confirm_token($contact, $issued)], rest_url('agme/v1/confirm'));
}

/**
 * Enfileira o pedido de confirmação. Nenhum consentimento é registrado até o titular confirmar.
 * Não há rota pública que chame isto: formulários dependem da política de privacidade publicada.
 */
function agme_request_subscription($email, $data = [], $key = '')
{
    $id = agme_upsert_contact($email, $data);
    if (!$id) return 0;
    $c = agme_get_contact($id);
    // Com a automação de confirmação ligada, ela envia o pedido no lugar da mensagem padrão.
    if (function_exists('agme_wf_optin') && agme_wf_optin($id, $key ?: 'optin:' . $id . ':' . gmdate('Y-m-d'))) return $id;
    return agme_enqueue($id, $key ?: 'optin:' . $id . ':' . gmdate('Y-m-d'), [
        'subject' => 'Confirme sua inscrição — ' . get_bloginfo('name'), 'campaign' => 'confirmacao',
        'blocks' => [
            ['type' => 'heading', 'value' => 'Confirme sua inscrição'],
            ['type' => 'text', 'value' => 'Olá, {{nome|tudo bem}}! Para receber ofertas e novidades, confirme abaixo. Se não foi você, ignore esta mensagem.'],
            ['type' => 'button', 'value' => 'Confirmar inscrição', 'url' => agme_confirm_url($c)],
        ],
    ], 'optin');
}

function agme_confirm_request(WP_REST_Request $request)
{
    $c = agme_get_contact(absint($request->get_param('c')));
    $issued = absint($request->get_param('i'));
    $valid = $c && $issued > time() - AGME_CONFIRM_TTL && $issued <= time() && hash_equals(agme_confirm_token($c, $issued), (string) $request->get_param('t'));
    $done = false;
    if ($valid && 'POST' === $request->get_method()) {
        // Um link antigo não pode desfazer um descadastro feito depois dele.
        global $wpdb;
        $since = gmdate('Y-m-d H:i:s', $issued);
        $later = $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . agme_table('suppressions') . ' WHERE email_hash=%s AND created_at>%s', agme_hash($c['email']), $since))
            || $wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . agme_table('consents') . " WHERE contact_id=%d AND action='revoked' AND occurred_at>%s", $c['id'], $since));
        // Repetir o envio do formulário não acrescenta registros.
        $done = !$later && ('granted' === agme_consent_state($c['id']) && !agme_suppressions($c['email']) && !(int) $c['review_required'] || agme_subscribe($c['id'], 'confirmação por e-mail', 'O titular confirmou a inscrição pelo link enviado ao próprio endereço.'));
        $valid = !$later;
    }
    return ['valid' => (bool) $valid, 'done' => (bool) $done];
}

add_action('rest_api_init', static function () {
    register_rest_route('agme/v1', '/confirm', ['methods' => ['GET', 'POST'], 'permission_callback' => '__return_true', 'callback' => static function (WP_REST_Request $request) {
        $r = agme_confirm_request($request);
        $title = !$r['valid'] ? 'Link inválido ou expirado' : ($r['done'] ? 'Inscrição confirmada' : 'Confirmar inscrição');
        agme_public_page($title, $r['valid'] ? 200 : 404, $r['done'] ? '<p>Pronto. Você pode cancelar quando quiser pelo link no rodapé dos e-mails.</p>'
            : ($r['valid'] ? '<form method="post"><p>Quero receber ofertas e novidades por e-mail.</p><button>Confirmar inscrição</button></form>' : '<p>Faça um novo pedido de inscrição.</p>'));
    }]);
});

/* Preferências já confirmadas por dupla adesão no Conversion Engine passam a existir também aqui. */
add_action('agce_preferences_changed', static function ($email, $data, $event) {
    $marketing = array_intersect((array) ($data['interests'] ?? []), ['promocoes', 'relampago', 'lancamentos', 'cupons']);
    if ('cancel' === $event) {
        if (agme_get_contact($email)) agme_suppress($email, 'unsubscribed', 'cancelamento nas preferências');
        return;
    }
    $id = agme_upsert_contact($email, ['source' => 'preferências da loja']);
    if (!$id) return;
    if ($marketing && 'confirm' === $event) agme_subscribe($id, 'preferências da loja', (string) ($data['consent_text'] ?? 'Preferências confirmadas pelo link enviado ao endereço.'));
    elseif (!$marketing && 'manage' === $event) agme_record_consent($id, 'revoked', 'preferências da loja', 'O titular desmarcou os assuntos promocionais.');
}, 10, 3);
