<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/**
 * Camada de rotas. O painel sempre responde na base; o fechamento do /wp-admin só vale com a opção
 * `archpanel2_routing` ligada. Recuperação: constante ARCHPANEL2_ROUTING_OFF, arquivo
 * wp-content/archpanel2-recovery, apagar a opção ou desativar o plugin. Ver docs/ROUTING.md.
 */
final class Routing {
    private const GRANT = 'archpanel2_grant';
    /** Endpoints internos de wp-admin que nunca são redirecionados. */
    private const OPEN = ['admin-ajax.php', 'admin-post.php', 'async-upload.php', 'load-scripts.php', 'load-styles.php', 'profile.php', 'upgrade.php', 'install.php', 'setup-config.php'];

    public static function base(): string {
        $base = defined('ARCHPANEL2_BASE') ? ARCHPANEL2_BASE : (string) get_option('archpanel2_base', 'dashboard');
        return self::validBase($base) ? $base : 'dashboard';
    }
    public static function validBase(string $base): bool {
        return (bool) preg_match('/^[a-z][a-z0-9-]{2,30}$/', $base) && !in_array($base, ['wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'cart', 'checkout', 'shop'], true);
    }
    private static function homePath(): string { return rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/') . '/'; }
    public static function path(string $tail = ''): string { return self::homePath() . self::base() . '/' . ltrim($tail, '/'); }
    public static function url(string $tail = ''): string { return home_url('/' . self::base() . '/' . ltrim($tail, '/')); }
    private static function legacyPath(): string { return self::path('legacy/wp-admin'); }
    public static function legacyUrl(string $tail = ''): string { return self::url('legacy/wp-admin/' . ltrim($tail, '/')); }

    public static function enabled(): bool {
        if (defined('ARCHPANEL2_ROUTING_OFF') && ARCHPANEL2_ROUTING_OFF) return false;
        if (file_exists(WP_CONTENT_DIR . '/archpanel2-recovery')) return false;
        if (!file_exists(ARCHPANEL2_DIR . 'dist/.vite/manifest.json')) return false; // sem interface, não fecha nada
        // Sem a regra no servidor o legado ficaria inacessível: nesse caso nada é fechado.
        return get_option('archpanel2_routing') === '1' && self::ruleActive();
    }
    private static function ruleActive(): bool {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        return str_contains((string) @file_get_contents(get_home_path() . '.htaccess'), self::base() . '/legacy/wp-admin/');
    }

    /** Instalações por CLI podem não ter contexto Apache. Provisionar só em ação autenticada do administrador. */
    public static function prepareAlias(): true|\WP_Error {
        if (self::ruleActive()) return true;
        if (!current_user_can('manage_options')) return \archpanel2_error('O administrador precisa preparar a rota legada em Sistema → Rotas.', 503);
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        add_rewrite_rule('^' . self::base() . '/legacy/wp-admin/(.*)$', 'wp-admin/$1', 'top');
        flush_rewrite_rules(true);
        Audit::log('preparar-alias', 'rotas');
        return self::ruleActive() ? true : \archpanel2_error('O servidor não recebeu a regra do alias. Confira a permissão do .htaccess em Sistema → Rotas.', 503);
    }

    public static function boot(): void {
        add_action('init', static function (): void {
            add_rewrite_rule('^' . self::base() . '/legacy/wp-admin/(.*)$', 'wp-admin/$1', 'top');
        });
        add_action('init', [self::class, 'serve'], 99);
        add_action('init', [self::class, 'guard'], 1);
        add_action('clear_auth_cookie', [self::class, 'revoke']);
        add_filter('wp_redirect', [self::class, 'redirectLegacy'], 20, 2);
        add_action('admin_bar_menu', static function (\WP_Admin_Bar $bar): void {
            if (is_admin() && current_user_can('archpanel_access')) $bar->add_node(['id' => 'archpanel2-back', 'title' => '← Voltar ao ArchPanel', 'href' => self::url()]);
        }, 5);
    }

    private static function requestPath(): string {
        // Sem wp_parse_url: "//wp-admin" seria lido como domínio e escaparia da guarda.
        return (string) preg_replace('#/{2,}#', '/', '/' . rawurldecode((string) strtok((string) ($_SERVER['REQUEST_URI'] ?? '/'), '?')));
    }

    /** Entrega o documento da aplicação para qualquer caminho sob a base. */
    public static function serve(): void {
        if (is_admin() || wp_doing_cron() || (defined('REST_REQUEST') && REST_REQUEST)) return;
        $path = self::requestPath();
        $root = rtrim(self::path(), '/');
        if ($path !== $root && !str_starts_with($path, $root . '/')) return;
        $tail = trim(substr($path, strlen($root)), '/');
        if ($path === $root) { wp_safe_redirect(self::url(), 301); exit; }
        if (str_starts_with($tail, 'legacy/wp-admin')) {
            // Só chega aqui quando o servidor web não aplicou a regra de reescrita.
            status_header(503);
            wp_die('A regra de reescrita da administração legada não está ativa. Salve os links permanentes ou use a recuperação documentada.', 'Administração legada', ['response' => 503]);
        }
        if ($tail === 'sw.js' || $tail === 'manifest.webmanifest') App::pwa($tail);
        elseif ($tail === 'login') App::login();
        elseif (str_starts_with($tail, 'extensao/')) Extensions::render(substr($tail, 9));
        elseif (str_starts_with($tail, 'estudio/')) Studio::render(substr($tail, 8));
        else App::document();
        exit;
    }

    public static function guard(): void {
        if (!is_admin() || wp_doing_ajax() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI)) return;
        $path = self::requestPath();
        $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if (in_array($script, self::OPEN, true) && !str_starts_with($path, self::legacyPath())) return;
        $adminPath = self::homePath() . 'wp-admin';
        $viaLegacy = $path === self::legacyPath() || str_starts_with($path, self::legacyPath() . '/');
        // O alias é qualificado antes da proteção. Sua autorização independe do fechamento do caminho direto.
        if (!$viaLegacy && !self::enabled()) return;
        if (!$viaLegacy && !str_starts_with($path, $adminPath)) return;
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        if (!is_user_logged_in()) {
            nocache_headers();
            wp_safe_redirect(add_query_arg('redirect', $viaLegacy ? 'legacy' : '', self::url('login/')));
            exit;
        }
        // Clientes seguem o tratamento do WooCommerce.
        if (!current_user_can('archpanel_access')) {
            if ($viaLegacy) wp_die('Acesso negado.', 'Administração legada', ['response' => 403]);
            return;
        }
        $granted = current_user_can('archpanel_legacy') && self::hasGrant(get_current_user_id());
        if ($viaLegacy) {
            if ($granted) return;
            wp_safe_redirect(self::url('legado'));
            exit;
        }
        // /wp-admin direto. Com concessão ativa, links absolutos e retornos OAuth continuam no legado.
        if ($granted) {
            if ($method !== 'GET') return;
            $referer = (string) wp_parse_url((string) wp_get_raw_referer(), PHP_URL_PATH);
            $callback = isset($_GET['code']) || isset($_GET['oauth2callback']) || isset($_GET['_wpnonce']);
            if ($callback || str_starts_with($referer, self::legacyPath()) || str_starts_with($referer, $adminPath)) {
                $tail = ltrim(substr((string) $_SERVER['REQUEST_URI'], strlen($adminPath)), '/');
                wp_safe_redirect(self::legacyUrl() . $tail);
                exit;
            }
        }
        nocache_headers();
        wp_safe_redirect(self::url());
        exit;
    }

    /** Mantém retornos do WordPress, do painel 1.x e de formulários dentro do alias. */
    public static function redirectLegacy(string $location, int $status): string {
        if (!is_user_logged_in() || !current_user_can('archpanel_legacy') || !self::hasGrant(get_current_user_id())) return $location;
        $path = self::requestPath();
        $referer = (string) wp_parse_url((string) wp_get_raw_referer(), PHP_URL_PATH);
        if (!str_starts_with($path, self::legacyPath() . '/') && !str_starts_with($referer, self::legacyPath() . '/')) return $location;
        $target = wp_parse_url($location);
        if (!$target || (!empty($target['host']) && $target['host'] !== wp_parse_url(home_url(), PHP_URL_HOST))) return $location;
        $native = self::homePath() . 'wp-admin/';
        if (!str_starts_with($target['path'] ?? '', $native)) return $location;
        return self::legacyUrl(substr($target['path'], strlen($native)))
            . (isset($target['query']) ? '?' . $target['query'] : '')
            . (isset($target['fragment']) ? '#' . $target['fragment'] : '');
    }

    /** Concede o legado à sessão atual: cookie assinado e cookie de autenticação no caminho legado. */
    public static function grant(): bool|\WP_Error {
        $user = get_current_user_id();
        if (!current_user_can('archpanel_legacy')) return \archpanel2_error('Seu usuário não está autorizado a abrir a administração legada.', 403);
        $session = wp_parse_auth_cookie('', 'logged_in');
        if (!$session || empty($session['token'])) return \archpanel2_error('Entre novamente para abrir a administração legada.', 401);
        $expires = min((int) $session['expiration'], time() + 8 * HOUR_IN_SECONDS);
        $secure = is_ssl();
        $options = ['expires' => $expires, 'secure' => $secure, 'httponly' => true, 'samesite' => 'Lax', 'domain' => (string) COOKIE_DOMAIN];
        setcookie($secure ? SECURE_AUTH_COOKIE : AUTH_COOKIE, wp_generate_auth_cookie($user, $expires, $secure ? 'secure_auth' : 'auth', $session['token']), $options + ['path' => self::legacyPath()]);
        $payload = $user . '|' . $expires;
        setcookie(self::GRANT, $payload . '|' . self::sign($payload, $session['token']), $options + ['path' => self::homePath()]);
        Audit::log('abrir', 'legado', $user);
        return true;
    }
    private static function sign(string $payload, string $token): string { return hash_hmac('sha256', $payload . '|' . $token, wp_salt('auth')); }
    private static function hasGrant(int $user): bool {
        $parts = explode('|', (string) wp_unslash($_COOKIE[self::GRANT] ?? ''));
        $session = wp_parse_auth_cookie('', 'logged_in');
        if (count($parts) !== 3 || !$session) return false;
        [$id, $expires, $signature] = $parts;
        return (int) $id === $user && (int) $expires > time()
            && hash_equals(self::sign($id . '|' . $expires, $session['token']), $signature)
            && \WP_Session_Tokens::get_instance($user)->verify($session['token']);
    }
    public static function revoke(): void {
        if (headers_sent()) return;
        foreach ([AUTH_COOKIE, SECURE_AUTH_COOKIE] as $name) setcookie($name, ' ', time() - YEAR_IN_SECONDS, self::legacyPath(), (string) COOKIE_DOMAIN);
        setcookie(self::GRANT, ' ', time() - YEAR_IN_SECONDS, self::homePath(), (string) COOKIE_DOMAIN);
    }

    /** Liga ou desliga o fechamento do wp-admin, conferindo antes se o servidor tem a regra. */
    public static function configure(bool $on, string $base): bool|\WP_Error {
        if (!self::validBase($base)) return \archpanel2_error('Use letras minúsculas, números e hífen (3 a 31 caracteres).', 422, ['base' => 'Caminho não permitido.']);
        if (!get_option('permalink_structure') && $on) return \archpanel2_error('Ative links permanentes antes de proteger o wp-admin.');
        $previous = self::base();
        $changed = $base !== $previous;
        update_option('archpanel2_base', $base, true);
        require_once ABSPATH . 'wp-admin/includes/misc.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        global $wp_rewrite;
        // Remove só a regra do painel; as de outros plugins permanecem.
        if ($changed) foreach (array_keys((array) $wp_rewrite->non_wp_rules) as $rule) if (str_contains((string) $rule, '/legacy/wp-admin/')) unset($wp_rewrite->non_wp_rules[$rule]);
        add_rewrite_rule('^' . self::base() . '/legacy/wp-admin/(.*)$', 'wp-admin/$1', 'top');
        flush_rewrite_rules(true);
        if ($on) {
            $htaccess = @file_get_contents(get_home_path() . '.htaccess') ?: '';
            if (!str_contains($htaccess, self::base() . '/legacy/wp-admin/')) {
                // Volta à base anterior para não desproteger em silêncio.
                update_option('archpanel2_base', $previous, true);
                return \archpanel2_error('O servidor não recebeu a regra de reescrita (.htaccess). O wp-admin continua como está. Consulte docs/ROUTING.md.');
            }
            update_user_meta(get_current_user_id(), Policy::LEGACY_META, '1');
        }
        update_option('archpanel2_routing', $on ? '1' : '0', true);
        Audit::log($on ? 'proteger' : 'liberar', 'rotas');
        return true;
    }
}
