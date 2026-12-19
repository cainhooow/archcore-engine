<?php
/** Compatibility adapter. WooCommerce owns validation, persistence and password sessions. */
defined('ABSPATH') || exit;

class CAS_Account_Forms
{
    private static $notice_form = '';

    public static function notices($form)
    {
        if (self::$notice_form === $form) {
            wc_print_notices();
            self::$notice_form = '';
        }
    }

    private static function reject()
    {
        wc_add_notice('Não foi possível salvar. Confira os dados e recarregue o formulário.', 'error');
        self::stop_native_processing();
    }

    private static function stop_native_processing()
    {
        unset($_POST['action']);
        unset($_REQUEST['woocommerce-edit-address-nonce'], $_REQUEST['save-account-details-nonce'], $_REQUEST['_wpnonce']);
        foreach ($_POST as $key => $value) {
            if (!is_string($value)) {
                unset($_POST[$key]);
            }
        }
    }

    public static function process()
    {
        if (!function_exists('WC') || !WC()->session || !class_exists('WC_Form_Handler')) {
            return;
        }
        $forms = array('cas_update_profile' => 'profile', 'cas_update_password' => 'password', 'cas_save_address' => 'address');
        $submitted = array_intersect_key($forms, $_POST);
        $legacy = !empty($submitted);
        $action = $_POST['action'] ?? '';
        if (!$legacy && !in_array($action, array('edit_address', 'save_account_details'), true)
            && !isset($_REQUEST['woocommerce-edit-address-nonce']) && !isset($_REQUEST['save-account-details-nonce'])) {
            return;
        }
        self::$notice_form = $legacy ? reset($submitted) : '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_user_logged_in()
            || !current_user_can('edit_user', get_current_user_id()) || count($submitted) > 1
            || (!$legacy && !in_array($action, array('edit_address', 'save_account_details'), true))) {
            self::reject();
            return;
        }
        // HTTP form values must be strings, never arrays/objects. Do this before native sanitizers.
        foreach ($_POST as $value) {
            if (!is_string($value)) {
                self::reject();
                return;
            }
        }
        foreach (array('ID', 'user_id', 'customer_id') as $key) {
            if (isset($_POST[$key]) && $_POST[$key] !== (string) get_current_user_id()) {
                self::reject();
                return;
            }
        }
        $post = $_POST;
        $request = $_REQUEST;
        global $wp;
        $query_vars = $wp->query_vars;
        try {
            if ($legacy) {
                $form = self::$notice_form;
                $type = $_POST['cas_address_type'] ?? '';
                $nonces = array(
                    'profile' => array('cas_profile_nonce', 'cas_update_profile'),
                    'password' => array('cas_password_nonce', 'cas_update_password'),
                    'address' => array('cas_address_nonce', 'cas_save_address_' . $type),
                );
                list($key, $nonce_action) = $nonces[$form];
                if (!wp_verify_nonce($_POST[$key] ?? '', $nonce_action)
                    || ($form === 'address' && !in_array($type, array('billing', 'shipping'), true))) {
                    self::reject();
                    return;
                }
                if ($form === 'address') {
                    $_POST['action'] = 'edit_address';
                    $_REQUEST['woocommerce-edit-address-nonce'] = wp_create_nonce('woocommerce-edit_address');
                    $wp->query_vars['edit-address'] = $type;
                } else {
                    $user = wp_get_current_user();
                    $map = array('account_first_name' => 'first_name', 'account_last_name' => 'last_name',
                        'account_display_name' => 'display_name', 'account_email' => 'user_email');
                    // A password-only form cannot overwrite profile data; a profile form cannot change a password.
                    foreach ($map as $native => $old) {
                        $_POST[$native] = $form === 'profile' ? ($post[$old] ?? '') : wp_slash($user->$old);
                    }
                    foreach (array('password_current' => 'current_password', 'password_1' => 'password1', 'password_2' => 'password2') as $native => $old) {
                        $_POST[$native] = $form === 'password' ? ($post[$old] ?? '') : '';
                    }
                    if ($form === 'password' && (empty($_POST['password_current']) || empty($_POST['password_1']) || empty($_POST['password_2']))) {
                        self::reject();
                        return;
                    }
                    $_POST['action'] = 'save_account_details';
                    $_REQUEST['save-account-details-nonce'] = wp_create_nonce('save_account_details');
                }
            } else {
                $key = $action === 'edit_address' ? 'woocommerce-edit-address-nonce' : 'save-account-details-nonce';
                $nonce_action = $action === 'edit_address' ? 'woocommerce-edit_address' : 'save_account_details';
                $nonce = $_REQUEST[$key] ?? ($_REQUEST['_wpnonce'] ?? '');
                if (!is_string($nonce) || !wp_verify_nonce($nonce, $nonce_action)) {
                    self::reject();
                    return;
                }
            }
            if ($_POST['action'] === 'edit_address' && !self::prepare_address()) {
                self::reject();
                return;
            }
            // Invoke the same native callbacks before any legacy route emits HTML/headers.
            if ($_POST['action'] === 'edit_address') {
                WC_Form_Handler::save_address();
            } else {
                WC_Form_Handler::save_account_details();
            }
        } finally {
            $_POST = $post;
            $_REQUEST = $request;
            $wp->query_vars = $query_vars;
            // Success redirects/exits inside WooCommerce. On errors never process a second time.
            self::stop_native_processing();
        }
    }

    private static function prepare_address()
    {
        global $wp;
        $endpoint = $wp->query_vars['edit-address'] ?? 'billing';
        if (!is_string($endpoint)) {
            return false;
        }
        $type = wc_edit_address_i18n(sanitize_title($endpoint), true);
        if (!in_array($type, array('billing', 'shipping'), true)) {
            return false;
        }
        $country = wc_clean(wp_unslash($_POST[$type . '_country'] ?? ''));
        $countries = $type === 'billing' ? WC()->countries->get_allowed_countries() : WC()->countries->get_shipping_countries();
        if (!isset($countries[$country])) {
            return false;
        }
        $customer = new WC_Customer(get_current_user_id());
        $fields = WC()->countries->get_address_fields($country, $type . '_');
        foreach ($fields as $key => $field) {
            if (!isset($_POST[$key]) && ($field['type'] ?? '') !== 'checkbox') {
                if (!empty($field['required']) && empty($field['hidden'])) {
                    return false;
                }
                // Missing optional/hidden fields are not an instruction to delete stored data.
                $value = is_callable(array($customer, 'get_' . $key)) ? $customer->{'get_' . $key}('edit') : $customer->get_meta($key, true);
                $_POST[$key] = wp_slash(is_scalar($value) ? (string) $value : '');
            }
        }
        $state = wc_clean(wp_unslash($_POST[$type . '_state'] ?? ''));
        $states = WC()->countries->get_states($country);
        return !$state || !is_array($states) || !$states || isset($states[$state]);
    }
}
