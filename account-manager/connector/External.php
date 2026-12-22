<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Wp;
use MundoMasculino\Identity\{Engine, SessionRef};
use MundoMasculino\Identity\Factors\PasskeyLogin;
use MundoMasculino\Identity\Providers\GoogleOidc;
/** Entrada com o Google (OpenID Connect, só enforce) e passkeys sem senha. Desligado por padrão: sem opção ligada + client id + segredo legível, as rotas respondem 404 e nenhum botão aparece.
 *  Regras: o WP user vem SEMPRE do vínculo do motor (nunca de busca por e-mail); estado único em registro atômico de uso único + cookie por estado (httpOnly, Lax); redirect URI exata; staff nunca entra por aqui. */
final class External {
    public const OPT = 'mm_identity_google'; public const OPT_PK = 'mm_identity_passkeys'; public const OPT_CHECK = 'mm_identity_google_check';
    public const KEY_MIN = 32; public const SEAL = 'v2:'; private const STATE = 'mm_g_'; private const STATE_TTL = 600;
    public const MSG_KEY = 'Falta uma configuração de segurança no servidor (a chave de proteção do segredo). Peça ao suporte para configurar e tente de novo. Nada foi alterado.';
    /** @return array{on:bool,cid:string,sec:string} */ public static function config(): array { $o = (array)get_option(self::OPT, []); return ['on' => !empty($o['on']), 'cid' => (string)($o['cid'] ?? ''), 'sec' => (string)($o['sec'] ?? '')]; }
    /** Chave fora do banco: definida e com pelo menos KEY_MIN caracteres. Nunca é gerada nem rotacionada pelo plugin. */
    public static function keyOutsideDb(): bool { return defined('MM_IDENTITY_KEY') && is_string(MM_IDENTITY_KEY) && strlen(MM_IDENTITY_KEY) >= self::KEY_MIN; }
    /** Caixa do segredo do cliente Google. Chave derivada SOMENTE de MM_IDENTITY_KEY (domínio separado): não depende do segredo interno do motor, que pode ainda não existir. */
    private static function box(): \MundoMasculino\Identity\SecretBox { return new \MundoMasculino\Identity\SecretBox(hash_hmac('sha256', 'mm-google-client-secret/v2', (string)MM_IDENTITY_KEY)); }
    /** Sela o segredo. Sem chave, recusa. Antes de devolver, abre o próprio selo e compara: selo que não abre nunca é gravado. */
    public static function seal(string $plain): string {
        if (!self::keyOutsideDb()) throw new \RuntimeException(self::MSG_KEY);
        $b = self::box(); $boxed = $b->seal($plain);
        if (!hash_equals($plain, (string)$b->open($boxed))) throw new \RuntimeException('Não foi possível confirmar o segredo. Nada foi alterado. Tente de novo.');
        return self::SEAL . $boxed;
    }
    /** Abre um selo v2. Selo antigo (sem prefixo) ou sem chave devolve null. */
    public static function open(string $stored): ?string { if (!str_starts_with($stored, self::SEAL) || !self::keyOutsideDb()) return null; return self::box()->open(substr($stored, strlen(self::SEAL))); }
    /** Situação do segredo: ausente · antigo (selado antes da correção: digitar de novo) · sem_chave · ilegivel (a chave mudou) · ok. */
    public static function secretState(): string {
        $c = self::config(); if ($c['sec'] === '') return 'ausente'; if (!str_starts_with($c['sec'], self::SEAL)) return 'antigo';
        if (!self::keyOutsideDb()) return 'sem_chave'; return self::open($c['sec']) === null ? 'ilegivel' : 'ok';
    }
    public static function secretReadable(): bool { return self::secretState() === 'ok'; }
    /** Configurado = chave fora do banco + ID + segredo legível. NÃO significa ativo. */
    public static function validClientId(string $cid): bool { return preg_match('/\A[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com\z/', $cid) === 1; }
    public static function configured(): bool { $c = self::config(); return self::keyOutsideDb() && self::validClientId($c['cid']) && self::secretReadable(); }
    /** Ativo = modo enforce + ligado nas configurações + configurado. */
    public static function enabled(): bool { return Connector::mode() === 'enforce' && self::config()['on'] && self::configured(); }
    public static function passkeysEnabled(): bool { return Connector::mode() === 'enforce' && get_option(self::OPT_PK, '0') === '1'; }
    public static function redirectUri(): string { return add_query_arg('mm-google', 'callback', home_url('/')); }
    /** Grava a configuração em UMA escrita, só depois de validar tudo. Qualquer falha lança RuntimeException em PT-BR e deixa a configuração anterior intacta.
     *  $secret: null mantém, '' apaga, texto novo é selado. A auditoria nunca transforma uma gravação concluída em erro. */
    public static function save(bool $on, string $cid, ?string $secret, string $actor = ''): void {
        $cid = trim($cid); $old = self::config();
        if ($cid !== '' && !self::validClientId($cid)) throw new \RuntimeException('O ID do cliente está em formato inválido: copie de novo do Google Cloud (termina em .apps.googleusercontent.com).');
        $sealed = ($secret !== null && $secret !== '') ? self::seal($secret) : null; /* exige chave antes de selar */
        $sec = $secret === null ? $old['sec'] : ($secret === '' ? '' : (string)$sealed);
        if ($on) {
            if ($cid === '') throw new \RuntimeException('Para ativar, informe o ID do cliente.');
            if ($sec === '') throw new \RuntimeException('Para ativar, informe o segredo do cliente.');
            if (!self::keyOutsideDb()) throw new \RuntimeException(self::MSG_KEY);
            if (!str_starts_with($sec, self::SEAL)) throw new \RuntimeException('O segredo foi salvo antes da correção. Digite o segredo do cliente de novo.');
            if ($sealed === null && self::open($sec) === null) throw new \RuntimeException('O segredo salvo não pode mais ser lido. Digite o segredo do cliente de novo.');
            /* Ligar agora só quando o botão realmente aparece; uma opção já marcada antes continua salvável (a tela diz que não aparece). */
            if (!$old['on'] && Connector::mode() !== 'enforce') throw new \RuntimeException('O novo sistema de contas ainda não foi ligado na loja, então o botão do Google não apareceria. Salve com a opção desmarcada. Ligar o sistema é uma etapa separada, feita só com a sua autorização.');
        }
        Connector::internalSecret(); /* segredo interno pronto antes da gravação (criação atômica, uma única vez) */
        update_option(self::OPT, ['on' => $on, 'cid' => $cid, 'sec' => $sec], false);
        $now = self::config(); if ($now['on'] !== $on || $now['cid'] !== $cid || $now['sec'] !== $sec) throw new \RuntimeException('Não foi possível gravar. A configuração anterior foi mantida. Tente de novo.');
        try { Connector::engine()->audit('config.google', null, [], ['by' => $actor, 'enabled' => $on, 'secret_changed' => $secret !== null]); } catch (\Throwable) { /* auditoria falha não desfaz a gravação */ }
    }
    /** Registro de validação real: gravado só depois de uma troca de código bem-sucedida e de um ID token validado. Preso ao cliente e ao segredo atuais. */
    private static function recordValidation(): void { $c = self::config(); update_option(self::OPT_CHECK, ['at' => time(), 'cid' => hash('sha256', $c['cid']), 'sec' => hash('sha256', $c['sec'])], false); }
    public static function validation(): ?array {
        $r = get_option(self::OPT_CHECK); if (!is_array($r) || empty($r['at'])) return null; $c = self::config();
        return ($r['cid'] ?? '') === hash('sha256', $c['cid']) && ($r['sec'] ?? '') === hash('sha256', $c['sec']) ? ['at' => (int)$r['at']] : null;
    }
    /** Um único estado, na ordem dos pré-requisitos; "pronta" é o único em que o botão aparece. @return array{0:string,1:string} [código, texto para o lojista] */
    public static function readiness(): array {
        $c = self::config(); $on = $c['on'];
        $no = static fn(string $code, string $why) => [$code, ($on ? 'Ativado, mas o botão do Google ainda não aparece. ' : 'O botão do Google ainda não aparece. ') . $why];
        if ($c['cid'] === '' || $c['sec'] === '') return $no('incompleta', 'Falta informar o ' . ($c['cid'] === '' ? 'ID do cliente' : 'segredo do cliente') . ' do Google.');
        if (!self::validClientId($c['cid'])) return $no('invalida', 'O ID do cliente parece errado. Copie de novo no Google Cloud.');
        if (!self::keyOutsideDb()) return $no('ilegivel', 'Falta uma configuração de segurança no servidor. Fale com o suporte.');
        if (self::secretState() !== 'ok') return $no('ilegivel', 'O segredo salvo precisa ser digitado de novo. Cole o segredo do cliente e salve.');
        if (!is_file(dirname(__DIR__) . '/engine/vendor/autoload.php')) return $no('motor', 'A entrada com o Google não está disponível nesta instalação. Fale com o suporte.');
        if (Connector::mode() !== 'enforce') return $no('sem_ativacao', 'O Google está configurado, mas o novo sistema de contas ainda não foi ligado na loja. Por isso o botão não aparece. Ligar o sistema é uma etapa separada, feita só com a sua autorização.');
        if (!$on) return ['desligada', 'Tudo pronto. Marque "Ativar" e salve para o botão aparecer.'];
        return ['pronta', 'Funcionando. O botão do Google aparece no login e no cadastro.'];
    }
    /** Situação por pré-requisito (A1). Configurado não implica ativo; "validado" só com troca real com o Google. @return array<string,string> */
    public static function statusRows(): array {
        $c = self::config(); $mode = Connector::mode(); $v = self::validation();
        return [
            'situação' => self::readiness()[1],
            'chave' => self::keyOutsideDb() ? 'definida fora do banco' : 'ausente ou curta (mín. ' . self::KEY_MIN . ' caracteres)',
            'segredo interno' => Connector::hasInternalSecret() ? 'pronto' : 'ainda não criado',
            'ID do cliente' => $c['cid'] !== '' ? 'informado' : 'ausente',
            'segredo do cliente' => ['ausente' => 'ausente', 'antigo' => 'salvo antes da correção: digite novamente', 'sem_chave' => 'chave ausente: digite novamente depois de definir a chave', 'ilegivel' => 'ILEGÍVEL (a chave mudou): digite novamente', 'ok' => 'presente e legível'][self::secretState()],
            'modo de identidade' => ['off' => 'desligado', 'shadow' => 'sombra (WordPress autentica)', 'enforce' => 'ativo (motor autentica)'][$mode],
            'migração' => $mode === 'enforce' ? 'promovida' : 'pendente (exige modo ativo e promoção aprovada)',
            'configurado' => self::configured() ? 'sim' : 'não',
            'ativo' => self::enabled() ? 'sim' : 'não',
            'validação OAuth' => $v ? 'validada por troca real em ' . wp_date('d/m/Y H:i', $v['at']) : 'não validada (nenhuma troca real com o Google concluída)',
        ];
    }
    /** Texto único para a tela de configurações. */
    public static function statusText(): string { return self::readiness()[1]; } /* o painel mostra só a frase simples; statusRows() fica para testes e suporte */
    private static function provider(): ?GoogleOidc {
        $c = self::config(); $sec = self::open($c['sec']); if ($c['cid'] === '' || $sec === null) return null;
        $http = static function (string $url, ?array $post): array {
            if (defined('MM_IDENTITY_LAB_IDP') && function_exists('wp_get_environment_type') && wp_get_environment_type() === 'local') $url = preg_replace('#^https://(oauth2\.googleapis\.com|www\.googleapis\.com)#', rtrim((string)MM_IDENTITY_LAB_IDP, '/'), $url); /* só em ambiente local: nunca por opção do banco */
            $r = $post === null ? wp_remote_get($url, ['timeout' => 8]) : wp_remote_post($url, ['timeout' => 8, 'body' => $post]);
            if (is_wp_error($r) || wp_remote_retrieve_response_code($r) !== 200) throw new \RuntimeException('Falha ao falar com o Google.');
            $j = json_decode(wp_remote_retrieve_body($r), true); if (!is_array($j)) throw new \RuntimeException('Resposta inválida.'); return $j;
        };
        $cache = static function (string $k, ?array $v = null) { if ($v !== null) { set_transient('mm_' . $k, $v, HOUR_IN_SECONDS); return $v; } $x = get_transient('mm_' . $k); return is_array($x) ? $x : null; };
        $clock = new class implements \MundoMasculino\Identity\Clock { public function now(): int { return time(); } };
        $g = new GoogleOidc($c['cid'], $sec, Connector::internalSecret(), $http, $clock, $cache); Connector::engine()->enableProvider($g); return $g; /* o motor só aceita o provedor registrado, e só enquanto a rota está ligada */
    }
    public static function boot(): void {
        add_action('init', [self::class, 'route'], 1);
        add_action('woocommerce_login_form_end', [self::class, 'loginButtons']); add_action('woocommerce_register_form_end', static function () { if (!self::$slotUsed) echo self::button('register'); }); add_filter('archgti_mundom/auth/google', [self::class, 'coreSlot'], 10, 2);
        add_action('woocommerce_before_customer_login_form', [self::class, 'notice']);
        /* Rotas de identidade fora da especulação (o WordPress já exclui links com query; isto é a segunda barreira). */
        add_filter('wp_speculation_rules_href_exclude_paths', static fn($p) => array_merge((array)$p, ['/*\\?*mm-google=*', '/*\\?*mm-passkey=*']));
        add_shortcode('mm_google_button', static fn($a) => self::button((($a['mode'] ?? '') === 'register') ? 'register' : 'login'));
        add_shortcode('mm_passkey_button', static fn() => self::passkeyButton());
    }
    /** Cabeçalhos das rotas de identidade: nada em cache, sem referrer, sem indexação. */
    private static function nocache(): void { if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true); nocache_headers(); header('Cache-Control: no-store, private, max-age=0', true); header('Pragma: no-cache'); header('Referrer-Policy: no-referrer', true); header('X-LiteSpeed-Cache-Control: no-cache, no-store'); header('X-Robots-Tag: noindex'); do_action('litespeed_control_set_nocache', 'mm-identity'); }
    private static function ctx(): array { return ['ip' => Connector::ip(), 'ua' => (string)($_SERVER['HTTP_USER_AGENT'] ?? '')]; }
    private static function back(string $code, ?string $to = null): void { $u = $to ?: (function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/')); wp_safe_redirect(add_query_arg('mm-g', $code, $u)); exit; }
    /** Prefetch/prerender do navegador: negado antes de qualquer efeito (sem OAuth, sem estado, sem cookie). */
    private static function speculative(): bool { foreach (['HTTP_PURPOSE', 'HTTP_SEC_PURPOSE', 'HTTP_X_MOZ'] as $h) { $v = strtolower((string)($_SERVER[$h] ?? '')); if (str_contains($v, 'prefetch') || str_contains($v, 'prerender')) return true; } return false; }
    public static function route(): void {
        if (isset($_GET['mm-google']) || isset($_GET['mm-passkey'])) { self::nocache(); if (self::speculative()) { status_header(403); exit; } }
        if (isset($_GET['mm-google'])) {
            if (!self::enabled()) { status_header(404); exit; }
            $a = sanitize_key((string)$_GET['mm-google']); if ($a === 'start') self::start(); elseif ($a === 'callback') self::callback(); else { status_header(404); exit; }
        }
        if (isset($_GET['mm-passkey'])) self::passkey(sanitize_key((string)$_GET['mm-passkey']));
    }
    /** Destino de retorno: só dentro da própria loja (http/https, mesmo host). Vazio = destino padrão. */
    public static function safeTarget(string $u): string {
        $u = trim($u); if ($u === '' || strlen($u) > 2048 || preg_match('/[\x00-\x1F\x7F\\\\]/', $u) || str_starts_with($u, '//')) return '';
        $abs = str_starts_with($u, '/') ? home_url($u) : $u; $scheme = wp_parse_url($abs, PHP_URL_SCHEME); $host = wp_parse_url($abs, PHP_URL_HOST);
        return in_array($scheme, ['http', 'https'], true) && is_string($host) && strcasecmp($host, (string)wp_parse_url(home_url('/'), PHP_URL_HOST)) === 0 ? $abs : '';
    }
    /** Inicia o fluxo. login: GET público; link/reauth: só POST autenticado com nonce da sessão (evita CSRF que vincule a conta do atacante). */
    public static function start(string $forced = ''): void {
        $purpose = $forced !== '' ? $forced : sanitize_key((string)($_REQUEST['purpose'] ?? 'login')); $row = Connector::currentRow() ?: '';
        if ($purpose !== 'login') { if ($row === '' || ($forced === '' && (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !wp_verify_nonce((string)($_POST['_mm_nonce'] ?? ''), 'mm_sec_' . $row)))) { status_header(403); exit; } }
        elseif (is_user_logged_in()) self::back('already');
        if (!in_array($purpose, ['login', 'link', 'reauth'], true)) { status_header(400); exit; }
        if ($purpose === 'login') self::guardLoginStart();
        $p = self::provider(); if (!$p) { status_header(404); exit; }
        $state = bin2hex(random_bytes(32)); $nonce = bin2hex(random_bytes(24)); $to = self::safeTarget(isset($_REQUEST['redirect_to']) ? (string)wp_unslash($_REQUEST['redirect_to']) : '');
        if (!self::putState($state, ['n' => $nonce, 'p' => $purpose, 'row' => $row, 'to' => $to, 'exp' => time() + self::STATE_TTL])) { status_header(503); exit; }
        setcookie(self::cookie($state), $state, ['expires' => time() + self::STATE_TTL, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']); /* Lax: Strict não voltaria do Google. Um cookie por estado: abas paralelas não se atrapalham. */
        wp_redirect($p->authorizationUrl($state, $nonce, self::redirectUri())); exit; /* host fixo do Google, montado no provedor */
    }
    /** O desafio anti-robô é exigido para iniciar o OAuth do cliente? (serviço único do Core; sem o Core nada é exigido) */
    public static function startNeedsChallenge(): bool {
        return (bool) apply_filters('mundom_turnstile_required', false, 'google');
    }

    /** Início do login com o Google: ação explícita do cliente (POST, mesma origem) e desafio verificado no servidor.
     *  O desafio é consumido AQUI e só aqui; o retorno do Google não pede outro, porque o estado de uso único já nasceu depois dele. */
    private static function guardLoginStart(): void {
        /* Sem o serviço de desafio do Core (versão antiga) não há como verificar nada: falha fechada, nunca o início aberto. */
        if (!has_filter('mundom_turnstile_required')) {
            self::back('challenge');
        }

        /* POST, mesma origem e limite valem SEMPRE: o lojista pode desligar o desafio, mas o início nunca é um link. */
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            self::back('challenge');
        }

        if (!self::sameOrigin()) {
            status_header(403);
            exit;
        }

        if (!self::startRateAllowed()) {
            status_header(429);
            header('Retry-After: 60');
            exit;
        }

        if (!self::startNeedsChallenge()) {
            return;
        }

        $verdict = apply_filters('mundom_turnstile_check', new \WP_Error('mundom_turnstile_unavailable', 'indisponível'), 'google');
        if ($verdict !== true) {
            self::back('challenge');
        }
    }

    /** Origem do navegador: quando enviada, tem de ser a própria loja. Pedido de outro site não inicia o fluxo. */
    private static function sameOrigin(): bool {
        $site = wp_parse_url(home_url('/'));
        $fetchSite = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? ''));
        if ($fetchSite !== '' && !in_array($fetchSite, ['same-origin', 'same-site'], true)) {
            return false;
        }

        $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin === '') {
            $origin = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        }

        $got = $origin !== '' ? wp_parse_url($origin) : false;
        if (!is_array($got) || empty($site['host']) || empty($got['host']) || empty($got['scheme'])) {
            return false;
        }

        $scheme = strtolower((string) ($site['scheme'] ?? 'https'));
        $port = static fn(array $u, string $sc): int => (int) ($u['port'] ?? ($sc === 'https' ? 443 : 80));

        return strtolower($got['scheme']) === $scheme
            && strcasecmp($got['host'], $site['host']) === 0
            && $port($got, strtolower($got['scheme'])) === $port($site, $scheme);
    }

    /** Limite por IP para o início do fluxo: só barra inundação (o desafio é o controle real); alto de propósito, porque lojas atrás de proxy podem dividir endereço. */
    private static function startRateAllowed(): bool {
        global $wpdb;
        $ip = (string) apply_filters('mundom_client_ip', Connector::ip());
        $bucket = (int) floor(time() / 600);
        $name = '_mm_gs_' . $bucket . '_' . substr(hash('sha256', $ip), 0, 24);
        $written = $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = CAST(option_value AS UNSIGNED) + 1", $name));
        $count = (int) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name));
        /* Baldes antigos saem aos poucos: um lote pequeno por início. */
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s LIMIT 20", $wpdb->esc_like('_mm_gs_') . '%', '_mm_gs_' . ($bucket - 1) . '_'));

        /* Falha de escrita ou de leitura recusa: um contador ilegível não pode valer zero. */
        return $written !== false && $count >= 1 && $count <= self::START_RATE_MAX;
    }

    /** Cookie de um estado específico (nome derivado do próprio estado). */
    private static function cookie(string $state): string { return 'mm_g_' . substr(hash('sha256', $state), 0, 16); }
    private static function clear(string $state): void { setcookie(self::cookie($state), '', ['expires' => time() - 3600, 'path' => COOKIEPATH ?: '/', 'domain' => COOKIE_DOMAIN ?: '', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']); }
    private static function stateKey(string $state): string { return self::STATE . hash('sha256', $state); }
    /** Grava o estado uma única vez (INSERT IGNORE sobre nome único: nunca sobrescreve outro estado). Remove registros vencidos (lote pequeno). */
    private static function putState(string $state, array $rec): bool {
        global $wpdb; $like = $wpdb->esc_like(self::STATE) . '%'; $now = time();
        foreach ((array)$wpdb->get_results($wpdb->prepare("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 50", $like), ARRAY_A) as $old) {
            $o = json_decode((string)$old['option_value'], true); if (is_array($o) && (int)($o['exp'] ?? 0) < $now) $wpdb->delete($wpdb->options, ['option_name' => $old['option_name'], 'option_value' => $old['option_value']]);
        }
        return $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::stateKey($state), wp_json_encode($rec))) === 1;
    }
    /** Uso único: a remoção condicional ao MESMO valor é a autoridade. Só uma requisição concorrente recebe 1 linha afetada. */
    public static function consumeState(string $state): ?array {
        global $wpdb; if (preg_match('/\A[a-f0-9]{64}\z/', $state) !== 1) return null;
        $name = self::stateKey($state); $val = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name));
        if (!is_string($val)) return null;
        if ($wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $name, $val)) !== 1) return null;
        wp_cache_delete($name, 'options'); $rec = json_decode($val, true);
        return is_array($rec) && (int)($rec['exp'] ?? 0) >= time() ? $rec : null;
    }
    public static function callback(): void {
        $raw = isset($_GET['state']) ? (string)wp_unslash($_GET['state']) : ''; /* formato exato: nada é removido ou "corrigido" */
        if (preg_match('/\A[a-f0-9]{64}\z/', $raw) !== 1) self::back('fail');
        $ck = isset($_COOKIE[self::cookie($raw)]) ? (string)$_COOKIE[self::cookie($raw)] : '';
        self::clear($raw); /* o cookie deste estado sai sempre */
        $st = ($ck !== '' && hash_equals($ck, $raw)) ? self::consumeState($raw) : null; /* só o navegador que começou consome */
        if (!is_array($st)) self::back('fail');
        if (isset($_GET['error']) || empty($_GET['code'])) self::back('cancel');
        $p = self::provider(); $e = Connector::engine(); $ctx = self::ctx(); if (!$p) self::back('fail');
        try { $cl = $p->exchange((string)wp_unslash($_GET['code']), (string)$st['n'], self::redirectUri(), $raw); } catch (\Throwable) { self::back('fail'); }
        self::recordValidation(); /* troca real e ID token validado */
        $row = (string)$st['row']; $cur = Connector::currentRow();
        if ($st['p'] === 'link' || $st['p'] === 'reauth') {
            if ($row === '' || $cur !== $row) self::back('fail', self::secUrl()); /* a sessão que começou é a que termina */
            if ($st['p'] === 'link') {
                $owner = email_exists($cl['email']); /* e-mail do Google de outra conta da loja: recusa (L2) */
                if ($owner && (int)$owner !== (int)get_current_user_id()) { $acct = (string)(Connector::store()->find('sessions', ['id' => $row])['account_id'] ?? ''); $e->audit('account.link_refused_email', $acct !== '' ? $acct : null, $ctx, ['provider' => 'google']); self::back('linkfail', self::secUrl()); }
                self::back($e->linkExternal(new SessionRef($row), 'google', $cl, $ctx) ? 'linked' : 'linkfail', self::secUrl());
            }
            self::back($e->reauthenticateExternal($row, 'google', $cl, $ctx) ? 'reauth' : 'fail', self::secUrl());
        }
        if (is_user_logged_in()) self::back('already');
        $new = !$e->linkedAccount('google', $cl['subject']);
        if ($new && $cl['email_verified'] && email_exists($cl['email'])) self::back('exists'); /* e-mail já é de conta da loja: só entra com a senha e vincula em Segurança */
        $r = $e->loginExternal('google', $cl, $ctx); if (!empty($r['link_required'])) self::back('exists');
        $acc = !empty($r['ok']) ? (string)$r['account'] : (!empty($r['mfa']) ? (string)$e->mfaChallengeAccount((string)$r['challenge']) : ''); if ($acc === '') self::back('fail');
        $wp = self::project($e, $acc, $cl['email'], $new); if (!$wp || !Connector::isCustomer($wp)) { if (!$new && !empty($r['ok'])) $e->revoke($acc, (string)($e->sessionRow($r['session'])['id'] ?? ''), $ctx); self::back('fail'); }
        if ($st['to'] !== '') $_REQUEST['redirect_to'] = $st['to'];
        if (!empty($r['mfa'])) { Mfa::start((string)$r['challenge'], $wp); self::back('fail'); } /* segundo passo na página própria; chega lá com redirecionamento e exit */
        Connector::trust($wp->ID, (string)$r['session']); wp_set_current_user($wp->ID); wp_set_auth_cookie($wp->ID, true);
        wp_safe_redirect($st['to'] ?: (function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/'))); exit;
    }
    /** Usuário do WordPress da conta: SÓ pelo vínculo do motor. Conta nova do Google ganha o usuário comercial (cliente) agora, sem aproveitar usuário existente. */
    /** Projeta a conta na loja; se uma conta NOVA não conseguir usuário, desfaz o que nasceu para a próxima tentativa começar limpa. */
    private static function project(\MundoMasculino\Identity\Engine $e, string $acc, string $email, bool $new): ?\WP_User {
        try { $u = self::wpUser($acc, $email); } catch (\Throwable) { $u = null; }
        if (!$u && $new) $e->discardUnprojected($acc);
        return $u;
    }
    private static function wpUser(string $acc, string $email): ?\WP_User {
        $l = Connector::store()->find('links', ['account_id' => $acc, 'provider' => Connector::PROVIDER]); if ($l) { $u = get_userdata((int)$l['external_id']); return $u ?: null; }
        if (email_exists($email)) return null;
        $login = sanitize_user($email, true); if ($login === '' || username_exists($login)) $login = 'g' . bin2hex(random_bytes(6));
        $id = wp_insert_user(['user_login' => $login, 'user_email' => $email, 'user_pass' => wp_generate_password(48, true, true), 'role' => 'customer']); if (is_wp_error($id)) return null;
        try { Connector::store()->insert('links', ['account_id' => $acc, 'provider' => Connector::PROVIDER, 'external_id' => (string)$id]); } catch (\Throwable) { require_once ABSPATH . 'wp-admin/includes/user.php'; wp_delete_user((int)$id); return null; } /* usuário sem vínculo não fica para trás */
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
        $a = self::startNeedsChallenge() ? self::challengedButton($label, $to) : self::plainButton($label, $to);
        $a .= self::intentScript();
        if ($bare) return $a; /* dentro da moldura nativa do Core: o divisor "ou com e-mail" é dela */
        return self::css() . '<div class="mm-alt"><div class="mm-or" aria-hidden="true">ou</div>' . $a . '</div>';
    }
    private const START_RATE_MAX = 60;

    private static bool $intentPrinted = false;

    /** MUNDO-238: só com gesto real sobre o botão do Google (mouse, toque ou teclado), prepara a conexão com o Google (DNS + TCP + TLS medidos em ~120 ms).
     *  Nada é pedido ao servidor da loja, nada é lido dos campos, nenhum OAuth nem desafio é iniciado. Respeita economia de dados e rede lenta. Desligar: MM_AUTH_INTENT_OFF ou o filtro mm_identity_auth_intent. */
    private static function intentScript(): string {
        if (self::$intentPrinted || (defined('MM_AUTH_INTENT_OFF') && MM_AUTH_INTENT_OFF) || !apply_filters('mm_identity_auth_intent', true)) {
            return '';
        }

        self::$intentPrinted = true;

        return '<script>(function () {
    var done = false;
    function constrained() {
        var c = navigator.connection;
        return !!(c && (c.saveData || /(^|-)2g$/.test(c.effectiveType || "")));
    }
    function prepare(event) {
        var target = event.target && event.target.closest ? event.target.closest(".mm-gbtn") : null;
        if (!target || done || constrained() || document.visibilityState !== "visible") return;
        done = true;
        var link = document.createElement("link");
        link.rel = "preconnect";
        link.href = "https://accounts.google.com";
        link.crossOrigin = "";
        document.head.appendChild(link);
    }
    document.addEventListener("pointerover", function (e) { if (e.pointerType === "mouse") prepare(e); }, { passive: true });
    document.addEventListener("touchstart", prepare, { passive: true });
    document.addEventListener("keyup", function (e) { if (e.key === "Tab") prepare({ target: document.activeElement }); }, { passive: true });
})();</script>';
    }

    /** Botão sem desafio (lojista desligou a proteção): continua sendo um POST de mesma origem, nunca um link. O botão fica dentro do formulário de login, então o POST é montado por script. */
    private static function plainButton(string $label, string $to): string {
        $fields = wp_json_encode(array_filter(['purpose' => 'login', 'redirect_to' => $to]));
        $url = esc_url(add_query_arg('mm-google', 'start', home_url('/')));
        $js = '(function(){if(window.__mmgPost)return;window.__mmgPost=1;document.addEventListener("click",function(e){var b=e.target&&e.target.closest?e.target.closest("[data-mm-post]"):null;if(!b)return;e.preventDefault();if(b.getAttribute("aria-busy")==="true")return;b.setAttribute("aria-busy","true");var f=document.createElement("form");f.method="post";f.action=b.getAttribute("data-mm-post");var d={};try{d=JSON.parse(b.getAttribute("data-mm-fields")||"{}")}catch(x){}Object.keys(d).forEach(function(k){var i=document.createElement("input");i.type="hidden";i.name=k;i.value=d[k];f.appendChild(i)});document.body.appendChild(f);f.submit()})})();';

        return '<button type="button" class="mm-gbtn" data-mm-post="' . esc_attr($url) . '" data-mm-fields="' . esc_attr((string) $fields) . '">' . self::g() . '<span>' . esc_html($label) . '</span></button><script>' . $js . '</script>';
    }

    /** Botão com desafio: o botão fica DENTRO do formulário de login do WooCommerce, então não pode ser outro <form> (HTML inválido).
     *  O script do Core monta o POST (com a resposta do desafio) só com o botão liberado; a trava real é do servidor. */
    private static function challengedButton(string $label, string $to): string {
        ob_start();
        do_action('mundom_turnstile_widget', 'google');
        $widget = (string) ob_get_clean();

        $attributes = [
            'type' => 'button',
            'class' => 'mm-gbtn',
            'aria-disabled' => 'true',
            'data-ag-locked' => '',
            'data-ag-post' => esc_url(add_query_arg('mm-google', 'start', home_url('/'))),
            'data-ag-fields' => wp_json_encode(array_filter(['purpose' => 'login', 'redirect_to' => $to])),
        ];

        $html = '<div class="mm-gwrap"><button';
        foreach ($attributes as $name => $value) {
            $html .= ' ' . $name . '="' . esc_attr((string) $value) . '"';
        }
        $html .= '>' . self::g() . '<span>' . esc_html($label) . '</span></button>' . $widget . '</div>';

        return $html;
    }
    /** Moldura de acesso do Core (filtro archgti_mundom/auth/google): o botão ocupa o lugar do marcador "em breve" e o fallback abaixo do formulário não repete. */
    public static function coreSlot($html, $mode = 'login') { $b = self::button($mode === 'register' ? 'register' : 'login', 'login', true); if ($b === '') return $html; self::$slotUsed = true; self::css(); return $b; }
    private static bool $slotUsed = false;
    /** Estilos vivem no Core (assets/frontend/auth.css, handle archgti-mundom-auth); aqui só garantimos o enfileiramento. */
    public static function css(): string { if (function_exists('wp_enqueue_style') && wp_style_is('archgti-mundom-auth', 'registered')) wp_enqueue_style('archgti-mundom-auth'); return ''; }
    public static function loginButtons(): void { if (!self::$slotUsed) echo self::button('login'); echo self::passkeyButton(); }
    public static function notice(): void {
        $m = ['exists' => 'Já existe uma conta com este e-mail. Entre com sua senha e vincule o Google na página Segurança da sua conta.', 'fail' => 'Não foi possível entrar com o Google. Tente de novo ou use seu e-mail e senha.', 'cancel' => 'Entrada com o Google cancelada. Você pode usar seu e-mail e senha.', 'challenge' => 'Confirme a verificação de segurança e toque em Google de novo.'];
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
