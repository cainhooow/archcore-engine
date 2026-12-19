<?php

if (!defined('ABSPATH')) {
    exit;
}

/** Primitive capabilities only; singular meta capabilities are mapped by WordPress. */
function delirevey_delivery_capabilities()
{
    $caps = ['read_delirevey_delivery'];
    foreach (['delirevey_motoristas', 'delirevey_motorista_regras'] as $type) {
        foreach (['create', 'edit', 'edit_others', 'edit_private', 'edit_published',
            'publish', 'read_private', 'delete', 'delete_others', 'delete_private',
            'delete_published'] as $operation) {
            $caps[] = $operation . '_' . $type;
        }
    }
    return $caps;
}

/** Upgrade existing delivery managers once, preserving explicit capability denials. */
function delirevey_migrate_capabilities()
{
    if (get_option('delirevey_capabilities_version') === '1') {
        return;
    }

    foreach (wp_roles()->roles as $name => $data) {
        if ($name !== 'administrator' && empty($data['capabilities']['manage_woocommerce'])) {
            continue;
        }
        $role = get_role($name);
        foreach (delirevey_delivery_capabilities() as $cap) {
            if (!array_key_exists($cap, $role->capabilities)) {
                $role->add_cap($cap);
            }
        }
    }
    update_option('delirevey_capabilities_version', '1', false);
}

// Also covers updates of an already active plugin, without repeated role writes.
add_action('init', 'delirevey_migrate_capabilities', 5);

// Let dedicated delivery operators reach wp-admin without granting editorial caps.
add_filter('woocommerce_prevent_admin_access', function ($prevent_access) {
    if (current_user_can('edit_delirevey_motoristas') ||
        current_user_can('edit_delirevey_motorista_regras')) {
        return false;
    }
    return $prevent_access;
});
