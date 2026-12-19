<?php
/* Descrições de produto são editadas na ArchPanel (Qualidade do catálogo). Aqui fica só a exibição das fotos. */

defined('ABSPATH') || exit;

/*
 * Foto de produto sem texto alternativo na mídia recebe o nome do produto ao ser exibida; o cadastro não é alterado.
 * Só para imagens do próprio produto em exibição ou anexadas a ele: banners e ícones continuam como estão.
 */
add_filter('wp_get_attachment_image_attributes', static function ($attr, $attachment) {
    if (is_admin() || '' !== trim((string) ($attr['alt'] ?? ''))) return $attr;
    global $product;
    $owner = null;
    if ($product instanceof WC_Product && in_array((int) $attachment->ID, array_map('intval', array_merge([$product->get_image_id()], $product->get_gallery_image_ids())), true)) $owner = $product->get_name();
    elseif ($attachment->post_parent && 'product' === get_post_type($attachment->post_parent)) $owner = get_the_title($attachment->post_parent);
    if ($owner) $attr['alt'] = wp_strip_all_tags($owner);
    return $attr;
}, 20, 2);
