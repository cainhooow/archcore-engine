<?php
/** Painel autenticado. Os fluxos de edição e permissões pertencem ao WooCommerce. */
defined('ABSPATH') || exit;
if (!is_user_logged_in()) {
    return;
}
$user = wp_get_current_user();
$name = $user->display_name ?: $user->user_login;
$parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY);
$initials = '';
foreach (array_unique(array(0, max(0, count($parts) - 1))) as $index) {
    $part = $parts[$index] ?? '';
    $initials .= function_exists('mb_substr') ? mb_substr($part, 0, 1, 'UTF-8') : substr($part, 0, 1);
}
$initials = function_exists('mb_strtoupper') ? mb_strtoupper($initials, 'UTF-8') : strtoupper($initials);
$edit_url = wc_get_account_endpoint_url('edit-account');
?>
<div class="cas-account-shell wp-dark-mode-ignore">
    <main class="cas-account" aria-label="Minha conta">
        <?php wc_print_notices(); ?>
        <section class="cas-card cas-profile" aria-labelledby="cas-customer-name">
            <div class="cas-profile-top">
                <div class="cas-avatar" aria-hidden="true">
                    <span><?php echo esc_html($initials); ?></span>
                    <?php echo get_avatar($user->ID, 152, '404', '', array('class' => 'cas-avatar-image', 'loading' => 'lazy')); ?>
                </div>
                <div class="cas-identity">
                    <p class="cas-eyebrow">MINHA CONTA</p>
                    <h1 id="cas-customer-name"><?php echo esc_html($name); ?></h1>
                    <p class="cas-email"><?php echo esc_html($user->user_email); ?></p>
                    <a class="cas-edit-profile" href="<?php echo esc_url($edit_url); ?>">Editar Perfil <svg aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 18 18 6M6 6h12v12"/></svg></a>
                </div>
            </div>
            <div class="cas-profile-actions">
                <div class="cas-secondary-actions">
                    <a href="<?php echo esc_url(wc_get_account_endpoint_url('edit-address')); ?>">Endereço</a>
                    <a href="<?php echo esc_url($edit_url . '#password_current'); ?>">Alterar Senha</a>
                </div>
                <a class="cas-signout" href="<?php echo esc_url(wc_logout_url(wc_get_page_permalink('myaccount'))); ?>">Sair <svg aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 18 18 6M6 6h12v12"/></svg></a>
            </div>
        </section>
        <?php echo do_shortcode('[account_orders]'); ?>
    </main>
</div>
