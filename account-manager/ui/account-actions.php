<?php if (!is_user_logged_in()): ?>
    <p>Você precisa estar logado.</p>
<?php return;
endif; ?>

<div class="cas-account-actions">
    <button class="cas-btn" id="cas-open-profile-modal">✏️ Editar Perfil</button>
    <button class="cas-btn" id="cas-open-address-modal">📍 Endereço</button>
    <button class="cas-btn" id="cas-open-password-modal">🔒 Alterar Senha</button>
    <a class="cas-logout cas-btn" href="<?php echo esc_url(wp_logout_url(home_url('/'))); ?>">❌ Sair</a>
</div>

<!-- Containers ocultos para conteúdo dos modais -->
<div id="cas-profile-content" style="display: none;">
    <?php echo do_shortcode('[account_edit_profile modal="true"]'); ?>
</div>

<div id="cas-address-content" style="display: none;">
    <?php echo do_shortcode('[account_edit_address modal="true"]'); ?>
</div>

<div id="cas-password-content" style="display: none;">
    <?php echo do_shortcode('[account_edit_password modal="true"]'); ?>
</div>

<script>
    jQuery(document).ready(function($) {
        // Modal Editar Perfil
        $('#cas-open-profile-modal').on('click', function() {
            var content = $('#cas-profile-content').html();
            ModalAPI.create({
                id: 'cas-edit-profile-modal',
                title: 'Editar Perfil',
                body: content,
                width: '600px',
                showClose: true
            });
        });

        // Modal Editar Endereço
        $('#cas-open-address-modal').on('click', function() {
            var content = $('#cas-address-content').html();
            ModalAPI.create({
                id: 'cas-edit-address-modal',
                title: 'Editar Endereço',
                body: content,
                width: '700px',
                showClose: true
            });
        });

        // Modal Alterar Senha
        $('#cas-open-password-modal').on('click', function() {
            var content = $('#cas-password-content').html();
            ModalAPI.create({
                id: 'cas-edit-password-modal',
                title: 'Alterar Senha',
                body: content,
                width: '500px',
                showClose: true
            });
        });
    });
</script>
