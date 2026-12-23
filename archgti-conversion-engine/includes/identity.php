<?php
/**
 * Institutional identity (MUNDO-191): Organization and WebSite structured data, /favicon.ico and the merchant screen.
 * Business data comes only from WordPress settings and business.php; a missing value is omitted, never guessed.
 */
defined('ABSPATH') || exit;

const AGCE_ICON_MIN = 512;
const AGCE_LOGO_MIN = 112; // Google's floor for Organization.logo.
const AGCE_IDENTITY_MIMES = ['image/png', 'image/jpeg', 'image/webp'];

/** Returns [url, width, height] of a usable image attachment, or null. */
function agce_identity_image($id)
{
    $id = (int) $id;
    if (!$id || !in_array(get_post_mime_type($id), AGCE_IDENTITY_MIMES, true)) return null;
    $file = get_attached_file($id);
    $url = wp_get_attachment_url($id);
    $meta = wp_get_attachment_metadata($id);
    if (!$file || !$url || !is_file($file) || empty($meta['width']) || empty($meta['height'])) return null;
    return [$url, (int) $meta['width'], (int) $meta['height']];
}

/** Empty string when the image can be used; otherwise the message for the merchant. */
function agce_identity_problem($id, $kind)
{
    $image = agce_identity_image($id);
    if (!$image) return 'Escolha uma imagem PNG, JPG ou WebP que esteja na biblioteca.';
    [, $width, $height] = $image;
    if ('icon' === $kind) {
        if ($width !== $height) return "O ícone precisa ser quadrado. Esta imagem mede {$width} × {$height}.";
        if ($width < AGCE_ICON_MIN) return 'O ícone precisa ter pelo menos ' . AGCE_ICON_MIN . ' × ' . AGCE_ICON_MIN . ". Esta imagem mede {$width} × {$height}.";
        return '';
    }
    return min($width, $height) < AGCE_LOGO_MIN ? 'O logo precisa ter pelo menos ' . AGCE_LOGO_MIN . " pixels no lado menor. Esta imagem mede {$width} × {$height}." : '';
}

function agce_identity_logo()
{
    $own = (int) get_option('agce_identity_logo');
    foreach ([$own, (int) get_option('site_icon')] as $id) {
        $image = agce_identity_image($id);
        if ($image) return $image;
    }
    return null;
}

function agce_identity_external_seo()
{
    return defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION') || defined('SEOPRESS_VERSION');
}

/** Adds Organization (and WebSite on the front page) to the store graph, unless an SEO plugin owns them. */
function agce_identity_graph(array $graph, $front)
{
    if (agce_identity_external_seo()) return $graph;
    $organization = home_url('/#organization');
    $node = ['@type' => 'Organization', '@id' => $organization, 'name' => html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8'), 'url' => home_url('/')];
    $logo = agce_identity_logo();
    if ($logo) $node['logo'] = ['@type' => 'ImageObject', '@id' => home_url('/#logo'), 'url' => $logo[0], 'width' => $logo[1], 'height' => $logo[2]];
    $profiles = [];
    foreach ($graph as $k => $store) {
        $graph[$k]['parentOrganization'] = ['@id' => $organization];
        if ($logo) $graph[$k]['image'] = $logo[0];
        $profiles = array_merge($profiles, (array) ($store['sameAs'] ?? []));
    }
    if ($profiles) $node['sameAs'] = array_values(array_unique($profiles));
    $head = [$node];
    if ($front) $head[] = ['@type' => 'WebSite', '@id' => home_url('/#website'), 'url' => home_url('/'), 'name' => $node['name'], 'inLanguage' => get_bloginfo('language'), 'publisher' => ['@id' => $organization]];
    return array_merge($head, $graph);
}

// WooCommerce prints its own WebSite node when the front page is the shop.
add_filter('woocommerce_structured_data_website', static function ($markup) {
    return is_front_page() && !agce_identity_external_seo() ? [] : $markup;
});

/* ---------- site icon sizes and /favicon.ico ---------- */

/** Creates the sizes the Customizer crop would create; an image picked from the library does not have them. */
function agce_identity_icon_sizes($id)
{
    $file = get_attached_file($id);
    $meta = wp_get_attachment_metadata($id);
    if (!$file || !is_array($meta)) return;
    $wanted = [];
    foreach ([32, 180, 192, 270] as $size) {
        if (empty($meta['sizes']["site_icon-$size"])) $wanted["site_icon-$size"] = ['width' => $size, 'height' => $size, 'crop' => true];
    }
    if (!$wanted) return;
    $editor = wp_get_image_editor($file);
    if (is_wp_error($editor)) return;
    $made = $editor->multi_resize($wanted);
    if (!$made) return;
    $meta['sizes'] = array_merge((array) ($meta['sizes'] ?? []), $made);
    wp_update_attachment_metadata($id, $meta);
}

/** ICO container holding PNG images (32 and 48 px). Returns '' when the image cannot be processed. */
function agce_identity_ico($file)
{
    $images = [];
    foreach ([32, 48] as $size) {
        $editor = wp_get_image_editor($file);
        if (is_wp_error($editor) || is_wp_error($editor->resize($size, $size, true))) return '';
        $tmp = wp_tempnam('favicon');
        $saved = $editor->save($tmp . '.png', 'image/png');
        $bytes = is_wp_error($saved) ? '' : (string) file_get_contents($saved['path']);
        if (!is_wp_error($saved)) wp_delete_file($saved['path']);
        wp_delete_file($tmp);
        if ('' === $bytes) return '';
        $images[$size] = $bytes;
    }
    $header = pack('vvv', 0, 1, count($images));
    $offset = 6 + 16 * count($images);
    $data = '';
    foreach ($images as $size => $bytes) {
        $header .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($bytes), $offset + strlen($data));
        $data .= $bytes;
    }
    return $header . $data;
}

/**
 * Writes the physical /favicon.ico for the current site icon: the host answers that path before WordPress runs.
 * A file this code did not write is never replaced.
 */
function agce_identity_sync_favicon()
{
    $result = agce_identity_write_favicon();
    update_option('agce_favicon_state', $result, false);
    return $result;
}

/** The CDN keeps static files for a year; this one has a fixed address, so it must expire quickly. */
function agce_identity_favicon_cache($dir)
{
    require_once ABSPATH . 'wp-admin/includes/misc.php';
    insert_with_markers($dir . '/.htaccess', 'AGCE favicon', [
        '<Files "favicon.ico">',
        '<IfModule mod_expires.c>',
        'ExpiresActive Off',
        '</IfModule>',
        '<IfModule mod_headers.c>',
        'Header set Cache-Control "public, max-age=3600"',
        '</IfModule>',
        '</Files>',
    ]);
}

/** What the merchant reads under the icon field when /favicon.ico could not be updated. */
function agce_identity_favicon_notice()
{
    $state = (string) get_option('agce_favicon_state');
    return in_array($state, ['foreign', 'readonly', 'invalid'], true)
        ? ' Atenção: o ícone foi salvo, mas uma cópia antiga usada por alguns navegadores e buscas não pôde ser atualizada. Peça ajuda ao suporte.'
        : '';
}

function agce_identity_write_favicon()
{
    require_once ABSPATH . 'wp-admin/includes/file.php';
    $path = apply_filters('agce_favicon_path', ABSPATH . 'favicon.ico');
    $written = (string) get_option('agce_favicon_hash');
    if (file_exists($path) && ('' === $written || !hash_equals($written, (string) hash_file('sha256', $path)))) return 'foreign';
    $id = (int) get_option('site_icon');
    if (agce_identity_problem($id, 'icon')) return 'invalid';
    agce_identity_icon_sizes($id);
    $ico = agce_identity_ico(get_attached_file($id));
    if ('' === $ico) return 'invalid';
    $tmp = $path . '.tmp';
    if (false === @file_put_contents($tmp, $ico) || !@rename($tmp, $path)) {
        @unlink($tmp);
        return 'readonly';
    }
    @chmod($path, 0644);
    agce_identity_favicon_cache(dirname($path));
    update_option('agce_favicon_hash', hash('sha256', $ico), false);
    return 'written';
}
add_action('update_option_site_icon', 'agce_identity_sync_favicon');
add_action('add_option_site_icon', 'agce_identity_sync_favicon');

/* ---------- merchant screen ---------- */

function agce_identity_values()
{
    return ['name' => (string) get_option('blogname'), 'logo' => (int) get_option('agce_identity_logo'), 'icon' => (int) get_option('site_icon')];
}

function agce_identity_apply(array $values)
{
    update_option('blogname', $values['name']);
    update_option('agce_identity_logo', (int) $values['logo'], false);
    update_option('site_icon', (int) $values['icon']);
    agce_identity_sync_favicon();
    do_action('litespeed_purge_all');
}

/** @return true|WP_Error */
function agce_identity_save(array $data)
{
    $current = agce_identity_values();
    if (!empty($data['restore'])) {
        $previous = get_option('agce_identity_previous');
        if (!is_array($previous) || agce_identity_problem($previous['icon'] ?? 0, 'icon')) return new WP_Error('agce_identity', 'Não há uma configuração anterior que possa ser restaurada.', ['status' => 422]);
        update_option('agce_identity_previous', $current, false);
        agce_identity_apply($previous);
        return true;
    }
    $next = ['name' => trim(sanitize_text_field((string) ($data['name'] ?? $current['name']))), 'logo' => (int) ($data['logo'] ?? $current['logo']), 'icon' => (int) ($data['icon'] ?? $current['icon'])];
    $errors = [];
    if ('' === $next['name']) $errors['name'] = 'Informe o nome da loja.';
    // Only what changed is validated, so an old image never blocks renaming the store.
    if ($next['icon'] !== $current['icon'] && ($problem = agce_identity_problem($next['icon'], 'icon'))) $errors['icon'] = $problem;
    if ($next['logo'] && $next['logo'] !== $current['logo'] && ($problem = agce_identity_problem($next['logo'], 'logo'))) $errors['logo'] = $problem;
    if ($errors) return new WP_Error('agce_identity', 'Nada foi salvo. Confira os campos marcados.', ['status' => 422, 'fields' => (object) $errors]);
    if ($next === $current) return true;
    if (!agce_identity_problem($current['icon'], 'icon')) update_option('agce_identity_previous', $current, false);
    agce_identity_apply($next);
    return true;
}

add_action('archpanel2/register', static function () {
    if (!function_exists('archpanel2_settings')) return;
    archpanel2_settings([
        'id' => 'config-identidade', 'label' => 'Identidade da loja', 'module' => 'Configurações', 'icon' => 'store', 'order' => 59, 'cap' => 'manage_options',
        'help' => 'Nome e imagens que identificam a loja na aba do navegador e nas buscas. O Google pode levar alguns dias para mostrar uma mudança.',
        'fields' => static function () {
            $fields = [
                ['key' => 'name', 'label' => 'Nome da loja', 'type' => 'text', 'required' => true, 'max' => 100],
                ['key' => 'logo', 'label' => 'Logo oficial', 'type' => 'media', 'help' => 'Usado pelas buscas para reconhecer a loja. Não muda o cabeçalho do site. Sem um logo aqui, vale o ícone.'],
                ['key' => 'icon', 'label' => 'Ícone do site', 'type' => 'media', 'help' => 'Aparece na aba do navegador e ao lado do nome no Google. Imagem quadrada, de 512 × 512 ou maior.' . agce_identity_favicon_notice()],
            ];
            if (is_array(get_option('agce_identity_previous'))) $fields[] = ['key' => 'restore', 'label' => 'Voltar para o nome e as imagens anteriores', 'type' => 'boolean', 'help' => 'Ao salvar, as mudanças desta tela são ignoradas.'];
            return $fields;
        },
        'load' => static fn(): array => agce_identity_values() + ['restore' => false],
        'save' => 'agce_identity_save',
    ]);
});
