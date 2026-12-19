<?php
declare(strict_types=1);
namespace MundoMasculino\Identity\Wp;
/** Tela "Segurança" na Minha Conta do WooCommerce: sessões, verificação em 2 etapas (TOTP + códigos de recuperação), exclusão de conta. Também exposta como shortcode [mm_account_security] para o Studio. */
final class Account {
    private const EP = 'seguranca';
    private static ?array $flash = null;
    public static function boot(): void {
        add_filter('woocommerce_get_query_vars', fn($v) => $v + [self::EP => self::EP]);
        add_filter('woocommerce_account_menu_items', static function ($items) { if (!Connector::currentRow()) return $items; $out = []; foreach ($items as $k => $l) { if ($k === 'customer-logout') $out[self::EP] = 'Segurança'; $out[$k] = $l; } return $out; });
        add_action('woocommerce_account_' . self::EP . '_endpoint', [self::class, 'render']);
        add_action('init', static function () { if (get_option('mm_identity_ep') !== '1') { add_rewrite_endpoint(self::EP, EP_ROOT | EP_PAGES); flush_rewrite_rules(false); update_option('mm_identity_ep', '1'); } }, 20);
        add_action('template_redirect', [self::class, 'handle'], 5);
        add_shortcode('mm_account_security', static function () { ob_start(); self::render(); return (string)ob_get_clean(); });
    }
    private static function url(): string { return wc_get_endpoint_url(self::EP, '', wc_get_page_permalink('myaccount')); }
    public static function handle(): void {
        if (empty($_POST['mm_sec']) || !is_user_logged_in()) return; $row = Connector::currentRow(); if (!$row) return;
        if (!wp_verify_nonce((string)($_POST['_mm_nonce'] ?? ''), 'mm_sec_' . $row)) { self::$flash = ['err', 'Sessão da página expirada. Tente de novo.']; return; }
        $e = Connector::engine(); $h = new \MundoMasculino\Identity\SessionRef($row); $ctx = ['ip' => Connector::ip(), 'ua' => (string)($_SERVER['HTTP_USER_AGENT'] ?? '')]; $act = sanitize_key((string)$_POST['mm_sec']);
        $sr = Connector::store()->find('sessions', ['id' => $row]); $acc = $sr ? (string)$sr['account_id'] : ''; if ($acc === '') return;
        $pw = (string)wp_unslash($_POST['mm_password'] ?? '');
        if (in_array($act, ['start-totp', 'remove-factor', 'new-codes', 'delete-account', 'link-google', 'unlink-google'], true) && !self::confirmed($e, $row, $acc, $pw, $ctx)) { self::$flash = ['err', Connector::store()->find('credentials', ['account_id' => $acc]) ? 'Confirme sua senha atual para continuar.' : 'Confirme seu acesso com o Google ou com uma chave de acesso e tente de novo.']; return; }
        switch ($act) {
            case 'revoke': $t = sanitize_text_field((string)($_POST['session'] ?? '')); self::$flash = $t !== $row && $e->revoke($acc, $t, $ctx) ? ['ok', 'Sessão encerrada.'] : ['err', 'Não foi possível encerrar essa sessão.']; break;
            case 'revoke-others': foreach ($e->sessions($acc) as $x) if ($x['id'] !== $row) $e->revoke($acc, (string)$x['id'], $ctx); self::$flash = ['ok', 'As outras sessões foram encerradas.']; break;
            case 'start-totp': $b = $e->beginFactor($h, 'totp'); self::$flash = $b ? ['totp', $b] : ['err', 'Não foi possível iniciar agora.']; break;
            case 'confirm-totp': $code = preg_replace('/\D/', '', (string)($_POST['mm_code'] ?? '')); if ($e->completeFactor($h, 'totp', ['code' => $code])) { $codes = $e->regenerateRecoveryCodes($h); self::$flash = ['codes', $codes ?: []]; } else self::$flash = ['err', 'Código incorreto. Confira o horário do celular e tente de novo.']; break;
            case 'new-codes': $c = $e->regenerateRecoveryCodes($h); self::$flash = $c ? ['codes', $c] : ['err', 'Ative um autenticador antes.']; break;
            case 'remove-factor': self::$flash = $e->removeFactor($h, sanitize_text_field((string)($_POST['factor'] ?? '')), $ctx) ? ['ok', 'Verificação removida. As outras sessões foram encerradas.'] : ['err', 'Não foi possível remover.']; break;
            case 'link-google': External::enabled() ? External::start('link') : self::$flash = ['err', 'Entrada com o Google indisponível.']; break;
            case 'reauth-google': External::enabled() ? External::start('reauth') : self::$flash = ['err', 'Entrada com o Google indisponível.']; break;
            case 'unlink-google': self::$flash = $e->unlinkExternal($h, 'google', $ctx) ? ['ok', 'Entrada com o Google removida.'] : ['err', 'Não foi possível remover: é o seu único jeito de entrar. Crie uma senha ou cadastre uma chave de acesso antes.']; break;
            case 'delete-account': if ($e->requestDeletion($acc, $ctx)) { wp_safe_redirect(add_query_arg('mm-deleted', '1', home_url('/'))); exit; } self::$flash = ['err', 'Não foi possível solicitar a exclusão.']; break;
        }
    }
    /** Quem tem senha SEMPRE a digita de novo (como antes). Conta sem senha (Google/passkey) precisa ter confirmado o acesso nos últimos 10 min. */
    private static function confirmed(\MundoMasculino\Identity\Engine $e, string $row, string $acc, string $pw, array $ctx): bool {
        return Connector::store()->find('credentials', ['account_id' => $acc]) ? $e->reauthenticate($row, $pw, $ctx) : $e->isFresh($row);
    }
    public static function render(): void {
        $row = Connector::currentRow(); if (!is_user_logged_in() || !$row) { echo '<p>Entre na sua conta para ver a segurança.</p>'; return; }
        $e = Connector::engine(); $sr = Connector::store()->find('sessions', ['id' => $row]); if (!$sr) return; $acc = (string)$sr['account_id']; $n = wp_create_nonce('mm_sec_' . $row);
        $hasPw = (bool)Connector::store()->find('credentials', ['account_id' => $acc]);
        $f = function (string $act, string $label, array $extra = [], bool $pw = false, string $cls = 'button') use ($n, $hasPw): string { $h = '<form method="post" class="mm-sec-form"><input type="hidden" name="mm_sec" value="' . esc_attr($act) . '"><input type="hidden" name="_mm_nonce" value="' . esc_attr($n) . '">'; foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . esc_attr($k) . '" value="' . esc_attr($v) . '">'; if ($pw && $hasPw) $h .= '<label>Senha atual <input type="password" name="mm_password" autocomplete="current-password" required></label> '; return $h . '<button class="' . esc_attr($cls) . '" type="submit">' . esc_html($label) . '</button></form>'; };
        External::css();
        echo '<section class="mm-sec"><h2>Segurança da conta</h2>';
        if (self::$flash) { [$k, $v] = self::$flash;
            if ($k === 'err' || $k === 'ok') echo '<div class="woocommerce-' . ($k === 'ok' ? 'message' : 'error') . '" role="alert">' . esc_html($v) . '</div>';
            if ($k === 'totp') echo '<div class="mm-totp"><p>Abra o aplicativo autenticador, escolha "adicionar conta" e digite esta chave:</p><p><code>' . esc_html(chunk_split($v['secret'], 4, ' ')) . '</code></p><p><small>' . esc_html($v['uri']) . '</small></p><form method="post"><input type="hidden" name="mm_sec" value="confirm-totp"><input type="hidden" name="_mm_nonce" value="' . esc_attr($n) . '"><label>Código de 6 dígitos <input name="mm_code" inputmode="numeric" autocomplete="one-time-code" required></label> <button class="button" type="submit">Confirmar</button></form></div>';
            if ($k === 'codes') echo '<div class="mm-codes"><p><strong>Guarde estes códigos de recuperação.</strong> Cada um vale uma vez e não será mostrado de novo.</p><pre>' . esc_html(implode("\n", $v)) . '</pre></div>'; }
        $fresh = $e->isFresh($row); $lp = $e->linkedProviders($acc);
        if (isset($_GET['mm-g'])) { $mm = ['linked' => ['ok', 'Google vinculado à sua conta.'], 'linkfail' => ['err', 'Não foi possível vincular: confirme seu acesso e use uma conta Google que ainda não esteja vinculada a outra conta.'], 'reauth' => ['ok', 'Acesso confirmado. Você pode continuar.'], 'fail' => ['err', 'Não foi possível concluir com o Google.']][sanitize_key((string)$_GET['mm-g'])] ?? null; if ($mm) echo '<div class="woocommerce-' . ($mm[0] === 'ok' ? 'message' : 'error') . '" role="alert">' . esc_html($mm[1]) . '</div>'; }
        if (!$fresh && !$hasPw) echo '<p>Para alterar a segurança, confirme que é você:</p>' . (External::enabled() && $lp ? $f('reauth-google', 'Confirmar com o Google') : '') . (External::passkeysEnabled() && $e->passkeysOf($acc) ? '<button type="button" class="button" id="mm-pk-reauth" hidden>Confirmar com chave de acesso</button>' : '');
        if (External::enabled() || $lp) { echo '<h3>Entrar com o Google</h3>';
            if ($lp) echo '<p>Google vinculado. Usamos só o identificador da sua conta Google e o e-mail verificado.</p>' . $f('unlink-google', 'Desvincular o Google', [], true, 'button alt');
            else echo '<p>Vincule para entrar sem digitar a senha. Pedimos apenas identificação e e-mail ao Google.</p>' . $f('link-google', 'Vincular minha conta Google', [], true); }
        if (External::passkeysEnabled()) { $pks = $e->passkeysOf($acc); echo '<h3>Chaves de acesso</h3>';
            if ($pks) foreach ($pks as $x) echo '<p>' . esc_html($x['label'] ?: 'Chave de acesso') . ' ' . $f('remove-factor', 'Remover', ['factor' => $x['id']], true, 'button alt') . '</p>'; else echo '<p>Entre com biometria ou PIN do aparelho, sem senha.</p>';
            echo '<button type="button" class="button" id="mm-pk-enroll" hidden>Cadastrar chave de acesso</button><p id="mm-pk-msg" role="alert" hidden></p>' . External::js(['mode' => 'reauth', 'url' => home_url('/'), 'nonce' => wp_create_nonce('mm_pk_' . $row)]); }
        $fa = $e->factorsOf($acc); echo '<h3>Verificação em 2 etapas</h3>';
        if (!$fa) echo '<p>Desativada. Ative para proteger sua conta mesmo se alguém descobrir sua senha.</p>' . $f('start-totp', 'Ativar com aplicativo autenticador', [], true);
        else { foreach ($fa as $x) echo '<p>' . esc_html($x['label'] ?: 'Autenticador') . ' — ativo ' . $f('remove-factor', 'Remover', ['factor' => $x['id']], true, 'button alt') . '</p>'; echo $f('new-codes', 'Gerar novos códigos de recuperação', [], true); }
        echo '<h3>Onde você está conectado</h3><ul class="mm-sessions">';
        foreach ($e->sessions($acc) as $x) { $cur = $x['id'] === $row; echo '<li>' . esc_html(self::device((string)$x['ua'])) . ' · última atividade ' . esc_html(wp_date('d/m/Y H:i', (int)$x['seen_at'])) . ($cur ? ' <strong>(este aparelho)</strong>' : $f('revoke', 'Encerrar', ['session' => $x['id']])) . '</li>'; }
        echo '</ul>' . $f('revoke-others', 'Encerrar todas as outras sessões');
        echo '<h3>Excluir conta</h3><p>Seus dados pessoais são apagados após 14 dias; dá para cancelar nesse prazo entrando de novo. Pedidos já feitos continuam registrados para fins fiscais.</p>' . $f('delete-account', 'Solicitar exclusão', [], true, 'button alt') . '</section>';
    }
    private static function device(string $ua): string { $b = preg_match('/(Edg|Chrome|Firefox|Safari)/', $ua, $m) ? str_replace('Edg', 'Edge', $m[1]) : 'Navegador'; $o = preg_match('/(Windows|Android|iPhone|iPad|Mac OS X|Linux)/', $ua, $m2) ? str_replace('Mac OS X', 'macOS', $m2[1]) : 'aparelho'; return "$b em $o"; }
}
