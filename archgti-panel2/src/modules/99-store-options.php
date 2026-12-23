<?php
/** MUNDO-145: opções do WooCommerce sem tela própria. Campos, padrões e gravação são os do próprio WooCommerce (WC_Admin_Settings). */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

/** Definições do WooCommerce apenas para os IDs pedidos; o que a versão/plugin não oferece simplesmente não aparece. @return array<string,array> */
function ap2_wc_defs(array $ids): array {
    require_once WC()->plugin_path() . '/includes/admin/class-wc-admin-settings.php';
    $found = [];
    foreach (WC_Admin_Settings::get_settings_pages() as $page) {
        if (!method_exists($page, 'get_settings_for_section')) continue;
        foreach (array_keys($page->get_sections() ?: ['' => '']) as $section) {
            foreach ((array) $page->get_settings_for_section($section) as $f) {
                // A fonte dos e-mails usa um campo próprio do WooCommerce; aqui vira uma lista com as mesmas fontes.
                if (($f['type'] ?? '') === 'email_font_family' && class_exists('Automattic\\WooCommerce\\Internal\\Email\\EmailFont')) {
                    $names = array_keys(\Automattic\WooCommerce\Internal\Email\EmailFont::$font);
                    $f = ['type' => 'select', 'options' => array_combine($names, $names), 'title' => $f['title'] ?? 'Fonte dos e-mails'] + $f;
                }
                if (isset($f['id'], $f['type']) && in_array($f['id'], $ids, true) && in_array($f['type'], ['checkbox', 'text', 'email', 'number', 'textarea', 'select', 'color'], true)) $found[$f['id']] = $f;
            }
        }
    }
    return array_replace(array_intersect_key(array_flip($ids), $found), $found);
}

foreach ([
    ['config-email-aparencia', 'E-mails: resposta e cabeçalho', 'mail', 67, ['woocommerce_email_font_family', 'woocommerce_email_reply_to_enabled', 'woocommerce_email_reply_to_name', 'woocommerce_email_reply_to_address', 'woocommerce_email_header_image_width', 'woocommerce_email_header_alignment', 'woocommerce_email_footer_text_color']],
    ['config-pdv', 'Dados para venda no balcão', 'box', 68, ['woocommerce_pos_store_name', 'woocommerce_pos_store_address', 'woocommerce_pos_store_phone', 'woocommerce_pos_store_email', 'woocommerce_pos_refund_returns_policy']],
    ['config-loja-extras', 'Catálogo, estoque e contas', 'gear', 69, ['woocommerce_placeholder_image', 'woocommerce_notify_backorder', 'agce_sellable_only', 'woocommerce_allow_bulk_remove_personal_data']],
    ['config-simulador-frete', 'Simulador de frete no produto', 'pulse', 70, ['wc_shipping_simulator_auto_insert', 'wc_shipping_simulator_requires_variation', 'wc_shipping_simulator_autofill_addresses', 'wc_shipping_simulator_update_address', 'wc_shipping_simulator_form_title', 'wc_shipping_simulator_input_placeholder', 'wc_shipping_simulator_submit_label', 'wc_shipping_simulator_after_results', 'wc_shipping_simulator_no_results', 'wc_shipping_simulator_debug_mode']],
] as [$id, $label, $icon, $order, $options]) {
    archpanel2_settings([
        'id' => $id, 'label' => $label, 'module' => 'Configurações', 'icon' => $icon, 'order' => $order, 'cap' => 'manage_woocommerce',
        'fields' => static function () use ($options) {
            $fields = [];
            foreach (ap2_wc_defs($options) as $key => $f) {
                $field = ['key' => $key, 'label' => wp_strip_all_tags((string) (($f['title'] ?? '') ?: ($f['name'] ?? '') ?: ($f['desc'] ?? $key))), 'type' => ['checkbox' => 'boolean', 'email' => 'email', 'textarea' => 'textarea', 'select' => 'select'][$f['type']] ?? 'text'];
                if ($f['type'] === 'select') $field['options'] = archpanel2_options((array) $f['options']);
                $fields[] = $field;
            }
            return $fields ?: [['key' => 'indisponivel', 'label' => 'Disponível quando o recurso correspondente estiver ativo na loja.', 'type' => 'readonly']];
        },
        'load' => static function () use ($options) {
            $values = [];
            foreach (ap2_wc_defs($options) as $key => $f) {
                $v = get_option($key, $f['default'] ?? '');
                $values[$key] = $f['type'] === 'checkbox' ? $v === 'yes' : (string) $v;
            }
            return $values;
        },
        'save' => static function (array $data) use ($options) {
            $defs = ap2_wc_defs($options); $post = [];
            foreach ($defs as $key => $f) {
                if (!array_key_exists($key, $data)) continue;
                if ($f['type'] !== 'checkbox') $post[$key] = (string) $data[$key];
                elseif ($data[$key]) $post[$key] = '1';   // ausente = desmarcado, como no formulário do WooCommerce
            }
            WC_Admin_Settings::save_fields(array_values(array_intersect_key($defs, $data)), $post);
            return true;
        },
    ]);
}
