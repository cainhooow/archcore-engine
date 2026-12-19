<?php
foreach ($menu_items as $item) {
    if (!empty($item->children)) {
        $dropdown_id = wp_unique_id('advanced-header-dropdown-');
?>
        <div class="dropdown-container">
            <button class="dropdown-trigger" type="button" aria-controls="<?php echo esc_attr($dropdown_id); ?>" aria-expanded="false">
                <?php echo esc_html($item->title); ?>
                <i class="ri-arrow-down-s-line" aria-hidden="true"></i>
            </button>
            <div class="dropdown-menu" id="<?php echo esc_attr($dropdown_id); ?>" role="group" aria-label="<?php echo esc_attr($item->title); ?>" aria-hidden="true" inert>
                <?php
                foreach ($item->children as $child) {
                ?>
                    <div class="dropdown-category">
                        <h4><a href="<?php echo esc_url($child->url); ?>"><?php echo esc_html($child->title); ?></a></h4>
                        <?php if (!empty($child->children)) : ?>
                            <ul>
                                <?php
                                foreach ($child->children as $grandchild) {
                                ?>
                                    <li>
                                        <a href="<?php echo esc_url($grandchild->url); ?>">
                                            <?php echo esc_html($grandchild->title); ?>
                                        </a>
                                    </li>
                                <?php } ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php } ?>
            </div>
        </div>
    <?php
    } else {
    ?>
        <a href="<?php echo esc_url($item->url); ?>">
            <?php echo esc_html($item->title); ?>
        </a>
<?php
    }
}
?>
