<?php
// Registrar CPT "Regras de Frete"
add_action('init', function () {
    register_post_type('motorista_regra', [
        'label' => 'Regras de Frete Motoristas',
        'public' => false,
        'show_ui' => true,
        'capability_type' => ['delirevey_motorista_regra', 'delirevey_motorista_regras'],
        'map_meta_cap' => true,
        'capabilities' => [
            'read' => 'read_delirevey_delivery',
            'create_posts' => 'create_delirevey_motorista_regras',
        ],
        'menu_icon' => 'dashicons-location',
        'supports' => ['title'],
    ]);
});

add_action('add_meta_boxes', function () {
    add_meta_box('motorista_regra_box', 'Configuração da Regra', function ($post) {
        if (!current_user_can('edit_delirevey_motorista_regra', $post->ID)) return;
        wp_nonce_field('delirevey_save_regra_' . $post->ID, 'delirevey_regra_nonce');
        $cep_inicial = get_post_meta($post->ID, '_cep_inicial', true);
        $cep_final   = get_post_meta($post->ID, '_cep_final', true);
        $valor       = get_post_meta($post->ID, '_valor_frete', true);

        $motoristas = get_posts(['post_type' => 'motorista', 'posts_per_page' => -1]);
?>
        <p><label>CEP Inicial:</label><br>
            <input type="text" name="cep_inicial" value="<?php echo esc_attr($cep_inicial); ?>">
        </p>

        <p><label>CEP Final:</label><br>
            <input type="text" name="cep_final" value="<?php echo esc_attr($cep_final); ?>">
        </p>

        <p><label>Valor do Frete (R$):</label><br>
            <input type="text" name="valor_frete" value="<?php echo esc_attr($valor); ?>">
        </p>

        <p><label>Bairros atendidos (separados por vírgula):</label><br>
            <textarea name="bairros_responsaveis" style="width:100%; height:80px;"><?php
                                                                                    $bairros_salvos = get_post_meta($post->ID, '_bairros_responsaveis', true);
                                                                                    if (is_array($bairros_salvos)) {
                                                                                        echo esc_textarea(implode(', ', $bairros_salvos));
                                                                                    }
                                                                                    ?></textarea>
        </p>

        <p><label>Motoristas responsáveis:</label><br>
            <?php
            $motoristas_salvos = (array) get_post_meta($post->ID, '_motoristas_responsaveis', true);

            foreach ($motoristas as $m):
                $checked = in_array($m->ID, $motoristas_salvos) ? 'checked' : '';
            ?>
                <label style="display:block; margin-bottom:5px;">
                    <input type="checkbox" name="motoristas_responsaveis[]" value="<?php echo $m->ID; ?>" <?php echo $checked; ?>>
                    <?php echo esc_html($m->post_title); ?>
                </label>
            <?php endforeach; ?>
        </p>
<?php
    }, 'motorista_regra');
});

add_action('save_post_motorista_regra', function ($post_id) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (get_post_type($post_id) !== 'motorista_regra' ||
        !current_user_can('edit_delirevey_motorista_regra', $post_id)) return;
    if (!isset($_POST['delirevey_regra_nonce']) ||
        !is_string($_POST['delirevey_regra_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['delirevey_regra_nonce'])), 'delirevey_save_regra_' . $post_id)) return;

    if (isset($_POST['cep_inicial'])) {
        update_post_meta($post_id, '_cep_inicial', preg_replace('/[^0-9]/', '', wp_unslash($_POST['cep_inicial'])));
    }
    if (isset($_POST['cep_final'])) {

        update_post_meta($post_id, '_cep_final', preg_replace('/[^0-9]/', '', wp_unslash($_POST['cep_final'])));
    }
    if (isset($_POST['valor_frete'])) {
        update_post_meta($post_id, '_valor_frete', str_replace(',', '.', wp_unslash($_POST['valor_frete'])));
    }
    if (isset($_POST['bairros_responsaveis'])) {
        $bairros = array_map('trim', explode(',', sanitize_textarea_field(wp_unslash($_POST['bairros_responsaveis']))));

        $bairros = array_filter($bairros, function ($bairro) {
            return !empty(trim($bairro));
        });
        update_post_meta($post_id, '_bairros_responsaveis', $bairros);
    }
    if (isset($_POST['motoristas_responsaveis'])) {
        $ids = array_map('intval', (array) wp_unslash($_POST['motoristas_responsaveis']));
        update_post_meta($post_id, '_motoristas_responsaveis', $ids);
    } else {
        update_post_meta($post_id, '_motoristas_responsaveis', []);
    }
});
