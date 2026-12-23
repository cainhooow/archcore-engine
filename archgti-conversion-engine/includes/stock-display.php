<?php
/**
 * Quantity on the product page (MUNDO-38). WooCommerce already prints the line and keeps it in step with the chosen
 * size; this only words it and lets the merchant switch it off. Items without stock control show no number.
 */
defined('ABSPATH') || exit;

const AGCE_STOCK_QTY_OPTION = 'agce_stock_qty';

function agce_stock_qty_enabled()
{
    return '0' !== (string) get_option(AGCE_STOCK_QTY_OPTION, '1');
}

/** The sentence for a product or variation, or null when WooCommerce's own text must stay. */
function agce_stock_qty_text($product)
{
    if (!$product instanceof WC_Product || 'instock' !== $product->get_stock_status() || !$product->managing_stock()) return null;
    $quantity = (int) $product->get_stock_quantity();
    if ($quantity < 1) return null;
    return 1 === $quantity ? '1 unidade disponível' : number_format_i18n($quantity) . ' unidades disponíveis';
}

add_filter('woocommerce_get_availability_text', static function ($text, $product) {
    if (is_admin() && !wp_doing_ajax()) return $text;
    $ours = agce_stock_qty_text($product);
    if (null === $ours) return $text;
    return agce_stock_qty_enabled() ? $ours : '';
}, 40, 2);

add_action('archpanel2/register', static function () {
    if (!function_exists('archpanel2_settings')) return;
    archpanel2_settings([
        'id' => 'config-estoque-vitrine', 'label' => 'Estoque na página do produto', 'module' => 'Configurações', 'icon' => 'box', 'order' => 69, 'cap' => 'manage_woocommerce',
        'help' => 'O número vem do estoque do produto. Em produtos sem controle de estoque, nada é mostrado.',
        'fields' => static fn(): array => [['key' => 'show', 'label' => 'Mostrar quantas unidades estão disponíveis', 'type' => 'boolean', 'help' => 'Aparece depois que o cliente escolhe o tamanho ou a cor.']],
        'load' => static fn(): array => ['show' => agce_stock_qty_enabled()],
        'save' => static function (array $data) {
            if (array_key_exists('show', $data)) {
                update_option(AGCE_STOCK_QTY_OPTION, $data['show'] ? '1' : '0', false);
                do_action('litespeed_purge_all');
            }
            return true;
        },
    ]);
});
