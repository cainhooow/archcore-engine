<?php
/**
 * Central de oportunidades (shortcode [agce_central]): campanhas vigentes, produtos realmente em promoção,
 * novidades e interesses. Tudo vem do WooCommerce; sem item real, mostra-se um estado vazio.
 * A página é igual para todos (cacheável): o interesse escolhido fica só no aparelho do visitante.
 */

defined('ABSPATH') || exit;

const AGCE_CENTER_PER_PAGE = 12;

/** @return array{ids:int[],pages:int} produtos publicados, visíveis e em estoque */
function agce_center_query($args = [])
{
    $q = new WP_Query($args + [
        'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => AGCE_CENTER_PER_PAGE, 'has_password' => false, 'ignore_sticky_posts' => true,
    ]);
    return ['ids' => array_map('intval', $q->posts), 'pages' => (int) $q->max_num_pages];
}

function agce_center_tax($category = 0)
{
    $tax = [['taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => ['exclude-from-catalog', 'outofstock'], 'operator' => 'NOT IN']];
    if ($category) $tax[] = ['taxonomy' => 'product_cat', 'terms' => [(int) $category]];
    return $tax;
}

/** Categorias de primeiro nível que têm promoção agora. Guardado por 1 h: nada é calculado a cada visita. */
function agce_center_categories($sale)
{
    $key = 'agce_center_cats_' . md5(implode(',', $sale));
    $list = get_transient($key);
    if (is_array($list)) return $list;
    $list = [];
    foreach (get_terms(['taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => true]) ?: [] as $term) {
        if (!$sale || 'uncategorized' === $term->slug || 'sem-categoria' === $term->slug) continue;
        if (agce_center_query(['post__in' => $sale, 'posts_per_page' => 1, 'no_found_rows' => true, 'tax_query' => agce_center_tax($term->term_id)])['ids']) $list[$term->slug] = [$term->term_id, html_entity_decode($term->name, ENT_QUOTES, 'UTF-8')];
        if (count($list) >= 10) break;
    }
    set_transient($key, $list, HOUR_IN_SECONDS);
    return $list;
}

/** @return array{in:string[],out:string[]} opções por disponibilidade real de cada variação */
function agce_center_variations($product)
{
    $in = $out = [];
    if (!$product->is_type('variable')) return ['in' => [], 'out' => []];
    foreach (array_slice($product->get_children(), 0, 60) as $id) {
        $v = wc_get_product($id);
        if (!$v || 'publish' !== $v->get_status() || '' === (string) $v->get_price()) continue;
        $label = wp_strip_all_tags(wc_get_formatted_variation($v, true, false));
        if ('' === $label) continue;
        if ($v->is_in_stock()) $in[$label] = $label;
        else $out[$label] = $label;
    }
    return ['in' => array_values($in), 'out' => array_values(array_diff_key($out, $in))];
}

function agce_center_product($id)
{
    $p = wc_get_product($id);
    if (!$p) return '';
    $url = $p->get_permalink();
    $name = html_entity_decode(wp_strip_all_tags($p->get_name()), ENT_QUOTES, 'UTF-8');
    // Preço e condições comerciais exatamente como o catálogo da loja os exibe (parcelamento incluído).
    $previous = $GLOBALS['product'] ?? null;
    $GLOBALS['product'] = $p;
    $price = $p->get_price_html();
    // Mesmo shortcode de parcelamento dos cartões do catálogo, quando existir.
    $installments = shortcode_exists('pagbank_parcelas') ? do_shortcode('[pagbank_parcelas text_format="Parcele em %dx de %s"]') : '';
    $conditions = (string) apply_filters('agce_center_conditions', $installments, $p);
    $GLOBALS['product'] = $previous;
    $html = '<li class="agce-item"><a class="agce-item-media" href="' . esc_url($url) . '" tabindex="-1" aria-hidden="true">' . $p->get_image('woocommerce_thumbnail', ['loading' => 'lazy', 'alt' => '']) . '</a>'
        . '<h3 class="agce-item-name"><a href="' . esc_url($url) . '">' . esc_html($name) . '</a></h3>'
        . '<p class="agce-item-price">' . wp_kses_post($price) . '</p>' . ($conditions ? '<p class="agce-terms">' . wp_kses_post($conditions) . '</p>' : '');
    $options = agce_center_variations($p);
    if ($options['in'] || $options['out']) {
        $chips = static function ($list) { return '<ul class="agce-sizes">' . implode('', array_map(static function ($v) { return '<li>' . esc_html($v) . '</li>'; }, $list)) . '</ul>'; };
        $html .= '<div class="agce-item-options" data-agce-dialog="' . esc_attr($name) . '"><button type="button" class="agce-item-button agce-trigger-plain" aria-haspopup="dialog">Ver disponíveis</button>'
            . '<div class="agce-sheet" hidden><div class="agce-content">'
            . ($options['in'] ? '<p><strong>Disponíveis agora</strong></p>' . $chips($options['in']) : '')
            . ($options['out'] ? '<p><strong>Esgotados</strong></p>' . $chips($options['out']) : '')
            . '<p class="agce-terms">Disponibilidade pode mudar até a finalização do pedido.</p></div>'
            . '<div class="agce-actions"><a class="agce-cta button primary" href="' . esc_url($url) . '">Escolher na página do produto</a></div></div></div>';
    } else {
        $html .= '<a class="agce-item-button" href="' . esc_url($url) . '">Ver produto</a>';
    }
    return $html . '</li>';
}

function agce_center_grid($ids)
{
    // 0.11.2: a vitrine pode trocar só a apresentação dos cards (ArchCore usa os .ac-card dela). Lista, ordem e regras não mudam.
    $custom = (string) apply_filters('agce_center_grid_html', '', $ids);
    if ('' !== $custom) return $custom;
    return '<ul class="agce-items">' . implode('', array_map('agce_center_product', $ids)) . '</ul>';
}

function agce_center_render()
{
    do_action('litespeed_tag_add', 'agce');
    agce_assets();
    $url = get_permalink() ?: home_url('/');
    $preview = agce_preview_campaign();
    $campaigns = $preview ? [$preview] : agce_eligible('center');
    $sale = array_values(array_map('intval', wc_get_product_ids_on_sale()));
    $categories = agce_center_categories($sale);
    $slug = isset($_GET['categoria']) && is_string($_GET['categoria']) ? sanitize_title(wp_unslash($_GET['categoria'])) : '';
    if (!isset($categories[$slug])) $slug = '';
    $category = $slug ? $categories[$slug][0] : 0;
    $page = max(1, min(50, absint($_GET['pagina'] ?? 1)));

    // 0.11.2: o tema/vitrine que já imprime o título da página desliga este h1 (evita "Oportunidades" duas vezes).
    $html = '<div class="agce-center agce-hub">' . (apply_filters('agce_center_show_heading', true) ? '<h1>Oportunidades</h1>' : '');
    $html .= '<section aria-labelledby="agce-campaigns"><h2 id="agce-campaigns">Campanhas ativas</h2>';
    foreach (array_slice($campaigns, 0, 12) as $c) {
        $html .= agce_card($c, 'center', null, (bool) $preview);
        $targets = array_filter(array_slice($c['products'], 0, 4), static function ($id) { $p = wc_get_product($id); return $p && 'publish' === $p->get_status() && $p->is_in_stock(); });
        if ($targets) $html .= agce_center_grid($targets);
    }
    if (!$campaigns) $html .= '<p class="agce-empty">Nenhuma campanha com condição especial no momento. Veja abaixo o que está em promoção.</p>';
    $html .= '</section>';

    $html .= '<section aria-labelledby="agce-sale" id="promocoes"><h2 id="agce-sale">Em promoção agora</h2>';
    if ($categories) {
        $html .= '<nav class="agce-filters" aria-label="Filtrar promoções por interesse"><a href="' . esc_url($url) . '#promocoes"' . ($slug ? '' : ' aria-current="true"') . '>Tudo</a>';
        foreach ($categories as $key => $term) $html .= '<a href="' . esc_url(add_query_arg('categoria', $key, $url)) . '#promocoes" data-agce-interest="' . esc_attr($key) . '"' . ($key === $slug ? ' aria-current="true"' : '') . '>' . esc_html($term[1]) . '</a>';
        $html .= '</nav><p class="agce-mine" hidden></p>';
        if ($slug) $html .= '<p><button type="button" class="agce-item-button" data-agce-remember="' . esc_attr($slug) . '" data-agce-label="' . esc_attr($categories[$slug][1]) . '">Salvar como meu interesse neste aparelho</button></p>';
    }
    $result = $sale ? agce_center_query(['post__in' => $sale, 'paged' => $page, 'orderby' => 'date', 'order' => 'DESC', 'tax_query' => agce_center_tax($category)]) : ['ids' => [], 'pages' => 0];
    if ($result['ids']) $html .= agce_center_grid($result['ids']);
    else $html .= '<p class="agce-empty">Nenhum produto em promoção ' . ($slug ? 'nesta categoria' : 'no momento') . '. <a href="' . esc_url($slug ? $url : wc_get_page_permalink('shop')) . '">' . ($slug ? 'Ver todas as promoções' : 'Ver a loja') . '</a></p>';
    if ($result['pages'] > 1) {
        $link = static function ($n) use ($url, $slug) { return add_query_arg(array_filter(['categoria' => $slug, 'pagina' => $n > 1 ? $n : null]), $url) . '#promocoes'; };
        $html .= '<nav class="agce-pages" aria-label="Páginas de promoções">' . ($page > 1 ? '<a href="' . esc_url($link($page - 1)) . '">Anterior</a>' : '') . '<span>Página ' . $page . ' de ' . $result['pages'] . '</span>' . ($page < $result['pages'] ? '<a href="' . esc_url($link($page + 1)) . '">Próxima</a>' : '') . '</nav>';
    }
    $html .= '</section>';

    if (!$slug && 1 === $page) {
        $new = agce_center_query(['posts_per_page' => 8, 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC', 'tax_query' => agce_center_tax()])['ids'];
        if ($new) $html .= '<section aria-labelledby="agce-new"><h2 id="agce-new">Chegaram há pouco</h2>' . agce_center_grid($new) . '</section>';
    }
    return $html . agce_preferences_form() . '</div>';
}

add_shortcode('agce_central', 'agce_center_render');
