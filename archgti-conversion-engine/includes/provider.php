<?php
/**
 * Fornecedor de tecnologia (quem mantém a plataforma). Separado de propósito das informações do lojista
 * (business.php): atendimento comercial é da loja; falha técnica do site é do fornecedor. Contrato: docs/PROVIDER.md.
 */

defined('ABSPATH') || exit;

const AGCE_PROVIDER_OPTION = 'agce_provider';
const AGCE_PROVIDER_MARK = 'archgti-provider-maintenance';

function agce_provider_places()
{
    return ['footer' => 'Rodapé da loja', 'about' => 'Página Sobre Nós', 'contact' => 'Página de contato', 'account' => 'Ajuda na Minha conta',
        'errors' => 'Páginas de erro e manutenção', 'email_transactional' => 'Rodapé dos e-mails de pedido', 'email_marketing' => 'Assinatura dos e-mails de marketing',
        'login' => 'Tela de login administrativo', 'admin' => 'Menu do ArchPanel', 'chat' => 'Opção de suporte técnico no balão do WhatsApp'];
}

function agce_provider_defaults()
{
    return [
        'brand' => 'ArchGTi.Tech', 'website' => 'https://archgti.com.br/', 'email' => 'suporte@archgti.com.br', 'phone' => '+55 13 93500-2898',
        'whatsapp' => 'https://wa.me/5513935002898', 'instagram' => 'https://www.instagram.com/archgti.tech/',
        'slogan' => 'Performance real para quem depende de tecnologia', 'show_slogan' => 0,
        'signature' => 'Tecnologia e desenvolvimento por', 'support_text' => 'Problemas técnicos com o site? Fale com a equipe responsável pela plataforma.',
        'places' => array_fill_keys(array_keys(agce_provider_places()), 1),
    ];
}

function agce_provider()
{
    $saved = (array) get_option(AGCE_PROVIDER_OPTION, []);
    $out = array_merge(agce_provider_defaults(), array_intersect_key($saved, agce_provider_defaults()));
    $out['places'] = array_merge(agce_provider_defaults()['places'], array_intersect_key((array) ($saved['places'] ?? []), agce_provider_places()));
    return $out;
}

function agce_provider_on($place)
{
    return !empty(agce_provider()['places'][$place]);
}

/** @return array|WP_Error dados limpos; campo vazio de contato apenas esconde o link. */
function agce_provider_sanitize(array $in)
{
    $out = agce_provider();
    foreach (['brand' => 60, 'phone' => 30, 'slogan' => 120, 'signature' => 80, 'support_text' => 200] as $k => $max) {
        if (isset($in[$k]) && is_string($in[$k])) $out[$k] = mb_substr(sanitize_text_field($in[$k]), 0, $max);
    }
    foreach (['website', 'whatsapp', 'instagram'] as $k) {
        if (!isset($in[$k])) continue;
        $v = trim((string) $in[$k]);
        if ('' !== $v && ('https' !== wp_parse_url($v, PHP_URL_SCHEME) || !wp_parse_url($v, PHP_URL_HOST))) return new WP_Error('agce_provider', 'Use endereços completos começando com https://.');
        $out[$k] = esc_url_raw($v);
    }
    if (isset($in['email'])) {
        if ('' !== trim((string) $in['email']) && !is_email(trim((string) $in['email']))) return new WP_Error('agce_provider', 'E-mail de suporte inválido.');
        $out['email'] = sanitize_email(trim((string) $in['email']));
    }
    if ('' === $out['brand'] || '' === $out['website']) return new WP_Error('agce_provider', 'Nome e site do fornecedor são obrigatórios.');
    if (array_key_exists('show_slogan', $in)) $out['show_slogan'] = empty($in['show_slogan']) ? 0 : 1;
    if (isset($in['places']) && is_array($in['places'])) foreach (agce_provider_places() as $k => $label) $out['places'][$k] = empty($in['places'][$k]) ? 0 : 1;
    return $out;
}

function agce_provider_save(array $in)
{
    $clean = agce_provider_sanitize($in);
    if (is_wp_error($clean)) return $clean;
    update_option(AGCE_PROVIDER_OPTION, $clean, false);
    agce_provider_maintenance_sync();
    do_action('litespeed_purge_all');
    return true;
}

/** Assinatura nas telas. */
function agce_provider_signature()
{
    $p = agce_provider();
    return esc_html($p['signature']) . ' <a href="' . esc_url($p['website']) . '" target="_blank" rel="noopener">' . esc_html($p['brand']) . '</a>';
}

/** Assinatura em e-mail: o texto do link é o próprio domínio de destino (nome parecido com domínio não vira link). */
function agce_provider_email_signature()
{
    $p = agce_provider();
    $host = preg_replace('/^www\./', '', (string) wp_parse_url($p['website'], PHP_URL_HOST));
    return esc_html($p['signature'] . ' ' . $p['brand']) . ' · <a href="' . esc_url($p['website']) . '">' . esc_html($host) . '</a>';
}

/** @return string links de suporte técnico disponíveis */
function agce_provider_links()
{
    $p = agce_provider();
    $links = [];
    if ($p['whatsapp']) $links[] = '<a href="' . esc_url($p['whatsapp']) . '" target="_blank" rel="noopener">WhatsApp ' . esc_html($p['phone']) . '</a>';
    if ($p['email']) $links[] = '<a href="' . esc_url('mailto:' . $p['email']) . '">' . esc_html($p['email']) . '</a>';
    if ($p['instagram']) $links[] = '<a href="' . esc_url($p['instagram']) . '" target="_blank" rel="noopener">Instagram</a>';
    return implode(' · ', $links);
}

/** Bloco de ajuda que separa o atendimento da loja do suporte da plataforma. */
function agce_provider_help($class = '')
{
    $p = agce_provider();
    // Quem já mostrou a assinatura no bloco de ajuda não a repete no rodapé.
    $GLOBALS['agce_provider_helped'] = true;
    return '<aside class="agce-tech agce-tech-help ' . esc_attr($class) . '" aria-label="Ajuda">'
        . '<p><strong>Produtos, pedidos, pagamentos, trocas e entregas:</strong> fale com a ' . esc_html(get_bloginfo('name')) . '.</p>'
        . '<p><strong>' . esc_html($p['support_text']) . '</strong><br>' . agce_provider_links() . '</p>'
        . '<p class="agce-tech-sign">' . agce_provider_signature() . ($p['show_slogan'] && $p['slogan'] ? '<br>' . esc_html($p['slogan']) : '') . '</p></aside>';
}

add_action('wp_enqueue_scripts', static function () {
    wp_register_style('agce-provider', false, [], AGCE_VERSION);
    wp_enqueue_style('agce-provider');
    // A loja é escura; cores explícitas porque o tema repinta links e textos.
    wp_add_inline_style('agce-provider', '.agce-tech{box-sizing:border-box;margin:0;padding:12px 16px;text-align:center;font-size:.8125rem;line-height:1.6;color:#c9c1ba!important;overflow-wrap:anywhere}.agce-tech p{margin:0 0 8px;color:inherit!important}.agce-tech strong{color:#f4efeb!important}.agce-tech a{color:#f4efeb!important;text-decoration:underline}.agce-tech a:focus-visible{outline:3px solid #b8bbff;outline-offset:2px}.agce-tech-help{width:min(100% - 32px,640px);margin:24px auto;border:1px solid #8f817855;border-radius:16px;background:#1d1d1d}');
});

add_action('elementor/theme/after_do_footer', static function () {
    if (!agce_provider_on('footer') || (function_exists('is_checkout') && is_checkout() && !is_order_received_page())) return;
    if (!empty($GLOBALS['agce_provider_helped'])) return;
    $p = agce_provider();
    if (is_404() && agce_provider_on('errors')) echo agce_provider_help(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    else echo '<p class="agce-tech agce-tech-footer">' . agce_provider_signature() . ($p['show_slogan'] && $p['slogan'] ? ' · ' . esc_html($p['slogan']) : '') . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
});

add_filter('the_content', static function ($content) {
    if (doing_action('wp_head') || !is_page() || get_the_ID() !== get_queried_object_id()) return $content;
    foreach (['about' => ['sobre-nos'], 'contact' => ['contato', 'contact', 'fale-conosco', 'atendimento']] as $place => $slugs) {
        if (agce_provider_on($place) && is_page($slugs)) return $content . agce_provider_help('agce-tech-' . $place);
    }
    return $content;
}, 50);

add_filter('do_shortcode_tag', static function ($output, $tag) {
    if ('mundom_account' !== $tag || !agce_provider_on('account') || (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url())) return $output;
    return $output . agce_provider_help('agce-tech-account');
}, 30, 2);

add_filter('woocommerce_email_footer_text', static function ($text) {
    return agce_provider_on('email_transactional') ? $text . '<br><br>' . agce_provider_email_signature() : $text;
}, 50);

add_action('login_footer', static function () {
    if (!agce_provider_on('login')) return;
    echo '<div style="max-width:360px;margin:0 auto;padding:0 16px 24px;text-align:center;font-size:13px;line-height:1.7"><p>' . esc_html(agce_provider()['support_text']) . '<br>' . agce_provider_links() . '</p><p>' . agce_provider_signature() . '</p></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
});

add_filter('wp_php_error_message', static function ($message) {
    return agce_provider_on('errors') ? $message . '<p>' . esc_html(agce_provider()['support_text']) . '<br>' . agce_provider_links() . '</p>' : $message;
});

/**
 * Página de manutenção (wp-content/maintenance.php), estática porque é exibida antes de os plugins carregarem.
 * Só cria ou remove o arquivo que carrega a própria marca: um maintenance.php de outra origem nunca é tocado.
 */
function agce_provider_maintenance_sync()
{
    $file = WP_CONTENT_DIR . '/maintenance.php';
    if (file_exists($file) && false === strpos((string) file_get_contents($file), AGCE_PROVIDER_MARK)) return false;
    if (!agce_provider_on('errors')) return !file_exists($file) || unlink($file);
    $p = agce_provider();
    // Nenhum valor configurável pode abrir um bloco PHP no arquivo gerado.
    $body = str_replace('<?', '&lt;?', '<h1>Loja em manutenção</h1><p>Voltamos em instantes.</p><p>' . esc_html($p['support_text']) . '<br>' . agce_provider_links() . '</p><p>' . agce_provider_signature() . '</p>');
    $php = "<?php\n// " . AGCE_PROVIDER_MARK . ": gerado pelo ArchGTi Conversion Engine.\nhttp_response_code(503);\nheader('Content-Type: text/html; charset=utf-8');\nheader('Retry-After: 300');\n?>\n"
        . '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><title>Manutenção</title><style>body{font:16px/1.6 sans-serif;max-width:32rem;margin:15vh auto;padding:0 20px;text-align:center;overflow-wrap:anywhere}</style></head><body>' . $body . "</body></html>\n";
    return false !== file_put_contents($file, $php, LOCK_EX);
}

function agce_provider_screen()
{
    if (!current_user_can('manage_woocommerce')) return;
    $p = agce_provider();
    if (isset($_GET['agce_provider'])) echo '<p role="status"><strong>' . ('1' === $_GET['agce_provider'] ? 'Salvo.' : 'Não salvo: confira os endereços e o e-mail.') . '</strong></p>';
    echo '<p>Dados de quem mantém a plataforma. Não substituem as informações da loja: dúvidas comerciais continuam com o lojista.</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="agce_provider">';
    wp_nonce_field('agce_provider');
    foreach (['brand' => 'Marca', 'website' => 'Site', 'email' => 'E-mail de suporte', 'phone' => 'Telefone exibido', 'whatsapp' => 'Link do WhatsApp', 'instagram' => 'Instagram', 'signature' => 'Texto da assinatura (antes da marca)', 'support_text' => 'Texto do suporte técnico', 'slogan' => 'Slogan'] as $k => $label) {
        echo '<p><label>' . esc_html($label) . '<br><input class="regular-text" name="agce_provider[' . esc_attr($k) . ']" value="' . esc_attr($p[$k]) . '"></label></p>';
    }
    echo '<p><label><input type="checkbox" name="agce_provider[show_slogan]" value="1"' . checked($p['show_slogan'], 1, false) . '> Mostrar o slogan</label></p><fieldset><legend><strong>Onde mostrar</strong></legend>';
    foreach (agce_provider_places() as $k => $label) echo '<p><label><input type="checkbox" name="agce_provider[places][' . esc_attr($k) . ']" value="1"' . checked(!empty($p['places'][$k]), true, false) . '> ' . esc_html($label) . '</label></p>';
    echo '</fieldset><p><button class="button button-primary">Salvar</button></p></form>';
}

add_action('admin_post_agce_provider', static function () {
    if (!current_user_can('manage_woocommerce')) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('agce_provider');
    $in = (array) wp_unslash($_POST['agce_provider'] ?? []);
    // Caixas desmarcadas não chegam no envio.
    $in += ['show_slogan' => 0, 'places' => []];
    $ok = !is_wp_error(agce_provider_save($in));
    wp_safe_redirect(add_query_arg('agce_provider', $ok ? '1' : '0', wp_get_referer() ?: admin_url()));
    exit;
});
add_action('archpanel/register', static function ($registry) {
    if (is_object($registry) && method_exists($registry, 'route')) $registry->route('tech-provider', ['label' => 'Suporte técnico e assinatura', 'capability' => 'manage_woocommerce', 'icon' => 'settings', 'render' => 'agce_provider_screen']);
});
add_action('admin_menu', static function () {
    add_submenu_page('woocommerce', 'Suporte técnico', 'Suporte técnico', 'manage_woocommerce', 'agce-provider', static function () {
        echo '<div class="wrap"><h1>Suporte técnico e assinatura</h1>';
        agce_provider_screen();
        echo '</div>';
    });
});
