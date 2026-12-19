<?php
/** Registro mínimo de buscas finalizadas. Sem teclas, formulários ou identificadores pessoais. */
defined('ABSPATH') || exit;

const AGCE_JOURNEY_COOKIE = 'agce_journey';
const AGCE_JOURNEY_TABLE_VERSION = '1';

function agce_journey_install(): void
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'agce_journey';
    $charset = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE $table (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        day date NOT NULL,
        created_at datetime NOT NULL,
        event_type varchar(32) NOT NULL,
        event_key char(64) NOT NULL,
        session_hash char(64) NOT NULL,
        query_text varchar(80) NOT NULL,
        result_count int unsigned NOT NULL DEFAULT 0,
        PRIMARY KEY  (id),
        UNIQUE KEY event_key (event_key),
        KEY day_type (day,event_type),
        KEY session_hash (session_hash)
    ) $charset;");
    update_option('agce_journey_db', AGCE_JOURNEY_TABLE_VERSION, false);
}

add_action('init', static function (): void {
    if (get_option('agce_journey_db') !== AGCE_JOURNEY_TABLE_VERSION) agce_journey_install();
    if (!wp_next_scheduled('agce_journey_cleanup')) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'agce_journey_cleanup');
}, 6);

function agce_journey_query(mixed $raw): string
{
    if (!is_string($raw) || strlen($raw) > 240 || !mb_check_encoding($raw, 'UTF-8')
        || preg_match('/@|https?:|www\.|\d{4,}|[<>]|\b(?:cpf|cnpj|senha|password|email|telefone|endereço|endereco)\b/iu', $raw)) return '';
    $query = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', sanitize_text_field($raw))));
    $query = agce_journey_normalize($query);
    return mb_strlen($query) >= 2 && mb_strlen($query) <= 80 ? $query : '';
}

/** Palavras reais do catálogo (títulos, categorias, tags, marcas), sem acento. Protege marcas, modelos, siglas e invariáveis. */
function agce_journey_vocabulary(): array
{
    $cached = get_transient('agce_journey_vocab');
    if (is_array($cached)) return $cached;
    global $wpdb;
    $texts = (array) $wpdb->get_col("SELECT post_title FROM {$wpdb->posts} WHERE post_type IN ('product','product_variation') AND post_status='publish'");
    foreach (['product_cat', 'product_tag', 'product_brand', 'pa_marca', 'pa_cor', 'pa_tamanho'] as $tax) {
        if (!taxonomy_exists($tax)) continue;
        $names = get_terms(['taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'names']);
        if (is_array($names)) $texts = array_merge($texts, $names);
    }
    $vocab = [];
    foreach ($texts as $t) {
        $t = mb_strtolower((string) $t);
        $t = function_exists('remove_accents') ? remove_accents($t) : $t;
        foreach (preg_split('/[^a-z0-9]+/', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) $vocab[$w] = true;
    }
    foreach (['tenis', 'jeans', 'shorts', 'onibus', 'pires'] as $w) $vocab[$w] = true;
    set_transient('agce_journey_vocab', $vocab, DAY_IN_SECONDS);
    return $vocab;
}

/** Normaliza a busca: sem acento; plural só vira singular quando o singular existe no catálogo e a forma digitada não. */
function agce_journey_normalize(string $query, ?array $vocab = null): string
{
    $folded = function_exists('remove_accents') ? remove_accents($query) : $query;
    $vocab ??= agce_journey_vocabulary();
    $synonyms = (array) apply_filters('agce_search_synonyms', []);
    $words = array_map(static function (string $w) use ($vocab, $synonyms): string {
        if (!isset($vocab[$w]) && mb_strlen($w) > 3) {
            $candidates = [];
            if (preg_match('/[rzl]es$/', $w)) $candidates[] = mb_substr($w, 0, -2);
            if (preg_match('/ns$/', $w)) $candidates[] = mb_substr($w, 0, -2) . 'm';
            if (str_ends_with($w, 's')) $candidates[] = mb_substr($w, 0, -1);
            foreach ($candidates as $c) if (isset($vocab[$c])) { $w = $c; break; }
        }
        return $synonyms[$w] ?? $w;
    }, preg_split('/\s+/u', $folded, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    return implode(' ', $words);
}

function agce_journey_allowed(): bool
{
    return function_exists('agco_enabled') && agco_enabled() && agce_consent_allows('analytics');
}

function agce_journey_session(): string
{
    $raw = (string) ($_COOKIE[AGCE_JOURNEY_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{32}$/D', $raw)) {
        if (headers_sent()) return '';
        $raw = bin2hex(random_bytes(16));
        setcookie(AGCE_JOURNEY_COOKIE, $raw, ['expires'=>time()+30*DAY_IN_SECONDS, 'path'=>'/', 'secure'=>is_ssl(), 'httponly'=>true, 'samesite'=>'Lax']);
        $_COOKIE[AGCE_JOURNEY_COOKIE] = $raw;
    }
    return hash_hmac('sha256', $raw, wp_salt('auth'));
}

function agce_journey_record_search(string $query, int $result_count): bool
{
    if (!agce_journey_allowed()) return false;
    $query = agce_journey_query($query);
    if ($query === '') return false;
    $session = agce_journey_session();
    if ($session === '' || !agce_journey_within_cap($session)) return false;
    global $wpdb;
    $key = hash_hmac('sha256', $session.'|search|'.$query.'|'.intdiv(time(), 10), wp_salt('nonce'));
    $device = function_exists('agce_ja_ready') && agce_ja_ready();
    $inserted = $device ? $wpdb->query($wpdb->prepare(
        'INSERT IGNORE INTO '.$wpdb->prefix.'agce_journey (day,created_at,event_type,event_key,session_hash,query_text,result_count,device) VALUES (%s,%s,%s,%s,%s,%s,%d,%s)',
        wp_date('Y-m-d'), gmdate('Y-m-d H:i:s'), 'search', $key, $session, $query, max(0, $result_count), wp_is_mobile() ? 'm' : 'd'
    )) : $wpdb->query($wpdb->prepare(
        'INSERT IGNORE INTO '.$wpdb->prefix.'agce_journey (day,created_at,event_type,event_key,session_hash,query_text,result_count) VALUES (%s,%s,%s,%s,%s,%s,%d)',
        wp_date('Y-m-d'), gmdate('Y-m-d H:i:s'), 'search', $key, $session, $query, max(0, $result_count)
    ));
    return $inserted === 1;
}

add_action('wp', static function (): void {
    if (is_admin() || current_user_can('manage_woocommerce') || !is_search() || !agce_journey_allowed()) return;
    global $wp_query;
    if (!$wp_query instanceof WP_Query || !$wp_query->is_main_query()) return;
    $type = $wp_query->get('post_type');
    if ($type !== 'product' && $type !== ['product']) return;
    agce_journey_record_search((string) get_search_query(false), (int) $wp_query->found_posts);
});

add_action('agce_journey_cleanup', static function (): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE FROM '.$wpdb->prefix.'agce_journey WHERE created_at < %s', gmdate('Y-m-d H:i:s', time()-90*DAY_IN_SECONDS)));
});

add_action('rest_api_init', static function (): void {
    register_rest_route('agce/v1', '/journey/searches', [
        'methods'=>'GET', 'permission_callback'=>static fn()=>current_user_can('manage_woocommerce'),
        'args'=>['from'=>['type'=>'string','required'=>true], 'days'=>['type'=>'integer','default'=>7,'minimum'=>1,'maximum'=>30], 'page'=>['type'=>'integer','default'=>1,'minimum'=>1,'maximum'=>50]],
        'callback'=>static function (WP_REST_Request $r) {
            $zone = new DateTimeZone('America/Sao_Paulo');
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$r['from'], $zone);
            if (!$date || $date->format('Y-m-d') !== $r['from']) return new WP_Error('agce_journey_date','Data inválida.',['status'=>422]);
            $until = $date->modify('+'.(int)$r['days'].' days')->format('Y-m-d');
            $offset = ((int)$r['page']-1)*50;
            global $wpdb;
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT query_text AS query, COUNT(*) AS searches, SUM(result_count=0) AS zero_results, ROUND(AVG(result_count),1) AS average_results FROM '.$wpdb->prefix.'agce_journey WHERE day >= %s AND day < %s AND event_type=%s GROUP BY query_text ORDER BY searches DESC, query_text ASC LIMIT 50 OFFSET %d',
                $r['from'], $until, 'search', $offset), ARRAY_A);
            return ['schema'=>1,'from'=>$r['from'],'days'=>(int)$r['days'],'page'=>(int)$r['page'],'items'=>$rows];
        },
    ]);
    register_rest_route('agce/v1', '/journey/delete', [
        'methods'=>'POST', 'permission_callback'=>'__return_true',
        'callback'=>static function (): array {
            $raw = (string) ($_COOKIE[AGCE_JOURNEY_COOKIE] ?? '');
            if (preg_match('/^[a-f0-9]{32}$/D', $raw)) {
                global $wpdb;
                $hash = hash_hmac('sha256', $raw, wp_salt('auth'));
                $wpdb->delete($wpdb->prefix.'agce_journey', ['session_hash'=>$hash], ['%s']);
            }
            setcookie(AGCE_JOURNEY_COOKIE, '', ['expires'=>time()-DAY_IN_SECONDS, 'path'=>'/', 'secure'=>is_ssl(), 'httponly'=>true, 'samesite'=>'Lax']);
            unset($_COOKIE[AGCE_JOURNEY_COOKIE]);
            return ['ok'=>true];
        },
    ]);
});

/** MUNDO-185: registro de eventos aceitos, com versão de esquema por tipo. Tipo fora do registro nunca é gravado. */
const AGCE_EVENT_REGISTRY = ['search' => 1, 'click' => 1, 'cart' => 1, 'order' => 1, 'paid' => 1];
function agce_event_known(string $type): bool { return isset(AGCE_EVENT_REGISTRY[$type]); }

/** MUNDO-185: fila limitada — no máximo N eventos por sessão pseudônima por hora (padrão 120, filtrável). */
function agce_journey_within_cap(string $session): bool
{
    global $wpdb;
    $cap = (int) apply_filters('agce_journey_session_hourly_cap', 120);
    $n = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . $wpdb->prefix . 'agce_journey WHERE session_hash=%s AND created_at > %s', $session, gmdate('Y-m-d H:i:s', time() - HOUR_IN_SECONDS)));
    return $n < $cap;
}

/** MUNDO-188: apaga os dados pseudônimos de uma sessão (revogação do consentimento e pedido de exclusão). */
function agce_journey_purge_session(string $raw_cookie): int
{
    global $wpdb;
    if (!preg_match('/^[a-f0-9]{32}$/D', $raw_cookie)) return 0;
    $h = hash_hmac('sha256', $raw_cookie, wp_salt('auth'));
    return (int) $wpdb->query($wpdb->prepare('DELETE FROM ' . $wpdb->prefix . 'agce_journey WHERE session_hash=%s', $h));
}
// Consentimento revogado: o próximo carregamento apaga o que a sessão já deixou e remove o cookie de sessão.
add_action('init', static function (): void {
    if (is_admin() || empty($_COOKIE[AGCE_JOURNEY_COOKIE]) || !function_exists('agco_enabled') || !agco_enabled() || agce_consent_allows('analytics')) return;
    agce_journey_purge_session((string) $_COOKIE[AGCE_JOURNEY_COOKIE]);
    if (!headers_sent()) setcookie(AGCE_JOURNEY_COOKIE, '', ['expires' => time() - DAY_IN_SECONDS, 'path' => '/']);
    unset($_COOKIE[AGCE_JOURNEY_COOKIE]);
}, 20);
// Exclusão a pedido (WordPress Privacy): os dados são pseudônimos e não ligados a e-mail; o cookie da sessão é o único vínculo.
add_filter('wp_privacy_personal_data_erasers', static function (array $e): array {
    $e['agce-journey'] = ['eraser_friendly_name' => 'Conversion Engine (jornada pseudônima)', 'callback' => static fn() => ['items_removed' => false, 'items_retained' => false, 'messages' => ['Dados de jornada são pseudônimos e sem e-mail; expiram em 90 dias ou ao revogar o consentimento no navegador.'], 'done' => true]];
    return $e;
});
