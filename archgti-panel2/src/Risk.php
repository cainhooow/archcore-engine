<?php
/**
 * MUNDO-236 · risco comercial no checkout, em modo de observação por padrão.
 * Guarda só impressões HMAC de IP, e-mail, conta e sessão: nunca cartão, CVV nem credencial. Sinal é para revisão humana, não acusação de fraude.
 * Bloqueio automático e desafio só com o interruptor correspondente; restrição manual da equipe tem prazo, motivo e desfazer.
 */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class Risk {
    public const OPT = 'ap2_risk_policy', DB = 'ap2_risk_db';
    public const FLAGS = ['velocity_ip' => 'Muitas tentativas da mesma conexão', 'velocity_person' => 'Muitas tentativas do mesmo e-mail/conta', 'failed_streak' => 'Recusas em sequência', 'high_value' => 'Valor alto', 'store_wave' => 'Várias recusas na loja em pouco tempo'];
    private static int $row = 0;

    public static function on(): bool { return Modules::enabled('commercial-risk'); }
    public static function policy(): array {
        $p = get_option(self::OPT, []);
        return (is_array($p) ? $p : []) + ['window' => 15, 'attempts' => 5, 'failed' => 3, 'high' => 3000, 'cooldown' => 30, 'retention' => 90, 'enforce' => false, 'challenge' => false];
    }
    public static function events(): string { global $wpdb; return $wpdb->prefix . 'ap2_risk_events'; }
    public static function blocks(): string { global $wpdb; return $wpdb->prefix . 'ap2_risk_blocks'; }
    public static function install(): void {
        if (get_option(self::DB) === '1') return;
        global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php'; $c = $wpdb->get_charset_collate();
        dbDelta('CREATE TABLE ' . self::events() . " (\n  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n  ts BIGINT UNSIGNED NOT NULL,\n  kind VARCHAR(12) NOT NULL,\n  order_id BIGINT UNSIGNED NOT NULL DEFAULT 0,\n  k_ip CHAR(32) NOT NULL DEFAULT '',\n  k_mail CHAR(32) NOT NULL DEFAULT '',\n  k_user CHAR(32) NOT NULL DEFAULT '',\n  k_session CHAR(32) NOT NULL DEFAULT '',\n  net VARCHAR(45) NOT NULL DEFAULT '',\n  amount DECIMAL(12,2) NOT NULL DEFAULT 0,\n  flags VARCHAR(120) NOT NULL DEFAULT '',\n  review VARCHAR(8) NOT NULL DEFAULT '',\n  ms SMALLINT UNSIGNED NOT NULL DEFAULT 0,\n  PRIMARY KEY  (id),\n  KEY kip (k_ip, ts),\n  KEY kmail (k_mail, ts),\n  KEY kind_ts (kind, ts),\n  KEY oid (order_id)\n) $c;");
        dbDelta('CREATE TABLE ' . self::blocks() . " (\n  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,\n  k CHAR(32) NOT NULL,\n  reason VARCHAR(200) NOT NULL,\n  by_user BIGINT UNSIGNED NOT NULL,\n  created BIGINT UNSIGNED NOT NULL,\n  until_ts BIGINT UNSIGNED NOT NULL,\n  lifted_by BIGINT UNSIGNED NOT NULL DEFAULT 0,\n  PRIMARY KEY  (id),\n  KEY k (k, until_ts)\n) $c;");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', self::blocks()))) update_option(self::DB, '1', true);
    }

    public static function key(string $v): string { $v = strtolower(trim($v)); return $v === '' ? '' : substr(hash_hmac('sha256', $v, wp_salt('nonce')), 0, 32); }

    /** IP do cliente: cabeçalho do proxy só é aceito quando a conexão vem de um proxy confiável (Cloudflare por padrão). */
    public static function clientIp(): string {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? ''); $fwd = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($fwd === '' || !filter_var($fwd, FILTER_VALIDATE_IP)) return $remote;
        $trusted = (array) apply_filters('ap2_risk_trusted_proxies', ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32']);
        foreach ($trusted as $cidr) if (self::inCidr($remote, (string) $cidr)) return $fwd;
        return $remote;
    }
    public static function inCidr(string $ip, string $cidr): bool {
        [$net, $bits] = array_pad(explode('/', $cidr, 2), 2, null);
        $a = @inet_pton($ip); $b = @inet_pton((string) $net);
        if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
        $bits = $bits === null ? strlen($a) * 8 : (int) $bits; $full = intdiv($bits, 8); $rest = $bits % 8;
        if (substr($a, 0, $full) !== substr($b, 0, $full)) return false;
        return !$rest || (ord($a[$full]) >> (8 - $rest)) === (ord($b[$full]) >> (8 - $rest));
    }
    private static function net(string $ip): string { return str_contains($ip, ':') ? implode(':', array_slice(explode(':', $ip), 0, 3)) . '::/48' : preg_replace('/\.\d+$/', '.0/24', $ip); }

    private static function keys(string $email = '', int $user = 0): array {
        $s = function_exists('WC') && WC()->session ? (string) WC()->session->get_customer_id() : '';
        return ['k_ip' => self::key(self::clientIp()), 'k_mail' => self::key($email), 'k_user' => $user ? self::key('u' . $user) : '', 'k_session' => self::key($s)];
    }
    private static function count(string $kind, string $col, string $val, int $since): int {
        if ($val === '') return 0; global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . self::events() . " WHERE kind=%s AND $col=%s AND ts>=%d AND review<>'legit'", $kind, $val, $since));
    }
    /** Indicadores de uma tentativa, antes de registrá-la. @return string[] */
    public static function assess(array $k, float $amount, ?int $now = null): array {
        $now ??= time(); $p = self::policy(); $since = $now - (int) $p['window'] * 60; $hour = $now - HOUR_IN_SECONDS; $f = [];
        if (self::count('attempt', 'k_ip', $k['k_ip'], $since) >= (int) $p['attempts']) $f[] = 'velocity_ip';
        if (max(self::count('attempt', 'k_mail', $k['k_mail'], $since), self::count('attempt', 'k_user', $k['k_user'], $since)) >= (int) $p['attempts']) $f[] = 'velocity_person';
        if (max(self::count('declined', 'k_ip', $k['k_ip'], $hour), self::count('declined', 'k_mail', $k['k_mail'], $hour)) >= (int) $p['failed']) $f[] = 'failed_streak';
        if ((float) $p['high'] > 0 && $amount >= (float) $p['high']) $f[] = 'high_value';
        return $f;
    }
    private static function insert(array $row): int {
        global $wpdb; $wpdb->insert(self::events(), $row + ['ts' => time(), 'net' => self::net(self::clientIp())]); return (int) $wpdb->insert_id;
    }
    public static function restricted(array $k, ?int $now = null): ?object {
        global $wpdb; self::install(); $keys = array_values(array_filter($k)); if (!$keys) return null;
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::blocks() . ' WHERE lifted_by=0 AND until_ts>%d AND k IN (' . implode(',', array_fill(0, count($keys), '%s')) . ') ORDER BY until_ts DESC LIMIT 1', array_merge([$now ?? time()], $keys))) ?: null;
    }
    public static function restrict(string $k, int $minutes, string $reason, int $actor): bool|\WP_Error {
        global $wpdb; self::install(); $reason = trim(wp_strip_all_tags($reason));
        if (!preg_match('/^[a-f0-9]{32}$/', $k) || $reason === '') return new \WP_Error('risk', 'Informe o motivo da restrição.');
        $minutes = max(15, min(7 * 1440, $minutes));
        $wpdb->insert(self::blocks(), ['k' => $k, 'reason' => mb_substr($reason, 0, 200), 'by_user' => $actor, 'created' => time(), 'until_ts' => time() + $minutes * 60]);
        Audit::log('restrict', 'risco', (string) $wpdb->insert_id, ['minutes']); return true;
    }
    public static function lift(string $k, int $actor): int {
        global $wpdb; self::install(); $n = (int) $wpdb->query($wpdb->prepare('UPDATE ' . self::blocks() . ' SET lifted_by=%d WHERE k=%s AND lifted_by=0 AND until_ts>%d', max(1, $actor), $k, time()));
        if ($n) Audit::log('lift', 'risco', $k, []); return $n;
    }

    /**
     * Uma tentativa de pagamento: avalia, registra e diz se deve ser recusada. Sob trava por conexão, para a contagem não furar em paralelo.
     * @return array{flags:string[],deny:?string}
     */
    public static function attempt(string $email, int $user, float $amount, int $orderId = 0): array {
        global $wpdb; self::install(); $t0 = microtime(true); $k = self::keys($email, $user); $lock = 'ap2risk_' . $k['k_ip'];
        $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $lock));
        try {
            $flags = self::assess($k, $amount); $deny = null; $p = self::policy();
            if (self::restricted($k)) $deny = 'Não foi possível concluir o pagamento agora. Fale com a loja para finalizar seu pedido.';
            elseif ($p['enforce'] && array_intersect($flags, ['velocity_ip', 'velocity_person', 'failed_streak'])) {
                // Espera limitada: recusas depois da primeira tentativa barrada não são gravadas, então o bloqueio acaba sozinho.
                $last = (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(ts) FROM ' . self::events() . " WHERE kind='attempt' AND k_ip=%s", $k['k_ip']));
                if (time() - $last < (int) $p['cooldown'] * 60) $deny = 'Muitas tentativas seguidas. Aguarde alguns minutos ou fale com a loja.';
            }
            self::$row = self::insert($k + ['kind' => $deny ? 'denied' : 'attempt', 'order_id' => $orderId, 'amount' => $amount, 'flags' => implode(',', $flags), 'ms' => min(65535, (int) round((microtime(true) - $t0) * 1000))]);
        } finally { $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); }
        return ['flags' => $flags, 'deny' => $deny];
    }
    /** Resultado do pagamento (idempotente: webhook repetido em até 1 min não conta de novo). */
    public static function outcome(int $orderId, string $kind): void {
        global $wpdb; self::install(); $o = wc_get_order($orderId); if (!$o) return;
        if ($wpdb->get_var($wpdb->prepare('SELECT 1 FROM ' . self::events() . ' WHERE order_id=%d AND kind=%s AND ts>=%d LIMIT 1', $orderId, $kind, time() - 60))) return;
        // Impressões vêm da tentativa do próprio pedido: o webhook chega do servidor do provedor, não do cliente.
        $a = $wpdb->get_row($wpdb->prepare('SELECT k_ip,k_mail,k_user,k_session,flags FROM ' . self::events() . " WHERE order_id=%d AND kind='attempt' ORDER BY id DESC LIMIT 1", $orderId), ARRAY_A)
            ?: ['k_ip' => '', 'k_mail' => self::key((string) $o->get_billing_email()), 'k_user' => '', 'k_session' => '', 'flags' => ''];
        $flags = array_filter(explode(',', (string) $a['flags'])); unset($a['flags']);
        $wpdb->insert(self::events(), $a + ['kind' => $kind, 'ts' => time(), 'order_id' => $orderId, 'amount' => (float) $o->get_total(), 'flags' => implode(',', $flags), 'net' => '']);
        if ($kind !== 'declined') return;
        $p = self::policy(); $hour = time() - HOUR_IN_SECONDS; $bucket = gmdate('YmdH');
        $wave = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(DISTINCT order_id) FROM ' . self::events() . " WHERE kind='declined' AND ts>=%d", $hour)) >= max(5, (int) $p['failed'] + 2);
        if (!function_exists('archpanel2_notify')) return;
        if ($wave) archpanel2_notify('risk.wave.' . $bucket, ['category' => 'orders', 'priority' => 2, 'title' => 'Várias recusas de pagamento na última hora', 'body' => 'Revise em Risco comercial. Recusa não significa fraude.']);
        if ((float) $p['high'] > 0 && (float) $o->get_total() >= (float) $p['high']) archpanel2_notify('risk.high.' . $orderId, ['category' => 'orders', 'priority' => 2, 'title' => 'Pedido de valor alto recusado: #' . $o->get_order_number()]);
    }
    public static function purge(): void { global $wpdb; self::install(); $cut = time() - max(7, (int) self::policy()['retention']) * DAY_IN_SECONDS;
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::events() . ' WHERE ts<%d', $cut)); $wpdb->query($wpdb->prepare('DELETE FROM ' . self::blocks() . ' WHERE until_ts<%d', $cut)); }

    public static function boot(): void {
        add_action('woocommerce_after_checkout_validation', static function ($data, $errors) {
            if (!self::on() || !$errors instanceof \WP_Error || $errors->has_errors()) return;
            $r = self::attempt((string) ($data['billing_email'] ?? ''), get_current_user_id(), WC()->cart ? (float) WC()->cart->get_total('edit') : 0.0);
            if ($r['deny']) $errors->add('ap2_risk', $r['deny']);
        }, PHP_INT_MAX - 1, 2);
        add_action('woocommerce_checkout_order_processed', static function ($id) { global $wpdb; if (self::$row) $wpdb->update(self::events(), ['order_id' => (int) $id], ['id' => self::$row]); }, 5);
        add_action('woocommerce_before_pay_action', static function ($o) {
            if (!self::on() || !$o instanceof \WC_Order) return;
            $r = self::attempt((string) $o->get_billing_email(), (int) $o->get_customer_id(), (float) $o->get_total(), $o->get_id());
            if ($r['deny']) wc_add_notice($r['deny'], 'error');
        });
        add_action('woocommerce_order_status_failed', static function ($id) { if (self::on()) self::outcome((int) $id, 'declined'); });
        add_action('woocommerce_payment_complete', static function ($id) { if (self::on()) self::outcome((int) $id, 'approved'); });
        // Desafio por risco: exige o Turnstile no checkout só para quem já acumulou sinais (desligado por padrão).
        add_filter('mundom_turnstile_enabled', static function ($on, $area) {
            if ($on || $area !== 'checkout' || !self::on() || !self::policy()['challenge']) return $on;
            self::install(); $k = self::keys('', get_current_user_id());
            return (bool) self::assess($k, 0.0);
        }, 10, 2);
        add_action('ap2_risk_purge', [self::class, 'purge']);
        add_action('init', static function () { if (self::on() && !wp_next_scheduled('ap2_risk_purge')) wp_schedule_event(time() + 3600, 'daily', 'ap2_risk_purge'); });
    }
}
