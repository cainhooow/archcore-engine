<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/**
 * Web Push para a equipe. Segredos (chave privada VAPID e chaves do aparelho) ficam cifrados no banco;
 * o endereço do aparelho só é aceito nos serviços de push conhecidos; o texto na tela bloqueada não leva
 * nome, valor nem dado de pagamento. Permissão é conferida de novo a cada envio.
 */
final class Push {
    private const META = 'archpanel2_push';
    private const HOSTS = '/(^|\.)(fcm\.googleapis\.com|jmt\d+\.google\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)$/';
    private const MAX_DEVICES = 8;

    public static function boot(): void {
        add_action('archpanel2/notification_created', static function (int $user, int $id): void {
            if (Modules::enabled('web-push') && get_user_meta($user, self::META, true) && function_exists('as_enqueue_async_action')) as_enqueue_async_action('archpanel2_push', [$user, $id, 1], 'archpanel2');
        }, 10, 2);
        add_action('archpanel2_push', [self::class, 'deliver'], 10, 3);
    }

    public static function endpointAllowed(string $url): bool {
        $p = wp_parse_url($url);
        return strlen($url) <= 1000 && ($p['scheme'] ?? '') === 'https' && !isset($p['user']) && !isset($p['port']) && preg_match(self::HOSTS, strtolower($p['host'] ?? '')) === 1;
    }

    private static function seal(string $plain): string {
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', hash('sha256', wp_salt('secure_auth'), true), OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $cipher);
    }
    private static function open(string $sealed): ?string {
        $raw = (string) base64_decode($sealed, true);
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', wp_salt('secure_auth'), true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        return $plain === false ? null : $plain;
    }

    private static function library(): bool {
        if (PHP_VERSION_ID < 80300 || !is_file(__DIR__ . '/vendor-push/autoload.php')) return false;
        require_once __DIR__ . '/vendor-push/autoload.php';
        return true;
    }

    /** @return array{publicKey:string,privateKey:string}|null */
    private static function keys(): ?array {
        $saved = get_option('archpanel2_vapid');
        if (is_array($saved) && ($private = self::open((string) $saved['private']))) return ['publicKey' => $saved['public'], 'privateKey' => $private];
        if (!self::library()) return null;
        $new = \Minishlink\WebPush\VAPID::createVapidKeys();
        update_option('archpanel2_vapid', ['public' => $new['publicKey'], 'private' => self::seal($new['privateKey'])], false);
        // Chaves trocadas invalidam as assinaturas antigas.
        delete_metadata('user', 0, self::META, '', true);
        return $new;
    }

    private static function devices(int $user): array {
        $list = get_user_meta($user, self::META, true);
        return is_array($list) ? $list : [];
    }
    private static function store(int $user, array $list): void {
        if ($list) update_user_meta($user, self::META, $list);
        else delete_user_meta($user, self::META);
    }

    /** Leitura e gravação da lista de aparelhos sob trava: um envio em andamento não desfaz revogação nem remoção de outro processo. */
    private static function mutate(int $user, callable $change): void {
        global $wpdb;
        $lock = $wpdb->prefix . 'ap2_push_' . $user;
        $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,5)', $lock));
        try {
            wp_cache_delete($user, 'user_meta');
            self::store($user, $change(self::devices($user)));
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        }
    }

    private static function log(): string { global $wpdb; return $wpdb->prefix . 'archpanel2_push_log'; }

    /** Uma linha por aviso e aparelho: quem já recebeu (ou está recebendo) não recebe de novo em repetição ou execução simultânea. */
    private static function install(): void {
        if (get_option('archpanel2_push_log_schema') === '1') return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::log();
        dbDelta("CREATE TABLE $t (
            notification_id bigint(20) unsigned NOT NULL,
            device char(24) NOT NULL,
            status varchar(10) NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (notification_id, device),
            KEY updated (updated_at)
        ) {$wpdb->get_charset_collate()};");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) update_option('archpanel2_push_log_schema', '1');
    }

    /** Só a primeira tentativa ou uma falha transitória anterior podem reservar o envio. */
    private static function claim(int $notification, string $device): bool {
        global $wpdb;
        $now = gmdate('Y-m-d H:i:s');
        if ($wpdb->query($wpdb->prepare('INSERT IGNORE INTO ' . self::log() . " (notification_id,device,status,updated_at) VALUES (%d,%s,'sending',%s)", $notification, $device, $now)) === 1) return true;
        return $wpdb->query($wpdb->prepare('UPDATE ' . self::log() . " SET status='sending', updated_at=%s WHERE notification_id=%d AND device=%s AND status='retry'", $now, $notification, $device)) === 1;
    }

    public static function purge(int $days): void {
        global $wpdb;
        self::install();
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::log() . ' WHERE updated_at < %s LIMIT 20000', gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS)));
    }

    public static function status(): array {
        $keys = self::keys();
        $devices = [];
        foreach (self::devices(get_current_user_id()) as $id => $d) $devices[] = ['id' => $id, 'label' => $d['label'], 'created' => $d['created'], 'last_ok' => $d['last_ok'] ?? '', 'error' => $d['error'] ?? ''];
        return ['supported' => $keys !== null, 'publicKey' => $keys['publicKey'] ?? '', 'devices' => $devices];
    }

    public static function subscribe(\WP_REST_Request $r): array|\WP_Error {
        $b = (array) $r->get_json_params();
        $endpoint = (string) ($b['endpoint'] ?? '');
        $p256dh = (string) ($b['keys']['p256dh'] ?? '');
        $auth = (string) ($b['keys']['auth'] ?? '');
        $b64 = static fn(string $v, int $bytes) => preg_match('/^[A-Za-z0-9_-]+=*$/', $v) && strlen((string) base64_decode(strtr($v, '-_', '+/'))) === $bytes;
        if (!self::endpointAllowed($endpoint) || !$b64($p256dh, 65) || !$b64($auth, 16)) return \archpanel2_error('Este aparelho não pôde ser registrado.', 422);
        if (!self::keys()) return \archpanel2_error('Avisos no aparelho indisponíveis neste servidor.', 503);
        $id = substr(hash('sha256', $endpoint), 0, 24);
        // O mesmo aparelho em outra conta deixa de receber pela conta anterior.
        foreach (get_users(['meta_key' => self::META, 'fields' => 'ID']) as $other) {
            $list = self::devices((int) $other);
            if ((int) $other !== get_current_user_id() && isset($list[$id])) self::mutate((int) $other, static function (array $l) use ($id) { unset($l[$id]); return $l; });
        }
        $device = ['endpoint' => self::seal($endpoint), 'p256dh' => self::seal($p256dh), 'auth' => self::seal($auth), 'label' => mb_substr(sanitize_text_field((string) ($b['label'] ?? 'Aparelho')), 0, 40) ?: 'Aparelho', 'created' => gmdate('c')];
        self::mutate(get_current_user_id(), static function (array $l) use ($id, $device) { unset($l[$id]); $l[$id] = $device; return array_slice($l, -self::MAX_DEVICES, null, true); });
        \archpanel2_audit('push_subscribe', 'notificacoes', $id);
        return self::status();
    }

    public static function revoke(\WP_REST_Request $r): array {
        $id = (string) $r->get_param('id');
        self::mutate(get_current_user_id(), static function (array $l) use ($id) { unset($l[$id]); return $l; });
        \archpanel2_audit('push_revoke', 'notificacoes', substr(preg_replace('/[^a-f0-9]/', '', $id), 0, 24));
        return self::status();
    }

    /** Falha vista no navegador (nunca endereço nem chaves): sem isso o suporte não tem como saber em que etapa parou. */
    public static function diagnose(\WP_REST_Request $r): array {
        $b = (array) $r->get_json_params();
        $clean = static fn($v, int $max) => mb_substr((string) preg_replace('#https?://\S+#', '[endereço]', sanitize_text_field(is_scalar($v) ? (string) $v : '')), 0, $max);
        $log = (array) get_user_meta(get_current_user_id(), self::META . '_diag', true);
        $log[] = ['at' => gmdate('c'), 'step' => $clean($b['step'] ?? '', 30), 'error' => $clean($b['error'] ?? '', 200), 'agent' => $clean($_SERVER['HTTP_USER_AGENT'] ?? '', 200)];
        update_user_meta(get_current_user_id(), self::META . '_diag', array_slice(array_values(array_filter($log)), -10));
        return ['ok' => true];
    }

    public static function test(): array|\WP_Error {
        $user = get_current_user_id();
        if (get_transient('ap2_push_test_' . $user)) return \archpanel2_error('Aguarde um minuto para testar de novo.', 429);
        set_transient('ap2_push_test_' . $user, 1, MINUTE_IN_SECONDS);
        $result = self::send($user, ['title' => 'Teste do ArchPanel', 'body' => 'Os avisos estão funcionando neste aparelho.', 'path' => 'notificacoes', 'tag' => 'teste']);
        return $result + self::status();
    }

    public static function deliver(int $user, int $notification, int $attempt = 1): void {
        global $wpdb;
        $n = $wpdb->get_row($wpdb->prepare('SELECT category,title,link,read_at FROM ' . Notifications::table() . ' WHERE id=%d AND user_id=%d', $notification, $user), ARRAY_A);
        if (!$n || $n['read_at'] !== null || !isset(Notifications::CATEGORIES[$n['category']])) return;
        if (!user_can($user, 'archpanel_access')) { delete_user_meta($user, self::META); return; }
        if (!user_can($user, Notifications::CATEGORIES[$n['category']][1]) || !Notifications::preferences($user)['push'] || Notifications::quiet($user)) return;
        // Só o assunto vai para a tela bloqueada; detalhes ficam atrás do login.
        $result = self::send($user, ['title' => $n['title'], 'body' => 'Toque para abrir no painel.', 'path' => $n['link'] ?: 'notificacoes', 'tag' => 'ap2-' . $notification], $notification);
        if ($result['retry'] && $attempt < 3 && function_exists('as_schedule_single_action')) as_schedule_single_action(time() + 300 * $attempt * $attempt, 'archpanel2_push', [$user, $notification, $attempt + 1], 'archpanel2');
    }

    private static function settle(int $notification, string $device, string $status): void {
        global $wpdb;
        if ($notification) $wpdb->update(self::log(), ['status' => $status, 'updated_at' => gmdate('Y-m-d H:i:s')], ['notification_id' => $notification, 'device' => $device]);
    }

    /** @return array{sent:int,failed:int,retry:bool} */
    private static function send(int $user, array $message, int $notification = 0): array {
        $out = ['sent' => 0, 'failed' => 0, 'retry' => false];
        $list = self::devices($user);
        $keys = $list ? self::keys() : null;
        if (!$keys || !self::library()) return $out;
        $list = self::devices($user);
        if ($notification) self::install();
        $gone = []; $results = [];
        $message['icon'] = ARCHPANEL2_URL . 'assets/icon-192.png';
        foreach ($list as $id => $d) {
            $id = (string) $id;
            if ($notification && !self::claim($notification, $id)) continue;
            try {
                $endpoint = (string) self::open($d['endpoint']);
                if (!self::endpointAllowed($endpoint)) { $gone[] = $id; self::settle($notification, $id, 'dead'); continue; }
                $encoding = \Minishlink\WebPush\ContentEncoding::aes128gcm;
                $payload = \Minishlink\WebPush\Encryption::padPayload((string) wp_json_encode($message), 512, $encoding);
                $box = \Minishlink\WebPush\Encryption::encrypt($payload, (string) self::open($d['p256dh']), (string) self::open($d['auth']), $encoding);
                $header = \Minishlink\WebPush\Encryption::getContentCodingHeader($box['salt'], $box['localPublicKey'], $encoding);
                $host = wp_parse_url($endpoint);
                $vapid = \Minishlink\WebPush\VAPID::validate(['subject' => home_url('/'), 'publicKey' => $keys['publicKey'], 'privateKey' => $keys['privateKey']]);
                $auth = \Minishlink\WebPush\VAPID::getVapidHeaders($host['scheme'] . '://' . $host['host'], $vapid['subject'], $vapid['publicKey'], $vapid['privateKey'], $encoding);
                $response = wp_safe_remote_post($endpoint, ['timeout' => 8, 'redirection' => 0, 'headers' => ['Content-Type' => 'application/octet-stream', 'Content-Encoding' => 'aes128gcm', 'TTL' => '86400', 'Authorization' => $auth['Authorization']], 'body' => $header . $box['cipherText']]);
                $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
            } catch (\Throwable $e) {
                error_log('[archpanel2] push: ' . get_class($e) . ' ' . $e->getMessage());
                $code = -1;
            }
            if ($code >= 200 && $code < 300) { $out['sent']++; $results[$id] = ''; self::settle($notification, $id, 'ok'); continue; }
            $out['failed']++;
            if ($code === 404 || $code === 410) { $gone[] = $id; self::settle($notification, $id, 'dead'); continue; }
            $results[$id] = $code > 0 ? 'Serviço de avisos respondeu ' . $code : 'Falha de envio';
            $transient = $code === 0 || $code === 429 || $code >= 500;
            self::settle($notification, $id, $transient ? 'retry' : 'dead');
            if ($transient) $out['retry'] = true;
        }
        // Aplica só o resultado deste envio sobre a lista atual.
        self::mutate($user, static function (array $l) use ($gone, $results) {
            foreach ($gone as $id) unset($l[$id]);
            foreach ($results as $id => $error) {
                if (!isset($l[$id])) continue;
                if ($error === '') { $l[$id]['last_ok'] = gmdate('c'); unset($l[$id]['error']); } else $l[$id]['error'] = $error;
            }
            return $l;
        });
        return $out;
    }
}
