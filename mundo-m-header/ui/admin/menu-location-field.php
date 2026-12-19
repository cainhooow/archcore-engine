<?php
$options = get_option('advanced_header_options');
$selected_menu = isset($options['menu_location']) ? $options['menu_location'] : '';
$menus = wp_get_nav_menus();
?>

<select name="advanced_header_options[menu_location]">
    <option value="">Selecione um menu</option>
    <?php foreach ($menus as $menu): ?>
        <option value="<?php echo $menu->term_id; ?>" <?php selected($selected_menu, $menu->term_id); ?>>
            <?php echo $menu->name; ?>
        </option>
    <?php endforeach; ?>
</select>