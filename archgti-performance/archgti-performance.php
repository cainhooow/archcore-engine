<?php
/**
 * Plugin Name: ArchGTi — Performance
 * Description: PERF-01: bounded WP Dark Mode exclusion lookup, with an upstream integrity guard.
 * Version: 1.2.1
 * Author: ArchGTi/Cainhooow
 * License: GPL-2.0-or-later
 */
if (!defined('ABSPATH')) { exit; }
add_action('wp_enqueue_scripts', function () {
    // Keep dependencies, initialization order and all dark mode options intact.
    // Fall back to the vendor runtime after any upstream change, pending review.
    $scripts = wp_scripts();
    $runtime = $scripts->registered['wp-dark-mode-automatic'] ?? null;
    $upstream = WP_PLUGIN_DIR . '/wp-dark-mode/assets/js/dark-mode.js';
    if (!$runtime || !is_readable($upstream) ||
        hash_file('sha256', $upstream) !== '239f5eb39fcd9e91540f69bdf8d4b6867427d1287406e48894eb965afad395f8') {
        return;
    }
    $runtime->src = plugins_url('assets/dark-mode-perf01.js', __FILE__);
    $runtime->ver = '1.0.0';
}, PHP_INT_MAX);

add_action('wp_enqueue_scripts', function () {
    // Add a unicode partition after the existing face. Unlisted glyphs keep
    // using the original full font and every existing icon class is preserved.
    if (wp_style_is('remixicon', 'enqueued')) {
        wp_enqueue_style('archgti-performance-header-icons',
            plugins_url('assets/header-icons.css', __FILE__), ['remixicon'], '1.1.0');
    }
}, PHP_INT_MAX);

add_filter('wp_get_attachment_image_attributes', function ($attr, $attachment) {
    // The current homepage hero is measured LCP content, not below-fold media.
    if (is_front_page() && (int) $attachment->ID === 8833) {
        $attr['loading'] = 'eager';
        $attr['fetchpriority'] = 'high';
        $attr['data-no-lazy'] = '1';
        $attr['class'] = trim(($attr['class'] ?? '') . ' archgti-performance-hero');
    }
    return $attr;
}, 100, 2);
add_filter('litespeed_media_lazy_img_cls_excludes', function ($classes) {
    $classes[] = 'archgti-performance-hero';
    return $classes;
});

add_action('wp_head', function () {
    if (is_admin() || (isset($_GET['elementor-preview']))) { return; }
    $options = get_option('advanced_header_options', []);
    // These two current files have the same measured 7282 x 1138 intrinsic size.
    // A new editorial asset requires a new measurement, so do not guess its ratio.
    if (basename(wp_parse_url($options['banner_image'] ?? '', PHP_URL_PATH) ?? '') !== 'principal-1280x200-1.mp4' ||
        basename(wp_parse_url($options['banner_mobile'] ?? '', PHP_URL_PATH) ?? '') !== 'principal-960-x-150-px-1.mp4') { return; }
    ?>
    <style id="archgti-performance-first-paint" data-no-optimize="1">
        body.archgti-header-pending { padding-top: 200px; }
        @media (max-width: 640px) {
            body.archgti-header-pending { padding-top: calc(100vw * 1138 / 7282 + 61px); }
        }
        @media (max-width: 640px) {
            body .banner-header .advanced-header-banner-video { aspect-ratio: 7282 / 1138; }
        }
    </style>
    <?php
}, 2);

add_filter('body_class', function ($classes) {
    if (is_admin() || isset($_GET['elementor-preview'])) return $classes;
    $options = get_option('advanced_header_options', []);
    if (basename(wp_parse_url($options['banner_image'] ?? '', PHP_URL_PATH) ?? '') === 'principal-1280x200-1.mp4' &&
        basename(wp_parse_url($options['banner_mobile'] ?? '', PHP_URL_PATH) ?? '') === 'principal-960-x-150-px-1.mp4') {
        $classes[] = 'archgti-header-pending';
    }
    return $classes;
});
add_action('wp_body_open', function () {
    if (is_admin() || isset($_GET['elementor-preview'])) return;
    ?>
    <script data-no-optimize="1" data-no-defer="1">
    (function () {
        var body = document.body;
        if (!body || !body.classList.contains('archgti-header-pending')) return;
        var observer;
        var check = function () {
            if (body.querySelector(':scope > .banner-header') && body.querySelector(':scope > .advanced-header-nav')) {
                body.classList.remove('archgti-header-pending');
                if (observer) observer.disconnect();
                return true;
            }
            return false;
        };
        if (!check()) {
            observer = new MutationObserver(check);
            observer.observe(body, { childList: true });
            window.addEventListener('load', function () {
                if (!document.querySelector('.banner-header')) {
                    body.classList.remove('archgti-header-pending');
                    observer.disconnect();
                }
            }, { once: true });
        }
    }());
    </script>
    <?php
}, 0);
