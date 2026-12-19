<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/** Documento HTML próprio: não executa wp_head/wp_footer, portanto nada de temas ou outros plugins entra. */
final class App {
    public static function headers(): void {
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        do_action('litespeed_control_set_nocache', 'archpanel2');
        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('X-Robots-Tag: noindex, nofollow');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    }
    /** Arquivos do app instalável, servidos dentro de /dashboard/ para o escopo não alcançar a loja. */
    public static function pwa(string $file): void {
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-cache');
        do_action('litespeed_control_set_nocache', 'archpanel2');
        status_header(200);
        if ($file === 'sw.js') {
            header('Content-Type: text/javascript; charset=utf-8');
            readfile(ARCHPANEL2_DIR . 'src/push-sw/sw.js');
            return;
        }
        header('Content-Type: application/manifest+json; charset=utf-8');
        echo wp_json_encode(['name' => 'ArchPanel', 'short_name' => 'ArchPanel', 'start_url' => Routing::path(), 'scope' => Routing::path(), 'display' => 'standalone', 'background_color' => '#f4f6fa', 'theme_color' => '#285acf',
            'icons' => array_map(static fn($n) => ['src' => ARCHPANEL2_URL . "assets/icon-$n.png", 'sizes' => "{$n}x$n", 'type' => 'image/png'], [192, 512])]);
    }
    private static function noticeRequest(): \WP_REST_Request { $r = new \WP_REST_Request('GET', '/archpanel/v2/notifications'); $r->set_param('per_page', 5); return $r; }
    private static function assets(): ?array {
        $file = ARCHPANEL2_DIR . 'dist/.vite/manifest.json';
        $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        $entry = $manifest['index.html'] ?? null;
        return $entry ? ['js' => ARCHPANEL2_URL . 'dist/' . $entry['file'], 'css' => array_map(static fn($c) => ARCHPANEL2_URL . 'dist/' . $c, $entry['css'] ?? [])] : null;
    }
    private static function head(string $title, array $assets): void {
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex"><title>' . esc_html($title) . '</title>';
        foreach ($assets['css'] as $css) echo '<link rel="stylesheet" href="' . esc_url($css) . '">';
        echo '<link rel="manifest" href="' . esc_url(Routing::url('manifest.webmanifest')) . '"><link rel="apple-touch-icon" href="' . esc_url(ARCHPANEL2_URL . 'assets/icon-192.png') . '">';
        echo '</head><body>';
    }

    public static function document(): void {
        if (!is_user_logged_in()) {
            nocache_headers();
            $path = (string) wp_parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
            wp_safe_redirect(add_query_arg('redirect', rawurlencode($path), Routing::url('login/')));
            exit;
        }
        self::headers();
        if (!current_user_can('archpanel_access')) {
            status_header(403);
            $assets = self::assets();
            self::head('Acesso negado', $assets ?: ['css' => []]);
            echo '<main class="ap-login"><div class="ap-login-card"><h1>Acesso negado</h1><p>Esta conta não faz parte da equipe da loja.</p><p><a href="' . esc_url(home_url('/')) . '">Ir para a loja</a> · <a href="' . esc_url(wp_logout_url(Routing::url('login/'))) . '">Sair</a></p></div></main></body></html>';
            return;
        }
        $path = (string) wp_parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $base = Routing::path();
        if (str_starts_with($path, $base) && ($to = Api::editorRedirect(substr($path, strlen($base))))) { nocache_headers(); wp_safe_redirect($to); exit; }
        $assets = self::assets();
        if (!$assets) { status_header(503); echo 'Interface não compilada.'; return; }
        $user = wp_get_current_user();
        $boot = [
            'rest' => esc_url_raw(rest_url('archpanel/v2')),
            'core' => esc_url_raw(rest_url('archcore/v1')),
            'nonce' => wp_create_nonce('wp_rest'),
            'base' => rtrim(Routing::path(), '/'),
            'site' => ['name' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES), 'url' => home_url('/')],
            'user' => ['id' => $user->ID, 'name' => $user->display_name, 'legacy' => current_user_can('archpanel_legacy')],
            'login' => Routing::url('login/'),
            'logout' => html_entity_decode(wp_logout_url(Routing::url('login/'))),
            'version' => ARCHPANEL2_VERSION,
            // Esquema do usuário no próprio documento: elimina uma ida ao servidor que bloqueava o carregamento dos módulos da tela (caminho crítico).
            'schema' => Api::schema(),
            // Resumo do sino (5 avisos) tambem no documento: a primeira leitura nao faz requisicao; o sino renova a cada minuto.
            'notices' => Modules::enabled('notifications') ? Notifications::list(self::noticeRequest()) : null,
        ];
        self::head('ArchPanel', $assets);
        echo '<div id="root"></div><noscript>Ative o JavaScript para usar o ArchPanel.</noscript>';
        echo '<script type="application/json" id="archpanel-boot">' . wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
        echo '<script type="module" src="' . esc_url($assets['js']) . '"></script></body></html>';
    }

    /** Formulário nativo: envia ao wp-login.php, preservando MFA, limites de tentativa e recuperação. */
    public static function login(): void {
        $redirect = (string) wp_unslash($_GET['redirect'] ?? '');
        $target = Routing::url();
        if ($redirect === 'legacy') $target = Routing::url('legado');
        elseif (str_starts_with($redirect, Routing::path()) && !str_contains($redirect, 'login')) $target = home_url(substr($redirect, strlen((string) wp_parse_url(home_url(), PHP_URL_PATH))));
        $target = wp_validate_redirect($target, Routing::url());
        if (is_user_logged_in() && current_user_can('archpanel_access') && empty($_GET['reauth'])) { wp_safe_redirect($target); exit; }
        // O documento nativo executa todos os hooks de MFA, CAPTCHA e limites de tentativa.
        // Manter um formulário paralelo omitia login_head/login_footer de provedores reais.
        nocache_headers();
        $login = wp_login_url($target, !empty($_GET['reauth']));
        wp_safe_redirect($login);
        exit;
    }
}
