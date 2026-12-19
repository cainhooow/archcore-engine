<?php
defined('ABSPATH') || exit;

function agce_assets()
{
    wp_enqueue_style('agce', AGCE_URL . 'assets/agce.css', [], AGCE_VERSION);
    // Diálogos usam a Modal API da loja; sem ela o conteúdo é exibido no próprio local.
    $deps = wp_script_is('modal-api-script', 'registered') ? ['modal-api-script'] : [];
    wp_enqueue_script('agce', AGCE_URL . 'assets/agce.js', $deps, AGCE_VERSION, ['strategy' => 'defer', 'in_footer' => true]);
    wp_localize_script('agce', 'agce', ['events' => esc_url_raw(rest_url('agce/v1/event')), 'leads' => esc_url_raw(rest_url('agce/v1/lead'))]);
}

/** Só formulário embutido (nunca popup) e somente com política de privacidade publicada. */
function agce_mint_form($id)
{
    global $wpdb;
    $page = (int) get_option('wp_page_for_privacy_policy');
    if (!$id || !shortcode_exists('mintmrm') || !$page || 'publish' !== get_post_status($page)) return '';
    $raw = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->prefix}mint_form_meta WHERE form_id=%d AND meta_key='settings'", $id));
    $settings = json_decode((string) maybe_unserialize($raw), true);
    $layout = $settings['settings']['form_layout']['form_position'] ?? '';
    if (in_array($layout, ['', 'popup', 'flyins'], true)) return '';
    return do_shortcode('[mintmrm id="' . (int) $id . '"]');
}

/** Destino do botão quando a campanha não informa um link. */
function agce_default_target($c)
{
    if ($c['products']) return (string) get_permalink($c['products'][0]);
    foreach (['product_cat' => $c['categories'], 'product_brand' => $c['brands']] as $taxonomy => $terms) {
        if ($terms && !is_wp_error($link = get_term_link($terms[0], $taxonomy))) return $link;
    }
    return '';
}

function agce_card($c, $placement, $product = null, $preview = false)
{
    $url = $c['cta_url'];
    $label = $c['cta_label'];
    if ($c['whatsapp']) {
        $message = $product ? 'Olá! Tenho interesse no produto ' . $product->get_name() . ': ' . $product->get_permalink() : 'Olá! Vim pelo site: ' . $c['title'];
        $url = 'https://wa.me/' . $c['whatsapp'] . '?text=' . rawurlencode($message);
        $label = $label ?: 'Falar no WhatsApp';
    } elseif (!$url && in_array($placement, ['home', 'center', 'cart'], true)) {
        $url = agce_default_target($c);
        $label = $label ?: 'Ver produtos';
    }
    $variations = 'variation' === $placement ? implode(',', $c['variations']) : '';
    // Contagem regressiva somente nos tipos com prazo e com a data real de término.
    $countdown = $c['end'] && in_array($c['type'], ['relampago', 'tempo_limitado'], true);
    // Carrinho, seletor de variação e central nunca abrem sozinhos: não interrompem a compra.
    $auto = 'auto' === ($c['open'] ?? 'auto') && in_array($placement, ['home', 'category', 'product', 'shortcode'], true);
    $kind = 'geral' !== $c['type'] ? (AGCE_TYPES[$c['type']] ?? 'Oferta') : 'Oferta';
    ob_start();
    ?>
    <aside class="agce-offer agce-type-<?php echo esc_attr($c['type']); ?>" aria-label="<?php echo esc_attr($kind); ?>" data-agce-auto="<?php echo $auto ? 1 : 0; ?>" data-agce-id="<?php echo (int) $c['id']; ?>" data-agce-name="<?php echo esc_attr($c['title']); ?>" data-agce-start="<?php echo (int) $c['start']; ?>" data-agce-end="<?php echo (int) $c['end']; ?>" data-agce-days="<?php echo (int) $c['dismiss_days']; ?>" data-agce-max="<?php echo (int) $c['max_views']; ?>" data-agce-place="<?php echo esc_attr($placement); ?>"<?php echo $variations ? ' data-agce-variations="' . esc_attr($variations) . '"' : ''; ?><?php echo $preview ? ' data-agce-preview="1"' : ' hidden'; ?>>
        <button type="button" class="agce-trigger" aria-haspopup="dialog">
            <span class="agce-trigger-text">
                <span class="agce-kind"><?php echo esc_html($kind); ?></span>
                <span class="agce-title"><?php echo esc_html($c['title']); ?></span>
                <?php if ($countdown): ?><span class="agce-countdown" aria-live="off"></span><?php endif; ?>
            </span>
            <span class="agce-pill">Ver oferta</span>
        </button>
        <div class="agce-sheet" hidden>
            <div class="agce-content">
                <?php if ($preview): ?><p class="agce-flag">Pré-visualização — estado: <?php echo esc_html(agce_state($c)); ?></p><?php endif; ?>
                <p class="agce-kind"><?php echo esc_html($kind); ?></p>
                <?php if ($c['text']): ?><div class="agce-text"><?php echo wp_kses_post(wpautop($c['text'])); ?></div><?php endif; ?>
                <?php if ($countdown): ?><p class="agce-clock"><span class="agce-countdown" aria-live="off"></span></p><?php endif; ?>
                <?php if ($c['coupon']): ?><p class="agce-coupon">Cupom <code><?php echo esc_html(strtoupper($c['coupon'])); ?></code> <button type="button" data-agce-copy="<?php echo esc_attr(strtoupper($c['coupon'])); ?>">Copiar</button></p><?php endif; ?>
                <?php if ($c['end']): ?><p class="agce-terms">Válida até <?php echo esc_html(wp_date('d/m/Y H:i', $c['end'])); ?>.</p><?php endif; ?>
                <?php echo agce_mint_form($c['form']); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
            <?php if ($url && $label): ?>
                <div class="agce-actions"><a class="agce-cta button primary" href="<?php echo esc_url($url); ?>"<?php echo $c['whatsapp'] ? ' target="_blank" rel="noopener nofollow"' : ''; ?>><?php echo esc_html($label); ?></a></div>
            <?php endif; ?>
        </div>
    </aside>
    <?php
    return ob_get_clean();
}

/** Pré-visualização restrita a quem administra a loja. */
function agce_preview_campaign()
{
    $id = isset($_GET['agce_preview']) && current_user_can('manage_woocommerce') ? absint($_GET['agce_preview']) : 0;
    return $id && 'agce_campaign' === get_post_type($id) ? agce_campaign(get_post($id)) : null;
}

function agce_render($placement, $context = null)
{
    do_action('litespeed_tag_add', 'agce');
    $product = $context instanceof WC_Product ? $context : null;
    if ($preview = agce_preview_campaign()) {
        do_action('litespeed_control_set_nocache', 'agce preview');
        if (!in_array($placement, $preview['placements'], true)) return '';
        agce_assets();
        return agce_card($preview, $placement, $product, true);
    }
    $c = agce_pick($placement, $context);
    if (!$c) return '';
    agce_assets();
    return agce_card($c, $placement, $product);
}

function agce_product_slot()
{
    global $product;
    static $done = [];
    if (!$product instanceof WC_Product || isset($done[$product->get_id()]) || get_queried_object_id() !== $product->get_id()) return;
    $done[$product->get_id()] = true;
    $offers = agce_render('variation', $product) . agce_render('product', $product);
    // 0.11.2: a vitrine pode apresentar as ofertas elegíveis de outro jeito (ArchCore: carrossel). Elegibilidade e regras continuam aqui.
    $offers = (string) apply_filters('agce_product_offers_html', $offers, $product);
    echo $offers . agce_lead_form($product); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
foreach (['simple', 'variable', 'grouped', 'external'] as $type) add_action("woocommerce_{$type}_add_to_cart", 'agce_product_slot', 40);
// Produto sem estoque ou ainda não comprável não imprime o formulário de compra: o aviso entra pelo resumo.
add_action('woocommerce_single_product_summary', static function () {
    global $product;
    if ($product instanceof WC_Product && (!$product->is_in_stock() || !$product->is_purchasable())) agce_product_slot();
}, 45);

add_action('woocommerce_before_cart', static function () {
    $products = [];
    foreach (WC()->cart ? WC()->cart->get_cart() : [] as $line) {
        if ($p = wc_get_product($line['product_id'])) $products[] = $p;
    }
    echo agce_render('cart', $products); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
});

/* Home: antes do conteúdo da página inicial (inclusive Elementor). */
add_filter('the_content', static function ($content) {
    static $done = false;
    if ($done || !is_front_page() || !in_the_loop() || !is_main_query() || get_the_ID() !== get_queried_object_id()) return $content;
    $done = true;
    $card = agce_render('home');
    return $card ? '<div class="agce-slot agce-slot-home">' . $card . '</div>' . $content : $content;
}, 30);

/* Categoria e marca: o template de arquivo é do Elementor, então o bloco é posicionado antes da grade pelo script. */
add_action('wp_footer', static function () {
    if (!is_product_category() && !is_tax('product_brand')) return;
    $card = agce_render('category', get_queried_object());
    if ($card) echo '<div class="agce-slot" data-agce-slot="category" hidden>' . $card . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}, 6);

add_shortcode('agce_slot', static function () { return agce_render('shortcode'); });
