<?php defined('ABSPATH') || exit;
require_once dirname(__DIR__) . '/includes/class-cas-account-forms.php';
if (!is_user_logged_in()): ?>
    <p>Você precisa estar logado.</p>
<?php return;
endif; ?>

<?php
$atts = shortcode_atts(array(
    'modal' => 'false',
    'standalone' => 'false'
), $atts);

$form_class = ($atts['modal'] === 'true') ? '' : 'cas-form';
?>

<div class="<?php echo esc_attr($form_class); ?>">
    <?php if ($atts['modal'] !== 'true'): ?>
        <h2>Alterar Senha</h2>
    <?php endif; ?>

    <?php CAS_Account_Forms::notices('password'); ?>

    <form class="cas-form-fields" method="post">
        <?php wp_nonce_field('cas_update_password', 'cas_password_nonce'); ?>
        <p>
            <label>Senha Atual</label>
            <input type="password" name="current_password" required autocomplete="current-password">
        </p>
        <p>
            <label>Nova Senha</label>
            <input type="password" name="password1" required autocomplete="new-password">
        </p>
        <p>
            <label>Confirmar Nova Senha</label>
            <input type="password" name="password2" required autocomplete="new-password">
        </p>
        <p>
            <button class="cas-button" type="submit" name="cas_update_password">Alterar Senha</button>
            <?php if ($atts['standalone'] === 'true'): ?>
                <a href="<?php echo wc_get_account_endpoint_url('dashboard'); ?>" class="cas-btn" style="background: #666;">Voltar</a>
            <?php endif; ?>
        </p>
    </form>
</div>
