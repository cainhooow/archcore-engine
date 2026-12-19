<?php
// Registrar CPT "Motoboys"
add_action('init', function () {
    register_post_type('motorista', [
        'label' => 'Motoristas',
        'public' => false,
        'show_ui' => true,
        'capability_type' => ['delirevey_motorista', 'delirevey_motoristas'],
        'map_meta_cap' => true,
        'capabilities' => [
            'read' => 'read_delirevey_delivery',
            'create_posts' => 'create_delirevey_motoristas',
        ],
        'menu_icon' => 'dashicons-buddicons-buddypress-logo',
        'supports' => ['title'],
    ]);
});

// Campos extras: telefone + status
add_action('add_meta_boxes', function () {
    add_meta_box('motorista_info_box', 'Informações do Motorista', function ($post) {
        if (!current_user_can('edit_delirevey_motorista', $post->ID)) return;
        wp_nonce_field('delirevey_save_motorista_' . $post->ID, 'delirevey_motorista_nonce');
        $telefone = get_post_meta($post->ID, '_telefone_motorista', true);
        $status   = get_post_meta($post->ID, '_status_motorista', true);
?>
        <p><label>Telefone:</label><br>
            <input type="text" name="telefone_motorista" value="<?php echo esc_attr($telefone); ?>">
        </p>

        <p><label>Status:</label><br>
            <select name="status_motorista">
                <option value="ativo" <?php selected($status, 'ativo'); ?>>Ativo</option>
                <option value="inativo" <?php selected($status, 'inativo'); ?>>Inativo</option>
            </select>
        </p>
<?php
    }, 'motorista');
});

// Salvar dados
add_action('save_post_motorista', function ($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (get_post_type($post_id) !== 'motorista' ||
        !current_user_can('edit_delirevey_motorista', $post_id)) return;
    if (!isset($_POST['delirevey_motorista_nonce']) ||
        !is_string($_POST['delirevey_motorista_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['delirevey_motorista_nonce'])), 'delirevey_save_motorista_' . $post_id)) return;

    if (isset($_POST['telefone_motorista'])) {
        update_post_meta($post_id, '_telefone_motorista', sanitize_text_field(wp_unslash($_POST['telefone_motorista'])));
    }
    if (isset($_POST['status_motorista'])) {
        update_post_meta($post_id, '_status_motorista', sanitize_text_field(wp_unslash($_POST['status_motorista'])));
    }
});
