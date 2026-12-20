<?php

/**
 * Plugin Name: Auth Form Mundo Masculino12
 * Description: Plugin integração com Ultimate Member para autenticação Mundo Masculino - de forma exclusiva  
 * Version: 2.0.13
 * Requires Plugins: modal-api, woocommerce, ultimate-member
 * Author: Cainhooow
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/includes/class-auth-guard.php';

class AuthFormMundoM12
{
    private $guard;

    public function __construct()
    {
        $this->guard = new MundoMAuthGuard();
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('init', array($this, 'handle_form_submission'));
        add_shortcode('mundomlogin', [$this, 'render_login_form']);
        add_shortcode('mundomregister', [$this, 'render_registration_form']);
        add_shortcode('mundomauth', [$this, 'render_auth_forms']);
        add_shortcode('mundomforgot', [$this, 'render_forgot_password_form']);
        add_action('mundom_auth_recovery_email', [$this->guard, 'enqueue']);
        add_action(MundoMAuthGuard::TICK, [$this, 'run_recovery_queue']);

        // Adicionar página de configurações do admin
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'admin_init'));
    }

    public function init() {}

    public function enqueue_scripts()
    {
        wp_enqueue_style('auth-form-mundom', plugin_dir_url(__FILE__) . 'assets/style.min.css', array(), '2.0.9');
        wp_register_script('auth-form-mundom-js', plugin_dir_url(__FILE__) . 'assets/script-2.0.12.js', array(), '2.0.12', array(
            'in_footer' => true,
            'strategy' => 'defer'
        ));
        wp_enqueue_script('auth-form-mundom-js');


        // Localizar script para AJAX
        wp_localize_script('auth-form-mundom-js', 'mundoM_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('mundom_auth_nonce')
        ));
    }

    // Configurações do plugin
    public function add_admin_menu()
    {
        add_options_page(
            'Auth Form Mundo Masculino',
            'Auth Form MM',
            'manage_options',
            'auth-form-mundom',
            array($this, 'admin_page')
        );
    }

    public function admin_init()
    {
        register_setting('mundom_settings', 'mundom_logo_url');
        register_setting('mundom_settings', 'mundom_login_redirect');
        register_setting('mundom_settings', 'mundom_register_redirect');
        register_setting('mundom_settings', 'mundom_auth_page_url');
    }

    public function admin_page()
    {
?>
        <div class="wrap">
            <h1>Configurações - Auth Form Mundo Masculino</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('mundom_settings');
                do_settings_sections('mundom_settings');
                ?>
                <table class="form-table">
                    <tr>
                        <th scope="row">URL da Logo</th>
                        <td>
                            <input type="url" name="mundom_logo_url" value="<?php echo esc_attr(get_option('mundom_logo_url')); ?>" class="regular-text" />
                            <p class="description">URL da imagem da logo que aparecerá no topo do formulário</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Redirecionamento após Login</th>
                        <td>
                            <input type="url" name="mundom_login_redirect" value="<?php echo esc_attr(get_option('mundom_login_redirect')); ?>" class="regular-text" />
                            <p class="description">URL para onde o usuário será redirecionado após fazer login</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Redirecionamento após Registro</th>
                        <td>
                            <input type="url" name="mundom_register_redirect" value="<?php echo esc_attr(get_option('mundom_register_redirect')); ?>" class="regular-text" />
                            <p class="description">URL para onde o usuário será redirecionado após se registrar</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">URL da Página de Autenticação</th>
                        <td>
                            <input type="url" name="mundom_auth_page_url" value="<?php echo esc_attr(get_option('mundom_auth_page_url')); ?>" class="regular-text" />
                            <p class="description">URL completa da página onde o shortcode [mundomauth] está. Ex: https://seusite.com.br/login</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button(); ?>
            </form>
        </div>
    <?php
    }

    public function get_form($form_id)
    {
        if (!function_exists('um_get_form_fields')) {
            return [];
        }

        if (empty($form_id) || get_post_type($form_id) !== 'um_form') {
            return [];
        }

        $fields = get_post_meta($form_id, '_um_custom_fields', true);

        if (!empty($fields) && is_array($fields)) {
            return $fields;
        }

        return um_get_form_fields([], $form_id);
    }

    /** Página de onde o formulário veio. wp_get_referer() devolve false quando o formulário envia para a própria página, e o erro caía na home. */
    private function back_url()
    {
        $back = wp_validate_redirect(wp_get_raw_referer() ?: '', home_url('/'));
        return remove_query_arg(['login_error', 'register_error', 'forgot_error', 'forgot_success'], $back);
    }

    public function handle_form_submission()
    {
        $auth_url = get_option('mundom_auth_page_url');
        $auth_path = is_string($auth_url) ? wp_parse_url($auth_url, PHP_URL_PATH) : null;
        $request_path = wp_parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if ('https' === wp_parse_url(home_url(), PHP_URL_SCHEME) && !is_ssl()
            && (isset($_POST['mundom_action']) || ($auth_path && untrailingslashit($auth_path) === untrailingslashit($request_path)))) {
            // Require native TLS detection. Do not infer trust from forwarded headers.
            nocache_headers();
            wp_safe_redirect(set_url_scheme($auth_url ?: home_url('/'), 'https'), 303);
            exit;
        }

        if (($_GET['section'] ?? '') === 'reset' || ($_POST['mundom_action'] ?? '') === 'reset_password') {
            if (!defined('DONOTCACHEPAGE')) {
                define('DONOTCACHEPAGE', true);
            }
            nocache_headers();
            header('Referrer-Policy: no-referrer');
        }

        if (!isset($_POST['mundom_action'], $_POST['mundom_nonce']) || !is_string($_POST['mundom_action']) || !is_string($_POST['mundom_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mundom_nonce'])), 'mundom_auth_action')) {
            return;
        }

        $action = sanitize_key(wp_unslash($_POST['mundom_action']));
        // MUNDO-237: verificação humana (ArchGTi Core) antes de qualquer conta, senha ou e-mail; sem ela ativa o filtro devolve true.
        $human = apply_filters('mundom_auth_human_check', true, $action);
        if (is_wp_error($human)) {
            $key = ['register' => 'register_error', 'forgot_password' => 'forgot_error'][$action] ?? 'login_error';
            wp_safe_redirect(add_query_arg($key, 'human_check', $this->back_url()));
            exit;
        }

        switch ($action) {
            case 'login':
                $this->process_login();
                break;
            case 'register':
                $this->process_registration();
                break;
            case 'forgot_password':
                $this->process_forgot_password();
                break;
            case 'reset_password':
                $this->process_reset_password();
                break;
        }
    }

    private function process_login()
    {
        foreach (['user_login', 'username', 'user_email', 'user_password', 'password', 'redirect_to'] as $field) {
            if (isset($_POST[$field]) && !is_string($_POST[$field])) {
                wp_safe_redirect(add_query_arg('login_error', 'invalid_credentials', $this->back_url()));
                exit;
            }
        }
        $username = sanitize_user(wp_unslash($_POST['user_login'] ?? $_POST['username'] ?? $_POST['user_email'] ?? ''));
        $password = wp_unslash($_POST['user_password'] ?? $_POST['password'] ?? '');
        $remember = isset($_POST['rememberme']) ? true : false;

        if (empty($username) || empty($password)) {
            wp_safe_redirect(add_query_arg('login_error', 'empty_fields', $this->back_url()));
            exit;
        }

        $credentials = array(
            'user_login' => $username,
            'user_password' => $password,
            'remember' => $remember,
        );

        if (!$this->guard->allow('login', $username)) {
            wp_safe_redirect(add_query_arg('login_error', 'invalid_credentials', $this->back_url()));
            exit;
        }

        $user = wp_signon($credentials);

        if (is_wp_error($user)) {
            wp_safe_redirect(add_query_arg('login_error', 'invalid_credentials', $this->back_url()));
            exit;
        }

        $this->guard->login_succeeded($username);

        // Integração com Ultimate Member
        if (function_exists('um_fetch_user') && function_exists('um_set_user')) {
            um_fetch_user($user->ID);
            um_set_user($user->ID);
        }

        $redirect_url = wp_unslash($_POST['redirect_to'] ?? '') ?: (get_option('mundom_login_redirect') ?: home_url('/'));
        wp_safe_redirect($redirect_url);
        exit;
    }

    private function process_forgot_password()
    {
        $email = isset($_POST['user_email']) && is_string($_POST['user_email']) ? sanitize_email(wp_unslash($_POST['user_email'])) : '';
        $auth_page_url = get_option('mundom_auth_page_url');

        // Admission never depends on account existence; keep AUTH-02's generic response.
        if (strlen($email) <= 254 && is_email($email) && !empty($auth_page_url)
            && $this->guard->allow('recovery', $email)) {
            $this->guard->enqueue($email);
        }

        $redirect_base = $auth_page_url ?: ($this->back_url());
        wp_safe_redirect(add_query_arg('forgot_success', '1', remove_query_arg(['forgot_error', 'forgot_success'], $redirect_base)));
        exit;
    }

    public function run_recovery_queue()
    {
        $this->guard->run([$this, 'send_recovery_email']);
    }

    public function send_recovery_email($email = '')
    {
        $auth_page_url = get_option('mundom_auth_page_url');
        if (!is_string($email) || strlen($email) > 254 || !is_email($email) || empty($auth_page_url)) {
            return true;
        }

        $user = get_user_by('email', $email);
        if (!$user) {
            return true;
        }

        $token = get_password_reset_key($user);
        if (is_wp_error($token)) {
            return true;
        }

        $reset_link = add_query_arg(['section' => 'reset', 'token' => $token, 'login' => $user->user_login], $auth_page_url);

        $subject = 'Recuperação de Senha - ' . get_bloginfo('name');
        $message = '<p>Olá,</p>';
        $message .= '<p>Recebemos uma solicitação para redefinir sua senha. Clique no link abaixo para criar uma nova senha:</p>';
        $message .= '<p><a href="' . esc_url($reset_link) . '">' . esc_url($reset_link) . '</a></p>';
        $message .= '<p>Se você não solicitou isso, pode ignorar este e-mail.</p>';
        $headers = ['Content-Type: text/html; charset=UTF-8'];

        return wp_mail($email, $subject, $message, $headers);
    }

    private function process_reset_password()
    {
        $auth_page_url = get_option('mundom_auth_page_url');
        $redirect_base = !empty($auth_page_url) ? $auth_page_url : home_url();

        foreach (['reset_token', 'reset_login', 'password', 'password_confirm'] as $field) {
            if (isset($_POST[$field]) && !is_string($_POST[$field])) {
                wp_safe_redirect(add_query_arg('reset_error', 'invalid_token', $redirect_base));
                exit;
            }
        }

        $token = wp_unslash($_POST['reset_token'] ?? '');
        $login = wp_unslash($_POST['reset_login'] ?? '');
        $password = wp_unslash($_POST['password'] ?? '');
        $password_confirm = wp_unslash($_POST['password_confirm'] ?? '');

        // Reject malformed keys before core normalizes their characters.
        if ($login === '' || strlen($login) > 60 || strlen($token) > 200 || !preg_match('/\A[a-zA-Z0-9]+\z/', $token)) {
            wp_safe_redirect(add_query_arg('reset_error', 'invalid_token', $redirect_base));
            exit;
        }

        // Preserve this form's one-hour lifetime and honor stricter site policies.
        // The filter is scoped so native WordPress/WooCommerce flows are unchanged.
        $expiration = static function ($seconds) {
            return min((int) $seconds, HOUR_IN_SECONDS);
        };
        add_filter('password_reset_expiration', $expiration, PHP_INT_MAX);
        try {
            $user = check_password_reset_key($token, $login);
        } finally {
            remove_filter('password_reset_expiration', $expiration, PHP_INT_MAX);
        }

        if (is_wp_error($user)) {
            $error = $user->get_error_code() === 'expired_key' ? 'expired_token' : 'invalid_token';
            wp_safe_redirect(add_query_arg('reset_error', $error, $redirect_base));
            exit;
        }

        $retry = ['section' => 'reset', 'token' => $token, 'login' => $login];
        if ($password === '' || $password_confirm === '') {
            wp_safe_redirect(add_query_arg($retry + ['reset_error' => 'empty_fields'], $redirect_base));
            exit;
        }

        if ($password !== $password_confirm) {
            wp_safe_redirect(add_query_arg($retry + ['reset_error' => 'password_mismatch'], $redirect_base));
            exit;
        }

        $errors = new WP_Error();
        do_action('validate_password_reset', $errors, $user);
        if ($errors->has_errors()) {
            wp_safe_redirect(add_query_arg($retry + ['reset_error' => 'invalid_password'], $redirect_base));
            exit;
        }

        reset_password($user, $password);

        // Redirecionar para login com mensagem de sucesso
        wp_safe_redirect(add_query_arg('reset_success', '1', $redirect_base));
        exit;
    }

    private function process_registration()
    {
        foreach (['user_login', 'username', 'user_email', 'email', 'user_password', 'password', 'first_name', 'last_name', 'redirect_to'] as $field) {
            if (isset($_POST[$field]) && !is_string($_POST[$field])) {
                wp_safe_redirect(add_query_arg('register_error', 'registration_failed', $this->back_url()));
                exit;
            }
        }
        $username = sanitize_user(wp_unslash($_POST['user_login'] ?? $_POST['username'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['user_email'] ?? $_POST['email'] ?? ''));
        $password = wp_unslash($_POST['user_password'] ?? $_POST['password'] ?? '');
        $first_name = sanitize_text_field(wp_unslash($_POST['first_name'] ?? ''));
        $last_name = sanitize_text_field(wp_unslash($_POST['last_name'] ?? ''));

        if (empty($username) || !is_email($email) || empty($password)) {
            wp_safe_redirect(add_query_arg('register_error', 'empty_fields', $this->back_url()));
            exit;
        }

        if (!$this->guard->allow('register', $email)) {
            wp_safe_redirect(add_query_arg('register_error', 'registration_failed', $this->back_url()));
            exit;
        }

        if (username_exists($username) || email_exists($email)) {
            wp_safe_redirect(add_query_arg('register_error', 'user_exists', $this->back_url()));
            exit;
        }

        $user_data = array(
            'user_login' => $username,
            'user_email' => $email,
            'user_pass' => $password,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'display_name' => $first_name . ' ' . $last_name,
        );

        $user_id = wp_insert_user($user_data);

        if (is_wp_error($user_id)) {
            wp_safe_redirect(add_query_arg('register_error', 'registration_failed', $this->back_url()));
            exit;
        }

        // Integração com Ultimate Member
        if (function_exists('um_fetch_user') && function_exists('um_set_user')) {
            um_fetch_user($user_id);
            um_set_user($user_id);

        }

        // Fazer login automático após registro
        $credentials = array(
            'user_login' => $username,
            'user_password' => $password,
            'remember' => true,
        );

        $signed_in = wp_signon($credentials);
        if (is_wp_error($signed_in)) {
            wp_safe_redirect(add_query_arg('register_error', 'login_failed', $this->back_url()));
            exit;
        }

        $redirect_url = wp_unslash($_POST['redirect_to'] ?? '') ?: (get_option('mundom_register_redirect') ?: home_url('/'));
        wp_safe_redirect($redirect_url);
        exit;
    }

    public function is_user_logged_in_message()
    {
        if (!is_user_logged_in()) {
            return false;
        }

        $current_user = wp_get_current_user();
        $user_name = !empty($current_user->display_name) ? $current_user->display_name : $current_user->user_login;

        ob_start();
    ?>
        <div class="mundom-logged-in-message">
            <div class="mundom-user-info">
                <div class="mundom-avatar">
                    <?php echo get_avatar($current_user->ID, 60, '', $user_name, array('class' => 'mundom-user-avatar')); ?>
                </div>
                <div class="mundom-user-details">
                    <h3>Olá, <?php echo esc_html($user_name); ?>!</h3>
                    <p>Você já está conectado.</p>
                    <div class="mundom-user-actions">
                        <a href="<?php echo esc_url(wp_logout_url()); ?>" class="mundom-logout-btn">Sair</a>
                        <?php if (function_exists('um_user_profile_url')): ?>
                            <a href="<?php echo esc_url(um_get_core_page('account')); ?>" class="mundom-profile-btn">Meu Perfil</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php
        return ob_get_clean();
    }

    private function render_reset_password_form_content($atts)
    {
        ob_start();

        echo '<div class="mundom-form-header">';
        echo '<h2>Crie uma Nova Senha</h2>';
        echo '<p>Digite sua nova senha abaixo.</p>';
        echo '</div>';

        echo '<form method="post" class="mundom-form-control" id="mundom-reset-form">';
        echo '<input type="hidden" name="mundom_action" value="reset_password">';
        $token = isset($_GET['token']) && is_string($_GET['token']) ? wp_unslash($_GET['token']) : '';
        $login = isset($_GET['login']) && is_string($_GET['login']) ? wp_unslash($_GET['login']) : '';
        echo '<input type="hidden" name="reset_token" id="reset_token_field" value="' . esc_attr($token) . '">';
        echo '<input type="hidden" name="reset_login" value="' . esc_attr($login) . '">';
        wp_nonce_field('mundom_auth_action', 'mundom_nonce');

        echo '<div class="mundo-m-form-field mundo-field-password">';
        echo '<label for="reset_password">Nova Senha</label>';
        echo '<div class="mundom-password-field">';
        echo '<input type="password" id="reset_password" name="password" placeholder="Digite a nova senha" required />';
        echo '<button type="button" class="mundom-toggle-password"><span class="mundom-eye-icon">👁</span></button>';
        echo '</div>';
        echo '</div>';

        echo '<div class="mundo-m-form-field mundo-field-password">';
        echo '<label for="reset_password_confirm">Confirme a Nova Senha</label>';
        echo '<div class="mundom-password-field">';
        echo '<input type="password" id="reset_password_confirm" name="password_confirm" placeholder="Confirme a nova senha" required />';
        echo '<button type="button" class="mundom-toggle-password"><span class="mundom-eye-icon">👁</span></button>';
        echo '</div>';
        echo '</div>';

        echo '<div class="mundom-form-actions">';
        echo '<button type="submit" class="mundom-submit-btn">Redefinir Senha</button>';
        echo '</div>';
        echo '</form>';

        return ob_get_clean();
    }

    public function render_forgot_password_form($atts = [])
    {
        // Compatibilidade para shortcode individual
        return $this->render_auth_forms($atts);
    }

    public function render_auth_forms($atts = [])
    {
        $atts = shortcode_atts(array(
            'login_form_id' => 0,
            'register_form_id' => 0,
            'redirect_after_login' => '',
            'redirect_after_register' => '',
        ), $atts, 'mundomauth');
        $logged_in_content = $this->is_user_logged_in_message();
        if ($logged_in_content) return $logged_in_content;

        ob_start();
        $logo_url = get_option('mundom_logo_url');
        echo '<div class="mundom-auth-container">';
        if (!empty($logo_url)) {
            echo '<div class="mundom-logo-container"><img src="' . esc_url($logo_url) . '" alt="Logo" class="mundom-logo" /></div>';
        }
        echo '<div class="mundom-forms-wrapper">';

        // As seções são renderizadas, mas apenas uma estará ativa (classe 'active')
        echo '<div class="mundom-form-section active" id="mundom-login-section">' . $this->render_login_form_content($atts) . '</div>';
        echo '<div class="mundom-form-section" id="mundom-register-section">' . $this->render_registration_form_content($atts) . '</div>';
        echo '<div class="mundom-form-section" id="mundom-forgot-section">' . $this->render_forgot_password_form_content($atts) . '</div>';
        echo '<div class="mundom-form-section" id="mundom-reset-section">' . $this->render_reset_password_form_content($atts) . '</div>'; // <-- NOVA SEÇÃO

        echo '</div></div>';
        return ob_get_clean();
    }

    private function render_forgot_password_form_content($atts)
    {
        ob_start();
    ?>
        <div class="mundom-form-header">
            <h2>Recuperar Senha</h2>
            <p>Digite seu e-mail para receber as instruções</p>
        </div>
        <form method="post" class="mundom-form-control" id="mundom-forgot-form">
            <input type="hidden" name="mundom_action" value="forgot_password">
            <?php wp_nonce_field('mundom_auth_action', 'mundom_nonce'); ?>
            <div class="mundo-m-form-field">
                <label for="forgot_email">E-mail</label>
                <input type="email" id="forgot_email" name="user_email" placeholder="Digite seu e-mail" required />
            </div>
            <?php do_action('mundom_auth_form_fields', 'forgot_password'); ?>
            <div class="mundom-form-actions">
                <button type="submit" class="mundom-submit-btn">Enviar Link</button>
            </div>
            <div class="mundom-switch-form">
                <p>Lembrou da senha?</p>
                <button type="button" class="mundom-switch-btn" data-target="login">Fazer Login</button>
            </div>
        </form>
<?php
        return ob_get_clean();
    }

    private function render_login_form_content($atts)
    {
        ob_start();

        $fields = $this->get_form($atts['login_form_id']);
        $redirect_url = !empty($atts['redirect_after_login']) ? $atts['redirect_after_login'] : (get_option('mundom_login_redirect') ?: home_url());

        if (empty($fields)) {
            $fields = [
                'username' => ['type' => 'text', 'label' => 'Username ou E-mail', 'metakey' => 'user_login', 'required' => true],
                'password' => ['type' => 'password', 'label' => 'Senha', 'metakey' => 'user_password', 'required' => true],
                'remember' => ['type' => 'checkbox', 'label' => 'Lembrar de mim', 'metakey' => 'rememberme']
            ];
        }

        echo '<div class="mundom-form-header">';
        echo '<h2>FALA TIME</h2>';
        echo '<p>Entre na sua conta 🚀</p>';
        echo '</div>';

        echo '<form method="post" class="mundom-form-control" id="mundom-login-form">';
        echo '<input type="hidden" name="mundom_action" value="login">';
        echo '<input type="hidden" name="redirect_to" value="' . esc_url($redirect_url) . '">';
        wp_nonce_field('mundom_auth_action', 'mundom_nonce');

        foreach ($fields as $key => $field) {
            if ($field['type'] === 'row') continue;

            $type = $field['type'];
            $label = $field['label'] ?? ucfirst($key);
            $name = $field['metakey'] ?? $key;
            $required = isset($field['required']) && $field['required'] ? 'required' : '';
            $placeholder = $field['placeholder'] ?? $label;

            echo '<div class="mundo-m-form-field mundo-field-' . esc_html($type) . '">';
            echo '<label for="' . esc_attr($name) . '">' . esc_html($label) . '</label>';

            switch ($type) {
                case 'text':
                case 'email':
                    echo '<input type="' . esc_attr($type) . '" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" placeholder="' . esc_attr($placeholder) . '" ' . $required . ' />';
                    break;
                case 'password':
                    echo '<div class="mundom-password-field">';
                    echo '<input type="password" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" placeholder="' . esc_attr($placeholder) . '" ' . $required . ' />';
                    echo '<button type="button" class="mundom-toggle-password" aria-label="Mostrar/Ocultar senha">';
                    echo '<span class="mundom-eye-icon">👁</span>';
                    echo '</button>';
                    echo '</div>';
                    break;
                case 'checkbox':
                    echo '<div class="mundom-checkbox-wrapper">';
                    echo '<input type="checkbox" id="' . esc_attr($name) . '" name="' . esc_attr($name) . '" ' . $required . ' />';
                    echo '<span class="mundom-checkbox-label">' . esc_html($label) . '</span>';
                    echo '</div>';
                    break;
            }
            echo '</div>';
        }

        do_action('mundom_auth_form_fields', 'login');
        echo '<div class="mundom-form-actions">';
        echo '<button type="submit" class="mundom-submit-btn">Entrar</button>';
        echo '</div>';

        echo '<div class="mundom-form-links">';
        echo '<button type="button" class="mundom-forgot-link" data-target="forgot">Esqueceu a senha?</button>';
        echo '</div>';

        echo '<div class="mundom-switch-form">';
        echo '<p><strong>Ainda não faz parte do time?</strong></p>';
        echo '<button type="button" class="mundom-switch-btn" data-target="register">Registre-se</button>';
        echo '</div>';

        echo '</form>';

        return ob_get_clean();
    }

    private function render_registration_form_content($atts)
    {
        ob_start();

        $fields = $this->get_form($atts['register_form_id']);
        $redirect_url = !empty($atts['redirect_after_register']) ? $atts['redirect_after_register'] : (get_option('mundom_register_redirect') ?: home_url());

        if (empty($fields)) {
            $fields = [
                'first_name' => ['type' => 'text', 'label' => 'Nome', 'metakey' => 'first_name', 'required' => true],
                'last_name' => ['type' => 'text', 'label' => 'Sobrenome', 'metakey' => 'last_name', 'required' => true],
                'username' => ['type' => 'text', 'label' => 'Nome de Usuário', 'metakey' => 'user_login', 'required' => true],
                'email' => ['type' => 'email', 'label' => 'E-mail', 'metakey' => 'user_email', 'required' => true],
                'password' => ['type' => 'password', 'label' => 'Senha', 'metakey' => 'user_password', 'required' => true]
            ];
        }

        echo '<div class="mundom-form-header">';
        echo '<h2>FAÇA PARTE DO NOSSO TIME</h2>';
        echo '<p>Crie sua conta🚀</p>';
        echo '</div>';

        echo '<form method="post" class="mundom-form-control" id="mundom-register-form">';
        echo '<input type="hidden" name="mundom_action" value="register">';
        echo '<input type="hidden" name="redirect_to" value="' . esc_url($redirect_url) . '">';
        wp_nonce_field('mundom_auth_action', 'mundom_nonce');

        foreach ($fields as $key => $field) {
            if ($field['type'] === 'row') continue;

            $type = $field['type'];
            $label = $field['label'] ?? ucfirst($key);
            $name = $field['metakey'] ?? $key;
            $required = isset($field['required']) && $field['required'] ? 'required' : '';
            $placeholder = $field['placeholder'] ?? $label;

            echo '<div class="mundo-m-form-field mundo-field-' . esc_html($type) . '">';
            echo '<label for="reg_' . esc_attr($name) . '">' . esc_html($label) . '</label>';

            switch ($type) {
                case 'text':
                case 'email':
                    echo '<input type="' . esc_attr($type) . '" id="reg_' . esc_attr($name) . '" name="' . esc_attr($name) . '" placeholder="' . esc_attr($placeholder) . '" ' . $required . ' />';
                    break;
                case 'password':
                    echo '<div class="mundom-password-field">';
                    echo '<input type="password" id="reg_' . esc_attr($name) . '" name="' . esc_attr($name) . '" placeholder="' . esc_attr($placeholder) . '" ' . $required . ' />';
                    echo '<button type="button" class="mundom-toggle-password" aria-label="Mostrar/Ocultar senha">';
                    echo '<span class="mundom-eye-icon">👁</span>';
                    echo '</button>';
                    echo '</div>';
                    break;
                case 'checkbox':
                    echo '<div class="mundom-checkbox-wrapper">';
                    echo '<input type="checkbox" id="reg_' . esc_attr($name) . '" name="' . esc_attr($name) . '" ' . $required . ' />';
                    echo '<span class="mundom-checkbox-label">' . esc_html($label) . '</span>';
                    echo '</div>';
                    break;
            }
            echo '</div>';
        }

        do_action('mundom_auth_form_fields', 'register');
        echo '<div class="mundom-form-actions">';
        echo '<button type="submit" class="mundom-submit-btn">Registrar</button>';
        echo '</div>';

        echo '<div class="mundom-switch-form">';
        echo '<p>Já tem uma conta?</p>';
        echo '<button type="button" class="mundom-switch-btn" data-target="login">Fazer Login</button>';
        echo '</div>';

        echo '</form>';

        return ob_get_clean();
    }

    public function render_login_form($atts = [])
    {
        return $this->render_auth_forms($atts);
    }

    public function render_registration_form($atts = [])
    {
        return $this->render_auth_forms($atts);
    }
}

new AuthFormMundoM12();
