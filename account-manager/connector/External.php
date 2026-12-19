<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Wp;
use MundoMasculino\Identity\{Engine, SessionRef};
use MundoMasculino\Identity\Factors\PasskeyLogin;
use MundoMasculino\Identity\Providers\GoogleOidc;
/** Entrada com o Google (OpenID Connect, só enforce) e passkeys sem senha. Desligado por padrão: sem opção ligada + client id + segredo, as rotas respondem 404 e nenhum botão aparece.
 *  Regras: o WP user vem SEMPRE do vínculo do motor (nunca de busca por e-mail); estado único em transient + cookie httpOnly Lax; redirect URI exata; staff nunca entra por aqui. */
final class External {
    public const OPT = 'mm_identity_google'; public const OPT_PK = 'mm_identity_passkeys'; private const COOKIE = 'mm_g';
    /** @return array{on:bool,cid:string,sec:string} */ public static function config(): array { $o = (array)get_option(self::OPT, []); return ['on' => !empty($o['on']), 'cid' => (string)($o['cid'] ?? ''), 'sec' => (string)($o['sec'] ?? '')]; }
    /** Grava a configuração. `$secret`: null mantém, '' apaga, texto novo é SELADO (AES-GCM) e nunca devolvido. */
    public static function save(bool $on, string $cid, ?string $secret): void {
        $c = self::config(); $c['on'] = $on; $c['cid'] = trim($cid); if ($secret !== null) $c['sec'] = $secret === '' ? '' : self::box()->seal($secret);
        update_option(self::OPT, $c, false);
    }
    /** Caixa do segredo do cliente Google. Com MM_IDENTITY_KEY no wp-config a chave não está no banco (vazar só o banco não abre o segredo). A constante vale SÓ para este selo: definir antes de salvar o segredo e nunca mudar; sem ela o selo usa o segredo do motor (mais fraco). */
    private static function box(): \MundoMasculino\Identity\SecretBox { $k = (string)get_option(Connector::OPT_SECRET); if (defined('MM_IDENTITY_KEY') && MM_IDENTITY_KEY) $k = hash_hmac('sha256', $k, (string)MM_IDENTITY_KEY); return new \MundoMasculino\Identity\SecretBox($k); }
    public static function keyOutsideDb(): bool { return defined('MM_IDENTITY_KEY') && MM_IDENTITY_KEY; }
    /** O segredo selado ainda abre (a chave não mudou)? */
    public static function secretReadable(): bool { $c = self::config(); return $c['sec'] !== '' && self::box()->open($c['sec']) !== null; }
    /** Google só conta como configurado com a chave fora do banco (MM_IDENTITY_KEY): sem ela o selo dependeria só do banco. */
    public static function configured(): bool { $c = self::config(); return self::keyOutsideDb() && $c['cid'] !== '' && $c['sec'] !== '' && self::secretReadable(); }
    public static function enabled(): bool { return Connector::mode() === 'enforce' && self::config()['on'] && self::configured(); }
    public static function passkeysEnabled(): bool { return Connector::mode() === 'enforce' && get_option(self::OPT_PK, '0') === '1'; }
    public static function redirectUri(): string { return add_query_arg('mm-google', 'callback', home_url('/')); }
    private static function provider(): ?GoogleOidc {
        $c = self::config(); $sec = self::box()->open($c['sec']); if ($c['cid'] === '' || !$sec) return null;
        $http = static function (string $url, ?array $post): array {
            if (defined('MM_IDENTITY_LAB_IDP') && function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local') $url = preg_replace('#^https://(oauth2\.googleapis\.com|www\.googleapis\.com)#', rtrim((string)MM_IDENTITY_LAB_IDP, '/'), $url); /* só em ambiente local: nunca por opção do banco */
            $r = $post === null ? wp_remote_get($url, ['timeout' => 8]) : wp_remote_post($url, ['timeout' => 8, 'body' => $post]);
            if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) throw new \RuntimeException('Falha ao falar com o Google.');
            $j = json_decode(wp_remote_retrieve_body($r), true); if (!is_array($j)) throw new \RuntimeException('Resposta inválida.'); return $j;
        };
        $cache = static function (string $k, ?array $v = null) { if ($v !== null) { set_transient('mm_' . $k, $v, HOUR_IN_SECONDS); return $v; } $x = get_transient('mm_' . $k); return is_array($x) ? $x : null; };
        $clock = new class implements \MundoMasculino\Identity\Clock { public function now(): int { return time(); } };
        $g = new GoogleOidc($c['cid'], $sec, (string)get_option(Connector::OPT_SECRET), $http, $clock, $cache); Connector::engine()->enableProvider($g); return $g; /* o motor só aceita o provedor registrado, e só enquanto a rota está ligada */
    }
    public static function boot(): void {
        add_action('init', [self::class, 'route'], 1);
        add_action('woocommerce_login_form_end', [self::class, 'loginButtons']); add_action('woocommerce_register_form_end', static function () { if (!self::$slotUsed) echo self::button('register'); }); add_filter('archgti_mundom/auth/google', [self::class, 'coreSlot'], 10, 2);
        add_action('woocommerce_before_customer_login_form', [self::class, 'notice']);
        add_shortcode('mm_google_button', static fn($a) => self::button((($a['mode'] ?? '') === 'register') ? 'register' : 'login'));
        add_shortcode('mm_passkey_button', static fn() => self::passkeyButton());
    }
    private static function nocache(): void { if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true); nocache_headers(); header('X-LiteSpeed-Cache-Control: no-cache, no-store'); header('X-Robots-Tag: noindex'); do_action('litespeed_control_set_nocache', 'mm-identity'); }
    private static function ctx(): array { return ['ip' => Connector::ip(), 'ua' => (string)($_SERVER['HTTP_USER_AGENT'] ?? '')]; }
    private static function back(string $code, ?string $to = null): void { $u = $to ?: (function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/')); wp_safe_redirect(add_query_arg('mm-g', $code, $u)); exit; }
    public static function route(): void {
        if (isset($_GET['mm-google'])) {
            self::nocache(); if (!self::enabled()) { status_header(404); exit; }
            $a = sanitize_key((string)$_GET['mm-google']); if ($a === 'start') self::start(); elseif ($a === 'callback') self::callback(); else { status_header(404); exit; }
        }
        if (isset($_GET['mm-passkey'])) { self::nocache(); self::passkey(sanitize_key((string)$_GET['mm-passkey'])); }
    }
    /** Inicia o fluxo. login: GET público; link/reauth: só POST autenticado com nonce da sessão (evita CSRF que vincule a conta do atacante). */
    public static function start(string $forced = ''): void {
        $purpose = $forced !== '' ? $forced : sanitize_key((string)($_REQUEST['purpose'] ?? 'login')); $row = Connector::currentRow() ?: '';
        if ($purpose !== 'login') { if ($row === '' || ($forced === '' && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !wp_verify_nonce((string)($_POST['_mm_nonce'] ?? ''), 'mm_sec_' . $row)))) { status_header(403); exit; } }
        elseif (is_user_logged_in()) self::back('already');
        if (!in_array($purpose, ['login', 'link', 'reauth'], true)) { status_header(400); exit; }
        $p = self::provider(); if (!$p) { status_header(404); exit; }
        $state = bin2hex(random_bytes(32)); $nonce = bin2hex(random_bytes(24)); $to = isset($_REQUEST['redirect_to']) ? wp_validate_redirect((string)wp_unslash($_REQUEST['redirect_to']), '') : '';
        set_transient('mm_g_' . substr(hash('sha256', $state), 0, 40), ['n' => $nonce, 'p' => $purpose, 'row' => $row, 'to' => $to], 600);
        setcookie(self::COOKIE, $state, ['expires' => time() + 600, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']); /* Lax: Strict não voltaria do Google */
        wp_redirect($p->authorizationUrl($state, $nonce, self::redirectUri())); exit; /* host fixo do Google, montado no provedor */
    }
    private static function clear(): void { setcookie(self::COOKIE, '', ['expires' => time() - 3600, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'httponly' => true]); }
    public static function callback(): void {
        $state = isset($_GET['state']) ? preg_replace('/[^a-f0-9]/', '', (string)$_GET['state']) : ''; $ck = isset($_COOKIE[self::COOKIE]) ? preg_replace('/[^a-f0-9]/', '', (string)$_COOKIE[self::COOKIE]) : '';
        $key = 'mm_g_' . substr(hash('sha256', $state), 0, 40); $st = strlen($state) === 64 && $ck !== '' && hash_equals($ck, $state) ? get_transient($key) : false;
        delete_transient($key); self::clear(); /* uso único, mesmo que o resto falhe */
        if (!is_array($st)) self::back('fail');
        if (isset($_GET['error']) || empty($_GET['code'])) self::back('cancel');
        $p = self::provider(); $e = Connector::engine(); $ctx = self::ctx(); if (!$p) self::back('fail');
        try { $cl = $p->exchange((string)wp_unslash($_GET['code']), (string)$st['n'], self::redirectUri(), $state); } catch (\Throwable) { self::back('fail'); }
        $row = (string)$st['row']; $cur = Connector::currentRow();
        if ($st['p'] === 'link' || $st['p'] === 'reauth') {
            if ($row === '' || $cur !== $row) self::back('fail', self::secUrl()); /* a sessão que começou é a que termina */
            if ($st['p'] === 'link') self::back($e->linkExternal(new SessionRef($row), 'google', $cl, $ctx) ? 'linked' : 'linkfail', self::secUrl());
            self::back($e->reauthenticateExternal($row, 'google', $cl, $ctx) ? 'reauth' : 'fail', self::secUrl());
        }
        if (is_user_logged_in()) self::back('already');
        $new = !$e->linkedAccount('google', $cl['subject']);
        if ($new && $cl['email_verified'] && email_exists($cl['email'])) self::back('exists'); /* e-mail já é de conta da loja: só entra com a senha e vincula em Segurança */
        $r = $e->loginExternal('google', $cl, $ctx); if (!empty($r['link_required'])) self::back('exists');
        $acc = !empty($r['ok']) ? (string)$r['account'] : (!empty($r['mfa']) ? (string)$e->mfaChallengeAccount((string)$r['challenge']) : ''); if ($acc === '') self::back('fail');
        $wp = self::wpUser($acc, $cl['email']); if (!$wp || !Connector::isCustomer($wp)) { if (!empty($r['ok'])) $e->revoke($acc, (string)($e->sessionRow($r['session'])['id'] ?? ''), $ctx); self::back('fail'); }
        if (!empty($_REQUEST['redirect_to']) || $st['to'] !== '') $_REQUEST['redirect_to'] = $st['to'];
        if (!empty($r['mfa'])) { Mfa::start((string)$r['challenge'], $wp); self::back('fail'); } /* segundo passo na página própria; chega lá com redirecionamento e exit */
        Connector::trust($wp->ID, (string)$r['session']); wp_set_current_user($wp->ID); wp_set_auth_cookie($wp->ID, true);
        wp_safe_redirect($st['to'] ?: (function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/'))); exit;
    }
    /** Usuário do WordPress da conta: SÓ pelo vínculo do motor. Conta nova do Google ganha o usuário comercial (cliente) agora, sem aproveitar usuário existente. */
    private static function wpUser(string $acc, string $email): ?\WP_User {
        $l = Connector::store()->find('links', ['account_id' => $acc, 'provider' => Connector::PROVIDER]); if ($l) { $u = get_userdata((int)$l['external_id']); return $u ?: null; }
        if (email_exists($email)) return null;
        $login = sanitize_user($email, true); if ($login === '' || username_exists($login)) $login = 'g' . bin2hex(random_bytes(6));
        $id = wp_insert_user(['user_login' => $login, 'user_email' => $email, 'user_pass' => wp_generate_password(48, true, true), 'role' => 'customer']); if (is_wp_error($id)) return null;
        try { Connector::store()->insert('links', ['account_id' => $acc, 'provider' => Connector::PROVIDER, 'external_id' => (string)$id]); } catch (\Throwable) { return null; }
        return get_userdata($id) ?: null;
    }
    private static function secUrl(): string { return wc_get_endpoint_url('seguranca', '', wc_get_page_permalink('myaccount')); }
    // ---- apresentação
    /** Marca oficial do Google (asset do Core, ver assets/frontend/google/PROVENANCE.md). */
    private static function g(): string { $u = defined('ARCHGTI_MUNDOM_FILE') ? plugins_url('assets/frontend/google/google-g.svg', ARCHGTI_MUNDOM_FILE) : ''; return '<img src="' . esc_url($u) . '" alt="" width="20" height="20">'; }
    public static function button(string $mode, string $purpose = 'login', bool $bare = false): string {
        if (!self::enabled() || is_user_logged_in()) return '';
        $label = $mode === 'register' ? 'Cadastrar-se com o Google' : 'Fazer login com o Google'; /* localização permitida pelas diretrizes do Google; texto oficial em inglês: Sign in/Sign up with Google */
        $to = isset($_REQUEST['redirect_to']) ? esc_url((string)wp_unslash($_REQUEST['redirect_to'])) : '';
        $u = add_query_arg(array_filter(['mm-google' => 'start', 'purpose' => 'login', 'redirect_to' => $to]), home_url('/'));
        $a = '<a class="mm-gbtn" rel="nofollow" href="' . esc_url($u) . '">' . self::g() . '<span>' . esc_html($label) . '</span></a>';
        if ($bare) return $a; /* dentro da moldura nativa do Core: o divisor "ou com e-mail" é dela */
        return self::css() . '<div class="mm-alt"><div class="mm-or" aria-hidden="true">ou</div>' . $a . '</div>';
    }
    /** Moldura de acesso do Core (filtro archgti_mundom/auth/google): o botão ocupa o lugar do marcador "em breve" e o fallback abaixo do formulário não repete. */
    public static function coreSlot($html, $mode = 'login') { $b = self::button($mode === 'register' ? 'register' : 'login', 'login', true); if ($b === '') return $html; self::$slotUsed = true; self::css(); return $b; }
    private static bool $slotUsed = false;
    /** Estilos vivem no Core (assets/frontend/auth.css, handle archgti-mundom-auth); aqui só garantimos o enfileiramento. */
    public static function css(): string { if (function_exists('wp_enqueue_style') && wp_style_is('archgti-mundom-auth', 'registered')) wp_enqueue_style('archgti-mundom-auth'); return ''; }
    public static function loginButtons(): void { if (!self::$slotUsed) echo self::button('login'); echo self::passkeyButton(); }
    public static function notice(): void {
        $m = ['exists' => 'Já existe uma conta com este e-mail. Entre com sua senha e vincule o Google na página Segurança da sua conta.', 'fail' => 'Não foi possível entrar com o Google. Tente de novo ou use seu e-mail e senha.', 'cancel' => 'Entrada com o Google cancelada. Você pode usar seu e-mail e senha.'];
        $c = isset($_GET['mm-g']) ? sanitize_key((string)$_GET['mm-g']) : ''; if (isset($m[$c])) echo '<div class="woocommerce-error" role="alert">' . esc_html($m[$c]) . '</div>';
    }
    // ---- passkeys
    private static function pk(): ?PasskeyLogin {
        $u = wp_parse_url(home_url('/')); $host = (string)($u['host'] ?? ''); if ($host === '') return null; $origin = ($u['scheme'] ?? 'https') . '://' . $host . (isset($u['port']) ? ':' . $u['port'] : '');
        $clock = new class implements \MundoMasculino\Identity\Clock { public function now(): int { return time(); } };
        $pk = new PasskeyLogin(Connector::store(), $clock, $host, 'Mundo Masculino', [$origin]); Connector::engine()->enablePasskeys($pk); return $pk;
    }
    public static function passkeyButton(): string {
        if (!self::passkeysEnabled() || is_user_logged_in()) return '';
        return self::css() . '<div class="mm-alt"><button type="button" class="mm-pkbtn" id="mm-pk-login" hidden>Entrar com chave de acesso</button><p id="mm-pk-msg" role="alert" hidden></p></div>' . self::js(['mode' => 'login', 'url' => home_url('/')]);
    }
    /** Botões de gerenciar passkeys na tela de Segurança. */
    public static function js(array $cfg): string {
        return '<script>(()=>{const C=' . wp_json_encode($cfg) . ';if(!window.PublicKeyCredential||!PublicKeyCredential.parseCreationOptionsFromJSON){return}const q=(p,b)=>fetch(C.url+"?mm-passkey="+p,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-MM-Nonce":C.nonce||""},body:JSON.stringify(b||{})}).then(r=>r.json());const msg=t=>{const m=document.getElementById("mm-pk-msg");if(m){m.textContent=t;m.hidden=false}};
async function login(){try{const o=await q("options");const c=await navigator.credentials.get({publicKey:PublicKeyCredential.parseRequestOptionsFromJSON(JSON.parse(o.options))});const r=await q(C.mode==="reauth"?"reauth":"login",{ceremony:o.ceremony,credential:JSON.stringify(c.toJSON())});if(r.ok){location.href=r.to||location.href}else msg(r.error||"Não foi possível entrar com a chave de acesso.")}catch(e){msg("Não foi possível usar a chave de acesso neste aparelho.")}}
async function enroll(){try{const o=await q("enroll-begin");if(!o.options){msg(o.error||"Confirme sua identidade primeiro.");return}const c=await navigator.credentials.create({publicKey:PublicKeyCredential.parseCreationOptionsFromJSON(JSON.parse(o.options))});const r=await q("enroll-finish",{credential:JSON.stringify(c.toJSON()),label:(prompt("Nome para esta chave de acesso","Meu aparelho")||"Chave de acesso").slice(0,60)});if(r.ok){location.reload()}else msg(r.error||"Não foi possível cadastrar.")}catch(e){msg("Cadastro cancelado ou não suportado neste aparelho.")}}
for(const[id,f]of[["mm-pk-login",login],["mm-pk-reauth",login],["mm-pk-enroll",enroll]]){const b=document.getElementById(id);if(b){b.hidden=false;b.addEventListener("click",f)}}})();</script>';
    }
    private static function json(array $d, int $code = 200): void { status_header($code); header('Content-Type: application/json; charset=utf-8'); echo wp_json_encode($d); exit; }
    private static function passkey(string $a): void {
        if (!self::passkeysEnabled() || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { status_header(404); exit; }
        $site = wp_parse_url(home_url('/'), PHP_URL_HOST); $o = (string)($_SERVER['HTTP_ORIGIN'] ?? ''); if ($o === '' || wp_parse_url($o, PHP_URL_HOST) !== $site) self::json(['ok' => false, 'error' => 'Origem não permitida.'], 403);
        $pk = self::pk(); if (!$pk) self::json(['ok' => false], 404); $e = Connector::engine(); $ctx = self::ctx(); $in = json_decode((string)file_get_contents('php://input', false, null, 0, 65536), true); $in = is_array($in) ? $in : []; $row = Connector::currentRow() ?: '';
        $authed = static fn(): bool => $row !== '' && wp_verify_nonce((string)($_SERVER['HTTP_X_MM_NONCE'] ?? ''), 'mm_pk_' . $row);
        switch ($a) {
            case 'options': $r = $e->passkeyLoginOptions($ctx); $r ? self::json(['ok' => true] + $r) : self::json(['ok' => false, 'error' => 'Tente de novo em instantes.'], 429);
            case 'login':
                if (is_user_logged_in()) self::json(['ok' => true, 'to' => home_url('/')]);
                $r = $e->passkeyLogin((string)($in['ceremony'] ?? ''), (string)($in['credential'] ?? ''), $ctx); if (empty($r['ok'])) self::json(['ok' => false, 'error' => 'Não foi possível entrar com a chave de acesso.'], 401);
                $acc = (string)$r['account']; $l = Connector::store()->find('links', ['account_id' => $acc, 'provider' => Connector::PROVIDER]); $wp = $l ? get_userdata((int)$l['external_id']) : null;
                if (!$wp || !Connector::isCustomer($wp)) { $e->revoke($acc, (string)($e->sessionRow($r['session'])['id'] ?? ''), $ctx); self::json(['ok' => false, 'error' => 'Não foi possível entrar com a chave de acesso.'], 401); }
                Connector::trust($wp->ID, (string)$r['session']); wp_set_current_user($wp->ID); wp_set_auth_cookie($wp->ID, true); self::json(['ok' => true, 'to' => function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/')]);
            case 'enroll-begin': if (!$authed()) self::json(['ok' => false, 'error' => 'Sessão expirada.'], 403); $b = $e->passkeyBegin(new SessionRef($row)); $b ? self::json(['ok' => true] + $b) : self::json(['ok' => false, 'error' => 'Confirme sua senha ou seu acesso antes de cadastrar uma chave.'], 403);
            case 'enroll-finish': if (!$authed()) self::json(['ok' => false, 'error' => 'Sessão expirada.'], 403); self::json(['ok' => $e->passkeyComplete(new SessionRef($row), ['credential' => (string)($in['credential'] ?? ''), 'label' => sanitize_text_field((string)($in['label'] ?? ''))], $ctx)]);
            case 'reauth': if (!$authed()) self::json(['ok' => false, 'error' => 'Sessão expirada.'], 403); self::json(['ok' => $e->reauthenticatePasskey($row, (string)($in['ceremony'] ?? ''), (string)($in['credential'] ?? ''), $ctx), 'to' => self::secUrl()]);
        }
        status_header(404); exit;
    }
}
