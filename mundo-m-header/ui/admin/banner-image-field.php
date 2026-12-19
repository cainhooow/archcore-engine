<?php
$options = get_option('advanced_header_options');
$banner_image = isset($options['banner_image']) ? $options['banner_image'] : '';
$banner_mobile = isset($options['banner_mobile']) ? $options['banner_mobile'] : '';
?>

<input type="url" name="advanced_header_options[banner_image]" value="<?php echo esc_attr($banner_image); ?>" class="regular-text" />
<br><small>URL principal da imagem ou vídeo MP4/WebM do banner (recomendado: 1280x200px)</small>
<p>
    <label for="advanced-header-banner-mobile"><strong>Versão leve para celular</strong></label><br>
    <input id="advanced-header-banner-mobile" type="url" name="advanced_header_options[banner_mobile]" value="<?php echo esc_attr($banner_mobile); ?>" class="regular-text" />
    <br><small>Opcional. Use a versão 960x150px para reduzir o download em telas de até 640px.</small>
</p>
