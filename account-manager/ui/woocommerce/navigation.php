<?php
/** Navegação MundoM. Base WooCommerce myaccount/navigation.php @version 9.3.0. */
defined('ABSPATH') || exit;
do_action('woocommerce_before_account_navigation');
?>
<nav class="cas-account-navigation" aria-label="Navegação da conta">
    <a class="cas-back-link" href="<?php echo esc_url(wc_get_page_permalink('myaccount')); ?>"><span aria-hidden="true">←</span> Minha conta</a>
    <details class="cas-nav-menu">
        <summary>Menu da conta <span aria-hidden="true">⌄</span></summary>
        <ul>
        <?php foreach (wc_get_account_menu_items() as $endpoint => $label): ?>
            <li><a class="<?php echo wc_is_current_account_menu_item($endpoint) ? 'cas-current' : ''; ?>" href="<?php echo esc_url(wc_get_account_endpoint_url($endpoint)); ?>" <?php echo wc_is_current_account_menu_item($endpoint) ? 'aria-current="page"' : ''; ?>><?php echo esc_html($label); ?></a></li>
        <?php endforeach; ?>
        </ul>
    </details>
</nav>
<?php do_action('woocommerce_after_account_navigation'); ?>
