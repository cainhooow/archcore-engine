<?php
foreach ($menu_items as $item) {

    if (!empty($item->children)) {
?>
        <div class="mobile-menu-item">
            <button class="mobile-submenu-toggle">
                <span><?php echo esc_html($item->title); ?></span>
                <i class="ri-arrow-down-s-line"></i>
            </button>
            <div class="mobile-submenu">
                <?php
                $this->render_mobile_menu($item->children);
                ?>
            </div>
        </div>
    <?php
    } else {
    ?>
        <a href="<?php echo esc_url($item->url); ?>"><?php echo esc_html($item->title); ?></a>
<?php
    }
}
?>