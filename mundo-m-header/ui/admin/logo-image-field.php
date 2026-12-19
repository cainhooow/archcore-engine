<?php
$options = get_option('advanced_header_options');
$logo_image = isset($options['logo_image']) ? $options['logo_image'] : '';
?>

<input type="url" name="advanced_header_options[logo_image]" value="<?php echo esc_attr($logo_image); ?>" class="regular-text" />
<br><small>URL da imagem do logo</small>