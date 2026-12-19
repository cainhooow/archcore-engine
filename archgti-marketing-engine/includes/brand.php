<?php
/**
 * Identidade visual usada nos e-mails e nas páginas abertas por links. Os valores vêm das opções (editáveis na
 * ArchPanel); o plugin não fixa marca de nenhuma loja. O logo cai para o logo do tema quando não informado.
 */

defined('ABSPATH') || exit;

const AGME_BRAND_DEFAULTS = ['brand_bg' => '#121212', 'brand_surface' => '#1d1d1d', 'brand_text' => '#f4efeb', 'brand_muted' => '#c7bdb6', 'brand_accent' => '#d4c6b4', 'brand_on_accent' => '#2d2926'];

const AGME_FONTS = ['arial' => 'Arial,Helvetica,sans-serif', 'verdana' => 'Verdana,Geneva,sans-serif', 'trebuchet' => "'Trebuchet MS',Tahoma,sans-serif", 'georgia' => "Georgia,'Times New Roman',serif"];
const AGME_SOCIAL = ['instagram' => 'Instagram', 'site' => 'Site', 'facebook' => 'Facebook', 'whatsapp' => 'WhatsApp', 'youtube' => 'YouTube', 'tiktok' => 'TikTok'];
const AGME_BRAND_TEXTS = ['brand_title' => 80, 'brand_legal_name' => 80, 'brand_signature' => 120, 'brand_header_text' => 120, 'brand_footer_text' => 400];

/** Somente valores válidos das opções de identidade presentes na entrada. */
function agme_clean_brand($input)
{
    $new = [];
    foreach (AGME_BRAND_DEFAULTS as $key => $default) if (isset($input[$key])) $new[$key] = sanitize_hex_color($input[$key]) ?: $default;
    foreach (AGME_BRAND_TEXTS as $key => $max) if (isset($input[$key])) $new[$key] = mb_substr(sanitize_text_field($input[$key]), 0, $max);
    foreach (array_merge(['brand_logo', 'brand_signature_url'], array_map(static function ($k) { return "social_$k"; }, array_keys(AGME_SOCIAL))) as $key) {
        if (isset($input[$key])) $new[$key] = esc_url_raw($input[$key], ['https', 'http']);
    }
    if (isset($input['brand_signature_separate'])) $new['brand_signature_separate'] = $input['brand_signature_separate'] ? 1 : 0;
    if (isset($input['brand_font'])) $new['brand_font'] = isset(AGME_FONTS[$input['brand_font']]) ? $input['brand_font'] : 'arial';
    return $new;
}

function agme_brand()
{
    $s = (array) get_option('agme_settings', []);
    $brand = [];
    foreach (AGME_BRAND_DEFAULTS as $key => $default) $brand[substr($key, 6)] = sanitize_hex_color($s[$key] ?? '') ?: $default;
    $logo = (string) ($s['brand_logo'] ?? '');
    if (!$logo && ($id = (int) get_theme_mod('custom_logo'))) $logo = (string) wp_get_attachment_image_url($id, 'medium');
    $social = [];
    foreach (AGME_SOCIAL as $key => $label) if (!empty($s["social_$key"])) $social[$key] = ['label' => $label, 'url' => esc_url_raw($s["social_$key"])];
    $font = isset(AGME_FONTS[$s['brand_font'] ?? '']) ? $s['brand_font'] : 'arial';
    return $brand + ['signature' => function_exists('agce_provider_on') && !agce_provider_on('email_marketing') ? '' : sanitize_text_field($s['brand_signature'] ?? ''), 'signature_url' => esc_url_raw($s['brand_signature_url'] ?? ''), 'signature_separate' => !empty($s['brand_signature_separate']),
        'header_text' => sanitize_text_field($s['brand_header_text'] ?? ''), 'footer_text' => sanitize_text_field($s['brand_footer_text'] ?? ''), 'social' => $social,
        'title' => sanitize_text_field($s['brand_title'] ?? ''), 'legal_name' => sanitize_text_field($s['brand_legal_name'] ?? ''),
        'font_key' => $font, 'font' => AGME_FONTS[$font], 'logo' => esc_url_raw($logo), 'name' => html_entity_decode(get_bloginfo('name'), ENT_QUOTES, 'UTF-8')];
}

function agme_brand_header()
{
    $b = agme_brand();
    $inner = $b['logo'] ? '<img src="' . esc_url($b['logo']) . '" width="96" alt="' . esc_attr($b['name']) . '" style="display:inline-block;width:96px;max-width:40%;height:auto;border:0">'
        : '<span style="font-size:20px;font-weight:bold;color:' . $b['text'] . '">' . esc_html($b['name']) . '</span>';
    return '<a href="' . esc_url(home_url('/')) . '" style="text-decoration:none">' . $inner . '</a>';
}

function agme_button_style()
{
    $b = agme_brand();
    return 'display:inline-block;padding:14px 30px;border:0;border-radius:99px;background:' . $b['accent'] . ';color:' . $b['on_accent'] . ';font:bold 15px ' . $b['font'] . ';text-decoration:none;cursor:pointer';
}

/**
 * Assinatura institucional: o texto é exibido exatamente como configurado; quando termina em "· Nome", o último
 * trecho vira o link. $link recebe (url, texto).
 *
 * Decisão do operador (04/12/2026): preservar o texto literal e apontar o link para o endereço configurado.
 * Antes (0.4.3), texto com cara de domínio diferente do destino ficava sem link e o host real aparecia ao lado,
 * porque filtros marcam essa combinação como phishing (medido: 12,29 contra 3,69 pontos). A opção
 * `brand_signature_separate` volta a esse comportamento sem alterar o código.
 */
function agme_signature_html($b, $link)
{
    if (!$b['signature_url']) return esc_html($b['signature']);
    $parts = explode('·', $b['signature']);
    $last = trim(array_pop($parts));
    $host = preg_replace('/^www\./', '', strtolower((string) wp_parse_url($b['signature_url'], PHP_URL_HOST)));
    if (!empty($b['signature_separate'])) return esc_html($b['signature']) . ' · ' . $link($b['signature_url'], $host);
    return ($parts ? esc_html(trim(implode('·', $parts))) . ' · ' : '') . $link($b['signature_url'], $last);
}

/** @return array{0:string,1:string[]} ícones das redes configuradas e linhas do texto simples */
function agme_social_icons($b)
{
    $icons = '';
    $text = [];
    foreach ($b['social'] as $key => $item) {
        $icons .= '<a href="' . esc_url($item['url']) . '" style="display:inline-block;margin:0 10px;color:' . $b['muted'] . ';text-decoration:none"><img src="' . esc_url(set_url_scheme(plugins_url('assets/social/' . $key . '.png', dirname(__DIR__) . '/archgti-marketing-engine.php'), wp_parse_url(home_url(), PHP_URL_SCHEME))) . '" width="24" height="24" alt="' . esc_attr($item['label']) . '" style="display:inline-block;border:0"></a>';
        $text[] = $item['label'] . ': ' . $item['url'];
    }
    return [$icons, $text];
}

/** Rodapé institucional dos e-mails. @return array{0:string,1:string[]} HTML e linhas do texto simples */
function agme_brand_footer($reason, $preferences, $unsubscribe)
{
    $b = agme_brand();
    $link = static function ($url, $label, $color = '') use ($b) { return '<a href="' . esc_url($url) . '" style="color:' . ($color ?: $b['muted']) . ';text-decoration:none">' . esc_html($label) . '</a>'; };
    $rule = '<div style="margin:22px 0;border-top:1px solid #3a3735;font-size:1px;line-height:1px">&nbsp;</div>';
    $title = $b['title'] ?: $b['name'];
    $html = $rule . '<div style="font-size:22px;font-weight:bold;letter-spacing:.06em;text-transform:uppercase;color:' . $b['accent'] . '">' . esc_html($title) . '</div>';
    $text = [$title];
    if ($b['footer_text']) {
        $html .= '<div style="margin-top:8px;font-size:13px">' . esc_html($b['footer_text']) . '</div>';
        $text[] = $b['footer_text'];
    }
    $html .= $rule;
    [$icons, $lines] = agme_social_icons($b);
    if ($icons) {
        $html .= '<div style="margin-bottom:16px">' . $icons . '</div>';
        $text = array_merge($text, $lines);
    }
    $actions = [];
    foreach (array_filter(['Gerenciar preferências' => $preferences, 'Cancelar inscrição' => $unsubscribe]) as $label => $url) {
        $actions[] = $link($url, $label, $b['text']);
        $text[] = "$label: $url";
    }
    if ($actions) $html .= '<div>' . implode(' · ', $actions) . '</div>';
    if ($reason) {
        $html .= '<div style="margin-top:12px">' . esc_html($reason) . '</div>';
        $text[] = $reason;
    }
    $legal = '© ' . wp_date('Y') . ' ' . ($b['legal_name'] ?: $b['name']);
    $html .= $rule . '<div>' . $link(home_url('/'), $legal) . '</div>';
    $text[] = $legal . ': ' . home_url('/');
    // Assinatura institucional sempre por último.
    if ($b['signature']) {
        $html .= '<div style="margin-top:12px">' . agme_signature_html($b, static function ($url, $label) use ($link, $b) { return $link($url, $label, $b['text']); }) . '</div>';
        $text[] = $b['signature'] . ($b['signature_url'] ? ' (' . untrailingslashit($b['signature_url']) . ')' : '');
    }
    return [$html, $text];
}
