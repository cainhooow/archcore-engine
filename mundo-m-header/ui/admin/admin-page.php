<div class="wrap">
    <h1>Configurações do Header Avançado</h1>
    <form method="post" action="options.php">
        <?php
        settings_fields('advanced_header_settings');
        do_settings_sections('advanced-header-settings');
        submit_button();
        ?>
    </form>

    <hr>
    <h2>Como usar</h2>
    <p>Para exibir o header, use o shortcode: <code>[advanced_header]</code></p>
    <p>Ou adicione no seu tema: <code>&lt;?php echo do_shortcode('[advanced_header]'); ?&gt;</code></p>
</div>