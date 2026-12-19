<?php
/**
 * Preferências do contato, abertas pelo link do próprio e-mail. O token vale somente para este contato e para os
 * assuntos: não inscreve quem cancelou nem altera outros dados. GET apenas mostra; POST salva.
 */

defined('ABSPATH') || exit;

const AGME_TOPICS = ['promocoes' => 'Promoções', 'relampago' => 'Ofertas por tempo limitado', 'lancamentos' => 'Novidades', 'cupons' => 'Cupons'];

function agme_preferences_token($c)
{
    return hash_hmac('sha256', 'preferences|' . $c['id'] . '|' . $c['email'] . '|' . ($c['token_salt'] ?? ''), (string) get_option('agme_key'));
}

function agme_preferences_url($contact_id)
{
    $c = agme_get_contact((int) $contact_id);
    return $c ? add_query_arg(['c' => $c['id'], 't' => agme_preferences_token($c)], rest_url('agme/v1/preferences')) : '';
}

function agme_topics($contact_id)
{
    global $wpdb;
    $names = $wpdb->get_col($wpdb->prepare('SELECT name FROM ' . agme_table('groups') . " WHERE contact_id=%d AND type='topic'", $contact_id));
    // Sem escolha registrada, todos os assuntos valem.
    return $names ? array_values(array_intersect(array_keys(AGME_TOPICS), $names)) : array_keys(AGME_TOPICS);
}

function agme_preferences_request(WP_REST_Request $request)
{
    global $wpdb;
    $c = agme_get_contact(absint($request->get_param('c')));
    if (!$c || !hash_equals(agme_preferences_token($c), (string) $request->get_param('t'))) return ['valid' => false];
    $done = '';
    if ('POST' === $request->get_method() && !array_intersect(agme_suppressions($c['email']), ['bounce', 'complaint', 'manual', 'erasure'])) {
        $want = (bool) $request->get_param('review');
        if ($want !== ('granted' === agme_consent_state($c['id'], AGME_REVIEW_PURPOSE))) {
            agme_record_consent($c['id'], $want ? 'granted' : 'revoked', 'página de preferências', ($want ? 'O titular marcou: ' : 'O titular desmarcou: ') . AGME_REVIEW_LABEL . '.', '', AGME_REVIEW_PURPOSE);
            $done = 'saved';
        }
    }
    if ('POST' === $request->get_method() && !agme_suppressions($c['email'])) {
        $chosen = array_values(array_intersect(array_keys(AGME_TOPICS), array_filter((array) $request->get_param('topics'), 'is_string')));
        if ($chosen) {
            $wpdb->delete(agme_table('groups'), ['contact_id' => $c['id'], 'type' => 'topic']);
            foreach ($chosen as $topic) $wpdb->insert(agme_table('groups'), ['contact_id' => $c['id'], 'type' => 'topic', 'name' => $topic]);
            $done = 'saved';
        } else {
            // Nenhum assunto marcado é um pedido para não receber mais.
            agme_suppress($c['email'], 'unsubscribed', 'página de preferências');
            $done = 'stopped';
        }
    }
    return ['valid' => true, 'review' => 'granted' === agme_consent_state($c['id'], AGME_REVIEW_PURPOSE), 'done' => $done, 'contact' => $c, 'suppressed' => (bool) agme_suppressions($c['email']), 'topics' => agme_topics($c['id'])];
}

add_action('rest_api_init', static function () {
    register_rest_route('agme/v1', '/preferences', ['methods' => ['GET', 'POST'], 'permission_callback' => '__return_true', 'callback' => static function (WP_REST_Request $request) {
        $r = agme_preferences_request($request);
        if (!$r['valid']) agme_public_page('Link inválido', 404, '<p>Use o link mais recente recebido por e-mail ou fale com a loja.</p>');
        $review = '<label><input type="checkbox" name="review" value="1"' . checked($r['review'], true, false) . '> ' . esc_html(AGME_REVIEW_LABEL) . '</label>';
        if ($r['suppressed']) agme_public_page('Inscrição cancelada', 200, '<p>Você não receberá e-mails promocionais.</p><form method="post">' . $review . '<p><button>Salvar</button></p></form>');
        $body = ('saved' === $r['done'] ? '<p role="status">Preferências salvas.</p>' : '') . '<form method="post"><p>Escolha o que quer receber. Desmarque tudo para cancelar.</p>';
        foreach (AGME_TOPICS as $key => $label) $body .= '<label><input type="checkbox" name="topics[]" value="' . esc_attr($key) . '"' . checked(in_array($key, $r['topics'], true), true, false) . '> ' . esc_html($label) . '</label>';
        agme_public_page('Minhas preferências', 200, $body . $review . '<p><button>Salvar</button></p></form>');
    }]);
});
