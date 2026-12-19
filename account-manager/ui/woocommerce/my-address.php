<?php
/** Cartões de endereço. Base WooCommerce myaccount/my-address.php @version 9.3.0. */
defined('ABSPATH') || exit;
$customer_id = get_current_user_id();
$addresses = array('billing' => 'Endereço de cobrança');
if (!wc_ship_to_billing_address_only() && wc_shipping_enabled()) {
    $addresses['shipping'] = 'Endereço de entrega';
}
$addresses = apply_filters('woocommerce_my_account_get_addresses', $addresses, $customer_id);
?>
<div class="cas-endpoint-heading">
    <p class="cas-eyebrow">MINHA CONTA</p>
    <h1>Seus endereços</h1>
    <p><?php echo wp_kses_post(apply_filters('woocommerce_my_account_my_address_description', 'Seus endereços para as próximas compras.')); ?></p>
</div>
<div class="cas-address-grid woocommerce-Addresses">
<?php $index=0; foreach ($addresses as $name => $title): $index++; $address=wc_get_account_formatted_address($name); ?>
    <section class="cas-card cas-address-card woocommerce-Address" aria-labelledby="cas-address-<?php echo esc_attr($name); ?>">
        <div class="cas-section-heading"><span class="cas-section-index"><?php echo esc_html(sprintf('%02d',$index)); ?></span></div>
        <h2 id="cas-address-<?php echo esc_attr($name); ?>"><?php echo esc_html($title); ?></h2>
        <address>
            <?php echo $address ? wp_kses_post($address) : '<p class="cas-address-empty">Você ainda não adicionou este endereço.</p>'; ?>
            <?php do_action('woocommerce_my_account_after_my_address', $name); ?>
        </address>
        <a class="cas-card-action edit" href="<?php echo esc_url(wc_get_endpoint_url('edit-address', $name)); ?>"><?php echo $address ? 'Editar endereço' : 'Adicionar endereço'; ?><svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 18 18 6M6 6h12v12"/></svg></a>
    </section>
<?php endforeach; ?>
</div>
