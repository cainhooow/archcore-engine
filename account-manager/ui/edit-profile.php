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

$user = wp_get_current_user();
$form_class = ($atts['modal'] === 'true') ? '' : 'cas-form';
?>

<div class="<?php echo esc_attr($form_class); ?>">
    <?php if ($atts['modal'] !== 'true'): ?>
        <h2>Editar Perfil</h2>
    <?php endif; ?>
    <?php CAS_Account_Forms::notices('profile'); ?>
    <form class="cas-form-fields" method="post">
        <?php wp_nonce_field('cas_update_profile', 'cas_profile_nonce'); ?>
        <p>
            <label>Nome</label>
            <input type="text" name="first_name" value="<?php echo esc_attr($user->first_name); ?>" required>
        </p>
        <p>
            <label>Sobrenome</label>
            <input type="text" name="last_name" value="<?php echo esc_attr($user->last_name); ?>" required>
        </p>
        <p>
            <label>Nome de Exibição</label>
            <input type="text" name="display_name" value="<?php echo esc_attr($user->display_name); ?>" required>
        </p>
        <p>
            <label>Email</label>
            <input type="email" name="user_email" value="<?php echo esc_attr($user->user_email); ?>" required>
        </p>
        <p>
            <button class="cas-button" type="submit" name="cas_update_profile">Salvar Alterações</button>
            <?php if ($atts['standalone'] === 'true'): ?>
                <a href="<?php echo wc_get_account_endpoint_url('dashboard'); ?>" class="cas-btn" style="background: #666;">Voltar</a>
            <?php endif; ?>
        </p>
    </form>
</div>
