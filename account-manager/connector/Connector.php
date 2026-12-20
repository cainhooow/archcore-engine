<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Wp;
use MundoMasculino\Identity\{Clock, Engine, LegacyCredentialSink, Mailer, Migration, Scheduler};
use MundoMasculino\Identity\Factors\TotpFactor;
/** Conector WordPress/WooCommerce. O motor é a autoridade de identidade; o usuário do WordPress continua sendo a projeção comercial (ID, pedidos, endereços).
 *  Modos (opção mm_identity_mode): off (nada muda) · shadow (migração em sombra, o WordPress autentica) · enforce (clientes autenticam só pelo motor). Equipe nunca é afetada. */
final class Connector {
    public const CRON = 'mm_identity_purge'; public const OPT_MODE = 'mm_identity_mode'; public const OPT_SECRET = 'mm_identity_secret'; public const PROVIDER = 'wordpress';
    private static ?Engine $engine = null; private static ?WpdbStore $store = null; /** @var array<int,array{sid:string,row:string}> */ private static array $ok = []; private static ?string $currentRow = null;  /** @var array<int,true> */ private static array $fresh = [];
    /** Segredo interno do motor: criado uma única vez (INSERT IGNORE sobre nome único) e relido direto do banco.
     *  Não usa get_option: o cache de "opção ausente" (notoptions) faria uma criação recém-feita parecer inexistente. */
    public static function internalSecret(): string {
        global $wpdb; $read = static fn(): string => (string)$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPT_SECRET));
        if (strlen($read()) < 32) {
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPT_SECRET, bin2hex(random_bytes(32))));
        }
        wp_cache_delete(self::OPT_SECRET, 'options'); wp_cache_delete('notoptions', 'options');
        $s = $read(); if (strlen($s) < 32) throw new \RuntimeException('Segredo interno do motor indisponível.');
        return $s;
    }
    public static function hasInternalSecret(): bool { global $wpdb; return strlen((string)$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPT_SECRET))) >= 32; }
    /** Carrega motor e conector mesmo com o modo desligado (somente leitura/administração pelo ArchPanel). */
    public static function load(): bool {
        if (class_exists(self::class, false) && class_exists(Engine::class, false)) return true;
        $d = WP_PLUGIN_DIR . '/account-manager'; if (!is_file($d . '/engine/vendor/autoload.php')) return false;
        require_once $d . '/engine/vendor/autoload.php'; return true;
    }
    public static function mode(): string { $m = (string)get_option(self::OPT_MODE, 'off'); return in_array($m, ['shadow', 'enforce'], true) ? $m : 'off'; }
    public static function store(): WpdbStore { global $wpdb; return self::$store ??= new WpdbStore($wpdb); }
    public static function engine(): Engine {
        if (self::$engine) return self::$engine;
        $secret = self::internalSecret();
        $clock = new class implements Clock { public function now(): int { return time(); } };
        $mail = new class implements Mailer { public function send(string $to, string $t, array $v): void { wp_mail($to, self::subject($t), self::body($t, $v)); } private static function subject(string $t): string { return ['verify_email' => 'Confirme seu e-mail', 'recover' => 'Redefinir sua senha', 'register_existing' => 'Você já tem uma conta', 'factor_removed' => 'Um método de segurança foi removido', 'password_changed' => 'Sua senha foi alterada', 'mfa_locked' => 'Tentativas de verificação bloqueadas', 'provider_linked' => 'Entrada com o Google ativada na sua conta', 'provider_unlinked' => 'Entrada com o Google removida da sua conta', 'passkey_added' => 'Uma chave de acesso foi adicionada à sua conta'][$t] ?? 'Aviso da sua conta'; } private static function body(string $t, array $v): string { return 'Aviso de segurança da sua conta Mundo Masculino (' . $t . '). Se não foi você, redefina sua senha.' . (isset($v['token']) ? "\n" . add_query_arg('mm-token', $v['token'], function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : home_url('/')) : ''); } };
        $q = new class implements Scheduler { public function defer(callable $f): void { add_action('shutdown', $f); } }; /* depois da resposta ao cliente; sem diferença de tempo observável */
        self::$engine = new Engine(self::store(), $clock, $mail, $q, $secret); self::$engine->mfa()->register(new TotpFactor(self::store(), $clock, self::$engine->box()));
        self::$engine->setRevocationListener([self::class, 'onRevoke']);
        self::$engine->setOfferedMethods(static fn(): array => class_exists(External::class) ? array_values(array_filter([External::enabled() ? 'google' : null, External::passkeysEnabled() ? 'passkey' : null])) : []);
        return self::$engine;
    }
    /** Cliente = só papéis de cliente. Qualquer papel de equipe (inclusive junto com cliente) mantém o fluxo do WordPress. */
    public static function isCustomer(\WP_User $u): bool { $r = (array)$u->roles; return $r && !array_diff($r, Migration::CUSTOMER_ROLES); }
    public static function ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); } /* o servidor web é dono do REMOTE_ADDR; nada de cabeçalhos do visitante (igual ao AUTH-03) */
    public static function boot(): void {
        if (self::mode() === 'off') return;
        add_action(self::CRON, [self::class, 'purge']); add_action('init', static function () { if (!wp_next_scheduled(self::CRON)) wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON); }, 30);
        add_action('woocommerce_created_customer', [self::class, 'adopt'], 10, 1);
        add_action('deleted_user', [self::class, 'onUserDeleted'], 10, 1);
        add_action('wp_set_password', [self::class, 'onPasswordSet'], 10, 2); add_action('profile_update', [self::class, 'onProfileUpdate'], 10, 2);
        if (self::mode() !== 'enforce') return;
        add_filter('authenticate', [self::class, 'authenticate'], 30, 3);
        add_filter('authenticate', [self::class, 'guard'], 99, 1);
        Account::boot(); Mfa::boot(); External::boot();
        add_filter('attach_session_information', [self::class, 'newCustomerSession'], 5, 2); add_filter('attach_session_information', [self::class, 'attach'], 10, 2);
        add_filter('determine_current_user', [self::class, 'validate'], 99);
        add_action('init', [self::class, 'recheck'], 0); /* outro plugin pode ter resolvido o usuário atual antes deste filtro existir */
        add_action('wp_logout', [self::class, 'logout']);
        add_filter('wp_is_application_passwords_available_for_user', fn($ok, $u) => $ok && !self::isCustomer($u), 10, 2);
    }
    /** Cliente apagado no WordPress: a conta do motor é apagada junto (sessões, credenciais e fatores caem; o e-mail é anonimizado). Sem isso sobrava uma conta ativa sem usuário. */
    public static function onUserDeleted($uid): void {
        try {
            $s = self::store(); $l = $s->find('links', ['provider' => self::PROVIDER, 'external_id' => (string)(int)$uid]); if (!$l) return;
            self::engine()->erase((string)$l['account_id'], ['by' => 'wp_delete_user']); $s->delete('links', ['account_id' => $l['account_id'], 'provider' => self::PROVIDER]);
        } catch (\Throwable $t) { error_log('[mm-identity] exclusão de usuário não refletida no motor: ' . get_class($t)); }
    }
    public static function currentRow(): ?string { return self::$currentRow; }
    /** Contexto confiável: o usuário foi autenticado nesta requisição por um passo que o motor concluiu (usado pelo segundo passo de MFA). */
    public static function trust(int $uid, string $sid): void { $r = self::engine()->sessionRow($sid); if ($r) self::$ok[$uid] = ['sid' => $sid, 'row' => (string)$r['id']]; }
    public static function authenticate($user, $login, $pass) {
        if ($user instanceof \WP_User && !self::isCustomer($user) || $login === '' || $pass === '') return $user;
        $wp = is_email($login) ? get_user_by('email', $login) : get_user_by('login', $login); if (!$wp) $wp = get_user_by('login', $login);
        if (!$wp || !self::isCustomer($wp)) return $user; /* usuário inexistente ou equipe: fluxo do WordPress */
        if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) return new \WP_Error('mm_identity_required', 'Entrada de cliente é feita pelo login da loja.'); /* XML-RPC não tem uso para cliente e não cria sessão do motor */
        $e = self::engine(); $acc = $e->linkedAccount(self::PROVIDER, (string)$wp->ID);
        $ctx = ['ip' => self::ip(), 'ua' => (string)($_SERVER['HTTP_USER_AGENT'] ?? '')];
        $r = $acc ? $e->login((string)$wp->user_email, (string)$pass, $ctx) : ['ok' => false];
        if (!empty($r['ok']) && $r['account'] === $acc) { $row = $e->sessionRow($r['session']); self::$ok[$wp->ID] = ['sid' => $r['session'], 'row' => (string)$row['id']]; return $wp; }
        if (!empty($r['mfa'])) return Mfa::start((string)$r['challenge'], $wp); /* segundo passo em página própria: serve wp-login, Woo e [mundomauth] */
        return new \WP_Error('incorrect_password', (string)($r['error'] ?? 'E-mail ou senha incorretos.'));
    }
    /** Fecha todos os caminhos alternativos (wp-login, XML-RPC, senha de aplicativo, formulário do Woo): cliente só entra se o motor autenticou nesta requisição. */
    public static function guard($user) { return $user instanceof \WP_User && self::isCustomer($user) && !isset(self::$ok[$user->ID]) ? new \WP_Error('mm_identity_required', 'Entrada de cliente é feita pelo login da loja.') : $user; }
    public static function attach(array $session, $uid): array { if (isset(self::$ok[(int)$uid])) $session['mm_row'] = self::$ok[(int)$uid]['row']; return $session; }
    /** A cada requisição de cliente, a sessão do WordPress só vale se a sessão do motor continuar ativa (revogação, suspensão e expiração valem na hora). */
    public static function validate($uid) {
        if (!$uid || isset(self::$ok[(int)$uid])) return $uid; $u = get_userdata((int)$uid); if (!$u || !self::isCustomer($u)) return $uid;
        $p = wp_parse_auth_cookie('', 'logged_in'); $tok = $p['token'] ?? ''; $s = $tok ? \WP_Session_Tokens::get_instance((int)$uid)->get($tok) : null; $row = is_array($s) ? ($s['mm_row'] ?? '') : '';
        if ($row === '' || !self::engine()->sessionActive((string)$row)) { if ($tok) \WP_Session_Tokens::get_instance((int)$uid)->destroy($tok); return 0; }
        self::$currentRow = (string)$row; return $uid;
    }
    public static function recheck(): void { $uid = get_current_user_id(); if ($uid && self::validate($uid) === 0) wp_set_current_user(0); }
    public static function logout(): void { if (self::$currentRow) { $r = self::store()->find('sessions', ['id' => self::$currentRow]); if ($r) self::engine()->revoke((string)$r['account_id'], self::$currentRow); } }
    public static function onRevoke(string $accountId, ?string $rowId): void {
        $l = self::store()->find('links', ['account_id' => $accountId, 'provider' => self::PROVIDER]); if (!$l) return;
        if ($rowId === null) \WP_Session_Tokens::get_instance((int)$l['external_id'])->destroy_all(); /* uma sessão específica é barrada por validate() na próxima requisição */
    }
    /** Cliente novo do Woo entra no motor (herda o hash do WordPress como credencial legada). */
    public static function adopt(int $uid): void {
        $u = get_userdata($uid); if (!$u || !self::isCustomer($u)) return; $e = self::engine(); if ($e->linkedAccount(self::PROVIDER, (string)$uid)) return; self::$fresh[$uid] = true;
        try { $e->importLegacy((string)$u->user_email, (string)$u->user_pass, self::PROVIDER, (string)$uid, 'customer', [], true, self::mode() === 'enforce' ? 'engine' : 'wordpress', 'live'); } catch (\Throwable) { /* conta já existe: a migração em lote resolve */ }
    }
    /** Escrita dupla pelo HASH (nunca pela senha em texto): vale para qualquer caminho que grave user_pass (Woo "Detalhes da conta", redefinição, ArchPanel). O hash do WordPress segue válido para rollback. */
    public static function syncCredential(int $uid, ?string $oldEmail = null): void {
        if (self::mode() !== 'enforce') return; clean_user_cache($uid); $u = get_userdata($uid); if (!$u || !self::isCustomer($u)) return;
        $e = self::engine(); $acc = $e->linkedAccount(self::PROVIDER, (string)$uid); if (!$acc) return;
        $e->adoptAuthorityHash($acc, (string)$u->user_pass, self::$currentRow);
        if ($oldEmail !== null && strtolower($oldEmail) !== strtolower((string)$u->user_email)) $e->changeEmailFromAuthority($acc, (string)$u->user_email);
    }
    public static function onPasswordSet($plain, $uid): void { self::syncCredential((int)$uid); }
    public static function onProfileUpdate($uid, $old = null): void { self::syncCredential((int)$uid, $old ? (string)$old->user_email : null); }
    /** Cliente criado nesta requisição (cadastro/checkout): entra no motor e ganha a sessão do motor quando o WooCommerce abrir o cookie. */
    public static function newCustomerSession(array $session, $uid): array {
        $uid = (int)$uid; if (isset(self::$ok[$uid]) || !isset(self::$fresh[$uid])) return $session;
        $acc = self::engine()->linkedAccount(self::PROVIDER, (string)$uid); $t = $acc ? self::engine()->openTrustedSession($acc, 'registration', ['ip' => self::ip(), 'ua' => (string)($_SERVER['HTTP_USER_AGENT'] ?? '')]) : null;
        if ($t) { $r = self::engine()->sessionRow($t['session']); self::$ok[$uid] = ['sid' => $t['session'], 'row' => (string)$r['id']]; }
        return $session;
    }
    /** Exclusão de conta (LGPD) depois da carência, em duas fases duráveis e reexecutáveis (MUNDO-229):
     *  1) a conta passa a 'purging' (reivindicação atômica no motor); 2) o trabalho do WordPress/WooCommerce roda (apagadores oficiais paginados com cursor persistido,
     *  anonimização do usuário); 3) SÓ ENTÃO o motor marca 'erased'. Falha em qualquer ponto deixa a conta em 'purging' e o próximo agendamento retoma.
     *  Pedidos e dados fiscais do WooCommerce são preservados (retenção legal): a opção de remover dados de pedido é fixada em 'no' durante o apagamento.
     *  Concorrência: uma trava global (INSERT IGNORE atômico, com validade) impede duas execuções simultâneas; a reivindicação CAS protege contra cancelamento. */
    public const PURGE_LOCK = 'mm_identity_purge_lock'; public const PURGE_PAGES = 50; public const PURGE_LEASE = 600; public const PURGE_BATCH = 25;
    public static function purge(): int {
        if (!self::purgeLock($mine)) return 0;
        try {
            $e = self::engine(); $n = 0;
            $beat = static function () use (&$mine): bool { return self::purgeRenew($mine); };   /* batimento: a posse da trava é reconferida antes de cada etapa que muda dados */
            /* sem limite na consulta: contas que não podem avançar (equipe, apagador com falha) não podem travar a fila das demais */
            foreach ($e->purgeCandidates(PHP_INT_MAX) as $a) {
                if ($n >= self::PURGE_BATCH) break;
                if (!$beat()) break;   /* trava assumida por outro processo (execução passou da validade): para sem tocar em mais nada */
                try { if (self::purgeOne($e, $a, $beat)) $n++; } catch (\Throwable $t) { self::purgeRetry($e, $a, 'exception'); }
            }
            return $n;
        } finally { self::purgeUnlock($mine); }
    }
    private static function purgeLock(&$mine): bool {
        global $wpdb; $mine = (string)time() . ':' . bin2hex(random_bytes(6));
        if ($wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::PURGE_LOCK, $mine)) === 1) return true;
        $cur = (string)$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::PURGE_LOCK));
        if ($cur === '' || (int)$cur + self::PURGE_LEASE > time()) return false;   /* outro processo ativo */
        return $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $mine, self::PURGE_LOCK, $cur)) === 1;   /* só um vence a troca da trava vencida */
    }
    /** Renova a validade só se a trava ainda é deste processo; falso = perdida (outro processo a assumiu depois de vencer). */
    private static function purgeRenew(string &$mine): bool {
        global $wpdb; $tok = substr($mine, (int)strpos($mine, ':') + 1); $new = time() . ':' . $tok;
        if ($new === $mine) return (string)$wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::PURGE_LOCK)) === $mine;
        if ($wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $new, self::PURGE_LOCK, $mine)) !== 1) return false;
        $mine = $new; wp_cache_delete(self::PURGE_LOCK, 'options'); return true;
    }
    private static function purgeUnlock(string $mine): void { global $wpdb; $wpdb->delete($wpdb->options, ['option_name' => self::PURGE_LOCK, 'option_value' => $mine]); wp_cache_delete(self::PURGE_LOCK, 'options'); }
    private static function purgeOne(Engine $e, array $a, callable $beat): bool {
        $s = self::store(); $id = (string)$a['id']; $u = null;
        $link = $s->find('links', ['account_id' => $id, 'provider' => self::PROVIDER]);
        if ($link) { $uid = (int)$link['external_id']; clean_user_cache($uid); $u = get_userdata($uid) ?: null; if ($u && !self::isCustomer($u)) return false; /* equipe nunca é apagada por aqui */ }
        if ($a['status'] === 'pending_deletion' && !$e->claimPurge($id)) return false;   /* cancelada ou reivindicada por outro processo */
        if ($u && !self::purgeWordPress($u, $beat)) { self::purgeRetry($e, $a, 'wordpress'); return false; }
        if (!$beat()) return false;   /* posse perdida durante os apagadores: não conclui; a conta segue em purging para quem detém a trava */
        return $e->finishPurge($id, ['by' => 'purge']);   /* usuário WordPress inexistente: só o motor */
    }
    private static function purgeWordPress(\WP_User $u, callable $beat): bool {
        global $wpdb; $uid = (int)$u->ID; $alias = 'erased+' . $uid . '@invalid';
        if ($u->user_email !== $alias) {
            $erasers = array_values((array)apply_filters('wp_privacy_personal_data_erasers', []));
            $cur = json_decode((string)get_user_meta($uid, '_mm_purge_cursor', true), true); $i = (int)($cur['i'] ?? 0); $page = max(1, (int)($cur['p'] ?? 1)); $budget = self::PURGE_PAGES;
            $keep = static fn() => 'no'; add_filter('pre_option_woocommerce_erasure_request_removes_order_data', $keep);
            try {
                for (; $i < count($erasers); $i++, $page = 1) {
                    $cb = $erasers[$i]['callback'] ?? null; if (!is_callable($cb)) return false;
                    while (true) {
                        if (!$beat()) return false;   /* posse da trava perdida: nenhuma página nova */
                        if ($budget-- <= 0) { update_user_meta($uid, '_mm_purge_cursor', wp_json_encode(['i' => $i, 'p' => $page])); return false; }   /* retoma deste ponto no próximo agendamento */
                        $r = call_user_func($cb, $u->user_email, $page);
                        if (!is_array($r) || !is_bool($r['done'] ?? null)) return false;
                        if ($r['done']) break;
                        $page++;
                    }
                }
            } finally { remove_filter('pre_option_woocommerce_erasure_request_removes_order_data', $keep); }
            if (!$beat()) return false;   /* nada é anonimizado sem a trava */
            delete_user_meta($uid, '_mm_purge_cursor');
            $changed = $wpdb->update($wpdb->users, ['user_email' => $alias, 'user_login' => 'erased-' . $uid, 'user_nicename' => 'erased-' . $uid, 'display_name' => 'Cliente removido', 'user_pass' => '*', 'user_url' => ''], ['ID' => $uid, 'user_email' => $u->user_email]);
            clean_user_cache($uid); if ($changed !== 1) return false;
        }
        if (!$beat()) return false;
        foreach (['first_name', 'last_name', 'nickname', 'description'] as $k) { update_user_meta($uid, $k, ''); if (get_user_meta($uid, $k, true) !== '') return false; }
        \WP_Session_Tokens::get_instance($uid)->destroy_all(); clean_user_cache($uid);
        return true;
    }
    /** Registra a pendência sem dados pessoais (no máximo uma vez por hora por conta). */
    private static function purgeRetry(Engine $e, array $a, string $reason): void {
        $k = 'mm_purge_retry_' . substr(hash('sha256', (string)$a['id']), 0, 12); if (get_transient($k)) return; set_transient($k, 1, HOUR_IN_SECONDS);
        $e->audit('account.purge_pending', (string)$a['id'], ['by' => 'purge'], ['reason' => $reason]);
    }
    // ---- migração (chamada por ferramentas administrativas; nunca automática)
    /** @return list<array{external_id:int,email:string,hash:string,roles:list<string>}> clientes do WordPress; administradores e equipe nem são lidos para o lote */
    public static function customerRows(): array {
        $out = []; foreach (get_users(['role__in' => Migration::CUSTOMER_ROLES, 'fields' => 'all']) as $u) $out[] = ['external_id' => (int)$u->ID, 'email' => (string)$u->user_email, 'hash' => (string)$u->user_pass, 'roles' => array_values((array)$u->roles)]; return $out;
    }
    public static function migration(): Migration { $c = new class implements Clock { public function now(): int { return time(); } }; return new Migration(self::store(), self::engine(), $c); }
    public static function sink(): LegacyCredentialSink {
        return new class implements LegacyCredentialSink { public function invalidateAndNotify(string $id): void { $u = get_userdata((int)$id); if (!$u) return; global $wpdb; $wpdb->update($wpdb->users, ['user_pass' => '*'], ['ID' => $u->ID]); \WP_Session_Tokens::get_instance($u->ID)->destroy_all(); wp_mail($u->user_email, 'Redefina sua senha', 'Por segurança, redefina sua senha: ' . wp_lostpassword_url()); } };
    }
}
