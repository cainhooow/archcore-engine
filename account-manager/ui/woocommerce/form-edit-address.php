<?php
/** Formulário de endereço MundoM. Campos/hooks e nonce nativos. Base WooCommerce @version 9.3.0. */
defined('ABSPATH') || exit;
do_action('woocommerce_before_edit_account_address_form');
if (!$load_address) {
    wc_get_template('myaccount/my-address.php');
} else {
    $title = $load_address === 'billing' ? 'Endereço de cobrança' : 'Endereço de entrega';
?>
<div class="cas-endpoint-heading"><p class="cas-eyebrow">MINHA CONTA</p><h1><?php echo esc_html($title); ?></h1><p>Mantenha seus dados de endereço atualizados.</p></div>
<section class="cas-card cas-form-card">
    <div class="cas-section-heading"><span class="cas-section-index">01</span><div><h2>Dados do endereço</h2><p>Confira os campos antes de salvar.</p></div></div>
    <form method="post" novalidate>
        <div class="woocommerce-address-fields">
            <?php do_action("woocommerce_before_edit_address_form_{$load_address}"); ?>
            <div class="woocommerce-address-fields__field-wrapper">
                <?php foreach ($address as $key => $field) { woocommerce_form_field($key, $field, wc_get_post_data_by_key($key, $field['value'])); } ?>
            </div>
            <?php do_action("woocommerce_after_edit_address_form_{$load_address}"); ?>
            <div class="cas-form-footer">
                <a class="cas-cancel" href="<?php echo esc_url(wc_get_account_endpoint_url('edit-address')); ?>">Voltar aos endereços</a>
                <button type="submit" class="button" name="save_address" value="Salvar endereço">Salvar endereço</button>
                <?php wp_nonce_field('woocommerce-edit_address', 'woocommerce-edit-address-nonce'); ?>
                <input type="hidden" name="action" value="edit_address">
            </div>
        </div>
    </form>
</section>
<?php
}
do_action('woocommerce_after_edit_account_address_form');
