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
            if ((int) $other !== get_current_user_id() && isset($list[$id])) { unset($list[$id]); self::store((int) $other, $list); }
        }
        $list = self::devices(get_current_user_id());
        unset($list[$id]);
        $list[$id] = ['endpoint' => self::seal($endpoint), 'p256dh' => self::seal($p256dh), 'auth' => self::seal($auth), 'label' => mb_substr(sanitize_text_field((string) ($b['label'] ?? 'Aparelho')), 0, 40) ?: 'Aparelho', 'created' => gmdate('c')];
        self::store(get_current_user_id(), array_slice($list, -self::MAX_DEVICES, null, true));
        \archpanel2_audit('push_subscribe', 'notificacoes', $id);
        return self::status();
    }

    public static function revoke(\WP_REST_Request $r): array {
        $id = (string) $r->get_param('id');
        $list = self::devices(get_current_user_id());
        unset($list[$id]);
        self::store(get_current_user_id(), $list);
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
        if (!user_can($user, Notifications::CATEGORIES[$n['category']][1]) || Notifications::quiet($user)) return;
        // Só o assunto vai para a tela bloqueada; detalhes ficam atrás do login.
        $result = self::send($user, ['title' => $n['title'], 'body' => 'Toque para abrir no painel.', 'path' => $n['link'] ?: 'notificacoes', 'tag' => 'ap2-' . $notification]);
        if ($result['retry'] && $attempt < 3 && function_exists('as_schedule_single_action')) as_schedule_single_action(time() + 300 * $attempt * $attempt, 'archpanel2_push', [$user, $notification, $attempt + 1], 'archpanel2');
    }

    /** @return array{sent:int,failed:int,retry:bool} */
    private static function send(int $user, array $message): array {
        $out = ['sent' => 0, 'failed' => 0, 'retry' => false];
        $list = self::devices($user);
        $keys = $list ? self::keys() : null;
        if (!$keys || !self::library()) return $out;
        $list = self::devices($user);
        $message['icon'] = ARCHPANEL2_URL . 'assets/icon-192.png';
        foreach ($list as $id => $d) {
            try {
                $endpoint = (string) self::open($d['endpoint']);
                if (!self::endpointAllowed($endpoint)) { unset($list[$id]); continue; }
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
            if ($code >= 200 && $code < 300) { $out['sent']++; $list[$id]['last_ok'] = gmdate('c'); unset($list[$id]['error']); continue; }
            $out['failed']++;
            if ($code === 404 || $code === 410) { unset($list[$id]); continue; }
            $list[$id]['error'] = $code > 0 ? 'Serviço de avisos respondeu ' . $code : 'Falha de envio';
            if ($code === 0 || $code === 429 || $code >= 500) $out['retry'] = true;
        }
        self::store($user, $list);
        return $out;
    }
}
