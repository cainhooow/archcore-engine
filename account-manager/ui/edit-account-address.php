<?php defined('ABSPATH') || exit;
require_once dirname(__DIR__) . '/includes/class-cas-account-forms.php';
if (!is_user_logged_in()): ?>
    <p>Você precisa estar logado.</p>
<?php return;
endif; ?>

<?php if (!class_exists('WooCommerce')): ?>
    <p>WooCommerce não está ativo.</p>
<?php return;
endif; ?>

<?php
$atts = shortcode_atts(array(
    'type' => 'billing',
    'modal' => 'false',
    'standalone' => 'false'
), $atts);

$user_id = get_current_user_id();
$address_type = in_array($atts['type'], array('billing', 'shipping'), true) ? $atts['type'] : 'billing';
// Obter dados atuais do endereço
$address_fields = WC()->countries->get_address_fields(
    get_user_meta($user_id, $address_type . '_country', true),
    $address_type . '_'
);

$form_class = ($atts['modal'] === 'true') ? '' : 'cas-form';
?>

<div class="<?php echo esc_attr($form_class); ?>">
    <?php if ($atts['modal'] !== 'true'): ?>
        <h2>Editar Endereço <?php echo ($address_type === 'billing') ? 'de Cobrança' : 'de Entrega'; ?></h2>
    <?php endif; ?>

    <?php CAS_Account_Forms::notices('address'); ?>

    <form method="post" class="woocommerce-address-fields cas-address-form">
        <input type="hidden" name="cas_address_type" value="<?php echo esc_attr($address_type); ?>">
        <?php wp_nonce_field('cas_save_address_' . $address_type, 'cas_address_nonce'); ?>
        <?php foreach ($address_fields as $key => $field) :
            $value = get_user_meta($user_id, $key, true);
            $field_type = isset($field['type']) ? $field['type'] : 'text';
        ?>

            <div class="form-row">
                <label for="<?php echo esc_attr($key); ?>">
                    <?php echo esc_html($field['label']); ?>
                    <?php if (isset($field['required']) && $field['required']): ?>
                        <span class="required">*</span>
                    <?php endif; ?>
                </label>

                <?php if ($field_type === 'select'): ?>
                    <select name="<?php echo esc_attr($key); ?>" id="<?php echo esc_attr($key); ?>"
                        <?php echo isset($field['required']) && $field['required'] ? 'required' : ''; ?>>
                        <?php if (isset($field['options'])): ?>
                            <?php foreach ($field['options'] as $option_key => $option_value): ?>
                                <option value="<?php echo esc_attr($option_key); ?>"
                                    <?php selected($value, $option_key); ?>>
                                    <?php echo esc_html($option_value); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>

                <?php elseif ($field_type === 'country'): ?>
                    <select name="<?php echo esc_attr($key); ?>" id="<?php echo esc_attr($key); ?>"
                        <?php echo isset($field['required']) && $field['required'] ? 'required' : ''; ?>>
                        <?php
                        $countries = $address_type === 'billing' ? WC()->countries->get_allowed_countries() : WC()->countries->get_shipping_countries();
                        $selected_country = $value ? $value : WC()->countries->get_base_country();
                        ?>
                        <?php foreach ($countries as $code => $name): ?>
                            <option value="<?php echo esc_attr($code); ?>"
                                <?php selected($selected_country, $code); ?>>
                                <?php echo esc_html($name); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                <?php elseif ($field_type === 'state'): ?>
                    <?php
                    $country = get_user_meta($user_id, $address_type . '_country', true);
                    $states = WC()->countries->get_states($country);
                    ?>
                    <?php if (!empty($states)): ?>
                        <select name="<?php echo esc_attr($key); ?>" id="<?php echo esc_attr($key); ?>"
                            <?php echo isset($field['required']) && $field['required'] ? 'required' : ''; ?>>
                            <option value="">Selecione um estado...</option>
                            <?php foreach ($states as $code => $name): ?>
                                <option value="<?php echo esc_attr($code); ?>"
                                    <?php selected($value, $code); ?>>
                                    <?php echo esc_html($name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <input type="text" name="<?php echo esc_attr($key); ?>" id="<?php echo esc_attr($key); ?>"
                            value="<?php echo esc_attr($value); ?>"
                            placeholder="<?php echo esc_attr($field['placeholder'] ?? ''); ?>"
                            <?php echo isset($field['required']) && $field['required'] ? 'required' : ''; ?>>
                    <?php endif; ?>

                <?php else: ?>
                    <input type="<?php echo esc_attr($field_type); ?>"
                        name="<?php echo esc_attr($key); ?>"
                        id="<?php echo esc_attr($key); ?>"
                        value="<?php echo esc_attr($value); ?>"
                        placeholder="<?php echo esc_attr($field['placeholder'] ?? ''); ?>"
                        <?php echo isset($field['required']) && $field['required'] ? 'required' : ''; ?>>
                <?php endif; ?>
            </div>

        <?php endforeach; ?>

        <p style="margin-top: 2rem; margin-bottom: 3rem;">
            <button class="cas-button" type="submit" name="cas_save_address">Salvar Endereço</button>
            <?php if ($atts['standalone'] === 'true'): ?>
                <a href="<?php echo wc_get_account_endpoint_url('dashboard'); ?>" class="cas-btn" style="background: #666;">Voltar</a>
            <?php endif; ?>
        </p>
    </form>
</div>
