<?php
/**
 * MUNDO-179/180/181: busca → carrinho → pedido → pagamento confirmado, e demanda não atendida.
 * Estende a tabela agce_journey (mesmo consentimento, sessão pseudônima, retenção de 90 dias). Atribuição é
 * "última busca da mesma sessão até 30 min antes"; é associação observada, não causalidade.
 */
defined('ABSPATH') || exit;

const AGCE_JA_DB = '2';
const AGCE_JA_WINDOW = 1800;

add_action('init', static function (): void {
    if (get_option('agce_journey_attr_db') === AGCE_JA_DB || get_option('agce_journey_db') !== '1') return;
    global $wpdb;
    $t = $wpdb->prefix . 'agce_journey';
    $cols = (array) $wpdb->get_col("SHOW COLUMNS FROM $t", 0);
    if (!in_array('device', $cols, true) && in_array('product_id', $cols, true)) $wpdb->query("ALTER TABLE $t ADD COLUMN device char(1) NOT NULL DEFAULT ''");
    if (!in_array('product_id', $cols, true)) $wpdb->query("ALTER TABLE $t ADD COLUMN product_id bigint unsigned NOT NULL DEFAULT 0, ADD COLUMN order_id bigint unsigned NOT NULL DEFAULT 0, ADD COLUMN attributed_query varchar(80) NOT NULL DEFAULT '', ADD COLUMN device char(1) NOT NULL DEFAULT '', ADD KEY order_id (order_id)");
    update_option('agce_journey_attr_db', AGCE_JA_DB, false);
}, 8);

function agce_ja_ready(): bool { return get_option('agce_journey_attr_db') === AGCE_JA_DB; }

function agce_ja_last_query(string $session): string
{
    global $wpdb;
    return (string) $wpdb->get_var($wpdb->prepare(
        'SELECT query_text FROM ' . $wpdb->prefix . "agce_journey WHERE session_hash=%s AND event_type='search' AND created_at >= %s ORDER BY id DESC LIMIT 1",
        $session, gmdate('Y-m-d H:i:s', time() - AGCE_JA_WINDOW)
    ));
}

/** Produto adicionado ao carrinho; só registra quando há busca recente na sessão. */
add_action('woocommerce_add_to_cart', static function ($key, $product_id): void {
    if (!agce_ja_ready() || !agce_journey_allowed() || is_admin() || current_user_can('manage_woocommerce')) return;
    $session = agce_journey_session(); if ($session === '' || !agce_journey_within_cap($session)) return;
    if ($session === '') return;
    $q = agce_ja_last_query($session);
    if ($q === '') return;
    global $wpdb;
    $k = hash_hmac('sha256', $session . '|cart|' . (int) $product_id . '|' . intdiv(time(), 60), wp_salt('nonce'));
    $wpdb->query($wpdb->prepare(
        'INSERT IGNORE INTO ' . $wpdb->prefix . 'agce_journey (day,created_at,event_type,event_key,session_hash,query_text,result_count,product_id,attributed_query) VALUES (%s,%s,%s,%s,%s,%s,0,%d,%s)',
        wp_date('Y-m-d'), gmdate('Y-m-d H:i:s'), 'cart', $k, $session, $q, (int) $product_id, $q
    ));
}, 20, 2);

/** Pedido criado: liga as buscas com carrinho recente a este pedido (uma linha por busca e pedido). */
function agce_ja_order($order): void
{
    $order = is_object($order) ? $order : wc_get_order($order);
    if (!$order || !agce_ja_ready() || !agce_journey_allowed()) return;
    $raw = (string) ($_COOKIE[AGCE_JOURNEY_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/D', $raw)) return;
    $session = hash_hmac('sha256', $raw, wp_salt('auth'));
    global $wpdb;
    $t = $wpdb->prefix . 'agce_journey';
    $items = [];
    foreach ($order->get_items() as $it) $items[(int) $it->get_product_id()] = true;
    if (!$items) return;
    $rows = (array) $wpdb->get_results($wpdb->prepare("SELECT DISTINCT attributed_query, product_id FROM $t WHERE session_hash=%s AND event_type='cart' AND created_at >= %s", $session, gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS)), ARRAY_A);
    $seen = [];
    foreach ($rows as $r) {
        if (!isset($items[(int) $r['product_id']]) || isset($seen[$r['attributed_query']])) continue; // só se o produto buscado/adicionado está no pedido
        $seen[$r['attributed_query']] = true;
        $k = hash_hmac('sha256', $session . '|order|' . $order->get_id() . '|' . $r['attributed_query'], wp_salt('nonce'));
        $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . $t . ' (day,created_at,event_type,event_key,session_hash,query_text,result_count,order_id,attributed_query) VALUES (%s,%s,%s,%s,%s,%s,0,%d,%s)',
            wp_date('Y-m-d'), gmdate('Y-m-d H:i:s'), 'order', $k, $session, $r['attributed_query'], (int) $order->get_id(), $r['attributed_query']));
    }
}
add_action('woocommerce_checkout_order_processed', 'agce_ja_order', 40, 1);
add_action('woocommerce_store_api_checkout_order_processed', 'agce_ja_order', 40, 1);

/** Pagamento confirmado = prova verificada (mesma regra do checkout); status do pedido sozinho não conta. */
function agce_ja_paid($order): void
{
    $order = is_object($order) ? $order : wc_get_order($order);
    if (!$order || !agce_ja_ready()) return;
    global $wpdb;
    $wpdb->query($wpdb->prepare('UPDATE ' . $wpdb->prefix . "agce_journey SET event_type='paid' WHERE order_id=%d AND event_type='order'", (int) $order->get_id()));
}
add_action('agme_order_paid', 'agce_ja_paid', 40, 1);
add_action('woocommerce_payment_complete', static function ($id): void { if (!function_exists('agme_record_order')) agce_ja_paid($id); }, 40, 1);

/** Janela em datas locais da loja, semiaberta [since, until): períodos consecutivos não se sobrepõem. */
function agce_ja_range(int $days, int $offset_days = 0): array
{
    $until = (new DateTimeImmutable('today', wp_timezone()))->modify((1 - $offset_days) . ' days');
    return ['since' => $until->modify(-$days . ' days')->format('Y-m-d'), 'until_exclusive' => $until->format('Y-m-d'), 'timezone' => wp_timezone_string()];
}

/**
 * Resumo da jornada (associação por sessão). `queries` e `unmet` são listas limitadas;
 * `totals` é calculado sobre todo o período, independente desses limites.
 */
function agce_ja_report(int $days = 30, int $limit = 100, string $device = '', int $offset_days = 0): array
{
    global $wpdb;
    $t = $wpdb->prefix . 'agce_journey';
    $range = agce_ja_range($days, $offset_days);
    $dev = in_array($device, ['m', 'd'], true) ? $wpdb->prepare(' AND device=%s', $device) : '';
    $where = $wpdb->prepare('day >= %s AND day < %s', $range['since'], $range['until_exclusive']) . $dev;
    $columns = "query_text, SUM(event_type='search') searches, SUM(event_type='search' AND result_count=0) zero, COUNT(DISTINCT CASE WHEN event_type='search' THEN session_hash END) sessions,
                SUM(event_type='cart') carts, COUNT(DISTINCT CASE WHEN event_type='click' THEN CONCAT(session_hash,'|',product_id) END) clicks, COUNT(DISTINCT CASE WHEN event_type IN ('order','paid') THEN order_id END) orders, COUNT(DISTINCT CASE WHEN event_type='paid' THEN order_id END) paid";
    $grouped = "SELECT $columns FROM $t WHERE $where GROUP BY query_text HAVING searches > 0";
    $rows = (array) $wpdb->get_results($grouped . $wpdb->prepare(' ORDER BY searches DESC, query_text LIMIT %d', $limit), ARRAY_A);
    $unmet = (array) $wpdb->get_results("SELECT * FROM ($grouped) g WHERE zero = searches ORDER BY searches DESC, query_text LIMIT 25", ARRAY_A);
    $sum = (array) $wpdb->get_row("SELECT COUNT(*) terms, SUM(searches) searches, SUM(zero) zero, SUM(zero = searches) unmet_terms, SUM(clicks) clicks FROM ($grouped) g", ARRAY_A);
    // Carrinhos e pedidos contados uma vez no total, mesmo quando um pedido é ligado a mais de um termo.
    $events = (array) $wpdb->get_row("SELECT SUM(event_type='cart') carts, COUNT(DISTINCT CASE WHEN event_type IN ('order','paid') THEN order_id END) orders, COUNT(DISTINCT CASE WHEN event_type='paid' THEN order_id END) paid FROM $t WHERE $where", ARRAY_A);
    $sessions = (array) $wpdb->get_row("SELECT COUNT(*) searched, SUM(c > 0) carted, SUM(p > 0) bought FROM (SELECT session_hash, SUM(event_type='search') s, SUM(event_type='cart') c, SUM(event_type='paid') p FROM $t WHERE $where GROUP BY session_hash HAVING s > 0) x", ARRAY_A);
    $revenue = 0.0;
    foreach ((array) $wpdb->get_results("SELECT DISTINCT order_id FROM $t WHERE $where AND event_type='paid'", ARRAY_A) as $paid) {
        $order = function_exists('wc_get_order') ? wc_get_order((int) $paid['order_id']) : null;
        if ($order) $revenue += max(0, (float) $order->get_total() - (float) $order->get_total_refunded());
    }
    $first = (string) $wpdb->get_var("SELECT MIN(day) FROM $t");
    $totals = array_map('intval', $sum + $events + $sessions) + ['revenue' => round($revenue, 2)];
    return ['schema' => 2, 'days' => $days, 'range' => $range, 'tracked_since' => $first, 'total_searches' => $totals['searches'], 'totals' => $totals, 'queries' => $rows, 'unmet' => $unmet,
        'basis' => 'Consentimento de análises; sessão pseudônima; atribuição = última busca até 30 min antes do carrinho. Associação, não causalidade.'];
}
add_action('rest_api_init', static function (): void {
    register_rest_route('agce/v1', '/journey/report', ['methods' => 'GET', 'permission_callback' => static fn() => current_user_can('manage_woocommerce'),
        'args' => ['days' => ['type' => 'integer', 'default' => 30, 'minimum' => 1, 'maximum' => 90]], 'callback' => static fn(WP_REST_Request $r) => agce_ja_report((int) $r['days'])]);
});

/**
 * Clique em resultado de busca (página de resultados ou sugestão do autocomplete). Só com consentimento e sessão;
 * clique de sugestão registra também a busca (o visitante escolheu um resultado; contagem mínima 1, não é total de sugestões).
 */
add_action('rest_api_init', static function (): void {
    register_rest_route('agce/v1', '/journey/click', ['methods' => 'POST', 'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $r) {
            if (!agce_ja_ready() || !agce_journey_allowed() || is_user_logged_in() && current_user_can('manage_woocommerce')) return new WP_REST_Response(['ok' => false], 202);
            $q = agce_journey_query($r->get_param('q'));
            $url = (string) $r->get_param('url');
            $src = $r->get_param('src') === 'suggest' ? 'suggest' : 'results';
            $host = wp_parse_url(home_url(), PHP_URL_HOST);
            if ($q === '' || wp_parse_url($url, PHP_URL_HOST) !== $host) return new WP_REST_Response(['ok' => false], 202);
            $pid = (int) url_to_postid($url);
            if (!$pid || get_post_type($pid) !== 'product' || get_post_status($pid) !== 'publish') return new WP_REST_Response(['ok' => false], 202);
            $session = agce_journey_session(); if ($session === '' || !agce_journey_within_cap($session)) return new WP_REST_Response(['ok' => false], 202);
            if ($session === '') return new WP_REST_Response(['ok' => false], 202);
            if ($src === 'suggest') agce_journey_record_search($q, 1);
            elseif (agce_ja_last_query($session) !== $q) return new WP_REST_Response(['ok' => false], 202);
            global $wpdb;
            $k = hash_hmac('sha256', $session . '|click|' . $pid . '|' . $q . '|' . intdiv(time(), 60), wp_salt('nonce'));
            $wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . $wpdb->prefix . 'agce_journey (day,created_at,event_type,event_key,session_hash,query_text,result_count,product_id,attributed_query,device) VALUES (%s,%s,%s,%s,%s,%s,0,%d,%s,%s)',
                wp_date('Y-m-d'), gmdate('Y-m-d H:i:s'), 'click', $k, $session, $q, $pid, $q, wp_is_mobile() ? 'm' : 'd'));
            return new WP_REST_Response(['ok' => true], 202);
        }]);
});

add_action('wp_enqueue_scripts', static function (): void {
    if (is_admin() || !agce_ja_ready()) return;   // sem checagem de consentimento: a página pode vir do cache público; o REST recusa sem consentimento
    wp_enqueue_script('agce-search-click', AGCE_URL . 'assets/search-click.js', [], AGCE_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
    wp_localize_script('agce-search-click', 'agceSearch', ['click' => esc_url_raw(rest_url('agce/v1/journey/click')), 'q' => is_search() ? get_search_query(false) : '']);
});
