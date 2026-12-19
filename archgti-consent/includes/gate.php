<?php
/**
 * Neutraliza scripts opcionais no HTML, igual para todos os visitantes (compatível com cache de página). Roda num buffer
 * interno ao do LiteSpeed, portanto antes de qualquer combinação ou adiamento. Quem ativa é assets/consent.js.
 */

defined('ABSPATH') || exit;

/** [categoria, onde (src|id|body|any), expressão, é evento da página]. A primeira que casar vence. */
function agco_rules()
{
    $rules = [
        ['gtm', 'body', '~googletagmanager\.com/gtm\.js~', false],
        ['gtag', 'src', '~googletagmanager\.com/gtag/js~', false],
        ['marketing', 'body', '~gtag\(\s*["\']event["\'][^)]*send_to["\']?\s*:\s*["\']GLA~s', true],
        ['marketing', 'body', '~gtag\(\s*["\']config["\']\s*,\s*["\']AW-~', false],
        ['marketing', 'any', '~gla-gtag-events|/gtag-events\.js~', false],
        ['analytics', 'any', '~agce-ga4-js|archgti-conversion-engine/assets/ga4\.js~', false],
        ['analytics', 'body', '~gtag\(\s*["\']config["\']\s*,\s*["\'](G|GT|UA)-~', false],
        ['analytics', 'any', '~google-analytics\.com|clarity\.ms|static\.hotjar\.com~', false],
        ['marketing', 'any', '~cdn-reach\.hostinger\.com|connect\.facebook\.net|\bfbq\(|doubleclick\.net|googleadservices\.com~', false],
        ['marketing', 'src', '~sourcebuster|order-attribution~', false],
        ['marketing', 'id', '~order-attribution|sourcebuster~', false],
        ['diagnostics', 'any', '~wp-sentry|\bwp_sentry\b|wpcVitals|wpcVSend~', false],
    ];
    // Regras do lojista: "trecho do endereço ou do código", uma por linha, em cada categoria.
    foreach ((array) agco_settings()['rules'] as $category => $lines) {
        foreach (array_filter(array_map('trim', explode("\n", (string) $lines))) as $needle) {
            if (isset(agco_categories()[$category])) $rules[] = [$category, 'any', '~' . preg_quote($needle, '~') . '~', false];
        }
    }
    return apply_filters('agco_rules', $rules);
}

function agco_attr($attributes, $name)
{
    return preg_match('~(?<![\w-])' . $name . '\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))~i', $attributes, $m) ? ($m[1] ?: ($m[2] ?? '') ?: ($m[3] ?? '')) : '';
}

function agco_gate_script($attributes, $body, $rules)
{
    $original = '<script' . $attributes . '>' . $body . '</script>';
    $type = strtolower(agco_attr($attributes, 'type'));
    // JSON, templates e afins não executam.
    if ('' !== $type && !in_array($type, ['text/javascript', 'application/javascript', 'module'], true)) return $original;
    $src = html_entity_decode(agco_attr($attributes, 'src'), ENT_QUOTES);
    $id = agco_attr($attributes, 'id');
    if ('agco-js' === $id || 'agco-config' === $id) return $original;
    $text = $body;
    if (0 === strpos($src, 'data:') && false !== ($comma = strpos($src, ','))) {
        $data = substr($src, $comma + 1);
        $text = false !== strpos(substr($src, 0, $comma), 'base64') ? (string) base64_decode($data) : rawurldecode($data);
    }
    $targets = ['src' => $src, 'id' => $id, 'body' => $text, 'any' => $src . "\n" . $id . "\n" . $text];
    foreach ($rules as [$category, $where, $pattern, $event]) {
        if (!preg_match($pattern, $targets[$where])) continue;
        $kept = preg_replace('~(?<![\w-])type\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)~i', '', $attributes);
        $kept = preg_replace('~(?<![\w-])src(\s*=)~i', 'data-agco-src$1', $kept);
        return '<script type="text/plain" data-no-optimize="1" data-no-defer="1" data-agco="' . esc_attr($category) . '"'
            . ('module' === $type ? ' data-agco-module="1"' : '') . ($event ? ' data-agco-event="1"' : '') . $kept . '>' . $body . '</script>';
    }
    return $original;
}

/* Outro plugin pode refazer o Cache-Control depois (checkout): reafirma na hora de entregar a página. */
function agco_no_transform()
{
    if (headers_sent()) return;
    foreach (headers_list() as $header) {
        if (0 === stripos($header, 'cache-control:') && false !== stripos($header, 'no-transform')) return;
    }
    header('Cache-Control: no-transform', false);
}

function agco_gate($html)
{
    agco_no_transform();
    if (false === stripos($html, '<html')) return $html;
    $rules = agco_rules();
    // Percurso manual: uma falha de expressão regular na página inteira devolveria o HTML sem bloqueio.
    $out = '';
    $at = 0;
    while (false !== ($start = stripos($html, '<script', $at))) {
        $open = strpos($html, '>', $start);
        $close = false === $open ? false : stripos($html, '</script>', $open);
        if (false === $close) break;
        $out .= substr($html, $at, $start - $at)
            . agco_gate_script(substr($html, $start + 7, $open - $start - 7), substr($html, $open + 1, $close - $open - 1), $rules);
        $at = $close + 9;
    }
    $out .= substr($html, $at);
    // Antecipações de conexão e o iframe sem JavaScript também são requisições a terceiros.
    $hosts = '(?:googletagmanager|google-analytics|googleadservices|doubleclick|cdn-reach\.hostinger|connect\.facebook|clarity\.ms|hotjar)';
    $out = preg_replace('~<link\b(?=[^>]*rel\s*=\s*["\']?(?:dns-prefetch|preconnect|preload|prefetch|modulepreload))[^>]*' . $hosts . '[^>]*>~i', '', $out) ?? $out;
    $out = preg_replace('~<noscript>\s*<iframe\b[^>]*' . $hosts . '.*?</noscript>~is', '', $out) ?? $out;
    // Mapas e vídeos incorporados: o endereço fica guardado até a pessoa permitir ou pedir.
    return preg_replace_callback('~<iframe\b[^>]*>~i', static function ($m) {
        if (!preg_match('~(?<![\w-])src\s*=\s*["\']?(?:https?:)?//(?:maps\.google\.|(?:www\.)?google\.[a-z.]+/maps|(?:www\.)?youtube(?:-nocookie)?\.com/embed|player\.vimeo\.com)~i', $m[0])) return $m[0];
        return preg_replace('~(?<![\w-])src(\s*=)~i', 'data-no-lazy="1" data-agco-src$1', $m[0]);
    }, $out) ?? $out;
}

add_action('template_redirect', static function () {
    // A Cloudflare não injeta o Web Analytics (que ignora a escolha) em resposta marcada como "no-transform".
    if (agco_enabled()) agco_no_transform();
    if (!agco_enabled() || is_feed() || is_robots() || is_trackback() || wp_doing_ajax() || isset($_GET['elementor-preview'])) return;
    ob_start('agco_gate');
}, 0);

/* Compressores que juntam arquivos (Jetpack Boost) esconderiam um script opcional dentro de um pacote: ficam fora. */
add_filter('js_do_concat', static function ($concat, $handle) {
    return $concat && !(agco_enabled() && preg_match('~sourcebuster|order-attribution|wp-sentry|hostinger-reach|^gla-|agce-ga4~', (string) $handle));
}, 10, 2);
