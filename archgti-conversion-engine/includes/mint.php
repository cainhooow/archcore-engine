<?php
/**
 * O Mail Mint exige um nonce wp_rest no envio, mas ele vence antes do HTML em cache (7 dias).
 * Visitantes anônimos recebem um nonce atual ao focar o formulário. Sem alterar o plugin de terceiro.
 */

defined('ABSPATH') || exit;

const AGCE_MINT_MARKETING = ['promocoes', 'relampago', 'lancamentos', 'cupons'];

function agce_mint_contact($email)
{
    $model = 'Mint\\MRM\\DataBase\\Models\\ContactModel';
    if (!class_exists($model) || !($id = $model::get_id_by_email($email))) return null;
    $contact = $model::get($id);
    return ['id' => (int) $id, 'status' => (string) ($contact['status'] ?? ''), 'source' => (string) ($contact['source'] ?? '')];
}

/** Descadastro, devolução ou reclamação no Mail Mint também suspendem os avisos desta camada. */
function agce_suppressed($email)
{
    $contact = agce_mint_contact($email);
    return (bool) apply_filters('agce_suppressed', $contact && in_array($contact['status'], ['unsubscribed', 'bounced', 'complained'], true), $email);
}

function agce_mint_tags()
{
    global $wpdb;
    $rows = $wpdb->get_results($wpdb->prepare("SELECT id,title FROM {$wpdb->prefix}mint_contact_groups WHERE type='tags' AND title LIKE %s", $wpdb->esc_like('Preferência: ') . '%'));
    return array_column((array) $rows, 'id', 'title');
}

/**
 * Reflete preferências confirmadas no Mail Mint. Contato novo só é criado para assuntos de marketing;
 * o status de um contato existente nunca é alterado (supressões e consentimentos são preservados).
 */
function agce_mint_sync($email, $data)
{
    $model = 'Mint\\MRM\\DataBase\\Models\\ContactModel';
    $groups = 'Mint\\MRM\\DataBase\\Models\\ContactGroupModel';
    $pivot = 'Mint\\MRM\\DataBase\\Models\\ContactGroupPivotModel';
    if (!agce_lead_settings()['mint'] || !class_exists($model) || !class_exists($groups) || agce_suppressed($email)) return false;
    $wanted = [];
    foreach ((array) ($data['interests'] ?? []) as $key) if (isset(AGCE_PREFERENCES[$key])) $wanted[] = 'Preferência: ' . AGCE_PREFERENCES[$key];
    foreach (['categories' => 'product_cat', 'brands' => 'product_brand'] as $name => $taxonomy) {
        foreach ((array) ($data[$name] ?? []) as $id) {
            $term = get_term((int) $id, $taxonomy);
            if ($term && !is_wp_error($term)) $wanted[] = 'Preferência: ' . ('brands' === $name ? 'marca ' : 'categoria ') . html_entity_decode($term->name, ENT_QUOTES, 'UTF-8');
        }
    }
    $contact = agce_mint_contact($email);
    if (!$contact) {
        if (!array_intersect((array) ($data['interests'] ?? []), AGCE_MINT_MARKETING)) return false;
        $id = $model::insert(new \Mint\MRM\DataStores\ContactData($email, ['status' => 'subscribed', 'source' => 'ArchGTi preferências']));
        if (!$id) return false;
        $contact = ['id' => (int) $id];
    }
    $tags = agce_mint_tags();
    if ($tags && class_exists($pivot)) $pivot::delete_groups_to_contact($contact['id'], array_map('intval', array_values($tags)));
    $apply = [];
    foreach ($wanted as $title) {
        $id = $tags[$title] ?? $groups::insert(new \Mint\MRM\DataStores\TagData(['title' => $title, 'slug' => sanitize_title($title), 'data' => '']), 'tags');
        if ($id) $apply[] = ['id' => (int) $id];
    }
    if ($apply) $groups::set_tags_to_contact($apply, $contact['id']);
    return true;
}

/* Cancelamento: remove as etiquetas de preferência; contato criado por esta camada é descadastrado. */
function agce_mint_remove($email)
{
    $pivot = 'Mint\\MRM\\DataBase\\Models\\ContactGroupPivotModel';
    $model = 'Mint\\MRM\\DataBase\\Models\\ContactModel';
    if (!($contact = agce_mint_contact($email))) return;
    $tags = agce_mint_tags();
    if ($tags && class_exists($pivot)) $pivot::delete_groups_to_contact($contact['id'], array_map('intval', array_values($tags)));
    if ('ArchGTi preferências' === $contact['source'] && method_exists($model, 'update')) $model::update(['status' => 'unsubscribed'], $contact['id']);
}

add_action('wp_ajax_nopriv_agce_mint_nonce', static function () {
    nocache_headers();
    do_action('litespeed_control_set_nocache', 'agce nonce');
    wp_send_json_success(['nonce' => wp_create_nonce('wp_rest')]);
});

add_action('wp_enqueue_scripts', static function () {
    if (is_user_logged_in() || !defined('MAIL_MINT_VERSION')) return;
    wp_enqueue_script('agce-mint', AGCE_URL . 'assets/mint.js', [], AGCE_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
    wp_localize_script('agce-mint', 'agceMint', ['ajax' => admin_url('admin-ajax.php?action=agce_mint_nonce')]);
}, 30);
