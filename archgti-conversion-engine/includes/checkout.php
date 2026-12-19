<?php
/**
 * MUNDO-222: tentativas de checkout (abandono, tempo, atrito observado).
 * Reaproveita o consentimento de analytics e a tabela de jornada; não coleta conteúdo de formulário,
 * teclas, endereços, documentos, cartões nem payloads de gateway. Módulo desligado por padrão
 * (filtro agce_checkout_enabled, ligado pelo registro de módulos do ArchPanel).
 */
defined('ABSPATH') || exit;

const AGCE_CK_COOKIE = 'agce_ck';
const AGCE_CK_DB = '2';
const AGCE_CK_STEPS = ['contact', 'shipping', 'billing', 'payment'];
/** Categorias fixas de atrito OBSERVADO (nunca texto livre). */
const AGCE_CK_FRICTION = ['validation_required', 'validation_invalid', 'coupon_rejected', 'shipping_validation', 'shipping_cost_changed', 'payment_error', 'stock_check_failed', 'slow_response', 'validation_failed', 'repeated_validation'];
/** Motivos declarados voluntariamente (opcional, nunca obrigatório). */
const AGCE_CK_REASONS = ['shipping_cost', 'delivery_time', 'payment_option', 'just_looking', 'price', 'technical_problem', 'other'];

function agce_ck_enabled(): bool { return (bool) apply_filters('agce_checkout_enabled', false); }
function agce_ck_inactive_minutes(): int { return max(5, min(240, (int) apply_filters('agce_checkout_inactive_minutes', 30))); }
function agce_ck_attribution_hours(): int { return max(1, min(168, (int) apply_filters('agce_checkout_attribution_hours', 24))); }

function agce_ck_install(): void
{
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = $wpdb->prefix . 'agce_checkout';
    dbDelta("CREATE TABLE $table (
        id bigint unsigned NOT NULL AUTO_INCREMENT,
        attempt char(64) NOT NULL,
        started_at datetime NOT NULL,
        last_seen_at datetime NOT NULL,
        last_active_at datetime NOT NULL,
        last_step varchar(16) NOT NULL DEFAULT '',
        steps text NULL,
        active_ms int unsigned NOT NULL DEFAULT 0,
        device varchar(8) NOT NULL DEFAULT '',
        channel varchar(32) NOT NULL DEFAULT '',
        cart_cents bigint unsigned NOT NULL DEFAULT 0,
        items smallint unsigned NOT NULL DEFAULT 0,
        ship_method varchar(32) NOT NULL DEFAULT '',
        pay_method varchar(32) NOT NULL DEFAULT '',
        ship_cents bigint unsigned NULL,
        friction text NULL,
        reason varchar(24) NOT NULL DEFAULT '',
        beats text NULL,
        order_id bigint unsigned NOT NULL DEFAULT 0,
        outcome varchar(16) NOT NULL DEFAULT '',
        outcome_at datetime NULL,
        resumed_at datetime NULL,
        resume_count smallint unsigned NOT NULL DEFAULT 0,
        user_id bigint unsigned NOT NULL DEFAULT 0,
        recovered_at datetime NULL,
        recovery_flow varchar(16) NOT NULL DEFAULT '',
        PRIMARY KEY  (id),
        UNIQUE KEY attempt (attempt),
        KEY started (started_at),
        KEY order_id (order_id),
        KEY user_id (user_id)
    ) " . $wpdb->get_charset_collate() . ';');
    update_option('agce_checkout_db', AGCE_CK_DB, false);
}

add_action('init', static function (): void {
    if (!agce_ck_enabled()) return;
    if (get_option('agce_checkout_db') !== AGCE_CK_DB) agce_ck_install();
    if (!wp_next_scheduled('agce_checkout_cleanup')) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'agce_checkout_cleanup');
}, 7);

add_action('agce_checkout_cleanup', static function (): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare('DELETE FROM ' . $wpdb->prefix . 'agce_checkout WHERE started_at < %s', gmdate('Y-m-d H:i:s', time() - (int) apply_filters('agce_checkout_retention_days', 90) * DAY_IN_SECONDS)));
});

/** Tráfego que não representa cliente: equipe, robôs identificáveis e filtro para laboratório. */
function agce_ck_excluded(): bool
{
    if (is_admin() && !wp_doing_ajax()) return true;
    if (current_user_can('manage_woocommerce')) return true;
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|monitor|uptime/i', $ua)) return true;
    return (bool) apply_filters('agce_checkout_is_test', false);
}

function agce_ck_allowed(): bool
{
    return agce_ck_enabled() && function_exists('agco_enabled') && agco_enabled() && agce_consent_allows('analytics') && !agce_ck_excluded();
}

function agce_ck_hash(string $raw): string { return hash_hmac('sha256', $raw, wp_salt('auth')); }

/** Cookie da tentativa. $create só no carregamento do checkout (nunca em beacons). */
function agce_ck_cookie(bool $create): string
{
    $raw = (string) ($_COOKIE[AGCE_CK_COOKIE] ?? '');
    if (preg_match('/^[a-f0-9]{32}$/D', $raw)) return $raw;
    if (!$create || headers_sent()) return '';
    $raw = bin2hex(random_bytes(16));
    setcookie(AGCE_CK_COOKIE, $raw, ['expires' => time() + DAY_IN_SECONDS * 2, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE[AGCE_CK_COOKIE] = $raw;
    return $raw;
}

function agce_ck_clear_cookie(): void
{
    if (!headers_sent()) setcookie(AGCE_CK_COOKIE, '', ['expires' => time() - DAY_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
    unset($_COOKIE[AGCE_CK_COOKIE]);
}

function agce_ck_row(string $attempt_hash): ?array
{
    global $wpdb;
    $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'agce_checkout WHERE attempt=%s', $attempt_hash), ARRAY_A);
    return $row ?: null;
}

function agce_ck_channel(): string
{
    $src = '';
    if (!empty($_COOKIE['sbjs_current']) && preg_match('/src=([^|]+)/', (string) wp_unslash($_COOKIE['sbjs_current']), $m)) $src = strtolower(rawurldecode($m[1]));
    if ($src === '' && !empty($_SERVER['HTTP_REFERER'])) {
        $host = (string) wp_parse_url((string) wp_unslash($_SERVER['HTTP_REFERER']), PHP_URL_HOST);
        $src = $host === '' || $host === wp_parse_url(home_url(), PHP_URL_HOST) ? '(direct)' : $host;
    }
    $src = preg_replace('/[^a-z0-9_.()-]/', '', $src);
    return substr($src ?: '(direct)', 0, 32);
}

/** Cria ou retoma a tentativa. Retorna o hash da tentativa ou ''. */
function agce_ck_touch(bool $create): string
{
    if (!agce_ck_allowed()) return '';
    $raw = agce_ck_cookie($create);
    if ($raw === '') return '';
    global $wpdb;
    $hash = agce_ck_hash($raw);
    $now = gmdate('Y-m-d H:i:s');
    $row = agce_ck_row($hash);
    if (!$row) {
        if (!$create) return '';
        $wpdb->query($wpdb->prepare(
            'INSERT IGNORE INTO ' . $wpdb->prefix . 'agce_checkout (attempt,started_at,last_seen_at,last_active_at,device,channel,user_id) VALUES (%s,%s,%s,%s,%s,%s,%d)',
            $hash, $now, $now, $now, wp_is_mobile() ? 'mobile' : 'desktop', agce_ck_channel(), (int) get_current_user_id()
        ));
        return $hash;
    }
    // Retorno depois da janela de inatividade, sem pedido: retomada (conta uma vez por intervalo).
    // Atômico: a condição de inatividade e o novo last_seen_at mudam na mesma instrução, então só um worker conta a retomada.
    $t = $wpdb->prefix . 'agce_checkout';
    $idle_before = gmdate('Y-m-d H:i:s', time() - agce_ck_inactive_minutes() * 60);
    $resumed = $wpdb->query($wpdb->prepare(
        "UPDATE $t SET resumed_at=%s, resume_count=resume_count+1, last_seen_at=%s WHERE id=%d AND outcome='' AND last_seen_at < %s",
        $now, $now, (int) $row['id'], $idle_before
    ));
    if (!$resumed) $wpdb->query($wpdb->prepare("UPDATE $t SET last_seen_at=GREATEST(last_seen_at,%s) WHERE id=%d", $now, (int) $row['id']));
    return $hash;
}

/** Lê e grava a tentativa sob trava de linha (InnoDB): $fn recebe a linha atual e devolve as colunas a gravar, ou null. */
function agce_ck_locked(int $id, callable $fn): bool
{
    global $wpdb;
    $t = $wpdb->prefix . 'agce_checkout';
    $wpdb->query('START TRANSACTION');
    $applied = false;
    try {
        // Timeout de trava ou erro: get_row devolve null, nada é gravado e o chamador pode tentar de novo.
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d FOR UPDATE", $id), ARRAY_A);
        $set = $row ? $fn($row) : null;
        if (is_array($set) && $set) $applied = $wpdb->update($t, $set, ['id' => $id]) !== false;
        $wpdb->query($applied || !is_array($set) || !$set ? 'COMMIT' : 'ROLLBACK');
    } catch (\Throwable $e) {
        $wpdb->query('ROLLBACK');
        return false;
    }
    return $applied;
}

function agce_ck_friction(string $category, ?string $attempt = null): void
{
    if (!in_array($category, AGCE_CK_FRICTION, true)) return;
    $hash = $attempt ?? (agce_ck_allowed() ? agce_ck_hash(agce_ck_cookie(false)) : '');
    if ($hash === '' || !($row = agce_ck_row($hash))) return;
    agce_ck_locked((int) $row['id'], static function (array $cur) use ($category): array {
        $f = (array) json_decode((string) $cur['friction'], true);
        $f[$category] = min(99, (int) ($f[$category] ?? 0) + 1);
        return ['friction' => wp_json_encode($f)];
    });
}

/* ---- Entrada e atualizações do checkout (servidor, sem ler formulários) ---- */
add_action('template_redirect', static function (): void {
    if (!function_exists('is_checkout') || !is_checkout() || is_order_received_page() || is_wc_endpoint_url('order-pay')) return;
    if (!function_exists('WC') || !WC()->cart || WC()->cart->is_empty()) return;
    $hash = agce_ck_touch(true);
    if ($hash === '') return;
    agce_ck_snapshot($hash);
}, 5);

function agce_ck_snapshot(string $hash): void
{
    global $wpdb;
    $cart = WC()->cart;
    if (!$cart) return;
    $row = agce_ck_row($hash);
    if (!$row) return;
    $ship = $cart->needs_shipping() ? (int) round(((float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax()) * 100) : null;
    $chosen = (array) (WC()->session ? WC()->session->get('chosen_shipping_methods') : []);
    $method = isset($chosen[0]) ? preg_replace('/:.*/', '', (string) $chosen[0]) : '';
    $pay = WC()->session ? (string) WC()->session->get('chosen_payment_method') : '';
    $data = [
        'cart_cents' => (int) round((float) $cart->get_total('edit') * 100),
        'items' => min(999, (int) $cart->get_cart_contents_count()),
        'ship_method' => substr(preg_replace('/[^a-z0-9_-]/i', '', $method), 0, 32),
        'pay_method' => substr(preg_replace('/[^a-z0-9_-]/i', '', $pay), 0, 32),
        'ship_cents' => $ship,
    ];
    $wpdb->update($wpdb->prefix . 'agce_checkout', $data, ['id' => (int) $row['id']]);
    if ($ship !== null && $row['ship_cents'] !== null && $ship > (int) $row['ship_cents'] && (int) $row['ship_cents'] > 0) agce_ck_friction('shipping_cost_changed', $hash);
}

add_action('woocommerce_checkout_update_order_review', static function (): void {
    $hash = agce_ck_touch(false);
    if ($hash !== '') add_action('shutdown', static fn() => agce_ck_snapshot($hash));
});

add_filter('woocommerce_coupon_error', static function ($err, $code) {
    if (agce_ck_enabled() && is_checkout()) agce_ck_friction('coupon_rejected');
    return $err;
}, 10, 2);

add_action('woocommerce_after_checkout_validation', static function ($data, $errors): void {
    if (!agce_ck_enabled() || !$errors instanceof WP_Error || !$errors->has_errors()) return;
    $hash = agce_ck_touch(false);
    if ($hash === '') return;
    // A rendered fragment may be hidden or awaiting rates. Woo's shipping
    // error proves a rejected validation, never a carrier or coverage verdict.
    if (in_array('shipping', $errors->get_error_codes(), true)) agce_ck_friction('shipping_validation', $hash);
    $required = $invalid = false;
    foreach ($errors->get_error_codes() as $code) {
        if (str_contains((string) $code, 'required')) $required = true; else $invalid = true;
    }
    agce_ck_friction('validation_failed', $hash);
    if ($required) agce_ck_friction('validation_required', $hash);
    if ($invalid) agce_ck_friction('validation_invalid', $hash);
    $row = agce_ck_row($hash);
    if ($row && (int) ($row['order_id']) === 0) {
        $f = (array) json_decode((string) $row['friction'], true);
        if ((int) ($f['validation_failed'] ?? 0) >= 3) agce_ck_friction('repeated_validation', $hash);
    }
}, 10, 2);

/* ---- Pedido: vínculo, pagamento confirmado, falha, cancelamento ---- */
function agce_ck_link_order($order): void
{
    if (!agce_ck_allowed()) return;
    $order = is_object($order) ? $order : wc_get_order($order);
    if (!$order || !agce_ck_enabled()) return;
    $raw = agce_ck_cookie(false);
    if ($raw === '') return;
    $hash = agce_ck_hash($raw);
    $row = agce_ck_row($hash);
    if (!$row || $row['outcome'] !== '') return;
    global $wpdb;
    $linked = $wpdb->update($wpdb->prefix . 'agce_checkout', ['order_id' => (int) $order->get_id(), 'outcome' => 'order', 'outcome_at' => gmdate('Y-m-d H:i:s')], ['id' => (int) $row['id'], 'outcome' => '']);
    if (!$linked) return;
    $order->update_meta_data('_agce_checkout_attempt', $hash);
    $order->save_meta_data();
    agce_ck_clear_cookie(); // próxima visita ao checkout inicia nova tentativa
}
add_action('woocommerce_checkout_order_processed', 'agce_ck_link_order', 30, 1);
add_action('woocommerce_store_api_checkout_order_processed', 'agce_ck_link_order', 30, 1);

function agce_ck_outcome($order, string $outcome, ?string $friction = null): void
{
    $order = is_object($order) ? $order : wc_get_order($order);
    if (!$order || !agce_ck_enabled()) return;
    $hash = (string) $order->get_meta('_agce_checkout_attempt');
    if ($hash === '' || !($row = agce_ck_row($hash))) return;
    // Pagamento confirmado é terminal; nada o rebaixa e não conta duas vezes.
    if ($row['outcome'] === 'paid' || ($row['outcome'] === $outcome)) return;
    global $wpdb;
    $t = $wpdb->prefix . 'agce_checkout';
    // Transição condicional na própria instrução: 'paid' vence qualquer estado não pago; os demais só saem do estado lido.
    $changed = $outcome === 'paid'
        ? $wpdb->query($wpdb->prepare("UPDATE $t SET outcome=%s, outcome_at=%s WHERE id=%d AND outcome<>'paid'", $outcome, gmdate('Y-m-d H:i:s'), (int) $row['id']))
        : $wpdb->query($wpdb->prepare("UPDATE $t SET outcome=%s, outcome_at=%s WHERE id=%d AND outcome=%s", $outcome, gmdate('Y-m-d H:i:s'), (int) $row['id'], $row['outcome']));
    if (!$changed) return;
    if ($friction) agce_ck_friction($friction, $hash);
}
// Pagamento confirmado = prova verificada (Marketing Engine/Verificação de pagamento). "Processando" e "Concluído" não provam pagamento
// (o WooCommerce até grava a data de pagamento sozinho). Sem o Marketing Engine, vale o sinal do gateway woocommerce_payment_complete.
add_action('agme_order_paid', static fn($id) => agce_ck_outcome($id, 'paid'), 30, 1);
add_action('woocommerce_payment_complete', static function ($id): void {
    if (!function_exists('agme_record_order')) agce_ck_outcome($id, 'paid');
}, 30, 1);
add_action('woocommerce_order_status_failed', static fn($id) => agce_ck_outcome($id, 'failed', 'payment_error'), 30, 1);
add_action('woocommerce_order_status_cancelled', static fn($id) => agce_ck_outcome($id, 'cancelled'), 30, 1);


// Only a failed stock check is evidence of a stock issue.
add_action('template_redirect', static function (): void {
    if (!agce_ck_enabled() || !function_exists('is_checkout') || !is_checkout() || is_order_received_page() || !function_exists('WC') || !WC()->cart) return;
    if (WC()->cart->is_empty()) return;
    $hash = agce_ck_touch(false);
    if ($hash === '' || !($row = agce_ck_row($hash))) return;
    if (isset(((array) json_decode((string) $row['friction'], true))['stock_check_failed'])) return;
    if (is_wp_error(WC()->cart->check_cart_item_stock())) agce_ck_friction('stock_check_failed', $hash);
}, 1); // antes de o WooCommerce mandar o cliente de volta ao carrinho

/* ---- Link seguro de recuperação: token assinado e com validade; sem dado pessoal; sem desconto nem pagamento ---- */
function agce_ck_recovery_link(int $attempt_id, string $flow = 'checkout', int $days = 7): string
{
    if (!function_exists('wc_get_checkout_url')) return '';
    $exp = time() + max(1, min(30, $days)) * DAY_IN_SECONDS;
    $body = $attempt_id . '.' . $exp . '.' . substr(preg_replace('/[^a-z0-9]/', '', strtolower($flow)), 0, 16);
    $sig = substr(hash_hmac('sha256', 'agce_r|' . $body, wp_salt('auth')), 0, 32);
    return add_query_arg('agce_r', rtrim(strtr(base64_encode($body), '+/', '-_'), '=') . '.' . $sig, wc_get_checkout_url());
}

/** @return array{id:int,flow:string}|null */
function agce_ck_recovery_parse(string $token): ?array
{
    if (!preg_match('/^([A-Za-z0-9_-]{6,80})\.([a-f0-9]{32})$/D', $token, $m)) return null;
    $body = (string) base64_decode(strtr($m[1], '-_', '+/'), true);
    if (!hash_equals(substr(hash_hmac('sha256', 'agce_r|' . $body, wp_salt('auth')), 0, 32), $m[2])) return null;
    $p = explode('.', $body);
    if (count($p) !== 3 || (int) $p[1] < time()) return null;
    return ['id' => (int) $p[0], 'flow' => $p[2]];
}

add_action('template_redirect', static function (): void {
    if (!isset($_GET['agce_r']) || !agce_ck_enabled() || !function_exists('is_checkout') || !is_checkout()) return;
    $tok = agce_ck_recovery_parse((string) wp_unslash($_GET['agce_r']));
    $clean = remove_query_arg('agce_r');
    if ($tok && agce_ck_allowed()) {
        global $wpdb;
        $t = $wpdb->prefix . 'agce_checkout';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE id=%d", $tok['id']), ARRAY_A);
        // Já convertido ou removido: o link apenas abre o checkout, sem atribuir nada.
        if ($row && $row['outcome'] === '') {
            $cur = agce_ck_cookie(false);
            // A different cookie may represent a real earlier visit.
            $mine = $cur !== '' ? agce_ck_row(agce_ck_hash($cur)) : null;
            $raw = $cur !== '' && ($mine ?? null) && (int) $mine['id'] === (int) $row['id'] ? $cur : bin2hex(random_bytes(16));
            if ($raw !== $cur) {
                setcookie(AGCE_CK_COOKIE, $raw, ['expires' => time() + DAY_IN_SECONDS * 2, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
                $_COOKIE[AGCE_CK_COOKIE] = $raw;
            }
            $nowu = gmdate('Y-m-d H:i:s');
            $wpdb->query($wpdb->prepare(
                "UPDATE $t SET attempt=%s, last_seen_at=%s, resume_count=resume_count+IF(recovered_at IS NULL,1,0), recovery_flow=IF(recovery_flow='',%s,recovery_flow), recovered_at=COALESCE(recovered_at,%s) WHERE id=%d AND outcome=''",
                agce_ck_hash($raw), $nowu, $tok['flow'], $nowu, (int) $row['id']
            ));
        }
    }
    wp_safe_redirect($clean, 302);
    exit;
}, 1);

/* ---- Pergunta voluntária de motivo (cartão discreto, dispensável, nunca bloqueia o checkout) ---- */
function agce_ck_feedback_labels(): array
{
    return ['shipping_cost' => 'O frete ficou caro', 'delivery_time' => 'O prazo não serviu', 'payment_option' => 'Faltou uma forma de pagar', 'just_looking' => 'Estava só olhando', 'price' => 'O preço', 'technical_problem' => 'Deu problema no site', 'other' => 'Outro motivo'];
}

/* ---- Beacons: tempo visível e etapa, sem conteúdo ---- */
add_action('wp_enqueue_scripts', static function (): void {
    if (!agce_ck_enabled() || !function_exists('is_checkout') || !is_checkout() || is_order_received_page()) return;
    if (!agce_ck_allowed()) return;
    wp_enqueue_script('agce-checkout', AGCE_URL . 'assets/checkout.js', [], AGCE_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
    $ask = false;
    if (agce_ck_allowed() && ($raw = agce_ck_cookie(false)) !== '' && ($row = agce_ck_row(agce_ck_hash($raw)))) {
        $ask = $row['reason'] === '' && $row['outcome'] === '' && ((int) $row['resume_count'] > 0 || !empty($row['recovered_at']));
    }
    wp_localize_script('agce-checkout', 'agceCheckout', ['beat' => esc_url_raw(rest_url('agce/v1/checkout/beat')), 'steps' => AGCE_CK_STEPS,
        'reason' => esc_url_raw(rest_url('agce/v1/checkout/reason')), 'ask' => $ask, 'labels' => agce_ck_feedback_labels(), 'title' => 'Algo atrapalhou da última vez? (opcional)', 'close' => 'Agora não']);
});

add_action('rest_api_init', static function (): void {
    register_rest_route('agce/v1', '/checkout/beat', [
        'methods' => 'POST', 'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $r) {
            if (!agce_ck_allowed() || !($raw = agce_ck_cookie(false))) return ['ok' => false];
            $hash = agce_ck_hash($raw);
            if (!($row = agce_ck_row($hash)) || $row['outcome'] !== '') return ['ok' => false];
            $b = (array) $r->get_json_params();
            $id = preg_match('/^[a-z0-9]{8,24}$/D', (string) ($b['b'] ?? '')) ? (string) $b['b'] : '';
            $visible = max(0, min(120000, (int) ($b['v'] ?? 0)));
            $step = in_array($b['s'] ?? '', AGCE_CK_STEPS, true) ? (string) $b['s'] : '';
            if ($id === '' || agce_ck_touch(false) === '') return ['ok' => $id !== ''];
            $duplicate = false;
            $closed = false;
            // Deduplicação e acúmulo na mesma trava de linha: dois batimentos simultâneos nunca se perdem nem se contam duas vezes.
            $saved = agce_ck_locked((int) $row['id'], static function (array $cur) use ($id, $b, $step, $visible, &$duplicate, &$closed): ?array {
                if ($cur['outcome'] !== '') { $closed = true; return null; }
                $beats = array_filter(explode(',', (string) $cur['beats']));
                if (in_array($id, $beats, true)) { $duplicate = true; return null; }
                $beats[] = $id;
                $steps = (array) json_decode((string) $cur['steps'], true);
                if ($step !== '') {
                    $steps[$step] = ['ms' => (int) ($steps[$step]['ms'] ?? 0) + $visible, 'first' => $steps[$step]['first'] ?? gmdate('Y-m-d H:i:s')];
                }
                $set = ['steps' => wp_json_encode($steps), 'active_ms' => (int) $cur['active_ms'] + $visible, 'beats' => implode(',', array_slice($beats, -24)), 'last_step' => $step ?: $cur['last_step']];
                if (!empty($b['i'])) $set['last_active_at'] = gmdate('Y-m-d H:i:s');
                return $set;
            });
            if ($duplicate) return ['ok' => true, 'duplicate' => true];
            if (!$saved && !$closed) return ['ok' => false, 'retry' => true];
            if (!empty($b['slow'])) agce_ck_friction('slow_response', $hash);
            return ['ok' => true];
        },
    ]);
    register_rest_route('agce/v1', '/checkout/reason', [
        'methods' => 'POST', 'permission_callback' => '__return_true',
        'callback' => static function (WP_REST_Request $r) {
            $hash = agce_ck_touch(false);
            $reason = (string) ($r->get_json_params()['reason'] ?? '');
            if ($hash === '' || !in_array($reason, AGCE_CK_REASONS, true) || !($row = agce_ck_row($hash))) return ['ok' => false];
            global $wpdb;
            $wpdb->update($wpdb->prefix . 'agce_checkout', ['reason' => $reason], ['id' => (int) $row['id']]);
            return ['ok' => true];
        },
    ]);
    register_rest_route('agce/v1', '/checkout/summary', [
        'methods' => 'GET', 'permission_callback' => static fn() => current_user_can('manage_woocommerce'),
        'args' => ['days' => ['type' => 'integer', 'default' => 7, 'minimum' => 1, 'maximum' => 90]],
        'callback' => static fn(WP_REST_Request $r) => agce_ck_summary((int) $r['days']),
    ]);
});

/** Estado derivado: não há mutação; a mesma regra serve ao painel, ao CSV e ao Marketing. */
function agce_ck_status(array $row, ?int $now = null): string
{
    $now ??= time();
    switch ($row['outcome']) {
        case 'paid': return 'confirmed';
        case 'failed': return 'failed_payment';
        case 'cancelled': return 'cancelled';
        case 'order': return 'pending_payment';
    }
    $idle = $now - strtotime($row['last_seen_at'] . ' UTC');
    if ($idle <= agce_ck_inactive_minutes() * 60) return 'in_progress';
    if ($idle <= agce_ck_attribution_hours() * HOUR_IN_SECONDS) return 'exited';
    return 'abandoned';
}

function agce_ck_percentile(array $values, float $p): ?int
{
    if (!$values) return null;
    sort($values);
    return (int) $values[(int) max(0, min(count($values) - 1, ceil($p * count($values)) - 1))];
}

/** Filtros do painel: dispositivo, etapa onde parou, faixa de valor e categoria de atrito observado. */
function agce_ck_match(array $row, array $f): bool
{
    if (!empty($f['device']) && $row['device'] !== $f['device']) return false;
    if (!empty($f['step']) && $row['last_step'] !== $f['step']) return false;
    if (!empty($f['band'])) {
        $v = (int) $row['cart_cents'];
        $band = $v < 10000 ? 'lt100' : ($v < 25000 ? '100-250' : ($v < 50000 ? '250-500' : 'gt500'));
        if ($band !== $f['band']) return false;
    }
    if (!empty($f['friction'])) {
        $fr = (array) json_decode((string) $row['friction'], true);
        if (!isset($fr[$f['friction']])) return false;
    }
    return true;
}

/** Linhas pseudonimizadas para detalhe e CSV: sem usuário, e-mail, pedido ou qualquer dado de contato. */
function agce_ck_rows(int $days, array $f = [], int $limit = 200): array
{
    global $wpdb;
    $since = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
    $out = [];
    foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'agce_checkout WHERE started_at >= %s ORDER BY id DESC LIMIT 5000', $since), ARRAY_A) as $r) {
        if (!agce_ck_match($r, $f)) continue;
        $out[] = ['ref' => substr($r['attempt'], 0, 10), 'started' => $r['started_at'], 'status' => agce_ck_status($r), 'step' => $r['last_step'], 'device' => $r['device'], 'channel' => $r['channel'],
            'value_cents' => (int) $r['cart_cents'], 'active_s' => (int) round($r['active_ms'] / 1000), 'resumes' => (int) $r['resume_count'], 'friction' => (array) json_decode((string) $r['friction'], true), 'declared' => $r['reason'], 'logged_in' => (int) $r['user_id'] > 0];
        if (count($out) >= $limit) break;
    }
    return $out;
}

function agce_ck_summary(int $days, array $filters = []): array
{
    global $wpdb;
    if (get_option('agce_checkout_db') !== AGCE_CK_DB) agce_ck_install();
    $limit = 5000;
    $since = gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
    // Coorte: tentativas iniciadas na janela e já fora da janela de atribuição OU encerradas (denominador estável).
    $rows = (array) $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $wpdb->prefix . 'agce_checkout WHERE started_at >= %s ORDER BY id DESC LIMIT %d', $since, $limit + 1), ARRAY_A);
    $truncated = count($rows) > $limit;
    $rows = array_slice($rows, 0, $limit);
    $counts = ['in_progress' => 0, 'exited' => 0, 'abandoned' => 0, 'pending_payment' => 0, 'failed_payment' => 0, 'confirmed' => 0, 'cancelled' => 0];
    $elapsed = $active = $stepDwell = $stepReach = $friction = $reasons = $value = [];
    $abandonedValue = 0; $recoveredCount = 0; $recoveredValue = 0; $resumed = 0; $device = []; $channel = [];
    $rows = array_values(array_filter($rows, static fn($r) => agce_ck_match($r, $filters)));
    foreach ($rows as $row) {
        $st = agce_ck_status($row);
        $counts[$st]++;
        $cents = (int) $row['cart_cents'];
        $device[$row['device']] = ($device[$row['device']] ?? 0) + 1;
        $channel[$row['channel']] = ($channel[$row['channel']] ?? 0) + 1;
        if ((int) $row['resume_count'] > 0) $resumed++;
        $end = $row['outcome_at'] ?: $row['last_seen_at'];
        if (!in_array($st, ['in_progress'], true)) $elapsed[] = max(0, strtotime($end . ' UTC') - strtotime($row['started_at'] . ' UTC'));
        $active[] = (int) round($row['active_ms'] / 1000);
        foreach ((array) json_decode((string) $row['steps'], true) as $s => $d) {
            $stepReach[$s] = ($stepReach[$s] ?? 0) + 1;
            $stepDwell[$s][] = (int) round(($d['ms'] ?? 0) / 1000);
        }
        if (in_array($st, ['exited', 'abandoned'], true)) {
            $abandonedValue += $cents;
            foreach ((array) json_decode((string) $row['friction'], true) as $cat => $n) $friction[$cat] = ($friction[$cat] ?? 0) + 1;
            if ($row['reason'] !== '') $reasons[$row['reason']] = ($reasons[$row['reason']] ?? 0) + 1;
        }
        if ($st === 'confirmed' && !empty($row['recovered_at'])) { $recoveredCount++; $recoveredValue += $cents; }
    }
    $total = count($rows);
    $closed = $total - $counts['in_progress'] - $counts['exited']; // coorte decidida
    $abandoned = $counts['exited'] + $counts['abandoned'];
    $steps = [];
    foreach (AGCE_CK_STEPS as $s) {
        $steps[] = ['step' => $s, 'reached' => $stepReach[$s] ?? 0, 'median_s' => agce_ck_percentile($stepDwell[$s] ?? [], .5), 'p90_s' => agce_ck_percentile($stepDwell[$s] ?? [], .9)];
    }
    $rate = static fn(int $n, int $d): ?float => $d > 0 ? round($n / $d * 100, 1) : null;
    return [
        'schema' => 1, 'days' => $days, 'truncated' => $truncated, 'sample' => $total,
        'defaults' => ['inactive_minutes' => agce_ck_inactive_minutes(), 'attribution_hours' => agce_ck_attribution_hours()],
        'counts' => $counts,
        'rates' => [
            'abandonment' => $rate($abandoned, $total - $counts['in_progress']),
            'completion' => $rate($counts['confirmed'] + $counts['pending_payment'], $total - $counts['in_progress']),
            'confirmed_payment' => $rate($counts['confirmed'], $total - $counts['in_progress']),
            'payment_failure' => $rate($counts['failed_payment'], $counts['failed_payment'] + $counts['pending_payment'] + $counts['confirmed']),
        ],
        'time' => ['elapsed_median_s' => agce_ck_percentile($elapsed, .5), 'elapsed_p90_s' => agce_ck_percentile($elapsed, .9), 'active_median_s' => agce_ck_percentile($active, .5), 'active_p90_s' => agce_ck_percentile($active, .9)],
        'steps' => $steps,
        'observed_friction' => $friction, 'declared_reasons' => $reasons,
        'potential_abandoned_value_cents' => $abandonedValue,
        'resumed' => $resumed, 'recovered_confirmed' => ['count' => $recoveredCount, 'value_cents' => $recoveredValue, 'basis' => 'recovery_link_then_confirmed; not incremental'],
        'device' => $device, 'channel' => $channel,
        'coverage' => ['decided' => $closed, 'note' => 'Somente com consentimento de analytics; equipe e robôs excluídos.'],
    ];
}

/** Tentativas de clientes identificados (conta logada) para o Marketing: sem endereço nem telefone aqui. */
function agce_ck_recoverable(int $limit = 200): array
{
    global $wpdb;
    $min = gmdate('Y-m-d H:i:s', time() - agce_ck_attribution_hours() * HOUR_IN_SECONDS);
    $idle = gmdate('Y-m-d H:i:s', time() - agce_ck_inactive_minutes() * 60);
    return (array) $wpdb->get_results($wpdb->prepare(
        'SELECT id,attempt,user_id,cart_cents,items,last_step,friction,started_at,last_seen_at FROM ' . $wpdb->prefix . "agce_checkout WHERE outcome='' AND user_id>0 AND last_seen_at < %s AND last_seen_at >= %s ORDER BY last_seen_at DESC LIMIT %d",
        $idle, $min, $limit
    ), ARRAY_A);
}

/** Remove a tentativa do visitante junto com o apagamento já existente da jornada. */
add_action('rest_api_init', static function (): void {
    add_filter('rest_post_dispatch', static function ($result, $server, $request) {
        if ($request->get_route() === '/agce/v1/journey/delete') {
            $raw = (string) ($_COOKIE[AGCE_CK_COOKIE] ?? '');
            if (preg_match('/^[a-f0-9]{32}$/D', $raw)) {
                global $wpdb;
                $wpdb->delete($wpdb->prefix . 'agce_checkout', ['attempt' => agce_ck_hash($raw)], ['%s']);
            }
            agce_ck_clear_cookie();
        }
        return $result;
    }, 10, 3);
});
