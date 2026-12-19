<?php
/** Attribute only verified copies in the final Google for WooCommerce Merchant input. */
defined('ABSPATH') || exit;

add_filter('woocommerce_gla_product_attribute_values', static function ($values, $product, $adapter) {
    if (!$adapter instanceof \Automattic\WooCommerce\GoogleListingsAndAds\Product\WCProductInputAdapter
        || !is_array($values) || array_key_exists('structuredDescription', $values)) {
        return $values;
    }
    $attributes = array_replace($adapter->get_product_input()->get_attributes(), $values);
    if (isset($attributes['structuredDescription']) || !is_string($attributes['description'] ?? null)) {
        return $values;
    }

    // Match the complete rendered copy, including any variation suffix.
    $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(
        preg_replace('/<[^>]+>/', ' ', $attributes['description']), ENT_QUOTES | ENT_HTML5, 'UTF-8'
    )));
    if ($text === '') return $values;

    static $baseline;
    $baseline ??= require __DIR__ . '/merchant-hashes.php';
    $overrides = get_option('agce_merchant_copy_hashes', []);
    $id = $product->get_id();
    $parent = $product->get_parent_id() ?: $id;
    // Explicit empty lists revoke attribution. Never learn hashes from ordinary saves.
    $approved = $overrides[$id] ?? $overrides[$parent] ?? $baseline[$parent] ?? [];
    if (in_array(hash('sha256', $text), (array) $approved, true)) {
        $values['description'] = null;
        $values['structuredDescription'] = ['digitalSourceType' => 'TRAINED_ALGORITHMIC_MEDIA', 'content' => $text];
    }
    return $values;
}, PHP_INT_MAX, 3);
