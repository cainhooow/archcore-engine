<?php
/** Serviço de contatos. Um contato por e-mail; cadastro nunca equivale a consentimento. */

defined('ABSPATH') || exit;

function agme_email($email)
{
    $email = strtolower(trim((string) $email));
    return strlen($email) <= 190 && is_email($email) ? $email : '';
}

function agme_get_contact($id_or_email)
{
    global $wpdb;
    $t = agme_table('contacts');
    $row = is_int($id_or_email)
        ? $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $id_or_email), ARRAY_A)
        : $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE email=%s", agme_email($id_or_email)), ARRAY_A);
    return $row ?: null;
}

/** Cria ou completa um contato. Campos já preenchidos não são sobrescritos. @return int 0 se o e-mail for inválido. */
function agme_upsert_contact($email, $data = [])
{
    global $wpdb;
    if (!($email = agme_email($email))) return 0;
    $clean = [
        'first_name' => mb_substr(sanitize_text_field($data['first_name'] ?? ''), 0, 100),
        'last_name' => mb_substr(sanitize_text_field($data['last_name'] ?? ''), 0, 100),
        'wp_user_id' => absint($data['wp_user_id'] ?? 0),
        'source' => mb_substr(sanitize_text_field($data['source'] ?? ''), 0, 100),
    ];
    $now = current_time('mysql', true);
    // INSERT IGNORE: duas requisições simultâneas resultam em um só contato.
    $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . agme_table('contacts') . ' (email,review_required,created_at,updated_at) VALUES (%s,%d,%s,%s)', $email, empty($data['review_required']) ? 0 : 1, $now, $now));
    $row = agme_get_contact($email);
    $fill = array_filter($clean, static function ($value, $key) use ($row) { return $value && !$row[$key]; }, ARRAY_FILTER_USE_BOTH);
    if ($fill) $wpdb->update(agme_table('contacts'), $fill + ['updated_at' => $now], ['id' => $row['id']]);
    return (int) $row['id'];
}

function agme_add_group($contact_id, $type, $name)
{
    global $wpdb;
    $name = mb_substr(sanitize_text_field($name), 0, 150);
    if (!$name || !in_array($type, ['list', 'tag'], true)) return;
    $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . agme_table('groups') . ' (contact_id,type,name) VALUES (%d,%s,%s)', $contact_id, $type, $name));
}

/** Busca paginada para a administração. */
function agme_search_contacts($q = '', $page = 1, $per_page = 25, $review = false)
{
    global $wpdb;
    $per_page = max(1, min(100, (int) $per_page));
    $like = '%' . $wpdb->esc_like(trim((string) $q)) . '%';
    $where = $wpdb->prepare('WHERE (email LIKE %s OR first_name LIKE %s OR last_name LIKE %s)', $like, $like, $like) . ($review ? ' AND review_required=1' : '');
    $t = agme_table('contacts');
    return [
        'total' => (int) $wpdb->get_var("SELECT COUNT(*) FROM $t $where"), // phpcs:ignore WordPress.DB.PreparedSQL
        'items' => $wpdb->get_results($wpdb->prepare("SELECT * FROM $t $where ORDER BY id DESC LIMIT %d OFFSET %d", $per_page, (max(1, (int) $page) - 1) * $per_page), ARRAY_A), // phpcs:ignore WordPress.DB.PreparedSQL
    ];
}
