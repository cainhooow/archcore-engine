<?php
if (!defined('ABSPATH')) {
    exit;
}

// Address context belongs to the WooCommerce session, never to a global cache.
function delirevey_address_text($value)
{
    return is_scalar($value) ? sanitize_text_field((string) $value) : '';
}

function delirevey_postcode($value)
{
    $value = delirevey_address_text($value);
    return preg_match('/^[0-9]{5}-?[0-9]{3}$/D', $value) ? str_replace('-', '', $value) : '';
}

function delirevey_address_key($address)
{
    $key = [];
    foreach (['country', 'state', 'city', 'postcode'] as $field) {
        $value = delirevey_address_text($address[$field] ?? '');
        $key[$field] = $field === 'postcode' ? delirevey_postcode($value) : strtolower(remove_accents($value));
    }
    return $key;
}

// Same CEP and country; city/state only conflict when both are filled.
function delirevey_same_address($a, $b)
{
    $a = delirevey_address_key($a);
    $b = delirevey_address_key($b);
    foreach ($a as $field => $value) {
        $optional = $field !== 'postcode';
        if ($value !== $b[$field] && !($optional && ($value === '' || $b[$field] === ''))) {
            return false;
        }
    }
    return true;
}

function delirevey_customer_address($prefix)
{
    $address = [];
    if (function_exists('WC') && WC()->customer) {
        foreach (['country', 'state', 'city', 'postcode'] as $field) {
            $getter = 'get_' . $prefix . '_' . $field;
            $address[$field] = is_callable([WC()->customer, $getter]) ? WC()->customer->$getter() : '';
        }
    }
    return $address;
}

function delirevey_capture_address($data)
{
    $session = delirevey_get_wc_session();
    if (!$session || !is_array($data)) {
        return;
    }
    $addresses = (array) $session->get('delirevey_addresses', []);
    foreach (['billing', 'shipping'] as $prefix) {
        if (!array_key_exists($prefix . '_neighborhood', $data) && !array_key_exists($prefix . '_postcode', $data)) {
            continue;
        }
        $address = delirevey_customer_address($prefix);
        foreach (['country', 'state', 'city', 'postcode'] as $field) {
            if (array_key_exists($prefix . '_' . $field, $data)) {
                $address[$field] = delirevey_address_text($data[$prefix . '_' . $field]);
            }
        }
        $previous = $addresses[$prefix] ?? [];
        $address['neighborhood'] = array_key_exists($prefix . '_neighborhood', $data)
            ? delirevey_address_text($data[$prefix . '_neighborhood'])
            : (delirevey_same_address($previous, $address) ? ($previous['neighborhood'] ?? '') : '');
        $addresses[$prefix] = $address;
    }
    $session->set('delirevey_addresses', $addresses);
    if (array_key_exists('billing_postcode', $data) || array_key_exists('ship_to_different_address', $data)) {
        $different = !wc_ship_to_billing_address_only() && isset($data['ship_to_different_address'])
            && is_scalar($data['ship_to_different_address']) && in_array((string) $data['ship_to_different_address'], ['1', 'true'], true);
        $session->set('delirevey_address_source', $different ? 'shipping' : 'billing');
    }
}

add_action('woocommerce_checkout_update_order_review', function ($post_data) {
    if (!is_string($post_data)) {
        return;
    }
    parse_str($post_data, $data);
    delirevey_capture_address($data);
});

// Final checkout may be submitted without an intervening order-review request.
add_filter('woocommerce_checkout_posted_data', function ($data) {
    delirevey_capture_address($data);
    return $data;
});

function delirevey_package_neighborhood($destination)
{
    $key = delirevey_address_key($destination);
    if (!$key['postcode'] || ($key['country'] && $key['country'] !== 'br')) {
        return '';
    }
    // An explicit package value belongs to this destination (including an empty value).
    if (array_key_exists('neighborhood', $destination)) {
        return delirevey_address_text($destination['neighborhood']);
    }
    $session = delirevey_get_wc_session();
    $addresses = $session ? (array) $session->get('delirevey_addresses', []) : [];
    $source = $session ? $session->get('delirevey_address_source', 'shipping') : 'shipping';
    $prefixes = $source === 'billing' ? ['billing', 'shipping'] : ['shipping', 'billing'];
    foreach ($prefixes as $prefix) {
        if (isset($addresses[$prefix])) {
            if (delirevey_same_address($addresses[$prefix], $destination)) {
                return delirevey_address_text($addresses[$prefix]['neighborhood'] ?? '');
            }
            continue;
        }
        // Existing account data is usable only with its own saved address, not a new cart ZIP.
        if (is_user_logged_in()) {
            $saved = [];
            foreach (['country', 'state', 'city', 'postcode', 'neighborhood'] as $field) {
                $saved[$field] = get_user_meta(get_current_user_id(), $prefix . '_' . $field, true);
            }
            if (delirevey_address_key($saved) === $key) {
                return delirevey_address_text($saved['neighborhood']);
            }
        }
    }
    return '';
}

add_filter('woocommerce_cart_shipping_packages', function ($packages) {
    foreach ($packages as &$package) {
        $package['destination']['neighborhood'] = delirevey_package_neighborhood($package['destination']);
    }
    return $packages;
}, 20);

// WooCommerce does not persist arbitrary customer metadata in guest sessions.
add_filter('woocommerce_checkout_get_value', function ($value, $input) {
    if (!in_array($input, ['billing_neighborhood', 'shipping_neighborhood'], true)) {
        return $value;
    }
    $session = delirevey_get_wc_session();
    $addresses = $session ? (array) $session->get('delirevey_addresses', []) : [];
    $prefix = strpos($input, 'billing_') === 0 ? 'billing' : 'shipping';
    if (isset($addresses[$prefix])) {
        return delirevey_same_address($addresses[$prefix], delirevey_customer_address($prefix))
            ? delirevey_address_text($addresses[$prefix]['neighborhood'] ?? '') : '';
    }
    return $value;
}, 10, 2);

function delirevey_clear_address_context()
{
    $session = delirevey_get_wc_session();
    if ($session) {
        $session->__unset('current_neighborhood');
        $session->__unset('delirevey_addresses');
        $session->__unset('delirevey_address_source');
    }
}
add_action('wp_login', 'delirevey_clear_address_context');
add_action('wp_logout', 'delirevey_clear_address_context');
add_action('woocommerce_customer_save_address', 'delirevey_clear_address_context');
