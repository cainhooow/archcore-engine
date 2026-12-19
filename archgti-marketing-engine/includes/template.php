<?php
/**
 * Compilador de e-mail: documento editável (JSON em blocos) → HTML em tabelas com estilos embutidos.
 * O documento é a única fonte editável; o HTML compilado nunca volta para o editor.
 *
 * Por que não MJML/GrapesJS: MJML exige Node (indisponível no momento do envio, quando preço e estoque são lidos) e
 * compilar no navegador obrigaria o servidor a aceitar HTML do cliente. Aqui tudo é validado e gerado no servidor.
 *
 * Segurança: todo valor é escapado; HTML livre passa por lista de permissões; variáveis são substituídas uma única vez
 * e nunca dentro de uma marcação, exceto os endereços de AGME_URL_VARS como valor completo de href.
 */

defined('ABSPATH') || exit;

const AGME_TEXT_VARS = ['nome' => 'Nome do contato', 'sobrenome' => 'Sobrenome', 'loja' => 'Nome da loja', 'ano' => 'Ano atual', 'produto' => 'Produto do aviso'];
const AGME_URL_VARS = ['link_loja' => 'Endereço da loja', 'link_confirmacao' => 'Confirmação de inscrição', 'link_carrinho' => 'Carrinho do cliente', 'link_produto' => 'Produto do aviso', 'link_avaliacao' => 'Avaliar os produtos', 'link_satisfacao' => 'Avaliar o pedido'];
const AGME_MAX_BLOCKS = 60;

/**
 * Esquema dos blocos: rótulo, grupo e campos editáveis [tipo, rótulo, padrão, opções].
 * É a mesma definição usada para validar no servidor e para montar o painel de propriedades.
 */
function agme_block_types()
{
    static $types;
    if ($types) return $types;
    $align = ['align' => ['select', 'Alinhamento', 'center', ['left' => 'Esquerda', 'center' => 'Centro', 'right' => 'Direita']]];
    $box = [
        'bg' => ['color', 'Fundo do bloco', ''],
        'pad_y' => ['number', 'Espaço acima e abaixo', 12, [0, 64]],
        'pad_x' => ['number', 'Espaço lateral', 24, [0, 48]],
        'hide_mobile' => ['check', 'Ocultar no celular', 0],
    ];
    $type = ['size' => ['number', 'Tamanho da letra', 16, [11, 44]], 'color' => ['color', 'Cor do texto', ''],
        'font' => ['select', 'Fonte', '', ['' => 'Da identidade', 'arial' => 'Arial', 'verdana' => 'Verdana', 'trebuchet' => 'Trebuchet', 'georgia' => 'Georgia']]];
    $button = ['button_bg' => ['color', 'Cor do botão', ''], 'button_color' => ['color', 'Texto do botão', ''], 'radius' => ['number', 'Cantos do botão', 40, [0, 40]]];
    $def = static function ($label, $group, $fields) use ($box) { return ['label' => $label, 'group' => $group, 'fields' => $fields + $box]; };
    return $types = [
        'heading' => $def('Título', 'Conteúdo', ['value' => ['textarea', 'Texto', 'Título'], 'level' => ['select', 'Nível', '1', ['1' => 'Principal', '2' => 'Secundário', '3' => 'Menor']]] + $align + ['size' => ['number', 'Tamanho da letra', 24, [11, 44]]] + $type),
        'text' => $def('Texto', 'Conteúdo', ['value' => ['textarea', 'Texto', 'Escreva aqui.']] + $align + $type),
        'richtext' => $def('Texto formatado', 'Conteúdo', ['html' => ['rich', 'Texto', '<p>Texto com <strong>destaque</strong> e <a href="{{link_loja}}">link</a>.</p>']] + $align + $type),
        'image' => $def('Imagem', 'Conteúdo', ['src' => ['image', 'Imagem', ''], 'alt' => ['text', 'Descrição da imagem', ''], 'url' => ['url', 'Link ao clicar', ''], 'width' => ['number', 'Largura (px)', 552, [40, 600]], 'radius' => ['number', 'Cantos', 14, [0, 40]]] + $align),
        'button' => $def('Botão', 'Conteúdo', ['value' => ['text', 'Texto do botão', 'Ver a loja'], 'url' => ['url', 'Endereço', '{{link_loja}}']] + $align + $button + ['full' => ['check', 'Largura total', 0], 'size' => ['number', 'Tamanho da letra', 15, [11, 24]]]),
        'logo' => $def('Logo', 'Marca', ['width' => ['number', 'Largura (px)', 96, [40, 320]]] + $align),
        'banner' => $def('Banner promocional', 'Promoção', ['src' => ['image', 'Imagem', ''], 'title' => ['text', 'Título', 'Novidades na loja'], 'value' => ['textarea', 'Texto', ''], 'button' => ['text', 'Texto do botão', 'Conferir'], 'url' => ['url', 'Endereço', '{{link_loja}}'], 'panel' => ['color', 'Fundo do banner', '']] + $align + $button),
        'products' => $def('Grade de produtos', 'Produtos', [
            'source' => ['select', 'Origem', 'manual', ['manual' => 'Escolhidos por mim', 'new' => 'Lançamentos da loja', 'sale' => 'Em promoção agora', 'context' => 'Produtos do aviso']],
            'ids' => ['products', 'Produtos', []], 'limit' => ['number', 'Quantidade (origem automática)', 4, [1, 8]],
            'columns' => ['select', 'Colunas no computador', '2', ['1' => '1', '2' => '2', '3' => '3']], 'cta' => ['text', 'Texto do botão', 'Ver produto'],
            'show_price' => ['check', 'Mostrar preço', 1], 'show_summary' => ['check', 'Mostrar categoria e tamanhos', 1]]),
        'product' => $def('Cartão de produto', 'Produtos', ['source' => ['select', 'Origem', 'manual', ['manual' => 'Escolhido por mim', 'context' => 'Produto do aviso']], 'ids' => ['products', 'Produto', []], 'cta' => ['text', 'Texto do botão', 'Ver produto'], 'show_price' => ['check', 'Mostrar preço', 1], 'show_summary' => ['check', 'Mostrar categoria e tamanhos', 1]]),
        'coupon' => $def('Cupom', 'Promoção', ['value' => ['coupon', 'Cupom do WooCommerce', ''], 'label' => ['text', 'Texto antes do código', 'Cupom']] + ['color' => ['color', 'Cor da borda', '']]),
        'offer' => $def('Oferta da central', 'Promoção', ['campaign_id' => ['campaign', 'Campanha de oportunidades', 0], 'button' => ['text', 'Texto do botão', '']] + $align + $button),
        'columns' => $def('Colunas', 'Estrutura', ['count' => ['select', 'Número de colunas', '2', ['2' => '2', '3' => '3']], 'stack' => ['check', 'Empilhar no celular', 1]]),
        'divider' => $def('Divisor', 'Estrutura', ['color' => ['color', 'Cor da linha', ''], 'thickness' => ['number', 'Espessura', 1, [1, 8]], 'width' => ['number', 'Largura (%)', 100, [10, 100]]]),
        'spacer' => $def('Espaço', 'Estrutura', ['height' => ['number', 'Altura (px)', 24, [4, 120]]]),
        'social' => $def('Redes sociais', 'Marca', $align),
        'unsubscribe' => $def('Preferências e descadastro', 'Marca', ['value' => ['text', 'Texto antes dos links', 'Prefere receber menos mensagens?']] + $align),
        'html' => $def('HTML', 'Avançado', ['html' => ['code', 'Código HTML', '<p style="margin:0">Seu HTML</p>']]),
    ];
}

function agme_clean_color($v)
{
    return is_string($v) ? (string) sanitize_hex_color(trim($v)) : '';
}

/** Endereço permitido: http, https, mailto, tel ou uma única variável de endereço. */
function agme_clean_url($v)
{
    $v = trim((string) (is_scalar($v) ? $v : ''));
    if (preg_match('/^\{\{\s*([a-z_]+)\s*\}\}$/', $v, $m)) return isset(AGME_URL_VARS[$m[1]]) ? '{{' . $m[1] . '}}' : '';
    return (string) esc_url_raw($v, ['http', 'https', 'mailto', 'tel']);
}

/** Lista de permissões para HTML livre: sem script, formulário, iframe, evento ou protocolo perigoso. */
function agme_clean_html($html)
{
    $html = substr((string) (is_scalar($html) ? $html : ''), 0, 30000);
    $html = preg_replace('#<(script|style|iframe|object|embed|template|noscript|svg|math)\b[^>]*>.*?</\1\s*>#is', '', $html);
    $html = preg_replace('/<!--.*?-->/s', '', $html);
    $common = ['style' => true, 'align' => true, 'dir' => true];
    $cell = $common + ['width' => true, 'height' => true, 'valign' => true, 'bgcolor' => true, 'colspan' => true, 'rowspan' => true];
    $allowed = [
        'a' => $common + ['href' => true, 'title' => true], 'img' => $common + ['src' => true, 'alt' => true, 'width' => true, 'height' => true, 'border' => true],
        'table' => $cell + ['cellpadding' => true, 'cellspacing' => true, 'border' => true, 'role' => true], 'tbody' => [], 'thead' => [], 'tr' => $cell, 'td' => $cell, 'th' => $cell,
        'p' => $common, 'div' => $common, 'span' => $common, 'br' => [], 'hr' => $common, 'strong' => $common, 'b' => $common, 'em' => $common, 'i' => $common, 'u' => $common, 's' => $common, 'del' => $common, 'small' => $common, 'center' => [],
        'h1' => $common, 'h2' => $common, 'h3' => $common, 'h4' => $common, 'ul' => $common, 'ol' => $common, 'li' => $common, 'blockquote' => $common,
    ];
    $styles = static function ($list) { return array_merge($list, ['display', 'border-radius', 'box-sizing', 'max-width', 'text-decoration', 'white-space']); };
    add_filter('safe_style_css', $styles);
    // {{link_x}} não é um protocolo: é trocado por um marcador https para atravessar o filtro e restaurado depois.
    $html = preg_replace_callback('/\{\{\s*(link_[a-z]+)\s*\}\}/', static function ($m) { return isset(AGME_URL_VARS[$m[1]]) ? 'https://agme.invalid/' . $m[1] : ''; }, $html);
    $html = wp_kses($html, $allowed, ['http', 'https', 'mailto', 'tel']);
    remove_filter('safe_style_css', $styles);
    return force_balance_tags(preg_replace('#https://agme\.invalid/(link_[a-z]+)#', '{{$1}}', $html));
}

/** Valores válidos de um bloco, segundo o esquema. Campo desconhecido é descartado. */
function agme_clean_props($type, $input)
{
    $out = [];
    foreach (agme_block_types()[$type]['fields'] as $key => $f) {
        [$kind, , $default] = $f;
        $v = array_key_exists($key, (array) $input) ? $input[$key] : $default;
        if (!is_scalar($v) && 'products' !== $kind) $v = $default;
        switch ($kind) {
            case 'text': $v = mb_substr(sanitize_text_field((string) $v), 0, 300); break;
            case 'textarea': $v = mb_substr(sanitize_textarea_field((string) $v), 0, 4000); break;
            case 'rich':
            case 'code': $v = agme_clean_html($v); break;
            case 'color': $v = agme_clean_color($v); break;
            case 'number': $v = max($f[3][0], min($f[3][1], (int) $v)); break;
            case 'check': $v = $v ? 1 : 0; break;
            case 'select': $v = isset($f[3][(string) $v]) ? (string) $v : (string) $default; break;
            case 'url': $v = agme_clean_url($v); break;
            case 'image': $v = (string) esc_url_raw((string) $v, ['http', 'https']); break;
            case 'products': $v = array_slice(array_values(array_unique(array_filter(array_map('absint', (array) $v)))), 0, 8); break;
            case 'coupon': $v = '' === (string) $v ? '' : wc_format_coupon_code(sanitize_text_field((string) $v)); break;
            case 'campaign': $v = absint($v); break;
        }
        $out[$key] = $v;
    }
    return $out;
}

/** Aceita o formato atual ({type,id,props}) e o formato antigo da fila ({type,value,ids,url}). */
function agme_clean_blocks($blocks, &$count, &$seen, $depth = 0)
{
    $out = [];
    foreach ((array) $blocks as $b) {
        $type = is_array($b) ? (string) ($b['type'] ?? '') : '';
        if (!isset(agme_block_types()[$type]) || ($depth && 'columns' === $type) || $count >= AGME_MAX_BLOCKS) continue;
        $count++;
        $id = preg_replace('/[^a-z0-9]/', '', strtolower((string) ($b['id'] ?? '')));
        while (!$id || isset($seen[$id])) $id = strtolower(wp_generate_password(8, false));
        $seen[$id] = true;
        $block = ['id' => substr($id, 0, 16), 'type' => $type, 'props' => agme_clean_props($type, isset($b['props']) ? (array) $b['props'] : $b)];
        if ('columns' === $type) {
            $block['cols'] = [];
            for ($i = 0; $i < (int) $block['props']['count']; $i++) $block['cols'][] = agme_clean_blocks($b['cols'][$i] ?? [], $count, $seen, 1);
            // Reduzir o número de colunas não apaga conteúdo.
            for ($i = (int) $block['props']['count']; $i < count((array) ($b['cols'] ?? [])); $i++) {
                $block['cols'][count($block['cols']) - 1] = array_merge($block['cols'][count($block['cols']) - 1], agme_clean_blocks($b['cols'][$i], $count, $seen, 1));
            }
        }
        $out[] = $block;
    }
    return $out;
}

function agme_clean_doc($doc)
{
    $doc = (array) $doc;
    $count = 0;
    $seen = [];
    $settings = [];
    $given = (array) ($doc['settings'] ?? []);
    foreach (['bg', 'surface', 'text', 'muted', 'accent', 'on_accent'] as $k) if ($c = agme_clean_color($given[$k] ?? '')) $settings[$k] = $c;
    if (isset(AGME_FONTS[$given['font'] ?? ''])) $settings['font'] = $given['font'];
    $part = static function ($v, $words) { return in_array($v, $words, true) ? $v : (absint($v) ?: $words[0]); };
    $line = static function ($v, $max) { return mb_substr(sanitize_text_field(is_scalar($v) ? (string) $v : ''), 0, $max); };
    return [
        'v' => 1,
        'subject' => $line($doc['subject'] ?? '', 190),
        'preheader' => $line($doc['preheader'] ?? '', 150),
        'campaign' => sanitize_title($doc['campaign'] ?? ''),
        'settings' => (object) $settings,
        'header' => $part($doc['header'] ?? 'brand', ['brand', 'none']),
        'footer' => $part($doc['footer'] ?? 'brand', ['brand']),
        'blocks' => agme_clean_blocks($doc['blocks'] ?? [], $count, $seen),
    ];
}

/* ---------- variáveis ---------- */

/** Texto puro: uma única passagem; o chamador escapa o resultado. $vars null mantém as variáveis (HTML compilado). */
function agme_personalize($text, $vars)
{
    if (null === $vars) return (string) $text;
    return preg_replace_callback('/\{\{\s*([a-z_]+)(?:\|([^}]*))?\s*\}\}/', static function ($m) use ($vars) {
        $value = isset(AGME_URL_VARS[$m[1]]) ? '' : (string) ($vars[$m[1]] ?? '');
        return '' !== $value ? $value : ($m[2] ?? '');
    }, (string) $text);
}

/** HTML já filtrado: texto fora das marcações é escapado; dentro delas só um href que seja exatamente uma variável de endereço. */
function agme_personalize_html($html, $vars, $campaign)
{
    $parts = preg_split('/(<[^>]*>)/', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    foreach ($parts as $i => $part) {
        if ($i % 2) {
            $part = preg_replace_callback('/\bhref=(["\'])([^"\']*)\1/i', static function ($m) use ($vars, $campaign) {
                $url = agme_resolve_url(html_entity_decode($m[2], ENT_QUOTES, 'UTF-8'), $vars, $campaign);
                return 'href="' . ('{{' === substr($url, 0, 2) ? $url : esc_url($url)) . '"';
            }, $part);
            $parts[$i] = null === $vars ? $part : preg_replace('/\{\{\s*[a-z_]+(?:\|[^}]*)?\s*\}\}/', '', $part);
        } elseif (null !== $vars) {
            $parts[$i] = preg_replace_callback('/\{\{[^{}]*\}\}/', static function ($m) use ($vars) { return esc_html(agme_personalize($m[0], $vars)); }, $part);
        }
    }
    return implode('', $parts);
}

/** Atribuição somente em links da própria loja. */
function agme_track_url($url, $campaign)
{
    $home = untrailingslashit(home_url());
    if (!$campaign || ($url !== $home && 0 !== strpos($url, $home . '/'))) return $url;
    return add_query_arg(['utm_source' => 'archgti', 'utm_medium' => 'email', 'utm_campaign' => rawurlencode($campaign)], $url);
}

function agme_resolve_url($url, $vars, $campaign)
{
    if (preg_match('/^\{\{\s*([a-z_]+)\s*\}\}$/', (string) $url, $m)) {
        if (!isset(AGME_URL_VARS[$m[1]])) return '';
        if (null === $vars) return '{{' . $m[1] . '}}';
        $url = (string) ($vars[$m[1]] ?? '');
        if ('link_loja' === $m[1] && !$url) $url = home_url('/');
        // Link de confirmação é assinado: não recebe parâmetros de campanha.
        if (in_array($m[1], ['link_confirmacao', 'link_avaliacao', 'link_satisfacao'], true)) return (string) esc_url_raw($url, ['http', 'https']);
    }
    $url = (string) esc_url_raw((string) $url, ['http', 'https', 'mailto', 'tel']);
    return $url ? agme_track_url($url, $campaign) : '';
}

/* ---------- catálogo ---------- */

function agme_money($value)
{
    return html_entity_decode(wp_strip_all_tags(wc_price($value)), ENT_QUOTES, 'UTF-8');
}

/** Categoria e opções em estoque: texto factual. A descrição livre do produto não entra. */
function agme_product_summary($p)
{
    $parts = [];
    $terms = get_the_terms($p->get_id(), 'product_cat');
    if ($terms && !is_wp_error($terms) && !in_array($terms[0]->slug, ['uncategorized', 'sem-categoria'], true)) $parts[] = html_entity_decode($terms[0]->name, ENT_QUOTES, 'UTF-8');
    $options = [];
    if ($p->is_type('variable')) {
        foreach (array_slice($p->get_children(), 0, 40) as $id) {
            $v = wc_get_product($id);
            if ($v && $v->is_in_stock() && ($label = wp_strip_all_tags(wc_get_formatted_variation($v, true, false)))) $options[$label] = $label;
        }
    }
    $parts[] = $options ? 'Disponível: ' . implode(', ', array_slice($options, 0, 8)) : 'Disponível em estoque';
    return implode(' · ', $parts);
}

/** @return array|null null quando o produto não pode ser anunciado */
function agme_product_data($id)
{
    $p = function_exists('wc_get_product') ? wc_get_product((int) $id) : null;
    if (!$p || 'publish' !== $p->get_status() || !$p->is_in_stock() || !$p->is_purchasable() && !$p->is_type('variable')) return null;
    $variable = $p->is_type('variable');
    $price = (float) ($variable ? $p->get_variation_price('min', true) : wc_get_price_to_display($p));
    $regular = (float) ($variable ? $p->get_variation_regular_price('min', true) : wc_get_price_to_display($p, ['price' => $p->get_regular_price()]));
    if ($price <= 0) return null;
    return [
        'name' => html_entity_decode(wp_strip_all_tags($p->get_name()), ENT_QUOTES, 'UTF-8'), 'url' => $p->get_permalink(),
        'image' => (string) wp_get_attachment_image_url($p->get_image_id(), 'woocommerce_thumbnail'),
        'summary' => agme_product_summary($p),
        'price' => ($variable && $price < (float) $p->get_variation_price('max', true) ? 'A partir de ' : '') . agme_money($price),
        'was' => $p->is_on_sale() && $regular > $price ? agme_money($regular) : '',
    ];
}

/** Produtos publicados, com imagem e disponíveis, por origem automática. */
function agme_source_ids($source, $limit, $vars)
{
    if ('context' === $source) return array_slice(array_filter(array_map('absint', (array) ($vars['product_ids'] ?? []))), 0, $limit);
    $args = ['limit' => $limit * 4, 'status' => 'publish', 'stock_status' => 'instock', 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids'];
    if ('sale' === $source) {
        $sale = array_slice(array_filter(array_map('absint', (array) wc_get_product_ids_on_sale())), 0, 200);
        if (!$sale) return [];
        $args['include'] = $sale;
    }
    $out = [];
    foreach (wc_get_products($args) as $id) {
        $p = wc_get_product($id);
        if ($p && $p->get_image_id() && agme_product_data($id)) $out[] = $id;
        if (count($out) >= $limit) break;
    }
    return $out;
}

/* ---------- peças de HTML ---------- */

function agme_btn($label, $url, $k, $p, $full = false)
{
    $bg = ($p['button_bg'] ?? '') ?: $k['accent'];
    $color = ($p['button_color'] ?? '') ?: $k['on_accent'];
    $radius = (int) ($p['radius'] ?? 40);
    // A cor fica na célula: o Outlook ignora fundo e preenchimento no <a>.
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0"' . ($full ? ' width="100%"' : '') . ' style="display:inline-table;border-collapse:separate"><tr><td align="center" bgcolor="' . $bg . '" style="background:' . $bg . ';border-radius:' . $radius . 'px;mso-padding-alt:14px 30px">'
        . '<a href="' . esc_url($url) . '" style="display:inline-block;padding:14px 30px;font-family:' . $k['font'] . ';font-size:' . (int) ($p['size'] ?? 15) . 'px;font-weight:bold;line-height:1.2;color:' . $color . ';text-decoration:none;border-radius:' . $radius . 'px">' . esc_html($label) . '</a></td></tr></table>';
}

/** Células lado a lado que empilham no celular; a tabela condicional mantém as colunas no Outlook. */
function agme_cells(array $cells, $inner_width, $stack = true)
{
    $n = max(1, count($cells));
    $w = (int) floor($inner_width / $n);
    $html = '<!--[if mso]><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><![endif]-->';
    foreach ($cells as $cell) {
        $html .= '<!--[if mso]><td width="' . $w . '" valign="top"><![endif]-->'
            . '<div class="' . ($stack ? 'agme-col' : 'agme-keep') . '" style="display:inline-block;width:' . ($stack && $n < 4 ? '100%;max-width:' . $w . 'px' : (floor(10000 / $n) / 100) . '%') . ';vertical-align:top;box-sizing:border-box">' . $cell . '</div>'
            . '<!--[if mso]></td><![endif]-->';
    }
    return '<div style="font-size:0;text-align:center">' . $html . '<!--[if mso]></tr></table><![endif]--></div>';
}

function agme_product_card($data, $k, $p, $campaign, $img_width)
{
    $url = agme_track_url($data['url'], $campaign);
    return '<div style="padding:8px;text-align:center;font-family:' . $k['font'] . ';font-size:14px;color:' . $k['text'] . '">'
        . ($data['image'] ? '<a href="' . esc_url($url) . '"><img src="' . esc_url($data['image']) . '" width="' . (int) $img_width . '" alt="' . esc_attr($data['name']) . '" style="display:block;width:100%;max-width:' . (int) $img_width . 'px;height:auto;margin:0 auto;border:0;border-radius:14px"></a>' : '')
        . '<p style="margin:8px 0 4px;font-size:14px;line-height:1.4">' . esc_html($data['name']) . '</p>'
        . (!empty($p['show_summary']) && $data['summary'] ? '<p style="margin:0 0 6px;font-size:13px;line-height:1.5;color:' . $k['muted'] . '">' . esc_html($data['summary']) . '</p>' : '')
        . (!empty($p['show_price']) ? '<p style="margin:0 0 8px;font-size:16px">' . ($data['was'] ? '<del style="color:' . $k['muted'] . ';font-size:13px">' . esc_html($data['was']) . '</del> ' : '') . '<strong>' . esc_html($data['price']) . '</strong></p>' : '')
        . ($p['cta'] ? '<a href="' . esc_url($url) . '" style="display:inline-block;padding:10px 18px;border:1px solid ' . $k['accent'] . ';border-radius:99px;color:' . $k['text'] . ';text-decoration:none;font-size:14px">' . esc_html($p['cta']) . '</a>' : '')
        . '</div>';
}

/* ---------- compilação ---------- */

/**
 * @param array $ctx vars (null = manter variáveis), campaign, k (marca), width, unsubscribe, preferences
 * @return array{0:string,1:string[],2:string} conteúdo, linhas de texto, problema (vazio quando o bloco pode ser enviado)
 */
function agme_block_html($block, array $ctx, $width)
{
    $p = $block['props'];
    $k = $ctx['k'];
    $vars = $ctx['vars'];
    $campaign = $ctx['campaign'];
    $font = isset(AGME_FONTS[$p['font'] ?? '']) ? AGME_FONTS[$p['font']] : $k['font'];
    $say = static function ($v) use ($vars) { return agme_personalize($v, $vars); };
    $url = static function ($v) use ($vars, $campaign) {
        $u = agme_resolve_url($v, $vars, $campaign);
        return $u;
    };
    $color = ($p['color'] ?? '') ?: $k['text'];
    $size = (int) ($p['size'] ?? 16);
    $align = $p['align'] ?? 'center';
    switch ($block['type']) {
        case 'heading':
            $tag = 'h' . $p['level'];
            $v = $say($p['value']);
            return ["<$tag style=\"margin:0;font-family:$font;font-size:{$size}px;line-height:1.3;color:$color\">" . nl2br(esc_html($v)) . "</$tag>", [$v], '' === trim($v) ? 'Título vazio.' : ''];
        case 'text':
            $v = $say($p['value']);
            return ['<p style="margin:0;font-family:' . $font . ';font-size:' . $size . 'px;line-height:1.6;color:' . (($p['color'] ?? '') ?: $k['muted']) . '">' . nl2br(esc_html($v)) . '</p>', [$v], ''];
        case 'richtext':
        case 'html':
            $v = agme_personalize_html($p['html'], $vars, $campaign);
            $plain = preg_replace_callback('#<a\b[^>]*href="([^"]*)"[^>]*>(.*?)</a>#is', static function ($m) { return wp_strip_all_tags($m[2]) . ': ' . html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'); }, $v);
            $plain = trim(html_entity_decode(wp_strip_all_tags(preg_replace('#</(p|div|tr|li|h\d)>|<br\s*/?>#i', "$0\n", $plain)), ENT_QUOTES, 'UTF-8'));
            $style = 'html' === $block['type'] ? "font-family:$font;color:$color" : "font-family:$font;font-size:{$size}px;line-height:1.6;color:$color";
            return ['<div style="' . $style . '">' . $v . '</div>', [$plain], ''];
        case 'image':
            if (!$p['src']) return ['', [], 'Escolha uma imagem.'];
            $w = min((int) $p['width'], $width);
            $img = '<img src="' . esc_url($p['src']) . '" width="' . $w . '" alt="' . esc_attr($say($p['alt'])) . '" style="display:inline-block;width:100%;max-width:' . $w . 'px;height:auto;border:0;border-radius:' . (int) $p['radius'] . 'px">';
            $u = $url($p['url']);
            return [$u ? '<a href="' . esc_attr($u) . '">' . $img . '</a>' : $img, array_filter([$say($p['alt']), $u]), '' === trim($p['alt']) ? 'warn:Imagem sem descrição.' : ''];
        case 'button':
            $v = $say($p['value']);
            $u = $url($p['url']);
            if (!$u) return ['', [], 'Botão sem endereço.'];
            return [agme_btn_keep($v, $u, $k, $p, !empty($p['full'])), ["$v: $u"], ''];
        case 'logo':
            $w = min((int) $p['width'], $width);
            $inner = $k['logo'] ? '<img src="' . esc_url($k['logo']) . '" width="' . $w . '" alt="' . esc_attr($k['name']) . '" style="display:inline-block;width:' . $w . 'px;max-width:100%;height:auto;border:0">'
                : '<span style="font-family:' . $font . ';font-size:20px;font-weight:bold;color:' . $k['text'] . '">' . esc_html($k['name']) . '</span>';
            return ['<a href="' . esc_url(home_url('/')) . '" style="text-decoration:none">' . $inner . '</a>', [], ''];
        case 'banner':
            $title = $say($p['title']);
            $body = $say($p['value']);
            $u = $url($p['url']);
            $panel = $p['panel'] ?: $k['bg'];
            $html = ($p['src'] ? '<img src="' . esc_url($p['src']) . '" width="' . $width . '" alt="' . esc_attr($title) . '" style="display:block;width:100%;max-width:' . $width . 'px;height:auto;border:0;border-radius:16px 16px 0 0">' : '')
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" bgcolor="' . $panel . '" style="background:' . $panel . ';border-radius:' . ($p['src'] ? '0 0 16px 16px' : '16px') . '"><tr><td align="' . $align . '" style="padding:24px;font-family:' . $k['font'] . '">'
                . ($title ? '<h2 style="margin:0 0 8px;font-size:22px;color:' . $k['accent'] . '">' . esc_html($title) . '</h2>' : '')
                . ($body ? '<p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:' . $k['text'] . '">' . nl2br(esc_html($body)) . '</p>' : '')
                . ($p['button'] && $u ? agme_btn_keep($say($p['button']), $u, $k, $p) : '') . '</td></tr></table>';
            return [$html, array_filter([$title, $body, $p['button'] && $u ? $say($p['button']) . ': ' . $u : '']), ''];
        case 'products':
        case 'product':
            $source = $p['source'];
            $limit = 'product' === $block['type'] ? 1 : (int) $p['limit'];
            $ids = 'manual' === $source ? array_slice($p['ids'], 0, 'product' === $block['type'] ? 1 : 8) : agme_source_ids($source, $limit, (array) $vars);
            // Na prévia e no HTML guardado não existe aviso real: mostra exemplos do catálogo.
            if (!$ids && 'context' === $source && !empty($ctx['sample'])) $ids = agme_source_ids('new', $limit, []);
            $columns = 'product' === $block['type'] ? 1 : (int) $p['columns'];
            $img = $columns > 1 ? (int) floor($width / $columns) - 16 : min(320, $width);
            $cards = [];
            $text = [];
            foreach ($ids as $id) {
                if (!($data = agme_product_data($id))) continue;
                $cards[] = agme_product_card($data, $k, $p, $campaign, $img);
                $text[] = $data['name'] . "\n" . (!empty($p['show_summary']) && $data['summary'] ? $data['summary'] . "\n" : '') . (!empty($p['show_price']) ? ($data['was'] ? $data['was'] . ' ' : '') . $data['price'] . "\n" : '') . 'Ver produto: ' . agme_track_url($data['url'], $campaign);
            }
            if (!$cards) return ['', [], 'manual' === $source && !$p['ids'] ? 'Escolha ao menos um produto.' : 'Nenhum produto deste bloco está disponível agora.'];
            $html = '';
            foreach (array_chunk($cards, max(1, $columns)) as $row) {
                while (count($row) < $columns && count($cards) > $columns) $row[] = '';
                $html .= 1 === count($row) ? $row[0] : agme_cells($row, $width);
            }
            return [$html, $text, ''];
        case 'coupon':
            $coupon = $p['value'] && class_exists('WC_Coupon') ? new WC_Coupon($p['value']) : null;
            $valid = $coupon && $coupon->get_id() && 'publish' === get_post_status($coupon->get_id()) && !($coupon->get_date_expires() && $coupon->get_date_expires()->getTimestamp() <= time())
                && !($coupon->get_usage_limit() && $coupon->get_usage_count() >= $coupon->get_usage_limit());
            if (!$valid) return ['', [], $p['value'] ? 'Cupom inexistente, expirado ou esgotado.' : 'Escolha um cupom.'];
            $code = strtoupper($coupon->get_code());
            $until = $coupon->get_date_expires() ? 'Válido até ' . wp_date('d/m/Y', $coupon->get_date_expires()->getTimestamp()) . '.' : '';
            return ['<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:14px;border:1px dashed ' . (($p['color'] ?? '') ?: $k['accent']) . ';border-radius:12px;font-family:' . $k['font'] . ';font-size:15px;color:' . $k['text'] . '">' . esc_html($say($p['label'])) . ' <strong style="font-size:18px">' . esc_html($code) . '</strong>' . ($until ? '<br><span style="font-size:13px">' . esc_html($until) . '</span>' : '') . '</td></tr></table>', [$say($p['label']) . ": $code. $until"], ''];
        case 'offer':
            $post = $p['campaign_id'] ? get_post($p['campaign_id']) : null;
            if (!$post || 'agce_campaign' !== $post->post_type || !function_exists('agce_campaign')) return ['', [], 'Escolha uma campanha de oportunidades.'];
            $c = agce_campaign($post);
            $state = agce_state($c);
            // Condição comercial só é anunciada enquanto a campanha vale na loja.
            if ('ativa' !== $state) return ['', [], 'A campanha escolhida está ' . $state . '.'];
            $title = html_entity_decode(wp_strip_all_tags($c['title']), ENT_QUOTES, 'UTF-8');
            $body = html_entity_decode(trim(wp_strip_all_tags(strip_shortcodes($c['text']))), ENT_QUOTES, 'UTF-8');
            $link = $c['cta_url'] ?: ($c['products'] ? get_permalink($c['products'][0]) : home_url('/'));
            $u = agme_track_url(esc_url_raw($link), $campaign ?: 'oferta-' . $c['id']);
            $label = $p['button'] ?: ($c['cta_label'] ?: 'Ver oferta');
            $details = array_filter([$c['coupon'] ? 'Cupom ' . strtoupper($c['coupon']) : '', $c['end'] ? 'Até ' . wp_date('d/m/Y H:i', $c['end']) : '']);
            $html = '<div style="font-family:' . $k['font'] . ';text-align:' . $align . '"><h2 style="margin:0 0 8px;font-size:20px;color:' . $k['accent'] . '">' . esc_html($title) . '</h2>'
                . ($body ? '<p style="margin:0 0 10px;font-size:15px;line-height:1.6;color:' . $k['muted'] . '">' . nl2br(esc_html($body)) . '</p>' : '')
                . ($details ? '<p style="margin:0 0 14px;font-size:14px;color:' . $k['text'] . '">' . esc_html(implode(' · ', $details)) . '</p>' : '')
                . agme_btn_keep($label, $u, $k, $p) . '</div>';
            return [$html, array_filter([$title, $body, implode(' · ', $details), "$label: $u"]), ''];
        case 'columns':
            $count = count($block['cols']);
            $inner = (int) floor($width / max(1, $count)) - 16;
            $cells = [];
            $text = [];
            $problem = '';
            foreach ($block['cols'] as $col) {
                $cell = '';
                foreach ($col as $child) {
                    [$h, $t, $pr] = agme_block_html($child, $ctx, $inner);
                    if ($pr && 0 !== strpos($pr, 'warn:')) $problem = $pr;
                    if ('' !== $h) $cell .= agme_row($child, $h, $k, 8);
                    $text = array_merge($text, $t);
                }
                $cells[] = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $cell . '</table>';
            }
            return [agme_cells($cells, $width, !empty($p['stack'])), $text, $problem];
        case 'divider':
            return ['<table role="presentation" align="center" width="' . (int) $p['width'] . '%" cellpadding="0" cellspacing="0"><tr><td style="border-top:' . (int) $p['thickness'] . 'px solid ' . ($p['color'] ?: '#3a3735') . ';font-size:1px;line-height:1px">&nbsp;</td></tr></table>', [], ''];
        case 'spacer':
            return ['<div style="height:' . (int) $p['height'] . 'px;line-height:' . (int) $p['height'] . 'px;font-size:1px">&nbsp;</div>', [], ''];
        case 'social':
            $icons = agme_social_icons($k);
            return [$icons[0], $icons[1], $icons[0] ? '' : 'warn:Nenhuma rede social configurada na identidade.'];
        case 'unsubscribe':
            $links = [];
            $text = [];
            foreach (array_filter(['Gerenciar preferências' => $ctx['preferences'], 'Cancelar inscrição' => $ctx['unsubscribe']]) as $label => $u) {
                $links[] = '<a href="' . esc_url($u) . '" style="color:' . $k['text'] . '">' . esc_html($label) . '</a>';
                $text[] = "$label: $u";
            }
            if (!$links) return ['', [], ''];
            return ['<p style="margin:0;font-family:' . $k['font'] . ';font-size:13px;line-height:1.7;color:' . $k['muted'] . '">' . esc_html($say($p['value'])) . '<br>' . implode(' · ', $links) . '</p>', array_merge([$say($p['value'])], $text), ''];
    }
    return ['', [], ''];
}

/** Botão que preserva uma variável de endereço no HTML compilado. */
function agme_btn_keep($label, $url, $k, $p, $full = false)
{
    if ('{{' !== substr($url, 0, 2)) return agme_btn($label, $url, $k, $p, $full);
    return str_replace('https://agme.invalid/var', $url, agme_btn($label, 'https://agme.invalid/var', $k, $p, $full));
}

function agme_row($block, $inner, $k, $pad_x = null)
{
    $p = $block['props'];
    $x = null === $pad_x ? (int) $p['pad_x'] : min($pad_x, (int) $p['pad_x']);
    $bg = $p['bg'];
    $align = $p['align'] ?? 'center';
    return '<tr' . (!empty($p['hide_mobile']) ? ' class="agme-hide-mobile"' : '') . '><td align="' . $align . '"' . ($bg ? ' bgcolor="' . $bg . '"' : '') . ' style="padding:' . (int) $p['pad_y'] . 'px ' . $x . 'px;text-align:' . $align . ($bg ? ';background:' . $bg : '') . '">' . $inner . '</td></tr>';
}

/** Marca do documento: a identidade configurada, com ajustes opcionais do modelo. */
function agme_doc_brand($doc)
{
    $k = agme_brand();
    foreach ((array) ($doc['settings'] ?? []) as $key => $value) {
        if ('font' === $key) $k['font'] = AGME_FONTS[$value] ?? $k['font'];
        elseif (isset($k[$key])) $k[$key] = $value;
    }
    return $k;
}

/**
 * @param array $args vars (null mantém variáveis), unsubscribe, preferences, reason, sample (prévia), fragments
 * @return array subject, html, text, problems [bloco => mensagem], warnings, fragments
 */
function agme_compile($doc, array $args = [])
{
    $args += ['vars' => null, 'unsubscribe' => '', 'preferences' => '', 'reason' => '', 'sample' => false, 'fragments' => false];
    $doc = agme_clean_doc($doc);
    $doc['settings'] = (array) $doc['settings'];
    $k = agme_doc_brand($doc);
    $vars = $args['vars'];
    if (null !== $vars) $vars += ['loja' => $k['name'], 'ano' => wp_date('Y'), 'link_loja' => home_url('/')];
    $ctx = ['vars' => $vars, 'campaign' => $doc['campaign'], 'k' => $k, 'sample' => $args['sample'] || null === $args['vars'], 'unsubscribe' => $args['unsubscribe'], 'preferences' => $args['preferences']];
    $problems = [];
    $warnings = [];
    $fragments = [];
    $text = [];
    $rows = static function ($blocks, $depth = 0) use (&$rows, $ctx, $k, $args, &$problems, &$warnings, &$fragments, &$text) {
        $html = '';
        foreach ($blocks as $block) {
            if ('columns' === $block['type'] && $args['fragments']) foreach ($block['cols'] as $col) foreach ($col as $child) {
                [$h, , $pr] = agme_block_html($child, $ctx, (int) floor(552 / count($block['cols'])) - 16);
                $fragments[$child['id']] = '' === $h ? '' : '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . agme_row($child, $h, $k, 8) . '</table>';
                if ($pr) { if (0 === strpos($pr, 'warn:')) $warnings[$child['id']] = substr($pr, 5); else $problems[$child['id']] = $pr; }
            }
            [$h, $t, $pr] = agme_block_html($block, $ctx, 600 - 2 * (int) $block['props']['pad_x']);
            if ($pr) { if (0 === strpos($pr, 'warn:')) $warnings[$block['id']] = substr($pr, 5); else $problems[$block['id']] = $pr; }
            $row = '' === $h ? '' : agme_row($block, $h, $k);
            if ($args['fragments'] && 'columns' !== $block['type']) $fragments[$block['id']] = '' === $row ? '' : '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $row . '</table>';
            $html .= $row;
            $text = array_merge($text, $t);
        }
        return $html;
    };

    $partial = static function ($id) { return function_exists('agme_partial_blocks') ? agme_partial_blocks($id) : []; };
    $header = '';
    if ('brand' === $doc['header']) {
        $header = '<tr><td align="center" style="padding:24px 24px 8px">' . agme_brand_header() . ($k['header_text'] ? '<p style="margin:10px 0 0;font-family:' . $k['font'] . ';font-size:14px;color:' . $k['muted'] . '">' . esc_html($k['header_text']) . '</p>' : '') . '</td></tr>';
        $text = array_merge($text, array_filter([$k['name'], $k['header_text']]));
    } elseif (is_int($doc['header'])) {
        $keep = $fragments;
        $header = $rows($partial($doc['header']));
        $fragments = $keep;
    }
    $body = $rows($doc['blocks']);
    $before_footer = '';
    if (is_int($doc['footer'])) {
        $keep = $fragments;
        $before_footer = $rows($partial($doc['footer']));
        $fragments = $keep;
    }
    [$footer, $footer_text] = agme_brand_footer($args['reason'], $args['preferences'], $args['unsubscribe']);
    $footer_row = '<tr><td align="center" style="padding:24px;font-family:' . $k['font'] . ';font-size:12px;line-height:1.7;color:' . $k['muted'] . ';text-align:center">' . $footer . '</td></tr>';
    $text = array_merge($text, $footer_text);

    $subject = trim(preg_replace('/\s+/', ' ', agme_personalize($doc['subject'], $vars)));
    $preheader = agme_personalize($doc['preheader'], $vars);
    $style = '@media only screen and (max-width:620px){.agme-col{display:block!important;width:100%!important;max-width:100%!important}.agme-hide-mobile{display:none!important}}'
        . 'img{-ms-interpolation-mode:bicubic}table{border-collapse:collapse;mso-table-lspace:0;mso-table-rspace:0}';
    $page = '<!doctype html><html lang="pt-BR" xmlns="http://www.w3.org/1999/xhtml"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta http-equiv="X-UA-Compatible" content="IE=edge"><meta name="color-scheme" content="dark"><meta name="supported-color-schemes" content="dark"><title>' . esc_html($subject) . '</title><style>' . $style . '</style></head>'
        . '<body bgcolor="' . $k['bg'] . '" style="margin:0;padding:0;background:' . $k['bg'] . ';color:' . $k['text'] . ';font-family:' . $k['font'] . '">'
        . ($preheader ? '<div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all">' . esc_html($preheader) . '</div>' : '')
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $k['bg'] . '"><tr><td align="center" style="padding:16px 8px">'
        . '<!--[if mso]><table role="presentation" width="600" cellpadding="0" cellspacing="0" align="center"><tr><td><![endif]-->'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' . $k['surface'] . '" style="max-width:600px;margin:0 auto;background:' . $k['surface'] . ';color:' . $k['text'] . ';border-radius:20px">'
        . $header . $body . $before_footer . $footer_row . '</table><!--[if mso]></td></tr></table><![endif]--></td></tr></table></body></html>';

    $out = ['subject' => $subject, 'html' => $page, 'text' => implode("\n\n", array_filter($text)) . "\n", 'problems' => $problems, 'warnings' => $warnings];
    if ($args['fragments']) {
        $out['fragments'] = $fragments;
        $out['header_html'] = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $header . '</table>';
        $out['footer_html'] = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $before_footer . $footer_row . '</table>';
    }
    return $out;
}

/**
 * Renderização no momento do envio: bloco que não pode ser cumprido cancela a mensagem.
 * @return array|WP_Error ['subject','html','text']
 */
function agme_render($content, $vars, $unsubscribe = '', $reason = '', $preferences = '')
{
    $r = agme_compile($content, ['vars' => (array) $vars + (array) ($content['vars'] ?? []), 'unsubscribe' => $unsubscribe, 'reason' => $reason, 'preferences' => $preferences]);
    if ($r['problems']) return new WP_Error('agme_content', reset($r['problems']));
    return ['subject' => $r['subject'], 'html' => $r['html'], 'text' => $r['text']];
}
