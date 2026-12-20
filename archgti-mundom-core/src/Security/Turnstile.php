<?php
/**
 * MUNDO-237 · Cloudflare Turnstile para login, cadastro, recuperação e checkout.
 * Desligado por padrão. A chave secreta vive só no wp-config.php; o interruptor de emergência é MUNDOM_TURNSTILE_OFF.
 */
namespace ArchGTi\MundoM\Core\Security;
defined('ABSPATH') || exit;

final class Turnstile {
    public const OPTION = 'mundom_turnstile';          // ['login'=>bool,'register'=>bool,'checkout'=>bool]
    public const FIELD = 'cf-turnstile-response';
    private const VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    private const TTL = 300;
    /** @var array<string,true> tokens já aceitos nesta requisição (vários ganchos conferem o mesmo envio) */
    private static array $passed = [];

    public static function siteKey(): string { return defined('MUNDOM_TURNSTILE_SITE_KEY') ? trim((string) MUNDOM_TURNSTILE_SITE_KEY) : ''; }
    private static function secret(): string { return defined('MUNDOM_TURNSTILE_SECRET') ? trim((string) MUNDOM_TURNSTILE_SECRET) : ''; }
    public static function configured(): bool { return self::siteKey() !== '' && self::secret() !== ''; }
    public static function enabled(string $area): bool {
        if (defined('MUNDOM_TURNSTILE_OFF') && MUNDOM_TURNSTILE_OFF) return false;
        $o = get_option(self::OPTION, []);
        return self::configured() && (bool) apply_filters('mundom_turnstile_enabled', is_array($o) && !empty($o[$area]), $area);
    }

    /** Confere o token do envio atual. true | WP_Error. Falha fechada: sem resposta válida do Cloudflare, o envio não passa. */
    public static function check(string $action, ?string $token = null): true|\WP_Error {
        $token ??= isset($_POST[self::FIELD]) && is_string($_POST[self::FIELD]) ? wp_unslash($_POST[self::FIELD]) : '';
        $token = trim($token);
        if ($token === '' || strlen($token) > 2048) return self::fail('missing', 'Confirme que você não é um robô e envie novamente.');
        $id = 'ag_ts_' . substr(hash('sha256', $action . '|' . $token), 0, 40);
        if (isset(self::$passed[$id])) return true;
        if (get_transient($id)) return self::fail('replay', 'A verificação de segurança já foi usada. Aguarde a nova e envie novamente.');
        $res = wp_remote_post(self::VERIFY, ['timeout' => 8, 'redirection' => 0, 'body' => array_filter(['secret' => self::secret(), 'response' => $token, 'remoteip' => (string) apply_filters('mundom_client_ip', (string) ($_SERVER['REMOTE_ADDR'] ?? ''))])]);
        $body = is_wp_error($res) || (int) wp_remote_retrieve_response_code($res) !== 200 ? null : json_decode((string) wp_remote_retrieve_body($res), true);
        if (!is_array($body)) return self::fail('unavailable', 'Não foi possível concluir a verificação de segurança agora. Tente novamente em instantes.');
        if (empty($body['success'])) return self::fail('rejected', 'A verificação de segurança expirou ou falhou. Refaça e envie novamente.', (array) ($body['error-codes'] ?? []));
        $hosts = (array) apply_filters('mundom_turnstile_hostnames', [strtolower((string) wp_parse_url(home_url(), PHP_URL_HOST))]);
        if (!in_array(strtolower((string) ($body['hostname'] ?? '')), $hosts, true)) return self::fail('hostname', 'A verificação de segurança não corresponde a esta loja. Atualize a página.');
        if ((string) ($body['action'] ?? '') !== $action) return self::fail('action', 'A verificação de segurança não corresponde a este formulário. Atualize a página.');
        $age = time() - (int) strtotime((string) ($body['challenge_ts'] ?? ''));
        if ($age > self::TTL || $age < -60) return self::fail('expired', 'A verificação de segurança expirou. Refaça e envie novamente.');
        set_transient($id, 1, self::TTL + 60); self::$passed[$id] = true;
        return true;
    }
    private static function fail(string $why, string $message, array $codes = []): \WP_Error {
        do_action('mundom_turnstile_failed', $why, array_map('sanitize_key', $codes)); // nunca leva token nem segredo
        return new \WP_Error('mundom_turnstile_' . $why, $message, ['status' => 403]);
    }

    public static function widget(string $action): void {
        printf('<div class="ag-turnstile" data-action="%s" data-sitekey="%s"></div>', esc_attr($action), esc_attr(self::siteKey()));
        self::script();
    }
    private static bool $queued = false;
    private static function script(): void {
        if (self::$queued) return; self::$queued = true;
        add_action('wp_footer', [self::class, 'footer'], 60);
    }
    /** Render explícito: sobrevive às trocas por AJAX do checkout; token usado ou vencido pede outro sem recarregar nem apagar o formulário. */
    public static function footer(): void {
        // O botão de envio só fica disponível com a verificação concluída. É só a tela: quem barra de fato é o servidor.
        // aria-disabled em vez de disabled: o WooCommerce usa disabled para a força da senha e um não pode desfazer o outro.
        echo <<<'HTML'
<style>[data-ag-locked]{opacity:.5!important;cursor:not-allowed!important}.ag-turnstile-msg{margin:.25rem 0 .75rem;font-size:.875rem}</style>
<script>(function(){
var failed=false;
function form(el){return el.closest('form')}
function ready(el){var i=el.querySelector('[name="cf-turnstile-response"]');return !!(i&&i.value)}
function buttons(el){var a=el.dataset.action,f=form(el);if(a==='checkout'||a==='pay')return document.querySelectorAll('[name="woocommerce_checkout_place_order"],#place_order');return f?f.querySelectorAll('button[type="submit"],input[type="submit"],button:not([type])'):[]}
function note(el){var n=el.nextElementSibling;if(!n||!n.classList.contains('ag-turnstile-msg')){n=document.createElement('p');n.className='ag-turnstile-msg';n.setAttribute('role','status');el.after(n)}return n}
function sync(){document.querySelectorAll('.ag-turnstile').forEach(function(el){var ok=ready(el),text=ok?'':(failed||el.dataset.agError?'Não foi possível carregar a verificação de segurança. Atualize a página ou desative o bloqueador de anúncios.':'Aguardando a verificação de segurança para liberar o envio.'),n=note(el);if(n.textContent!==text)n.textContent=text;n.hidden=ok;buttons(el).forEach(function(b){if(ok){if(b.hasAttribute('data-ag-locked')){b.removeAttribute('data-ag-locked');b.removeAttribute('aria-disabled')}}else if(!b.hasAttribute('data-ag-locked')){b.setAttribute('data-ag-locked','');b.setAttribute('aria-disabled','true')}})})}
function run(){if(window.turnstile)document.querySelectorAll('.ag-turnstile').forEach(function(el){if(el.dataset.agId&&el.querySelector('iframe,input'))return;el.innerHTML='';el.dataset.agId=turnstile.render(el,{sitekey:el.dataset.sitekey,action:el.dataset.action,size:'flexible',language:'pt-br','refresh-expired':'auto',theme:document.documentElement.dataset.theme==='dark'?'dark':'auto',callback:function(){delete el.dataset.agError;setTimeout(sync,0)},'expired-callback':function(){setTimeout(sync,0)},'timeout-callback':function(){setTimeout(sync,0)},'error-callback':function(){el.dataset.agError='1';setTimeout(sync,0)}})});sync()}
function reset(){if(window.turnstile)document.querySelectorAll('.ag-turnstile').forEach(function(el){if(el.dataset.agId)turnstile.reset(el.dataset.agId)});sync()}
document.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('[data-ag-locked]');if(b){e.preventDefault();e.stopImmediatePropagation()}},true);
document.addEventListener('submit',function(e){var el=e.target.querySelector&&e.target.querySelector('.ag-turnstile');if(el&&!ready(el)){e.preventDefault();e.stopImmediatePropagation();sync()}},true);
window.agTurnstileReady=run;
if(window.jQuery){jQuery(document.body).on('updated_checkout',run).on('checkout_error',reset)}
sync();
setInterval(sync,500);
var s=document.createElement('script');s.src='https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=agTurnstileReady';s.async=true;s.defer=true;s.onerror=function(){failed=true;sync()};document.head.appendChild(s)})();</script>
HTML;
    }

    private static function showError(\WP_Error $errors, string $action): \WP_Error {
        $r = self::check($action); if (is_wp_error($r)) $errors->add($r->get_error_code(), $r->get_error_message());
        return $errors;
    }
    public static function boot(): void {
        $draw = static fn(string $area, string $action) => static function () use ($area, $action) { if (self::enabled($area)) self::widget($action); };
        // WooCommerce: Minha conta.
        add_action('woocommerce_login_form', $draw('login', 'login'));
        add_action('woocommerce_register_form', $draw('register', 'register'));
        add_action('woocommerce_lostpassword_form', $draw('login', 'recover'));
        add_filter('woocommerce_process_login_errors', static fn($e) => self::enabled('login') ? self::showError($e, 'login') : $e, 5);
        add_filter('woocommerce_process_registration_errors', static fn($e) => self::enabled('register') ? self::showError($e, 'register') : $e, 5);
        add_action('lostpassword_post', static function ($errors) { // só o formulário da loja; wp-login e a equipe seguem como antes
            if (self::enabled('login') && isset($_POST['wc_reset_password']) && $errors instanceof \WP_Error) self::showError($errors, 'recover');
        }, 5);
        // Formulários próprios (mundo-m-auth-form).
        add_action('mundom_auth_form_fields', static function (string $form) { [$area, $action] = self::map($form); if ($area && self::enabled($area)) self::widget($action); });
        add_filter('mundom_auth_human_check', static function ($ok, string $form) { [$area, $action] = self::map($form); return $area && self::enabled($area) ? self::check($action) : $ok; }, 10, 2);
        // Checkout clássico/Fluid, convidado ou logado, e nova tentativa de pagamento.
        add_action('woocommerce_review_order_before_submit', $draw('checkout', 'checkout'));
        add_action('woocommerce_pay_order_before_submit', $draw('checkout', 'pay'));
        add_action('woocommerce_after_checkout_validation', static function ($data, $errors) {
            // Só confere quando o resto está válido: assim o token não é gasto num envio que já ia voltar.
            if (self::enabled('checkout') && $errors instanceof \WP_Error && !$errors->has_errors()) self::showError($errors, 'checkout');
        }, PHP_INT_MAX, 2);
        add_action('woocommerce_before_pay_action', static function () {
            if (!self::enabled('checkout')) return;
            $r = self::check('pay'); if (is_wp_error($r)) wc_add_notice($r->get_error_message(), 'error');
        });
        // A API da loja faria o mesmo pedido sem passar pelo formulário: exige o mesmo token (cabeçalho).
        add_filter('rest_pre_dispatch', static function ($result, $server, $request) {
            if ($result !== null || !self::enabled('checkout') || $request->get_method() !== 'POST' || !preg_match('#^/wc/store(/v\d+)?/checkout(/\d+)?/?$#', $request->get_route())) return $result;
            $r = self::check('checkout', (string) $request->get_header('x_turnstile_token'));
            return is_wp_error($r) ? $r : $result;
        }, 10, 3);
    }
    /** @return array{0:string,1:string} */
    private static function map(string $form): array {
        return ['login' => ['login', 'login'], 'register' => ['register', 'register'], 'forgot_password' => ['login', 'recover']][$form] ?? ['', ''];
    }
}
